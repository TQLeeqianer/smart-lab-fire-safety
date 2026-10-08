<?php

namespace App\Services;

use App\Models\SensorNode;

class HazardEvaluationService
{
    public function __construct(private readonly SensorPolicyService $policy) {}

    /** @return array{alert_type: ?string, severity_level: ?string} */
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

        return ['alert_type' => null, 'severity_level' => null];
    }

    public function isMoreSevere(string $candidate, string $current): bool
    {
        $levels = ['Low' => 1, 'Warning' => 2, 'High' => 3, 'Critical' => 4];

        return ($levels[$candidate] ?? 0) > ($levels[$current] ?? 0);
    }
}
