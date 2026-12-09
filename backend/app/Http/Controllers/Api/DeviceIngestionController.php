<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AlertEvent;
use App\Models\SensorHealthEvent;
use App\Models\SensorHeartbeat;
use App\Models\SensorNode;
use App\Models\TelegramBotSetting;
use App\Services\ActivityLogger;
use App\Services\HazardEvaluationService;
use App\Services\MaintenanceTicketService;
use App\Services\PushNotificationService;
use App\Services\SensorPolicyService;
use App\Services\TelegramNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DeviceIngestionController extends Controller
{
    public function configuration(Request $request, SensorPolicyService $policy): JsonResponse
    {
        $deviceKey = $request->header('X-Device-Key');
        if (! $deviceKey) {
            abort(401, 'A device key is required.');
        }
        $data = $request->validate(['node_code' => ['required', 'string', 'exists:sensor_nodes,node_code']]);
        $node = SensorNode::query()->where('node_code', $data['node_code'])->firstOrFail();
        if (! $node->device_key_hash || ! Hash::check($deviceKey, $node->device_key_hash)) {
            abort(401, 'Invalid device key for this sensor node.');
        }

        $node->loadMissing('area.building');
        $telegram = TelegramBotSetting::query()->active()->latest('id')->first();

        return response()->json(array_merge([
            'node_code' => $node->node_code,
            'node_status' => $node->node_status,
            'use_global_thresholds' => $node->use_global_thresholds,
            'cadence' => $policy->cadence(),
            'room' => trim(($node->area?->name ?? $node->location ?? '').($node->area?->building ? ', '.$node->area->building->name : '')),
            // If the server goes down during a fire, the node sends the alarm to the safety group itself.
            // Only a node holding its own device key gets this.
            'telegram_fallback' => $telegram?->bot_token && $telegram->default_chat_id
                ? ['bot_token' => $telegram->bot_token, 'chat_id' => (string) $telegram->default_chat_id]
                : null,
        ], $policy->thresholds($node)));
    }

    public function heartbeat(Request $request, SensorPolicyService $policy, ActivityLogger $activityLogger): JsonResponse
    {
        $deviceKey = (string) $request->header('X-Device-Key');
        if ($deviceKey === '') {
            abort(401, 'A device key is required.');
        }
        $data = $request->validate([
            'node_code' => ['required', 'string', 'exists:sensor_nodes,node_code'],
            'device_sequence' => ['required', 'integer', 'min:0'],
            'incident_mode' => ['required', 'boolean'],
            'battery_percentage' => ['nullable', 'integer', 'between:0,100'],
            'wifi_rssi' => ['nullable', 'integer', 'between:-120,0'],
            'firmware_version' => ['nullable', 'string', 'max:80'],
            'reported_at' => ['required', 'date'],
        ]);
        $duplicate = false;
        $heartbeat = null;
        $node = null;
        DB::transaction(function () use ($data, $deviceKey, $activityLogger, &$duplicate, &$heartbeat, &$node): void {
            $node = SensorNode::query()->where('node_code', $data['node_code'])->lockForUpdate()->firstOrFail();
            if (! $node->device_key_hash || ! Hash::check($deviceKey, $node->device_key_hash)) {
                abort(401, 'Invalid device key for this sensor node.');
            }
            if ($node->node_status === 'Inactive') {
                abort(409, 'Sensor node is inactive.');
            }
            $heartbeat = SensorHeartbeat::query()->where('node_id', $node->id)->where('device_sequence', $data['device_sequence'])->first();
            if ($heartbeat) {
                $duplicate = true;

                return;
            }
            $previousStatus = $node->health_status;
            $heartbeat = $node->heartbeats()->create($data);
            $node->update([
                'health_status' => 'Online',
                'last_heartbeat_at' => now(),
                'battery_percentage' => $data['battery_percentage'] ?? $node->battery_percentage,
                'wifi_rssi' => $data['wifi_rssi'] ?? $node->wifi_rssi,
                'firmware_version' => $data['firmware_version'] ?? $node->firmware_version,
            ]);
            if ($previousStatus !== 'Online') {
                $event = SensorHealthEvent::query()->create([
                    'node_id' => $node->id,
                    'from_status' => $previousStatus,
                    'to_status' => 'Online',
                    'reason' => 'Authenticated heartbeat received.',
                    'observed_at' => now(),
                    'context' => ['device_sequence' => $data['device_sequence'], 'incident_mode' => $data['incident_mode']],
                ]);
                $activityLogger->record('sensor_node.health_changed', $event, ['node_id' => $node->id]);
                app(MaintenanceTicketService::class)->resolveForRecoveredNode($node);
            }
            AlertEvent::query()->where('node_id', $node->id)->where('alert_type', 'Sensor Offline')->whereIn('alert_status', ['New', 'Acknowledged'])->update([
                'alert_status' => 'Resolved',
                'resolved_at' => now(),
                'resolution_type' => 'System Restored',
                'resolution_remarks' => 'Authenticated heartbeat resumed.',
            ]);
        });

        return response()->json([
            'heartbeat_id' => $heartbeat?->id,
            'duplicate' => $duplicate,
            'health_status' => $node?->fresh()->health_status,
            'cadence' => $policy->cadence(),
        ], $duplicate ? 200 : 201);
    }

    public function store(
        Request $request,
        TelegramNotificationService $telegram,
        ActivityLogger $activityLogger,
        HazardEvaluationService $hazards,
        SensorPolicyService $policy,
        PushNotificationService $push,
    ): JsonResponse {
        $deviceKey = (string) $request->header('X-Device-Key');
        if ($deviceKey === '') {
            abort(401, 'A device key is required.');
        }

        $data = $request->validate([
            'node_code' => ['required', 'string', 'exists:sensor_nodes,node_code'],
            'device_sequence_number' => ['nullable', 'integer', 'min:0'],
            'temperature' => ['required', 'numeric', 'between:-40,125'], 'humidity' => ['required', 'numeric', 'between:0,100'],
            'smoke_level' => ['required', 'integer', 'between:0,4095'], 'flame_detected' => ['required', 'boolean'],
            'battery_percentage' => ['nullable', 'integer', 'between:0,100'],
            'wifi_rssi' => ['nullable', 'integer', 'between:-120,0'],
            'firmware_version' => ['nullable', 'string', 'max:80'],
            'calibrated_at' => ['nullable', 'date'],
            'recorded_at' => [
                'required',
                'date',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $recordedAt = Carbon::parse($value);
                    if ($recordedAt->lt(now()->subDay()) || $recordedAt->gt(now()->addMinutes(5))) {
                        $fail('The device reading timestamp must be within the last 24 hours and no more than five minutes in the future.');
                    }
                },
            ],
        ]);
        // The ESP32 sends Malaysia time (+08:00). Convert to UTC first, or the offset is dropped when saved and charts land 8 hours off.
        $data['recorded_at'] = Carbon::parse($data['recorded_at'])->utc();
        $alert = null;
        $duplicate = false;
        DB::transaction(function () use ($data, $deviceKey, $activityLogger, $hazards, $policy, &$reading, &$alert, &$duplicate): void {
            $node = SensorNode::query()->where('node_code', $data['node_code'])->lockForUpdate()->firstOrFail();
            if (! $node->device_key_hash || ! Hash::check($deviceKey, $node->device_key_hash)) {
                abort(401, 'Invalid device key for this sensor node.');
            }
            if ($node->node_status === 'Inactive') {
                abort(409, 'Sensor node is inactive.');
            }

            $node->update([
                'last_seen_at' => now(),
                'battery_percentage' => $data['battery_percentage'] ?? $node->battery_percentage,
                'wifi_rssi' => $data['wifi_rssi'] ?? $node->wifi_rssi,
                'firmware_version' => $data['firmware_version'] ?? $node->firmware_version,
                'calibrated_at' => $data['calibrated_at'] ?? $node->calibrated_at,
            ]);
            if (array_key_exists('device_sequence_number', $data) && $data['device_sequence_number'] !== null) {
                $existingReading = $node->readings()->where('device_sequence_number', $data['device_sequence_number'])->first();
                if ($existingReading) {
                    $reading = $existingReading;
                    $duplicate = true;

                    return;
                }
            }
            AlertEvent::query()
                ->where('node_id', $node->id)
                ->where('alert_type', 'Sensor Offline')
                ->whereIn('alert_status', ['New', 'Acknowledged'])
                ->update([
                    'alert_status' => 'Resolved', 'resolved_at' => now(),
                    'resolution_type' => 'System Restored', 'resolution_remarks' => 'Sensor readings resumed.',
                ]);

            $evaluation = $hazards->evaluate($node, $data);
            $thresholds = $policy->thresholds($node);
            $alertType = $evaluation['alert_type'];
            $severity = $evaluation['severity_level'];
            $reading = $node->readings()->create([
                'temperature' => $data['temperature'], 'humidity' => $data['humidity'],
                'smoke_level' => $data['smoke_level'], 'flame_detected' => $data['flame_detected'], 'recorded_at' => $data['recorded_at'],
                'device_sequence_number' => $data['device_sequence_number'] ?? null, 'received_at' => now(),
            ]);
            $openAlert = $alertType ? AlertEvent::query()
                ->where('node_id', $node->id)
                ->where('alert_type', $alertType)
                ->where(function ($query): void {
                    $query->where('alert_status', 'New')
                        ->orWhere(function ($acknowledged): void {
                            $acknowledged->where('alert_status', 'Acknowledged')
                                ->where('updated_at', '>=', now()->subMinutes(5));
                        });
                })
                ->latest('triggered_at')
                ->first() : null;
            if ($openAlert && $severity && $hazards->isMoreSevere($severity, $openAlert->severity_level)) {
                $openAlert->update([
                    'severity_level' => $severity,
                    'sensor_reading_id' => $reading->id,
                    'threshold_snapshot' => $thresholds,
                ]);
                $activityLogger->record('alert.escalated', $openAlert, [
                    'source' => 'device',
                    'sensor_reading_id' => $reading->id,
                ]);
            }
            if (! $alertType && $hazards->hasSettled($node, $data)) {
                // An early warning that never became an alert closes itself once the room has stayed calm for a while.
                AlertEvent::query()
                    ->where('node_id', $node->id)
                    ->whereIn('alert_type', HazardEvaluationService::PRE_ALARM_TYPES)
                    ->whereIn('alert_status', ['New', 'Acknowledged'])
                    ->where('triggered_at', '<=', Carbon::parse($data['recorded_at'])->subMinutes(HazardEvaluationService::SETTLED_MINUTES))
                    ->get()
                    ->each(function (AlertEvent $warning) use ($activityLogger, $reading): void {
                        $warning->update([
                            'alert_status' => 'Resolved',
                            'resolved_at' => now(),
                            'resolution_type' => 'Cleared',
                            'resolution_remarks' => 'Readings returned to normal.',
                        ]);
                        $activityLogger->record('alert.cleared', $warning, ['source' => 'device', 'sensor_reading_id' => $reading->id]);
                    });
            }
            if ($alertType && ! $openAlert) {
                // A full alert replaces any early warning still open on this sensor; the snapshot keeps how much earlier the warning came.
                $preAlarm = in_array($alertType, HazardEvaluationService::PRE_ALARM_TYPES, true) ? null : AlertEvent::query()
                    ->where('node_id', $node->id)
                    ->whereIn('alert_type', HazardEvaluationService::PRE_ALARM_TYPES)
                    ->whereIn('alert_status', ['New', 'Acknowledged'])
                    ->oldest('triggered_at')
                    ->first();
                $snapshot = [
                    ...$thresholds,
                    ...(isset($evaluation['evidence']) ? ['rate_of_rise' => $evaluation['evidence']] : []),
                    ...($preAlarm ? ['pre_alarm' => [
                        'alert_id' => $preAlarm->id,
                        'alert_type' => $preAlarm->alert_type,
                        'lead_seconds' => (int) round(abs($preAlarm->triggered_at->diffInSeconds(Carbon::parse($data['recorded_at'])))),
                    ]] : []),
                ];
                $alert = AlertEvent::query()->create([
                    'node_id' => $node->id, 'sensor_reading_id' => $reading->id, 'threshold_snapshot' => $snapshot, 'alert_type' => $alertType, 'severity_level' => $severity,
                    'alert_status' => 'New', 'triggered_at' => $data['recorded_at'],
                ]);
                if ($preAlarm) {
                    $preAlarm->update([
                        'alert_status' => 'Resolved',
                        'resolved_at' => now(),
                        'resolution_type' => 'Escalated',
                        'resolution_remarks' => "Became {$alertType} alert #{$alert->id}.",
                    ]);
                    $activityLogger->record('alert.escalated', $preAlarm, ['source' => 'device', 'escalated_to' => $alert->id]);
                }
                $assets = $node->assets()->when($node->floor_plan_zone_id, fn ($query, $zoneId) => $query->where('floor_plan_zone_id', $zoneId))->get();
                $assets->each(function ($asset) use ($alert): void {
                    $alert->assetSnapshots()->create([
                        'asset_id' => $asset->id,
                        'asset_name' => $asset->asset_name,
                        'asset_type' => $asset->asset_type,
                        'location' => $asset->location,
                        'estimated_value' => $asset->estimated_value,
                        'asset_status' => $asset->asset_status,
                    ]);
                });
                $activityLogger->record('alert.created', $alert, ['source' => 'device', 'sensor_reading_id' => $reading->id]);
            }
        });
        if ($alert) {
            $telegram->send($alert);
            $push->send($alert);
        }

        return response()->json([
            'reading' => $reading,
            'alert_created' => $alert !== null,
            'duplicate' => $duplicate,
        ], $duplicate ? 200 : 201);
    }
}
