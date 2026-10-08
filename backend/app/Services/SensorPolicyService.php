<?php

namespace App\Services;

use App\Models\SensorNode;
use App\Models\SystemSetting;

class SensorPolicyService
{
    /** @return array{heartbeat_seconds: int, normal_reading_seconds: int, incident_reading_seconds: int, offline_after_seconds: int} */
    public function cadence(): array
    {
        return [
            'heartbeat_seconds' => 10,
            'normal_reading_seconds' => 30,
            'incident_reading_seconds' => 2,
            'offline_after_seconds' => 60,
        ];
    }

    /** @return array{temperature_threshold: float|string, smoke_threshold: int, flame_threshold: bool} */
    public function thresholds(SensorNode $node): array
    {
        if (! $node->use_global_thresholds) {
            return [
                'temperature_threshold' => $node->temperature_threshold,
                'smoke_threshold' => (int) $node->smoke_threshold,
                'flame_threshold' => (bool) $node->flame_threshold,
            ];
        }

        $global = SystemSetting::settingValue('sensor_thresholds', []);

        return [
            'temperature_threshold' => (float) ($global['temperature_threshold'] ?? $node->temperature_threshold),
            'smoke_threshold' => (int) ($global['smoke_threshold'] ?? $node->smoke_threshold),
            'flame_threshold' => (bool) ($global['flame_threshold'] ?? $node->flame_threshold),
        ];
    }
}
