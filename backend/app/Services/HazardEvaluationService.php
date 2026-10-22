<?php

namespace App\Services;

use App\Models\SensorNode;
use Illuminate\Support\Carbon;

class HazardEvaluationService
{
    /** Early warnings that give way to a full alert once a threshold is crossed. */
    public const PRE_ALARM_TYPES = ['Rapid Temperature Rise', 'Smoke Rising'];

    public function __construct(private readonly SensorPolicyService $policy) {}

    /** @return array{alert_type: ?string, severity_level: ?string, evidence?: array<string, float|int>} */
    public function evaluate(SensorNode $node, array $reading): array
    {
        $thresholds = $this->policy->thresholds($node);
        if (($reading['flame_detected'] ?? false) && $thresholds['flame_threshold']) {
            return ['alert_type' => 'Flame Detected', 'severity_level' => 'Critical'];
        }

        if (($reading['temperature'] ?? 0) >= $thresholds['temperature_threshold']) {
            return ['alert_type' => 'High Temperature', 'severity_level' => 'High'];
        }

        if (($reading['smoke_level'] ?? 0) >= $thresholds['smoke_threshold']) {
            return ['alert_type' => 'High Smoke Level', 'severity_level' => 'High'];
        }

        return $this->riseWarning($node, $reading, $thresholds);
    }

    /**
     * Looks for the steepest climb over the last minute, measured over at least 20 seconds, so a fast rise is flagged
     * before the fixed threshold is reached even when the room was steady just before.
     *
     * @return array{alert_type: ?string, severity_level: ?string, evidence?: array<string, float|int>}
     */
    private function riseWarning(SensorNode $node, array $reading, array $thresholds): array
    {
        $none = ['alert_type' => null, 'severity_level' => null];
        if (! isset($reading['temperature'], $reading['smoke_level'])) {
            return $none;
        }
        $rules = $this->policy->rateOfRise();
        $at = Carbon::parse($reading['recorded_at'] ?? now());
        $earlier = $node->readings()
            ->fromDevices()
            ->where('recorded_at', '>=', $at->copy()->subSeconds($rules['window_seconds']))
            ->where('recorded_at', '<=', $at->copy()->subSeconds($rules['min_span_seconds']))
            ->orderBy('recorded_at')
            ->get(['temperature', 'smoke_level', 'recorded_at'])
            ->map(fn ($past) => [
                'temperature' => (float) $past->temperature,
                'smoke' => (int) $past->smoke_level,
                'seconds' => (int) round(abs($past->recorded_at->diffInSeconds($at))),
            ]);
        if ($earlier->isEmpty()) {
            return $none;
        }
        $steepest = $earlier->map(fn (array $past) => $past + ['per_minute' => ((float) $reading['temperature'] - $past['temperature']) / max($past['seconds'], 1) * 60])
            ->sortByDesc('per_minute')->first();
        if ($steepest['per_minute'] >= $rules['temperature_rise_per_minute']) {
            return ['alert_type' => 'Rapid Temperature Rise', 'severity_level' => 'Warning', 'evidence' => [
                'temperature_rise_per_minute' => round($steepest['per_minute'], 1),
                'from_temperature' => $steepest['temperature'],
                'over_seconds' => $steepest['seconds'],
            ]];
        }
        $lowestSmoke = $earlier->sortBy('smoke')->first();
        $smokeRise = (int) $reading['smoke_level'] - $lowestSmoke['smoke'];
        if ($thresholds['smoke_threshold'] > 0 && $smokeRise >= $thresholds['smoke_threshold'] * $rules['smoke_rise_ratio']) {
            return ['alert_type' => 'Smoke Rising', 'severity_level' => 'Warning', 'evidence' => [
                'smoke_rise' => $smokeRise,
                'from_smoke_level' => $lowestSmoke['smoke'],
                'over_seconds' => $lowestSmoke['seconds'],
            ]];
        }

        return $none;
    }

    /** An early warning closes itself once readings stay under this share of the alarm levels for this long. */
    public const SETTLED_RATIO = 0.8;

    public const SETTLED_MINUTES = 5;

    /** True when this reading and every device reading in the last few minutes sat well below the alarm levels. */
    public function hasSettled(SensorNode $node, array $reading): bool
    {
        $thresholds = $this->policy->thresholds($node);
        $temperature = (float) $thresholds['temperature_threshold'] * self::SETTLED_RATIO;
        $smoke = (int) $thresholds['smoke_threshold'] * self::SETTLED_RATIO;
        if (($reading['flame_detected'] ?? false) || ($reading['temperature'] ?? 0) >= $temperature || ($reading['smoke_level'] ?? 0) >= $smoke) {
            return false;
        }
        $at = Carbon::parse($reading['recorded_at'] ?? now());

        return ! $node->readings()
            ->fromDevices()
            ->where('recorded_at', '>=', $at->copy()->subMinutes(self::SETTLED_MINUTES))
            ->where(fn ($query) => $query->where('flame_detected', true)->orWhere('temperature', '>=', $temperature)->orWhere('smoke_level', '>=', $smoke))
            ->exists();
    }

    public function isMoreSevere(string $candidate, string $current): bool
    {
        $levels = ['Low' => 1, 'Warning' => 2, 'High' => 3, 'Critical' => 4];

        return ($levels[$candidate] ?? 0) > ($levels[$current] ?? 0);
    }
}
