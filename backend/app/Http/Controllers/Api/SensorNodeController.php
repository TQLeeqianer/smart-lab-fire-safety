<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SensorNode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SensorNodeController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => SensorNode::query()->orderBy('node_code')->get(),
        ]);
    }

    public function show(SensorNode $sensorNode): JsonResponse
    {
        return response()->json($sensorNode);
    }

    public function thresholds(Request $request, SensorNode $sensorNode): JsonResponse
    {
        $sensorNode->update($this->validatedData($request, $sensorNode));

        return response()->json($sensorNode);
    }

    public function store(Request $request): JsonResponse
    {
        $node = SensorNode::query()->create($this->validatedData($request));

        return response()->json($node, 201);
    }

    public function update(Request $request, SensorNode $sensorNode): JsonResponse
    {
        $sensorNode->update($this->validatedData($request, $sensorNode));

        return response()->json($sensorNode);
    }

    public function destroy(SensorNode $sensorNode): JsonResponse
    {
        $sensorNode->delete();

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, ?SensorNode $sensorNode = null): array
    {
        return $request->validate([
            'node_code' => [
                'required',
                'string',
                'max:100',
                Rule::unique('sensor_nodes', 'node_code')->ignore($sensorNode),
            ],
            'location' => ['required', 'string', 'max:255'],
            'smoke_threshold' => ['required', 'integer', 'min:0'],
            'temperature_threshold' => ['required', 'numeric', 'gt:0'],
            'flame_threshold' => ['required', 'boolean'],
            'node_status' => ['required', 'string', 'max:100'],
        ]);
    }
}
