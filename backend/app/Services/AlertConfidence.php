<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\SensorNode;
use App\Models\SensorReading;
use Carbon\CarbonInterval;

/**
 * How sure an alert is: likely a real fire, worth checking, or possibly a false alarm, with the reasons on both
 * sides. Built from the readings around the alert, the room's other sensors, hot work booked there, the room's past
 * false alarms and the sensor's own health. It helps whoever is on duty decide what to look at first; it never closes
 * or hides an alert.
 */
class AlertConfidence
{
    /** Alerts this applies to; early warnings and offline sensors are not fires being reported. */
    public const TYPES = ['Flame Detected', 'High Temperature', 'High Smoke Level'];

    /** How far around the alert other readings are looked at. */
    private const WINDOW_MINUTES = 3;

    public const LEVELS = [
        'likely' => 'Likely real',
        'check' => 'Needs checking',
        'doubtful' => 'Possibly a false alarm',
    ];

    public function __construct(private readonly HotWorkService $hotWork) {}

    /**
     * @return ?array{level: string, label: string, score: int, for: list<string>, against: list<string>}
     */
    public function for(AlertEvent $alert): ?array
    {
        if (! in_array($alert->alert_type, self::TYPES, true) || ! $alert->triggered_at) {
            return null;
        }
        $alert->loadMissing(['sensorNode', 'triggerReading']);
        $node = $alert->sensorNode;
        $limits = $alert->threshold_snapshot ?? [];
        $temperatureLimit = (float) ($limits['temperature_threshold'] ?? $node?->temperature_threshold ?? 45);
        $smokeLimit = (int) ($limits['smoke_threshold'] ?? $node?->smoke_threshold ?? 400);
        $over = fn (SensorReading $reading) => $reading->flame_detected || (float) $reading->temperature >= $temperatureLimit || (int) $reading->smoke_level >= $smokeLimit;
        $trigger = $alert->triggerReading;
        $for = [];
        $against = [];
        // An alarm going off is itself a reason to look.
        $score = 1;

        if ($alert->alert_type === 'Flame Detected' || $trigger?->flame_detected) {
            $score += 3;
            $for[] = 'The flame sensor saw a flame.';
        }
        if ($trigger && (float) $trigger->temperature >= $temperatureLimit && (int) $trigger->smoke_level >= $smokeLimit) {
            $score += 2;
            $for[] = sprintf('Smoke (%d) and temperature (%.1f °C) were both over the alarm level.', $trigger->smoke_level, $trigger->temperature);
        }
        if ($lead = $this->earlyWarning($alert)) {
            $score += 1;
            $for[] = $lead;
        }

        $around = $node ? SensorReading::query()->where('node_id', $node->id)
            ->whereBetween('recorded_at', [$alert->triggered_at->copy()->subMinutes(self::WINDOW_MINUTES), $alert->triggered_at->copy()->addMinutes(self::WINDOW_MINUTES)])
            ->orderBy('recorded_at')->get() : collect();
        $after = $around->filter(fn (SensorReading $reading) => $reading->recorded_at->gt($alert->triggered_at) && $reading->id !== $trigger?->id)->values();
        [$run, $seconds] = $this->longestRun($around, $over);
        if ($run >= 3) {
            $score += 1;
            $for[] = $seconds >= 60
                ? sprintf('Stayed over the alarm level for %s (%d readings in a row).', CarbonInterval::seconds($seconds)->cascade()->forHumans(['parts' => 1]), $run)
                : "Stayed over the alarm level for {$run} readings in a row.";
        } elseif ($run <= 1 && $after->isNotEmpty() && ! $over($after->first())) {
            $score -= 2;
            $against[] = 'Only one reading went over the alarm level; the next one was back to normal.';
        }

        if ($neighbour = $this->neighbourAgrees($alert, $node)) {
            $score += 2;
            $for[] = "Another sensor in the room ({$neighbour}) also read high.";
        }

        if ($permit = $this->hotWork->forAlert($alert)) {
            $score -= 2;
            $against[] = "Hot work was booked in this room ({$permit->work}), which can set off heat and smoke alarms.";
        }
        if ($false = $this->falseAlarmHistory($alert)) {
            $score -= 1;
            $against[] = $false;
        }
        foreach ($this->sensorDoubts($node) as $doubt) {
            $score -= 1;
            $against[] = $doubt;
        }

        $level = match (true) {
            $score >= 3 => 'likely',
            $score >= 1 => 'check',
            default => 'doubtful',
        };

        return ['level' => $level, 'label' => self::LEVELS[$level], 'score' => $score, 'for' => $for, 'against' => $against];
    }

    /** One line for the Telegram message. */
    public function line(AlertEvent $alert): ?string
    {
        $confidence = $this->for($alert);
        if (! $confidence) {
            return null;
        }
        $reasons = array_merge($confidence['for'], $confidence['against']);

        return 'How Sure: '.$confidence['label'].($reasons ? ' ('.rtrim(implode(' ', $reasons), '.').')' : '');
    }

    private function earlyWarning(AlertEvent $alert): ?string
    {
        $snapshot = $alert->threshold_snapshot ?? [];
        if (isset($snapshot['pre_alarm']['lead_seconds'])) {
            return sprintf('A %s warning came %s before.', $snapshot['pre_alarm']['alert_type'] ?? 'early', CarbonInterval::seconds($snapshot['pre_alarm']['lead_seconds'])->cascade()->forHumans());
        }
        if (isset($snapshot['rate_of_rise'])) {
            return 'Readings climbed steadily before the alarm, as a real fire does.';
        }

        return null;
    }

    /**
     * The most readings in a row that were over the alarm level, and the seconds they spanned.
     *
     * @return array{0: int, 1: int}
     */
    private function longestRun($readings, callable $over): array
    {
        [$longest, $span, $current, $start] = [0, 0, 0, null];
        foreach ($readings as $reading) {
            if (! $over($reading)) {
                [$current, $start] = [0, null];

                continue;
            }
            $current++;
            $start ??= $reading->recorded_at;
            if ($current > $longest) {
                [$longest, $span] = [$current, (int) $start->diffInSeconds($reading->recorded_at)];
            }
        }

        return [$longest, $span];
    }

    private function neighbourAgrees(AlertEvent $alert, ?SensorNode $node): ?string
    {
        if (! $node?->area_id) {
            return null;
        }
        $from = $alert->triggered_at->copy()->subMinutes(self::WINDOW_MINUTES);
        $to = $alert->triggered_at->copy()->addMinutes(self::WINDOW_MINUTES);

        foreach (SensorNode::query()->where('area_id', $node->area_id)->whereKeyNot($node->id)->where('node_status', '!=', 'Inactive')->get() as $other) {
            $high = SensorReading::query()->where('node_id', $other->id)->whereBetween('recorded_at', [$from, $to])
                ->where(fn ($query) => $query->where('flame_detected', true)
                    ->orWhere('temperature', '>=', $other->temperature_threshold)
                    ->orWhere('smoke_level', '>=', $other->smoke_threshold))
                ->exists();
            if ($high || AlertEvent::query()->where('node_id', $other->id)->whereIn('alert_type', self::TYPES)->whereBetween('triggered_at', [$from, $to])->exists()) {
                return $other->node_code;
            }
        }

        return null;
    }

    private function falseAlarmHistory(AlertEvent $alert): ?string
    {
        $roomId = $alert->sensorNode?->area_id;
        if (! $roomId) {
            return null;
        }
        $closed = AlertEvent::query()->fromDevices()->whereKeyNot($alert->id)->where('alert_status', 'Resolved')
            ->whereIn('alert_type', self::TYPES)
            ->where('triggered_at', '>=', $alert->triggered_at->copy()->subDays(90))->where('triggered_at', '<', $alert->triggered_at)
            ->whereHas('sensorNode', fn ($query) => $query->where('area_id', $roomId))
            ->pluck('resolution_type');
        $false = $closed->filter(fn (?string $type) => $type === 'False Alarm')->count();

        return $closed->count() >= 3 && $false * 2 >= $closed->count()
            ? "{$false} of the last {$closed->count()} closed alerts in this room in the past 90 days were false alarms."
            : null;
    }

    /** @return list<string> */
    private function sensorDoubts(?SensorNode $node): array
    {
        if (! $node) {
            return [];
        }

        return array_values(array_filter([
            $node->battery_percentage !== null && $node->battery_percentage < 20 ? "The sensor's battery is at {$node->battery_percentage}%, which can give false readings." : null,
            ($node->next_calibration_at && $node->next_calibration_at->isPast()) || in_array($node->calibration_status, ['Overdue', 'Expired'], true) ? "The sensor's calibration is overdue." : null,
        ]));
    }
}
