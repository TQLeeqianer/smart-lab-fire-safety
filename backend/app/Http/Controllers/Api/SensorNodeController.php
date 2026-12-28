<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\SensorNode;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SensorNodeController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => SensorNode::query()->inUse()->with('latestReading')->orderBy('node_code')->get(),
        ]);
    }

    public function show(SensorNode $sensorNode): JsonResponse
    {
        return response()->json($sensorNode);
    }

    public function thresholds(Request $request, SensorNode $sensorNode, ActivityLogger $activityLogger): JsonResponse
    {
        // Saving thresholds for one node is an override unless the caller asks for the global policy.
        $data = $this->validatedData($request, $sensorNode) + ['use_global_thresholds' => false];
        $before = $sensorNode->only(['area_id', 'floor_plan_zone_id', 'map_x', 'map_y', 'smoke_threshold', 'temperature_threshold', 'flame_threshold', 'node_status']);
        if ($sensorNode->area_id !== $data['area_id']) {
            $data += ['floor_plan_zone_id' => null, 'map_x' => null, 'map_y' => null];
        }
        $sensorNode->update($data);
        $activityLogger->record('sensor_node.thresholds_updated', $sensorNode, ['area_id' => $sensorNode->area_id, 'before' => $before, 'after' => $sensorNode->only(array_keys($before))]);

        return response()->json($sensorNode);
    }

    public function store(Request $request, ActivityLogger $activityLogger): JsonResponse
    {
        $deviceKey = Str::random(40);
        $node = SensorNode::query()->create([
            ...($this->validatedData($request) + ['use_global_thresholds' => true]),
            'device_key_hash' => Hash::make($deviceKey),
        ]);
        $activityLogger->record('sensor_node.created', $node, ['area_id' => $node->area_id, 'after' => $node->only(['area_id', 'node_code', 'smoke_threshold', 'temperature_threshold', 'flame_threshold', 'node_status'])]);

        return response()->json([...$node->toArray(), 'device_key' => $deviceKey], 201);
    }

    public function update(Request $request, SensorNode $sensorNode, ActivityLogger $activityLogger): JsonResponse
    {
        $data = $this->validatedData($request, $sensorNode);
        $before = $sensorNode->only(['area_id', 'floor_plan_zone_id', 'map_x', 'map_y', 'node_code', 'smoke_threshold', 'temperature_threshold', 'flame_threshold', 'node_status']);
        if ($sensorNode->area_id !== $data['area_id']) {
            $data += ['floor_plan_zone_id' => null, 'map_x' => null, 'map_y' => null];
        }
        $sensorNode->update($data);
        $activityLogger->record('sensor_node.updated', $sensorNode, ['area_id' => $sensorNode->area_id, 'before' => $before, 'after' => $sensorNode->only(array_keys($before))]);

        return response()->json($sensorNode);
    }

    public function destroy(SensorNode $sensorNode, ActivityLogger $activityLogger): JsonResponse
    {
        $before = $sensorNode->node_status;
        $sensorNode->update(['node_status' => 'Inactive']);
        $activityLogger->record('sensor_node.deactivated', $sensorNode, ['area_id' => $sensorNode->area_id, 'before' => ['node_status' => $before], 'after' => ['node_status' => 'Inactive'], 'node_code' => $sensorNode->node_code]);

        return response()->json($sensorNode);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, ?SensorNode $sensorNode = null): array
    {
        $data = $request->validate([
            'area_id' => ['required', 'integer', 'exists:areas,id'],
            'node_code' => [
                'required',
                'string',
                'max:100',
                Rule::unique('sensor_nodes', 'node_code')->ignore($sensorNode),
            ],
            'smoke_threshold' => ['required', 'integer', 'min:0'],
            'temperature_threshold' => ['required', 'numeric', 'gt:0'],
            'flame_threshold' => ['required', 'boolean'],
            'use_global_thresholds' => ['sometimes', 'boolean'],
            'node_status' => ['required', 'in:Active,Warning,Inactive'],
        ]);
        $area = Area::query()->findOrFail($data['area_id']);

        return $data + ['location' => $area->name];
    }
}
