<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Asset;
use App\Models\FireEquipmentCheck;
use App\Models\SafetyDrill;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * How ready the lab is for a BOMBA (Fire and Rescue Department of Malaysia) inspection, from the records the system
 * already keeps plus the monthly equipment checks. Each rule counts the same towards the score, so a lab with many
 * sensors is not marked down harder for one rule than a lab with few. This is a readiness guide for the safety officer,
 * not an official BOMBA certificate.
 */
class FireSafetyCompliance
{
    /** Portable extinguishers get looked at once a month. */
    public const CHECK_EVERY_DAYS = 30;

    /** Show a check or a service as "due soon" this many days ahead. */
    public const DUE_SOON_DAYS = 14;

    /** A fire drill at least this often. */
    public const DRILL_EVERY_MONTHS = 12;

    /** The monthly visual check printed on most extinguisher tags. */
    public const EXTINGUISHER_ITEMS = [
        'pressure' => 'Pressure gauge needle is in the green',
        'seal' => 'Safety pin and tamper seal are in place',
        'body' => 'No dents, rust, leaks or cracked hose',
        'access' => 'Easy to reach, not blocked, sign visible',
        'tag' => 'Service tag is attached and readable',
    ];

    /** Fire blankets, alarms, hose reels and the like. */
    public const OTHER_ITEMS = [
        'body' => 'In good condition, not damaged',
        'access' => 'Easy to reach, not blocked, sign visible',
    ];

    public static function isExtinguisher(Asset $asset): bool
    {
        return (bool) preg_match('/extinguisher|pemadam|\bAPAR\b|\bCO2\b|灭火器/iu', $asset->asset_name.' '.($asset->assetType?->name ?? $asset->asset_type));
    }

    /** @return array<string, string> */
    public static function itemsFor(Asset $asset): array
    {
        return self::isExtinguisher($asset) ? self::EXTINGUISHER_ITEMS : self::OTHER_ITEMS;
    }

    /** All fire safety equipment, with its latest check, in room order. */
    public function equipment(): Collection
    {
        return Asset::query()->inUse()
            ->with(['area', 'assetType', 'latestFireCheck.checker'])
            ->whereHas('assetType', fn ($query) => $query->where('category', FirefightingAdvice::SAFETY_CATEGORY))
            ->get()
            ->sortBy(fn (Asset $asset) => [$asset->area?->name ?? 'zzz', $asset->asset_name])
            ->values()
            ->map(fn (Asset $asset): array => $this->describe($asset));
    }

    /** Fire safety equipment kept in one room, with its latest check. */
    public function inRoom(int $areaId): Collection
    {
        return Asset::query()
            ->with(['area', 'assetType', 'latestFireCheck.checker'])
            ->where('area_id', $areaId)
            ->whereHas('assetType', fn ($query) => $query->where('category', FirefightingAdvice::SAFETY_CATEGORY))
            ->orderBy('asset_name')
            ->get()
            ->map(fn (Asset $asset): array => $this->describe($asset));
    }

    /** @return array<string, mixed> */
    public function summary(?Collection $equipment = null): array
    {
        $equipment ??= $this->equipment();
        $rooms = Area::query()->inUse()->whereHas('sensorNodes')->orderBy('name')->get();
        $equipped = $equipment->pluck('asset.area_id')->filter()->unique();
        $sensors = SensorNode::query()->with('area')->where('node_status', '!=', 'Inactive')->orderBy('node_code')->get();
        $extinguishers = $equipment->where('extinguisher', true);
        $lastDrill = SafetyDrill::query()->where('status', SafetyDrill::STATUS_COMPLETED)->whereNotNull('completed_at')->latest('completed_at')->first();
        $drillOk = $lastDrill?->completed_at?->gt(now()->subMonths(self::DRILL_EVERY_MONTHS)) ?? false;

        $rules = [
            $this->rule('rooms', 'Every watched room has fire safety equipment', $rooms->count(),
                $rooms->reject(fn (Area $room) => $equipped->contains($room->id))->map(fn (Area $room) => ['text' => $room->name.' has no extinguisher or other fire safety equipment recorded', 'action' => 'add', 'area_id' => $room->id])),
            $this->rule('monthly', 'Equipment checked in the last '.self::CHECK_EVERY_DAYS.' days and fine', $equipment->count(),
                $equipment->reject(fn (array $item) => $item['monthly'] === 'ok')->map(fn (array $item) => ['text' => $item['name'].' ('.$item['room'].'): '.$item['monthlyText'], 'action' => 'check', 'asset_id' => $item['asset']->id])),
            $this->rule('service', 'Extinguishers within their service date', $extinguishers->count(),
                $extinguishers->reject(fn (array $item) => in_array($item['service'], ['ok', 'soon'], true))->map(fn (array $item) => ['text' => $item['name'].' ('.$item['room'].'): '.$item['serviceText'], 'action' => 'check', 'asset_id' => $item['asset']->id])),
            $this->rule('calibration', 'Sensors calibrated on time', $sensors->count(),
                $sensors->filter(fn (SensorNode $node) => $this->calibrationOverdue($node))->map(fn (SensorNode $node) => ['text' => $node->node_code.' ('.($node->area?->name ?? $node->location).') is due for calibration', 'action' => 'sensor'])),
            $this->rule('online', 'Sensors reporting', $sensors->count(),
                $sensors->reject(fn (SensorNode $node) => $node->health_status === 'Online')->map(fn (SensorNode $node) => ['text' => $node->node_code.' ('.($node->area?->name ?? $node->location).') '.($node->health_status === 'Offline' ? 'is offline' : 'has not reported yet'), 'action' => 'sensor'])),
            $this->rule('drill', 'Fire drill in the last '.self::DRILL_EVERY_MONTHS.' months', 1,
                collect($drillOk ? [] : [['text' => $lastDrill ? 'The last fire drill was on '.$lastDrill->completed_at->local()->format('d M Y') : 'No fire drill has been completed yet', 'action' => 'drill']])),
        ];
        $counted = collect($rules)->where('total', '>', 0);
        $score = $counted->isEmpty() ? 0 : (int) round($counted->avg(fn (array $rule) => $rule['passed'] / $rule['total']) * 100);

        return [
            'score' => $score,
            'label' => match (true) {
                $score >= 90 => 'Ready for inspection',
                $score >= 70 => 'Nearly there',
                default => 'Needs work',
            },
            'rules' => $rules,
            'todo' => collect($rules)->flatMap(fn (array $rule) => $rule['failing'])->values()->all(),
            'dueSoon' => $equipment->filter(fn (array $item) => $item['monthly'] === 'soon' || $item['service'] === 'soon')->values()->all(),
            'lastDrill' => $lastDrill,
        ];
    }

    /** @param  array<string, bool>  $answers  item key => fine */
    public function record(Asset $asset, array $answers, ?string $serviceDueOn, ?string $notes, ?User $user): FireEquipmentCheck
    {
        $failed = collect(self::itemsFor($asset))->keys()->reject(fn (string $key) => $answers[$key] ?? false)->values()->all();
        $check = $asset->fireChecks()->create([
            'checked_by' => $user?->id,
            'checked_at' => now(),
            'passed' => $failed === [],
            'failed_items' => $failed ?: null,
            'service_due_on' => self::isExtinguisher($asset) ? $serviceDueOn : null,
            'notes' => $notes ?: null,
        ]);
        app(ActivityLogger::class)->record('fire_equipment.checked', $asset, ['passed' => $check->passed, 'failed_items' => $failed], $user);

        return $check;
    }

    /** @return array<string, mixed> */
    private function describe(Asset $asset): array
    {
        $check = $asset->latestFireCheck;
        $extinguisher = self::isExtinguisher($asset);
        $nextCheck = $check?->checked_at->copy()->addDays(self::CHECK_EVERY_DAYS);
        $monthly = match (true) {
            $check === null => 'never',
            $nextCheck->isPast() => 'overdue',
            ! $check->passed => 'problem',
            $nextCheck->lt(now()->addDays(self::DUE_SOON_DAYS)) => 'soon',
            default => 'ok',
        };
        $due = $check?->service_due_on;
        $service = match (true) {
            ! $extinguisher => 'n/a',
            $due === null => 'missing',
            $due->endOfDay()->isPast() => 'expired',
            $due->lt(now()->addDays(self::DUE_SOON_DAYS)) => 'soon',
            default => 'ok',
        };
        $items = self::itemsFor($asset);

        return [
            'asset' => $asset,
            'name' => $asset->asset_name,
            'room' => $asset->area?->name ?? $asset->location ?? 'No room',
            'extinguisher' => $extinguisher,
            'check' => $check,
            'problems' => collect($check?->failed_items ?? [])->map(fn (string $key) => $items[$key] ?? $key)->values()->all(),
            'monthly' => $monthly === 'soon' ? 'ok' : $monthly,
            'monthlySoon' => $monthly === 'soon',
            'monthlyText' => match ($monthly) {
                'never' => 'never checked',
                'overdue' => 'monthly check overdue since '.$nextCheck->local()->format('d M Y'),
                'problem' => 'last check found a problem',
                default => 'next check by '.$nextCheck->local()->format('d M Y'),
            },
            'nextCheck' => $nextCheck,
            'service' => $service,
            'serviceDue' => $due,
            'serviceText' => match ($service) {
                'missing' => 'no service date recorded',
                'expired' => 'service date passed on '.$due->format('d M Y'),
                'soon' => 'service due on '.$due->format('d M Y'),
                'ok' => 'serviced until '.$due->format('d M Y'),
                default => 'no service date needed',
            },
        ];
    }

    private function calibrationOverdue(SensorNode $node): bool
    {
        return in_array($node->calibration_status, ['Due', 'Overdue', 'Expired'], true)
            || ($node->next_calibration_at instanceof Carbon && $node->next_calibration_at->isPast());
    }

    /** @return array{key: string, label: string, total: int, passed: int, failing: list<array<string, mixed>>} */
    private function rule(string $key, string $label, int $total, Collection $failing): array
    {
        return ['key' => $key, 'label' => $label, 'total' => $total, 'passed' => max(0, $total - $failing->count()), 'failing' => $failing->values()->all()];
    }
}
