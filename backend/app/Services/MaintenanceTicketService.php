<?php

namespace App\Services;

use App\Models\MaintenanceTicket;
use App\Models\SensorNode;

class MaintenanceTicketService
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function openForOfflineNode(SensorNode $node): MaintenanceTicket
    {
        $ticket = MaintenanceTicket::query()->firstOrCreate(
            ['sensor_node_id' => $node->id, 'status' => 'Open', 'title' => 'Sensor node offline'],
            [
                'description' => 'No heartbeat or reading has been received for more than '.app(SensorPolicyService::class)->cadence()['offline_after_seconds'].' seconds.',
                'priority' => 'High',
            ],
        );
        if ($ticket->wasRecentlyCreated) {
            $this->activityLogger->record('maintenance_ticket.created', $ticket, ['reason' => 'Sensor node offline']);
        }

        return $ticket;
    }

    /** Closes the automatic offline ticket once the node is heard from again; tickets people opened stay as they are. */
    public function resolveForRecoveredNode(SensorNode $node): void
    {
        MaintenanceTicket::query()
            ->where('sensor_node_id', $node->id)
            ->where('title', 'Sensor node offline')
            ->whereIn('status', ['Open', 'In Progress'])
            ->whereNull('reported_by')
            ->get()
            ->each(function (MaintenanceTicket $ticket): void {
                $ticket->update(['status' => 'Resolved', 'resolved_at' => now()]);
                $this->activityLogger->record('maintenance_ticket.resolved', $ticket, ['reason' => 'Sensor node back online']);
            });
    }
}
