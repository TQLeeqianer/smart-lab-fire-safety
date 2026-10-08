<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MaintenanceTicket;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MaintenanceTicketController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(MaintenanceTicket::query()->with(['sensorNode', 'assignee'])->latest()->get());
    }

    public function store(Request $request, ActivityLogger $activityLogger): JsonResponse
    {
        $data = $request->validate([
            'sensor_node_id' => ['required', 'exists:sensor_nodes,id'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'priority' => ['required', 'in:Low,Medium,High,Critical'],
        ]);
        $ticket = MaintenanceTicket::query()->create([...$data, 'reported_by' => $request->user()->id, 'status' => 'Open']);
        $activityLogger->record('maintenance_ticket.created', $ticket, ['priority' => $ticket->priority]);

        return response()->json($ticket->load(['sensorNode', 'assignee']), 201);
    }

    public function update(Request $request, MaintenanceTicket $maintenanceTicket, ActivityLogger $activityLogger): JsonResponse
    {
        $data = $request->validate([
            'assigned_to' => ['nullable', 'exists:users,id'],
            'priority' => ['sometimes', 'in:Low,Medium,High,Critical'],
            'status' => ['sometimes', 'in:Open,In Progress,Resolved,Cancelled'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);
        if (($data['status'] ?? null) === 'Resolved') {
            $data['resolved_at'] = now();
        }
        $maintenanceTicket->update($data);
        $activityLogger->record('maintenance_ticket.updated', $maintenanceTicket, $data);

        return response()->json($maintenanceTicket->fresh(['sensorNode', 'assignee']));
    }

    public function destroy(MaintenanceTicket $maintenanceTicket, ActivityLogger $activityLogger): JsonResponse
    {
        $activityLogger->record('maintenance_ticket.deleted', $maintenanceTicket, ['title' => $maintenanceTicket->title]);
        $maintenanceTicket->delete();

        return response()->json(status: 204);
    }
}
