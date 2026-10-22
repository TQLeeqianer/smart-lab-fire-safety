<?php

namespace App\Services;

use App\Models\AlertAcknowledgement;
use App\Models\AlertEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * How the alerts in a period played out: how fast people answered, which rooms raise false alarms, who answered,
 * and when alerts tend to happen. Demo and drill alerts are left out, like the rest of Reports.
 */
class AlertAnalytics
{
    public const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

    /** @return array<string, mixed> */
    public function summarize(?string $startDate, ?string $endDate, ?int $nodeId = null): array
    {
        $alerts = AlertEvent::query()->fromDevices()
            ->with(['sensorNode.area', 'acknowledgements.user'])
            ->where('alert_type', '!=', 'Sensor Offline')
            ->when($nodeId, fn ($query, $id) => $query->where('node_id', $id))
            ->triggeredBetweenOperationalDates($startDate, $endDate)
            ->orderBy('triggered_at')
            ->get();

        // Seconds from the alert to the first person answering it, for the alerts someone answered.
        $answerTimes = $alerts->mapWithKeys(fn (AlertEvent $alert) => [$alert->id => $this->firstAnswer($alert)])
            ->filter()
            ->map(fn (AlertAcknowledgement $ack, int $id) => max(0, $alerts->firstWhere('id', $id)->triggered_at->diffInSeconds($ack->acknowledged_at)));
        $closeTimes = $alerts->filter(fn (AlertEvent $alert) => $alert->resolved_at && in_array($alert->resolution_type, ['Resolved', 'False Alarm'], true))
            ->map(fn (AlertEvent $alert) => max(0, $alert->triggered_at->diffInSeconds($alert->resolved_at)));

        return [
            'total' => $alerts->count(),
            'response' => [
                'answered' => $answerTimes->count(),
                'unanswered' => $alerts->count() - $answerTimes->count(),
                'median' => self::percentile($answerTimes, 50),
                'p90' => self::percentile($answerTimes, 90),
                'within' => $answerTimes->filter(fn ($seconds) => $seconds <= AlertEscalationService::ESCALATE_AFTER_MINUTES * 60)->count(),
                'closeMedian' => self::percentile($closeTimes, 50),
            ],
            'rooms' => $this->rooms($alerts),
            'people' => $this->people($alerts),
            'heatmap' => $this->heatmap($alerts),
            'trend' => $this->trend($alerts, $startDate, $endDate),
            'sensors' => $alerts->groupBy('node_id')
                ->map(fn (Collection $group) => ['code' => $group->first()->sensorNode?->node_code ?? 'Removed sensor', 'room' => $group->first()->sensorNode?->area?->name, 'alerts' => $group->count(), 'types' => $group->countBy('alert_type')->sortDesc()->keys()->take(2)->all()])
                ->sortByDesc('alerts')->take(5)->values()->all(),
        ];
    }

    /** The value below which the given share of the numbers fall, or null with no numbers. */
    public static function percentile(Collection $values, int $percent): ?int
    {
        $sorted = $values->sort()->values();
        if ($sorted->isEmpty()) {
            return null;
        }
        $rank = ($percent / 100) * ($sorted->count() - 1);
        $low = (int) floor($rank);
        $high = (int) ceil($rank);

        return (int) round($sorted[$low] + ($sorted[$high] - $sorted[$low]) * ($rank - $low));
    }

    private function firstAnswer(AlertEvent $alert): ?AlertAcknowledgement
    {
        return $alert->acknowledgements->filter(fn (AlertAcknowledgement $ack) => $ack->acknowledged_at !== null)->sortBy('acknowledged_at')->first();
    }

    /** @return list<array<string, mixed>> */
    private function rooms(Collection $alerts): array
    {
        return $alerts->groupBy(fn (AlertEvent $alert) => $alert->sensorNode?->area?->name ?? 'Unknown room')
            ->map(function (Collection $group, string $room): array {
                // Only alerts a person closed say whether it was real.
                $judged = $group->whereIn('resolution_type', ['Resolved', 'False Alarm']);
                $false = $judged->where('resolution_type', 'False Alarm')->count();

                return [
                    'room' => $room,
                    'alerts' => $group->count(),
                    'fires' => $group->whereIn('alert_type', RollCallService::EVACUATION_TYPES)->count(),
                    'warnings' => $group->whereIn('alert_type', HazardEvaluationService::PRE_ALARM_TYPES)->count(),
                    'judged' => $judged->count(),
                    'falseAlarms' => $false,
                    'falseRate' => $judged->count() ? (int) round($false / $judged->count() * 100) : null,
                ];
            })
            ->sortByDesc('alerts')->values()->all();
    }

    /** @return list<array{name: string, answered: int, median: ?int}> */
    private function people(Collection $alerts): array
    {
        return $alerts->map(fn (AlertEvent $alert) => ['alert' => $alert, 'ack' => $this->firstAnswer($alert)])
            ->filter(fn (array $row) => $row['ack']?->user !== null)
            ->groupBy(fn (array $row) => $row['ack']->user_id)
            ->map(fn (Collection $rows) => [
                'name' => $rows->first()['ack']->user->full_name,
                'answered' => $rows->count(),
                'median' => self::percentile($rows->map(fn (array $row) => max(0, $row['alert']->triggered_at->diffInSeconds($row['ack']->acknowledged_at))), 50),
            ])
            ->sortBy([['answered', 'desc'], ['median', 'asc']])->values()->all();
    }

    /** @return array{cells: array<int, array<int, int>>, max: int, busiest: ?array{day: string, hour: int, count: int}} */
    private function heatmap(Collection $alerts): array
    {
        $cells = array_fill(0, 7, array_fill(0, 24, 0));
        foreach ($alerts as $alert) {
            $local = $alert->triggered_at->local();
            $cells[$local->dayOfWeekIso - 1][$local->hour]++;
        }
        $max = max(array_map('max', $cells));
        $busiest = null;
        foreach ($cells as $day => $hours) {
            foreach ($hours as $hour => $count) {
                if ($count > 0 && $count === $max && $busiest === null) {
                    $busiest = ['day' => self::DAYS[$day], 'hour' => $hour, 'count' => $count];
                }
            }
        }

        return ['cells' => $cells, 'max' => $max, 'busiest' => $busiest];
    }

    /**
     * Alerts per day for a range up to a month, per week for longer ones.
     *
     * @return array{unit: string, points: list<array{label: string, alerts: int, fires: int}>}
     */
    private function trend(Collection $alerts, ?string $startDate, ?string $endDate): array
    {
        $timezone = config('app.operational_timezone');
        $first = $alerts->first()?->triggered_at->local();
        $start = $startDate ? Carbon::parse($startDate, $timezone) : ($first ?? now($timezone))->copy()->startOfDay();
        $end = $endDate ? Carbon::parse($endDate, $timezone) : now($timezone)->startOfDay();
        $weekly = $start->diffInDays($end) > 31;
        $key = fn (Carbon $day) => $weekly ? $day->copy()->startOfWeek()->toDateString() : $day->toDateString();
        $counts = $alerts->groupBy(fn (AlertEvent $alert) => $key($alert->triggered_at->local()));
        $points = [];
        for ($day = $weekly ? $start->copy()->startOfWeek() : $start->copy(); $day->lte($end) && count($points) < 120; $weekly ? $day->addWeek() : $day->addDay()) {
            $group = $counts->get($day->toDateString(), collect());
            $points[] = [
                'label' => $weekly ? 'Week of '.$day->format('j M') : $day->format('j M'),
                'alerts' => $group->count(),
                'fires' => $group->whereIn('alert_type', RollCallService::EVACUATION_TYPES)->count(),
            ];
        }

        return ['unit' => $weekly ? 'week' : 'day', 'points' => $points];
    }
}
