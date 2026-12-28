<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\HotWorkPermit;
use App\Models\SensorNode;
use Illuminate\Support\Collection;

/**
 * A 0 to 100 fire risk score for every room, built from points anyone can check: what is in the room, what it is
 * worth, its recent alerts, whether its sensors can be trusted, its fire equipment and recent hot work. Each point
 * comes with the reason and what would lower it, so the score is a to-do list rather than a verdict.
 */
class RoomRisk
{
    /** Alerts and hot work from this many days back count. */
    public const DAYS = 90;

    public const HIGH = 60;

    public const MEDIUM = 35;

    /** The most each part can add, in the order shown. They add up to 100. */
    public const PARTS = ['contents' => 30, 'alerts' => 20, 'sensors' => 20, 'equipment' => 10, 'value' => 10, 'falseAlarms' => 5, 'hotWork' => 5];

    public function __construct(
        private readonly FirefightingAdvice $advice,
        private readonly SensorHealthService $health,
        private readonly SensorFailureForecast $forecast,
        private readonly FireSafetyCompliance $fireSafety,
    ) {}

    /** @return Collection<int, array{room: Area, score: int, level: string, parts: list<array{key: string, points: int, max: int, reason: string, fix: ?string}>}> */
    public function rooms(): Collection
    {
        $rooms = Area::query()->inUse()->orderBy('name')->get();
        $assets = Asset::query()->with('assetType')->whereIn('area_id', $rooms->pluck('id'))->get()->groupBy('area_id');
        $nodes = SensorNode::query()->with('latestReading')->where('node_status', '!=', 'Inactive')->whereIn('area_id', $rooms->pluck('id'))->get()->groupBy('area_id');
        $alerts = AlertEvent::query()->fromDevices()->with('sensorNode:id,area_id')
            ->where('alert_type', '!=', 'Sensor Offline')
            ->where('triggered_at', '>=', now()->subDays(self::DAYS))
            ->get()->groupBy(fn (AlertEvent $alert) => $alert->sensorNode?->area_id);
        $equipment = $this->fireSafety->equipment()->groupBy(fn (array $item) => $item['asset']->area_id);
        $hotWork = HotWorkPermit::query()->whereNull('cancelled_at')->where('starts_at', '>=', now()->subDays(self::DAYS))->get()->groupBy('area_id');

        return $rooms->map(function (Area $room) use ($assets, $nodes, $alerts, $equipment, $hotWork): array {
            $parts = [
                $this->contents($assets->get($room->id, collect())),
                $this->alerts($alerts->get($room->id, collect())),
                $this->sensors($nodes->get($room->id, collect())),
                $this->equipment($equipment->get($room->id, collect())),
                $this->value($assets->get($room->id, collect())),
                $this->falseAlarms($alerts->get($room->id, collect())),
                $this->hotWork($hotWork->get($room->id, collect())),
            ];
            $score = min(100, array_sum(array_column($parts, 'points')));

            return [
                'room' => $room,
                'score' => $score,
                'level' => $score >= self::HIGH ? 'high' : ($score >= self::MEDIUM ? 'medium' : 'low'),
                'parts' => $parts,
            ];
        })->sortByDesc('score')->values();
    }

    /** @return array{key: string, points: int, max: int, reason: string, fix: ?string} */
    private function part(string $key, int $points, string $reason, ?string $fix = null): array
    {
        return ['key' => $key, 'points' => min($points, self::PARTS[$key]), 'max' => self::PARTS[$key], 'reason' => $reason, 'fix' => $points > 0 ? $fix : null];
    }

    private function contents(Collection $assets): array
    {
        $worst = $this->advice->for(FirefightingAdvice::itemsFrom($assets))['hazards'][0] ?? null;
        if ($worst === null) {
            // Fire equipment alone says nothing about what would burn.
            return $this->part('contents', 10, 'Nothing is recorded in the room, so nobody can tell what would burn.', 'Add the room\'s equipment and chemicals in All equipment.');
        }
        $points = ['metal' => 30, 'gas' => 25, 'chemical' => 20, 'electrical' => 12, 'ordinary' => 4][$worst['key']];
        $fix = match ($worst['key']) {
            'metal', 'chemical' => 'Keep only what is needed in the room and store the rest in a fire-rated cabinet.',
            'gas' => 'Keep cylinders chained upright, shut at the valve when not in use, and as few as possible.',
            'electrical' => 'Switch equipment off at the end of the day and keep the area around it clear.',
            default => null,
        };

        return $this->part('contents', $points, $worst['label'].': '.implode(', ', array_slice($worst['items'], 0, 3)).'.', $fix);
    }

    private function alerts(Collection $alerts): array
    {
        $fires = $alerts->whereIn('alert_type', RollCallService::EVACUATION_TYPES)->where('resolution_type', '!=', 'False Alarm')->count();
        $warnings = $alerts->whereIn('alert_type', HazardEvaluationService::PRE_ALARM_TYPES)->count();
        if ($fires + $warnings === 0) {
            return $this->part('alerts', 0, 'No alerts in the last '.self::DAYS.' days.');
        }

        return $this->part('alerts', $fires * 6 + $warnings * 2, collect([
            $fires ? $fires.' '.str('fire alert')->plural($fires) : null,
            $warnings ? $warnings.' early '.str('warning')->plural($warnings) : null,
        ])->filter()->join(' and ').' in the last '.self::DAYS.' days.', 'Look at what set them off in the alert remarks and deal with the cause.');
    }

    private function sensors(Collection $nodes): array
    {
        if ($nodes->isEmpty()) {
            return $this->part('sensors', 20, 'No sensor watches this room.', 'Put a sensor in the room in All sensors.');
        }
        $down = $nodes->filter(fn (SensorNode $node) => $this->health->status($node) !== 'Online');
        if ($down->isNotEmpty()) {
            return $this->part('sensors', 15, $down->pluck('node_code')->join(', ').' '.($down->count() === 1 ? 'is' : 'are').' not reporting.', 'Check the sensor\'s power and Wi-Fi.');
        }
        $forecasts = $nodes->map(fn (SensorNode $node) => $this->forecast->forNode($node))->filter(fn (array $forecast) => $forecast['risk'] !== 'ok');
        if ($forecasts->isNotEmpty()) {
            $first = $forecasts->sortBy(fn (array $forecast) => $forecast['risk'] === 'high' ? 0 : 1)->first();

            return $this->part('sensors', $first['risk'] === 'high' ? 10 : 5, $first['node']->node_code.' may go offline soon: '.lcfirst($first['reasons'][0]['text']).'.', $first['reasons'][0]['advice']);
        }

        return $this->part('sensors', 0, $nodes->count() === 1 ? 'Its sensor is online and healthy.' : 'All '.$nodes->count().' sensors are online and healthy.');
    }

    private function equipment(Collection $items): array
    {
        if ($items->isEmpty()) {
            return $this->part('equipment', 10, 'No fire extinguisher or other fire equipment is recorded in the room.', 'Record the nearest extinguisher as Safety Equipment in the room, or put one there.');
        }
        $bad = $items->filter(fn (array $item) => $item['service'] === 'expired' || in_array($item['monthly'], ['problem', 'overdue', 'never'], true));
        if ($bad->isNotEmpty()) {
            return $this->part('equipment', 6, $bad->pluck('name')->join(', ').' '.($bad->count() === 1 ? 'needs' : 'need').' a check or service.', 'Do the monthly check in Fire safety checks.');
        }
        $soon = $items->filter(fn (array $item) => $item['service'] === 'soon' || $item['monthlySoon']);

        return $soon->isNotEmpty()
            ? $this->part('equipment', 2, $soon->pluck('name')->join(', ').' due for a check soon.', 'Do the monthly check in Fire safety checks.')
            : $this->part('equipment', 0, 'Fire equipment checked and in date.');
    }

    private function value(Collection $assets): array
    {
        $total = (float) $assets->sum('estimated_value');
        $points = match (true) {
            $total >= 100000 => 10,
            $total >= 50000 => 7,
            $total >= 10000 => 4,
            $total > 0 => 2,
            default => 0,
        };

        return $this->part('value', $points, $total > 0 ? 'Equipment worth RM '.number_format($total, 0).'.' : 'No equipment value recorded.', 'Valuable equipment: keep its sensor healthy and answer alerts fast.');
    }

    private function falseAlarms(Collection $alerts): array
    {
        $judged = $alerts->whereIn('resolution_type', ['Resolved', 'False Alarm']);
        $false = $judged->where('resolution_type', 'False Alarm')->count();
        $rate = $judged->count() >= 2 ? $false / $judged->count() : 0;

        return $rate >= 0.5
            ? $this->part('falseAlarms', 5, sprintf('%d of %d closed alerts were false alarms. People start to ignore a sensor like this.', $false, $judged->count()), 'Move the sensor away from heat sources or doors, or raise its thresholds.')
            : $this->part('falseAlarms', 0, 'Few or no false alarms.');
    }

    private function hotWork(Collection $permits): array
    {
        return $permits->isEmpty()
            ? $this->part('hotWork', 0, 'No hot work in the last '.self::DAYS.' days.')
            : $this->part('hotWork', $permits->count() * 2, $permits->count().' hot work '.str('permit')->plural($permits->count()).' in the last '.self::DAYS.' days.', 'Keep the fire watch after every job and sign it off.');
    }
}
