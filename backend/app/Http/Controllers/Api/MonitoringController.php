<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AlertEvent;
use App\Models\SensorNode;
use App\Models\SensorReading;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MonitoringController extends Controller
{
    public function dashboard(): JsonResponse
    {
        $nodes = SensorNode::query()->orderBy('node_code')->get()->map(function (SensorNode $node): SensorNode {
            $node->setRelation('latest_reading', $node->readings()->latest('recorded_at')->first());

            return $node;
        });

        return response()->json([
            'metrics' => [
                'open_alerts' => AlertEvent::query()->whereIn('alert_status', ['New', 'Acknowledged'])->count(),
                'active_nodes' => SensorNode::query()->where('node_status', 'Active')->count(),
            ],
            'nodes' => $nodes,
        ]);
    }

    public function readings(Request $request): JsonResponse
    {
        $data = $request->validate(['node_id' => ['nullable', 'integer', 'exists:sensor_nodes,id']]);
        $readings = SensorReading::query()
            ->when($data['node_id'] ?? null, fn ($query, $nodeId) => $query->where('node_id', $nodeId))
            ->latest('recorded_at')
            ->get();

        return response()->json(['data' => $readings]);
    }
}
