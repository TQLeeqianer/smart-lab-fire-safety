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
                'description' => 'No device reading has been received for at least five minutes.',
                'priority' => 'High',
            ],
        );
        if ($ticket->wasRecentlyCreated) {
            $this->activityLogger->record('maintenance_ticket.created', $ticket, ['reason' => 'Sensor node offline']);
        }

        return $ticket;
    }
}
