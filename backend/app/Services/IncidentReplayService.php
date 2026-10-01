<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\FloorPlan;
use App\Models\SensorHealthEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

final class IncidentReplayService
{
    private const PRE_TRIGGER_SECONDS = 30;

    private const SAMPLE_WINDOW_SECONDS = 300;

    private const EVENT_PRIORITY = [
        'pre_trigger' => 0,
        'trigger' => 1,
        'notification' => 2,
        'health' => 3,
        'acknowledgement' => 4,
        'resolution' => 5,
    ];

    /** @return array<string, mixed> */
    public function forAlert(Area $area, ?FloorPlan $plan, AlertEvent $alert): array
    {
        $alert->loadMissing([
            'sensorNode.floorPlanZone',
            'triggerReading',
            'notifications.user',
            'acknowledgements.user',
            'resolver',
            'assetSnapshots',
        ]);
        abort_unless($alert->sensorNode?->area_id === $area->id, 404);

        $triggeredAt = $alert->triggered_at;
        $sampleStart = $triggeredAt->copy()->subSeconds(self::PRE_TRIGGER_SECONDS);
        $sampleEnd = collect([
            now(),
            $triggeredAt->copy()->addSeconds(self::SAMPLE_WINDOW_SECONDS),
            $alert->resolved_at,
        ])->filter()->sort()->first();
        $samples = $alert->sensorNode->readings()
            ->whereBetween('recorded_at', [$sampleStart, $sampleEnd])
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get()
            ->map(fn ($reading) => [
                'id' => $reading->id,
                'recorded_at' => $reading->recorded_at?->toIso8601String(),
                'temperature' => (float) $reading->temperature,
                'humidity' => (float) $reading->humidity,
                'smoke_level' => (int) $reading->smoke_level,
                'flame_detected' => (bool) $reading->flame_detected,
                'source' => $reading->source ?: 'physical',
            ])->values();

        $preTrigger = $samples->filter(fn (array $sample) => Carbon::parse($sample['recorded_at'])->lt($triggeredAt))->first();
        $healthEvents = SensorHealthEvent::query()
            ->where('node_id', $alert->node_id)
            ->whereBetween('observed_at', [$sampleStart, $this->lifecycleEnd($alert, $sampleEnd)])
            ->orderBy('observed_at')
            ->orderBy('id')
            ->get();

        $events = collect();
        if ($preTrigger) {
            $events->push($this->event(
                'pre-'.$preTrigger['id'],
                'pre_trigger',
                Carbon::parse($preTrigger['recorded_at']),
                'Pre-trigger evidence',
                'normal',
                ['reading' => $preTrigger],
            ));
        }

        $events->push($this->event(
            'trigger-'.$alert->id,
            'trigger',
            $triggeredAt,
            'Alert triggered',
            'critical',
            [
                'reading' => $this->reading($alert),
                'thresholds' => $alert->threshold_snapshot ?? [],
                'zone_id' => $alert->sensorNode?->floor_plan_zone_id,
            ],
        ));

        foreach ($alert->notifications as $notification) {
            $occurredAt = $notification->sent_at ?? $notification->created_at;
            if (! $occurredAt) {
                continue;
            }
            $events->push($this->event(
                'notification-'.$notification->id,
                'notification',
                $occurredAt,
                'Notification '.strtolower($notification->message_status),
                'critical',
                [
                    'channel' => 'Telegram',
                    'status' => strtolower($notification->message_status),
                    'attempt_count' => (int) $notification->attempt_count,
                    'error' => $notification->last_error,
                    'recipient' => $notification->user?->full_name,
                ],
            ));
        }

        foreach ($healthEvents as $healthEvent) {
            $events->push($this->event(
                'health-'.$healthEvent->id,
                'health',
                $healthEvent->observed_at,
                'Sensor health changed',
                'critical',
                [
                    'from_status' => $healthEvent->from_status,
                    'to_status' => $healthEvent->to_status,
                    'reason' => $healthEvent->reason,
                ],
            ));
        }

        foreach ($alert->acknowledgements as $acknowledgement) {
            $events->push($this->event(
                'acknowledgement-'.$acknowledgement->id,
                'acknowledgement',
                $acknowledgement->acknowledged_at,
                'Incident acknowledged',
                'response',
                [
                    'actor' => $acknowledgement->user?->full_name ?: 'Former or unavailable user',
                    'remarks' => $acknowledgement->remarks,
                ],
            ));
        }

        if ($alert->resolved_at) {
            $events->push($this->event(
                'resolution-'.$alert->id,
                'resolution',
                $alert->resolved_at,
                $alert->resolution_type === 'False Alarm' ? 'Marked as false alarm' : 'Incident resolved',
                'resolved',
                [
                    'actor' => $alert->resolver?->full_name ?: 'Former or unavailable user',
                    'resolution_type' => $alert->resolution_type,
                    'remarks' => $alert->resolution_remarks,
                ],
            ));
        }

        $events = $events->sort(function (array $left, array $right): int {
            $time = strcmp($left['occurred_at'], $right['occurred_at']);
            if ($time !== 0) {
                return $time;
            }
            $priority = self::EVENT_PRIORITY[$left['type']] <=> self::EVENT_PRIORITY[$right['type']];

            return $priority !== 0 ? $priority : strcmp($left['id'], $right['id']);
        })->values();

        $missing = $this->missingEvidence($plan, $alert, $preTrigger);
        $affectedAssets = $this->affectedAssets($area, $alert);

        return [
            'alert' => [
                'id' => $alert->id,
                'reference' => 'ALT-'.str_pad((string) $alert->id, 4, '0', STR_PAD_LEFT),
                'area_id' => $area->id,
                'area_name' => $area->name,
                'zone_id' => $alert->sensorNode?->floor_plan_zone_id,
                'zone_name' => $alert->sensorNode?->floorPlanZone?->name,
                'node_id' => $alert->node_id,
                'node_code' => $alert->sensorNode?->node_code,
                'type' => $alert->alert_type,
                'severity' => $alert->severity_level,
                'status' => $alert->alert_status,
                'source' => $alert->source ?: $alert->triggerReading?->source ?: 'physical',
                'triggered_at' => $triggeredAt->toIso8601String(),
                'resolved_at' => $alert->resolved_at?->toIso8601String(),
            ],
            'plan' => $plan ? [
                'id' => $plan->id,
                'name' => $plan->name,
                'image_url' => $plan->image_path ? url(Storage::url($plan->image_path)) : null,
                'zones' => $plan->zones()->orderBy('id')->get()->map(fn ($zone) => [
                    'id' => $zone->id,
                    'name' => $zone->name,
                    'polygon' => $zone->polygon,
                ])->values()->all(),
            ] : null,
            'window' => [
                'starts_at' => $sampleStart->toIso8601String(),
                'samples_end_at' => $sampleEnd->toIso8601String(),
                'ends_at' => $this->lifecycleEnd($alert, $sampleEnd)->toIso8601String(),
            ],
            'samples' => $samples->all(),
            'events' => $events->all(),
            'affected_assets' => $affectedAssets,
            'explanation' => $this->explanation($alert),
            'missing_evidence' => $missing,
        ];
    }

    private function lifecycleEnd(AlertEvent $alert, Carbon $sampleEnd): Carbon
    {
        return collect([
            $sampleEnd,
            $alert->resolved_at,
            $alert->notifications->map(fn ($item) => $item->sent_at ?? $item->created_at)->filter()->max(),
            $alert->acknowledgements->max('acknowledged_at'),
        ])->flatten()->filter()->map(fn ($time) => Carbon::parse($time))->sortDesc()->first() ?? $sampleEnd;
    }

    /** @return array<string, mixed> */
    private function event(string $id, string $type, Carbon $occurredAt, string $label, string $state, array $payload): array
    {
        return compact('id', 'type', 'label', 'state', 'payload') + ['occurred_at' => $occurredAt->toIso8601String()];
    }

    /** @return array<string, mixed>|null */
    private function reading(AlertEvent $alert): ?array
    {
        $reading = $alert->triggerReading;
        if (! $reading) {
            return null;
        }

        return [
            'id' => $reading->id,
            'recorded_at' => $reading->recorded_at?->toIso8601String(),
            'temperature' => (float) $reading->temperature,
            'humidity' => (float) $reading->humidity,
            'smoke_level' => (int) $reading->smoke_level,
            'flame_detected' => (bool) $reading->flame_detected,
            'source' => $reading->source ?: 'physical',
        ];
    }

    /** @return array{source: string, items: array<int, array<string, mixed>>} */
    private function affectedAssets(Area $area, AlertEvent $alert): array
    {
        if ($alert->assetSnapshots->isNotEmpty()) {
            return [
                'source' => 'alert_snapshot',
                'items' => $alert->assetSnapshots->map(fn ($asset) => $asset->only([
                    'asset_id', 'asset_name', 'asset_type', 'location', 'estimated_value', 'asset_status',
                ]))->values()->all(),
            ];
        }

        $zoneId = $alert->sensorNode?->floor_plan_zone_id;
        $items = $zoneId ? $area->assets()->where('floor_plan_zone_id', $zoneId)->orderBy('id')->get() : collect();

        return [
            'source' => 'current_placement',
            'items' => $items->map(fn (Asset $asset) => [
                'asset_id' => $asset->id,
                'asset_name' => $asset->asset_name,
                'asset_type' => $asset->assetType?->name ?? $asset->asset_type,
                'location' => $asset->location,
                'estimated_value' => $asset->estimated_value,
                'asset_status' => $asset->asset_status,
            ])->values()->all(),
        ];
    }

    /** @return array{summary: string, conditions: array<int, string>} */
    private function explanation(AlertEvent $alert): array
    {
        $reading = $alert->triggerReading;
        if (! $reading) {
            return [
                'summary' => 'Trigger reading unavailable; threshold comparison cannot be reconstructed.',
                'conditions' => [],
            ];
        }

        $thresholds = $alert->threshold_snapshot ?? [];
        $conditions = [];
        if (isset($thresholds['temperature_threshold']) && (float) $reading->temperature >= (float) $thresholds['temperature_threshold']) {
            $conditions[] = sprintf('%.1f C exceeds %.1f C', $reading->temperature, $thresholds['temperature_threshold']);
        }
        if (isset($thresholds['smoke_threshold']) && (int) $reading->smoke_level >= (int) $thresholds['smoke_threshold']) {
            $conditions[] = sprintf('%d ppm exceeds %d ppm', $reading->smoke_level, $thresholds['smoke_threshold']);
        }
        if ($reading->flame_detected) {
            $conditions[] = 'Flame detected';
        }

        return [
            'summary' => $conditions
                ? 'Alert '.$alert->id.' was triggered because '.implode('; ', $conditions).'.'
                : 'A retained trigger reading exists, but no retained threshold comparison is available.',
            'conditions' => $conditions,
        ];
    }

    /** @return array<int, string> */
    private function missingEvidence(?FloorPlan $plan, AlertEvent $alert, ?array $preTrigger): array
    {
        return collect([
            $plan ? null : 'Floor plan unavailable',
            $alert->sensorNode?->floor_plan_zone_id ? null : 'Incident zone was not configured',
            $alert->triggerReading ? null : 'Trigger reading unavailable',
            $preTrigger ? null : 'Pre-trigger samples unavailable',
            $alert->notifications->isNotEmpty() ? null : 'No retained delivery evidence',
            $alert->acknowledgements->isNotEmpty() ? null : 'Acknowledgement evidence unavailable',
            $alert->resolved_at ? null : 'Resolution evidence unavailable',
        ])->filter()->values()->all();
    }
}
