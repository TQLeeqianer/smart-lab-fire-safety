<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\SensorNode;
use App\Models\SensorReading;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Replays a sensor's past readings against trial temperature and smoke thresholds, to show what a change would have
 * done: how often it would have alerted, which past false alarms it would have avoided and whether any real fire
 * would have been missed or caught later. The flame sensor and early warnings are left as they are.
 */
class ThresholdTrial
{
    public const DAYS = [7, 30, 90];

    /** Readings above a threshold this close together count as one alert, as an open alert covers the readings after it. */
    public const GAP_MINUTES = 5;

    /** About four hours of readings at the normal pace: less than this says nothing about a room. */
    public const MIN_READINGS = 500;

    /** Fixed heat detectors are commonly rated 57 C; a higher threshold only makes a fire wait longer. */
    public const MAX_TEMPERATURE = 57;

    /** A recommended smoke threshold never goes more than half again above the current one. */
    public const MAX_SMOKE_RISE = 1.5;

    public function __construct(private readonly SensorPolicyService $policy) {}

    /** @return array<string, mixed> */
    public function run(SensorNode $node, float $temperature, int $smoke, int $days = 30, bool $simulated = false): array
    {
        $now = $this->policy->thresholds($node);
        $current = ['temperature' => (float) $now['temperature_threshold'], 'smoke' => (int) $now['smoke_threshold']];
        $trial = ['temperature' => $temperature, 'smoke' => $smoke];
        $since = now()->subDays($days);
        $alerts = $this->alerts($node, $since, $simulated)->all();
        $buckets = $this->bucketSeconds($days);

        $count = 0;
        $first = null;
        $last = null;
        $episodes = ['current' => $this->episodeTracker(), 'trial' => $this->episodeTracker()];
        $normal = ['temperature' => [], 'smoke' => []];
        $chart = [];

        $readings = SensorReading::query()->where('node_id', $node->id)->where('recorded_at', '>=', $since)
            ->when(! $simulated, fn ($query) => $query->fromDevices())
            ->orderBy('recorded_at')->toBase()->cursor(['temperature', 'smoke_level', 'flame_detected', 'recorded_at']);
        foreach ($readings as $row) {
            $at = Carbon::parse($row->recorded_at);
            $temp = (float) $row->temperature;
            $smokeLevel = (int) $row->smoke_level;
            $count++;
            $first ??= $at;
            $last = $at;

            foreach (['current' => $current, 'trial' => $trial] as $key => $limits) {
                if ($temp >= $limits['temperature'] || $smokeLevel >= $limits['smoke']) {
                    $episodes[$key]->add($at);
                }
            }

            $inside = false;
            foreach ($alerts as $i => $alert) {
                if ($at->lt($alert['from']) || $at->gt($alert['to'])) {
                    continue;
                }
                $inside = true;
                $alerts[$i]['peakTemperature'] = max($alert['peakTemperature'], $temp);
                $alerts[$i]['peakSmoke'] = max($alert['peakSmoke'], $smokeLevel);
                $alerts[$i]['flame'] = $alert['flame'] || (bool) $row->flame_detected;
                if ($alert['currentAt'] === null && ($temp >= $current['temperature'] || $smokeLevel >= $current['smoke'])) {
                    $alerts[$i]['currentAt'] = $at;
                }
                if ($alert['trialAt'] === null && ($temp >= $trial['temperature'] || $smokeLevel >= $trial['smoke'])) {
                    $alerts[$i]['trialAt'] = $at;
                }
            }
            if (! $inside) {
                // Whole degrees and steps of 10 keep the counts small over months of readings.
                $normal['temperature'][(int) floor($temp)] = ($normal['temperature'][(int) floor($temp)] ?? 0) + 1;
                $normal['smoke'][intdiv($smokeLevel, 10) * 10] = ($normal['smoke'][intdiv($smokeLevel, 10) * 10] ?? 0) + 1;
            }

            $slot = intdiv($at->getTimestamp(), $buckets) * $buckets;
            $chart[$slot] = [
                'at' => $slot,
                'temperature' => max($chart[$slot]['temperature'] ?? $temp, $temp),
                'smoke' => max($chart[$slot]['smoke'] ?? $smokeLevel, $smokeLevel),
                'flame' => ($chart[$slot]['flame'] ?? false) || (bool) $row->flame_detected,
            ];
        }

        $alerts = collect($alerts)->map(function (array $alert): array {
            $baseline = $alert['currentAt'] ?? $alert['alert']->triggered_at;

            return $alert + [
                // The readings explain the alert only when they reach today's thresholds; otherwise the thresholds were
                // different then or the readings are missing, and the trial cannot judge it.
                'checked' => $alert['currentAt'] !== null,
                'stillAlerts' => $alert['trialAt'] !== null,
                // Positive when the trial would have alerted later than it did.
                'delaySeconds' => $alert['trialAt'] ? (int) $baseline->diffInSeconds($alert['trialAt'], false) : null,
                // A missed temperature or smoke alarm is still caught when the flame sensor saw the fire.
                'flameBackup' => $alert['flame'] && $alert['flameOn'],
            ];
        });
        // An alert that starts near a past one is that alert, perhaps a little earlier; any other is new.
        $matched = fn (Carbon $start) => $alerts->contains(fn (array $alert) => $start->between($alert['from']->copy()->subMinutes(10), $alert['to']));
        $extra = collect($episodes['trial']->all())->reject(fn (array $episode) => $matched($episode['start']))->count();
        $thresholdAlerts = $alerts->where('alert.alert_type', '!=', 'Flame Detected')->where('checked', true);
        $real = $thresholdAlerts->where('kind', '!=', 'false');
        $false = $thresholdAlerts->where('kind', 'false');
        $later = $real->filter(fn (array $alert) => $alert['stillAlerts'] && $alert['delaySeconds'] > 0);

        return [
            'node' => $node,
            'days' => $days,
            'simulated' => $simulated,
            'usesGlobal' => (bool) $node->use_global_thresholds,
            'current' => $current,
            'trial' => $trial,
            'readings' => $count,
            'from' => $first,
            'to' => $last,
            'enough' => $count >= self::MIN_READINGS,
            'counts' => ['current' => count($episodes['current']->all()), 'trial' => count($episodes['trial']->all())],
            'alerts' => $alerts->values(),
            'summary' => [
                'falseTotal' => $false->count(),
                'falseAvoided' => $false->where('stillAlerts', false)->count(),
                'realTotal' => $real->count(),
                'realMissed' => $real->where('stillAlerts', false)->where('flameBackup', false)->count(),
                'realFlameOnly' => $real->where('stillAlerts', false)->where('flameBackup', true)->count(),
                'realLater' => $later->count(),
                'realLaterMax' => (int) $later->max('delaySeconds'),
                'extra' => $extra,
                'unchecked' => $alerts->where('alert.alert_type', '!=', 'Flame Detected')->where('checked', false)->count(),
            ],
            'recommend' => $count >= self::MIN_READINGS ? $this->recommend($current, $normal, $thresholdAlerts) : null,
            // In the shape SensorHistoryChart draws, each slot at its middle.
            'points' => collect(array_values($chart))->map(fn (array $point) => ['at' => Carbon::createFromTimestamp($point['at'] + intdiv($buckets, 2)), ...collect($point)->except('at')->all()]),
            'since' => $since,
            'bucketSeconds' => $buckets,
        ];
    }

    /**
     * Past temperature, smoke and flame alerts with the stretch of readings that belongs to each.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function alerts(SensorNode $node, Carbon $since, bool $simulated): Collection
    {
        return AlertEvent::query()->where('node_id', $node->id)->whereIn('alert_type', RollCallService::EVACUATION_TYPES)
            ->where('triggered_at', '>=', $since)
            ->when(! $simulated, fn ($query) => $query->fromDevices())
            ->orderBy('triggered_at')->get()
            ->map(fn (AlertEvent $alert) => [
                'alert' => $alert,
                'kind' => match ($alert->resolution_type) {
                    'False Alarm' => 'false',
                    'Resolved' => 'real',
                    // Not closed yet: treated as real, so a trial never looks safer than it is.
                    default => 'open',
                },
                'from' => $alert->triggered_at->copy()->subMinutes(2),
                'to' => ($alert->resolved_at && $alert->resolved_at->lt($alert->triggered_at->copy()->addMinutes(30)) ? $alert->resolved_at : $alert->triggered_at->copy()->addMinutes(10))->copy(),
                'peakTemperature' => 0.0,
                'peakSmoke' => 0,
                'flame' => false,
                'flameOn' => (bool) $node->flame_threshold,
                'currentAt' => null,
                'trialAt' => null,
            ]);
    }

    /**
     * The lowest thresholds that stay above normal readings and past false alarms while still catching every real
     * temperature or smoke fire seen, kept within safe limits. Only raises a threshold when false alarms call for it.
     *
     * @param  array{temperature: float, smoke: int}  $current
     * @param  array{temperature: array<int, int>, smoke: array<int, int>}  $normal
     * @return array{temperature: float, smoke: int, reasons: list<string>, changed: bool}
     */
    private function recommend(array $current, array $normal, Collection $alerts): array
    {
        $reasons = [];
        $result = $current;
        foreach (['temperature' => 'High Temperature', 'smoke' => 'High Smoke Level'] as $metric => $type) {
            $peak = $metric === 'temperature' ? 'peakTemperature' : 'peakSmoke';
            $label = $metric === 'temperature' ? 'Temperature' : 'Smoke';
            $unit = fn ($value) => $metric === 'temperature' ? rtrim(rtrim(number_format($value, 1), '0'), '.').' °C' : (string) $value;
            $false = $alerts->where('kind', 'false')->where('alert.alert_type', $type);
            $real = $alerts->where('kind', '!=', 'false')->where('alert.alert_type', $type)->where($peak, '>', 0);
            $noise = max(self::percentile($normal[$metric], 0.999), (float) $false->max($peak));
            $realFloor = $real->isEmpty() ? null : (float) $real->min($peak);

            if ($metric === 'temperature' && $current['temperature'] > self::MAX_TEMPERATURE && $noise < self::MAX_TEMPERATURE) {
                $result['temperature'] = (float) self::MAX_TEMPERATURE;
                $reasons[] = 'Temperature: lower it to '.self::MAX_TEMPERATURE.' °C. Fixed heat detectors are usually rated '.self::MAX_TEMPERATURE.' °C, and a higher threshold only makes a fire wait longer.';

                continue;
            }
            if ($false->isEmpty()) {
                $reasons[] = $label.': keep '.$unit($current[$metric]).'. It gave no false alarms in this period.';

                continue;
            }
            $suggested = $metric === 'temperature'
                ? min((float) ceil($noise + 1), (float) self::MAX_TEMPERATURE)
                : (int) min(ceil(($noise * 1.1) / 10) * 10, floor($current['smoke'] * self::MAX_SMOKE_RISE / 10) * 10);
            if ($realFloor !== null && $suggested > $realFloor) {
                $reasons[] = $label.': keep '.$unit($current[$metric]).'. The false alarms reached '.$unit($noise).', as high as a real fire here ('.$unit($realFloor).'), so no threshold separates them. Move the sensor away from what set off the false alarms.';

                continue;
            }
            if ($suggested <= $current[$metric]) {
                $reasons[] = $label.': keep '.$unit($current[$metric]).'. Raising it would not stop the false alarms without going past the safe limit.';

                continue;
            }
            $result[$metric] = $suggested;
            $reasons[] = $label.': '.$unit($suggested).'. It sits just above the highest false alarm and normal readings ('.$unit($noise).')'
                .($realFloor !== null ? ' and below the lowest real fire ('.$unit($realFloor).').' : '. No real fire here set off a '.strtolower($label).' alarm, so nothing shows how high is too high and it goes no further.');
        }

        return [...$result, 'reasons' => $reasons, 'changed' => $result != $current];
    }

    /** @param  array<int, int>  $histogram  value => how many readings */
    private static function percentile(array $histogram, float $share): float
    {
        if ($histogram === []) {
            return 0.0;
        }
        ksort($histogram);
        $target = array_sum($histogram) * $share;
        $seen = 0;
        foreach ($histogram as $value => $count) {
            $seen += $count;
            if ($seen >= $target) {
                return (float) $value;
            }
        }

        return (float) array_key_last($histogram);
    }

    /** At most about 240 points on the chart. */
    private function bucketSeconds(int $days): int
    {
        return max(600, (int) ceil($days * 86400 / 240 / 600) * 600);
    }

    /** Groups crossing readings into alerts the way an open alert swallows the readings after it. */
    private function episodeTracker(): object
    {
        return new class
        {
            /** @var list<array{start: Carbon, end: Carbon}> */
            private array $episodes = [];

            public function add(Carbon $at): void
            {
                $last = array_key_last($this->episodes);
                if ($last !== null && $this->episodes[$last]['end']->diffInMinutes($at) <= ThresholdTrial::GAP_MINUTES) {
                    $this->episodes[$last]['end'] = $at;

                    return;
                }
                $this->episodes[] = ['start' => $at, 'end' => $at];
            }

            public function all(): array
            {
                return $this->episodes;
            }
        };
    }
}
