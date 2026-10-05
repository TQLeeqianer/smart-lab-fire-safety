<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\SafetyDrill;
use App\Models\SensorNode;
use Illuminate\Support\Facades\DB;
use Throwable;

class DemoSimulationService
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly TelegramNotificationService $telegram,
        private readonly HazardEvaluationService $hazards,
        private readonly SensorPolicyService $policy,
    ) {}

    public function run(SensorNode $node, string $scenario, bool $sendTelegram): ?AlertEvent
    {
        $values = $this->valuesFor($node, $scenario, false);
        $evaluation = $this->hazards->evaluate($node, $values);
        $values = [...$values, ...$evaluation];
        $alert = DB::transaction(function () use ($node, $values): ?AlertEvent {
            $reading = $node->readings()->create([...collect($values)->only(['temperature', 'humidity', 'smoke_level', 'flame_detected'])->all(), 'recorded_at' => now(), 'received_at' => now(), 'source' => 'simulation']);
            if (! $values['alert_type']) {
                return null;
            }
            $alert = $this->createAlert($node, $reading->id, $values['alert_type'], $values['severity_level']);
            $this->activityLogger->record('demo.alert_created', $alert, ['scenario' => $values['alert_type']]);

            return $alert;
        });
        if ($alert && $sendTelegram) {
            $this->telegram->send($alert);
        }

        return $alert;
    }

    public function runDrillScenario(SafetyDrill $drill, SensorNode $node, bool $sendTelegram): AlertEvent
    {
        $alert = DB::transaction(function () use ($drill, $node): AlertEvent {
            if ($drill->scenario === SafetyDrill::SCENARIO_SENSOR_OFFLINE) {
                $alert = $this->createAlert($node, null, 'Sensor Offline', 'High', $drill);
            } else {
                $scenario = match ($drill->scenario) {
                    SafetyDrill::SCENARIO_HIGH_TEMPERATURE => 'temperature',
                    SafetyDrill::SCENARIO_HIGH_SMOKE => 'smoke',
                    SafetyDrill::SCENARIO_FLAME_DETECTED => 'flame',
                };
                $values = $this->valuesFor($node, $scenario, true);
                [$alertType, $severity] = match ($drill->scenario) {
                    SafetyDrill::SCENARIO_HIGH_TEMPERATURE => ['High Temperature', 'High'],
                    SafetyDrill::SCENARIO_HIGH_SMOKE => ['High Smoke Level', 'High'],
                    SafetyDrill::SCENARIO_FLAME_DETECTED => ['Flame Detected', 'Critical'],
                };
                $reading = $node->readings()->create([
                    ...collect($values)->only(['temperature', 'humidity', 'smoke_level', 'flame_detected'])->all(),
                    'recorded_at' => now(config('app.operational_timezone')),
                    'received_at' => now(config('app.operational_timezone')),
                    'source' => 'simulation',
                ]);
                $alert = $this->createAlert(
                    $node,
                    $reading->id,
                    $alertType,
                    $severity,
                    $drill,
                );
            }
            $this->activityLogger->record('safety_drill.alert_created', $alert, [
                'drill_id' => $drill->id,
                'drill_reference' => $drill->reference,
                'scenario' => $drill->scenario,
            ]);

            return $alert;
        });

        if ($sendTelegram) {
            $this->sendTelegramSafely($alert);
        }

        return $alert->fresh(['triggerReading', 'notifications']);
    }

    /** @return array{temperature: float|int, humidity: int, smoke_level: int, flame_detected: bool} */
    private function valuesFor(SensorNode $node, string $scenario, bool $useEffectiveThresholds): array
    {
        $thresholds = $useEffectiveThresholds
            ? $this->policy->thresholds($node)
            : [
                'temperature_threshold' => $node->temperature_threshold,
                'smoke_threshold' => (int) $node->smoke_threshold,
                'flame_threshold' => (bool) $node->flame_threshold,
            ];

        return match ($scenario) {
            'normal' => ['temperature' => 27, 'humidity' => 55, 'smoke_level' => 120, 'flame_detected' => false],
            'temperature' => ['temperature' => max((float) $thresholds['temperature_threshold'] + 10, 55), 'humidity' => 55, 'smoke_level' => 180, 'flame_detected' => false],
            'smoke' => ['temperature' => 30, 'humidity' => 55, 'smoke_level' => $thresholds['smoke_threshold'] + 150, 'flame_detected' => false],
            'flame' => ['temperature' => max((float) $thresholds['temperature_threshold'] + 15, 60), 'humidity' => 50, 'smoke_level' => $thresholds['smoke_threshold'] + 250, 'flame_detected' => true],
        };
    }

    private function createAlert(
        SensorNode $node,
        ?int $readingId,
        string $alertType,
        string $severity,
        ?SafetyDrill $drill = null,
    ): AlertEvent {
        $thresholds = $drill ? $this->policy->thresholds($node) : [
            'temperature_threshold' => $node->temperature_threshold,
            'smoke_threshold' => (int) $node->smoke_threshold,
            'flame_threshold' => (bool) $node->flame_threshold,
        ];
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'sensor_reading_id' => $readingId,
            'threshold_snapshot' => [
                ...$thresholds,
                ...($drill ? [
                    'drill_reference' => $drill->reference,
                    'drill_scenario' => $drill->scenario,
                ] : []),
            ],
            'alert_type' => $alertType,
            'severity_level' => $severity,
            'alert_status' => 'New',
            'source' => 'simulation',
            'triggered_at' => $drill ? now(config('app.operational_timezone')) : now(),
        ]);
        $assets = $node->assets()
            ->when($node->floor_plan_zone_id, fn ($query, $zoneId) => $query->where('floor_plan_zone_id', $zoneId))
            ->get();
        $assets->each(fn ($asset) => $alert->assetSnapshots()->create(
            $asset->only(['asset_name', 'asset_type', 'location', 'estimated_value', 'asset_status'])
            + ['asset_id' => $asset->id]
        ));

        return $alert;
    }

    private function sendTelegramSafely(AlertEvent $alert): void
    {
        try {
            $this->telegram->send($alert);
        } catch (Throwable $exception) {
            if (! $alert->notifications()->where('message_status', 'failed')->exists()) {
                $alert->notifications()->create([
                    'message_status' => 'failed',
                    'last_error' => str($exception->getMessage())->limit(1000),
                ]);
            }
        }
    }
}
