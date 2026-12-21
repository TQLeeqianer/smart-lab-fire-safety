<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\SensorReading;
use Illuminate\Support\Carbon;

/**
 * Finds when an open alert's readings went back below every alarm level and stayed there,
 * so the page can remind people to check the room and close the alert.
 * It never closes an alert itself: only a person can say the room is safe.
 */
class AlertSettled
{
    public const MINUTES = 5;

    public function __construct(private readonly SensorPolicyService $sensorPolicy) {}

    public function since(AlertEvent $alert, ?Carbon $now = null): ?Carbon
    {
        $now ??= now();
        $node = $alert->sensorNode;
        if (! $node || ! in_array($alert->alert_status, ['New', 'Acknowledged'], true) || $alert->alert_type === 'Sensor Offline') {
            return null;
        }

        $readings = $node->readings()
            ->where('recorded_at', '>=', $alert->triggered_at)
            ->orderByDesc('recorded_at')
            ->limit(500)
            ->get();
        $latest = $readings->first();
        // A sensor that stopped reporting says nothing about the room.
        if (! $latest || $latest->recorded_at->lt($now->copy()->subSeconds($this->sensorPolicy->cadence()['offline_after_seconds']))) {
            return null;
        }

        $limits = $this->sensorPolicy->thresholds($node);
        $earliest = null;
        $count = 0;
        foreach ($readings as $reading) {
            if (! $this->normal($reading, $limits)) {
                break;
            }
            $earliest = $reading->recorded_at;
            $count++;
        }

        return $earliest && $count >= 2 && $earliest->lte($now->copy()->subMinutes(self::MINUTES)) ? $earliest : null;
    }

    private function normal(SensorReading $reading, array $limits): bool
    {
        return (float) $reading->temperature < (float) $limits['temperature_threshold']
            && (int) $reading->smoke_level < (int) $limits['smoke_threshold']
            && ! ($limits['flame_threshold'] && $reading->flame_detected);
    }
}
