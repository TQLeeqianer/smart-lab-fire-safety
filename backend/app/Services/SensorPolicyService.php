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

    /**
     * Early warnings before a threshold is reached. 8 C a minute follows the common rate-of-rise rule for heat
     * detectors (UL 521 / NFPA 72, about 15 F a minute); smoke counts as rising when it climbs a quarter of its threshold.
     *
     * @return array{temperature_rise_per_minute: float, smoke_rise_ratio: float, window_seconds: int, min_span_seconds: int}
     */
    public function rateOfRise(): array
    {
        return [
            'temperature_rise_per_minute' => 8.0,
            'smoke_rise_ratio' => 0.25,
            'window_seconds' => 60,
            'min_span_seconds' => 20,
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
