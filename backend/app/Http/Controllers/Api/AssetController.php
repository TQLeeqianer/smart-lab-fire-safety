<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssetController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Asset::query()->with('sensorNode')->orderBy('asset_name')->get(),
        ]);
    }

    public function show(Asset $asset): JsonResponse
    {
        return response()->json($asset->load('sensorNode'));
    }

    public function store(Request $request): JsonResponse
    {
        $asset = Asset::query()->create($this->validatedData($request));

        return response()->json($asset->load('sensorNode'), 201);
    }

    public function update(Request $request, Asset $asset): JsonResponse
    {
        $asset->update($this->validatedData($request));

        return response()->json($asset->load('sensorNode'));
    }

    public function destroy(Asset $asset): JsonResponse
    {
        $asset->delete();

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request): array
    {
        return $request->validate([
            'node_id' => ['required', 'integer', 'exists:sensor_nodes,id'],
            'asset_name' => ['required', 'string', 'max:255'],
            'asset_type' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:255'],
            'estimated_value' => ['required', 'numeric', 'min:0'],
            'asset_status' => ['required', 'string', 'max:100'],
        ]);
    }
}
