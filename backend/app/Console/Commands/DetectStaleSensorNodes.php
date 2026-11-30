<?php

namespace App\Console\Commands;

use App\Models\AlertEvent;
use App\Models\SensorHealthEvent;
use App\Models\SensorNode;
use App\Services\ActivityLogger;
use App\Services\MaintenanceTicketService;
use App\Services\SensorPolicyService;
use App\Services\TelegramNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DetectStaleSensorNodes extends Command
{
    protected $signature = 'safety:detect-stale-nodes';

    protected $description = 'Create an alert for active sensor nodes that have missed heartbeat for sixty seconds.';

    public function handle(TelegramNotificationService $telegram, ActivityLogger $activityLogger, MaintenanceTicketService $maintenanceTickets, SensorPolicyService $policy): int
    {
        $offlineAfter = $policy->cadence()['offline_after_seconds'];
        SensorNode::query()
            ->where('node_status', 'Active')
            // Offline only when neither heartbeats nor readings have arrived lately. A node that still sends
            // readings is alive, and marking it offline would raise and clear an offline alert every minute.
            ->where(fn ($query) => $query->whereNotNull('last_heartbeat_at')->orWhereNotNull('last_seen_at'))
            ->where(fn ($query) => $query->whereNull('last_heartbeat_at')->orWhere('last_heartbeat_at', '<', now()->subSeconds($offlineAfter)))
            ->where(fn ($query) => $query->whereNull('last_seen_at')->orWhere('last_seen_at', '<', now()->subSeconds($offlineAfter)))
            ->each(function (SensorNode $node) use ($telegram, $activityLogger, $maintenanceTickets): void {
                $alert = DB::transaction(function () use ($node, $activityLogger): ?AlertEvent {
                    $lockedNode = SensorNode::query()->lockForUpdate()->findOrFail($node->id);
                    $alreadyOpen = AlertEvent::query()
                        ->where('node_id', $lockedNode->id)
                        ->where('alert_type', 'Sensor Offline')
                        ->whereIn('alert_status', ['New', 'Acknowledged'])
                        ->exists();
                    if ($alreadyOpen) {
                        return null;
                    }

                    // One alert per outage: once staff have closed the alert for this outage, do not raise it
                    // again every minute while the node is still off. A new alert comes only after the node
                    // has been heard from again and then goes quiet.
                    $lastContact = collect([$lockedNode->last_heartbeat_at, $lockedNode->last_seen_at])->filter()->max();
                    $outageAlreadyReported = AlertEvent::query()
                        ->where('node_id', $lockedNode->id)
                        ->where('alert_type', 'Sensor Offline')
                        ->where('triggered_at', '>=', $lastContact)
                        ->exists();
                    if ($outageAlreadyReported) {
                        return null;
                    }

                    $previousStatus = $lockedNode->health_status;
                    $lockedNode->update(['health_status' => 'Offline']);
                    $healthEvent = SensorHealthEvent::query()->create([
                        'node_id' => $lockedNode->id,
                        'from_status' => $previousStatus,
                        'to_status' => 'Offline',
                        'reason' => 'No authenticated heartbeat received for more than 60 seconds.',
                        'observed_at' => now(),
                        'context' => [
                            'last_heartbeat_at' => $lockedNode->last_heartbeat_at?->toIso8601String(),
                            'last_seen_at' => $lockedNode->last_seen_at?->toIso8601String(),
                        ],
                    ]);
                    $activityLogger->record('sensor_node.health_changed', $healthEvent, ['node_id' => $lockedNode->id]);

                    $alert = AlertEvent::query()->create([
                        'node_id' => $lockedNode->id,
                        'alert_type' => 'Sensor Offline',
                        'severity_level' => 'High',
                        'alert_status' => 'New',
                        'triggered_at' => now(),
                    ]);
                    $activityLogger->record('sensor_node.offline', $alert, ['last_heartbeat_at' => $lockedNode->last_heartbeat_at]);

                    return $alert;
                });

                if ($alert) {
                    $maintenanceTickets->openForOfflineNode($node);
                    $telegram->send($alert);
                }
            });

        return self::SUCCESS;
    }
}
