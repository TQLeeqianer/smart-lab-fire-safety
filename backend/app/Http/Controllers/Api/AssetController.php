<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AssetResource;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AssetController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => AssetResource::collection(Asset::query()->inUse()
                ->with(['area', 'assetType', 'floorPlanZone', 'sensorNode.alerts' => fn ($query) => $query->whereIn('alert_status', ['New', 'Acknowledged'])])
                ->orderBy('asset_name')->get())->resolve(),
        ]);
    }

    public function show(Asset $asset): JsonResponse
    {
        return response()->json((new AssetResource($asset->load(['area', 'assetType', 'floorPlanZone', 'sensorNode.alerts'])))->resolve());
    }

    public function store(Request $request, ActivityLogger $activityLogger): JsonResponse
    {
        $asset = Asset::query()->create($this->validatedData($request));
        $activityLogger->record('asset.created', $asset, ['area_id' => $asset->area_id, 'after' => $asset->only(['area_id', 'asset_type_id', 'node_id', 'asset_name', 'estimated_value', 'asset_status'])]);

        return response()->json((new AssetResource($asset->load(['area', 'assetType', 'floorPlanZone', 'sensorNode.alerts'])))->resolve(), 201);
    }

    public function update(Request $request, Asset $asset, ActivityLogger $activityLogger): JsonResponse
    {
        $data = $this->validatedData($request);
        $before = $asset->only(['area_id', 'asset_type_id', 'node_id', 'floor_plan_zone_id', 'map_x', 'map_y', 'asset_name', 'estimated_value', 'asset_status']);
        if ($asset->area_id !== $data['area_id']) {
            $data += ['floor_plan_zone_id' => null, 'map_x' => null, 'map_y' => null];
        }
        $asset->update($data);
        $activityLogger->record('asset.updated', $asset, ['area_id' => $asset->area_id, 'before' => $before, 'after' => $asset->only(array_keys($before))]);

        return response()->json((new AssetResource($asset->load(['area', 'assetType', 'floorPlanZone', 'sensorNode.alerts'])))->resolve());
    }

    public function destroy(Asset $asset, ActivityLogger $activityLogger): JsonResponse
    {
        $activityLogger->record('asset.deleted', $asset, ['area_id' => $asset->area_id, 'before' => $asset->only(['area_id', 'asset_type_id', 'node_id', 'floor_plan_zone_id', 'map_x', 'map_y', 'asset_name', 'estimated_value', 'asset_status'])]);
        $asset->delete();

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request): array
    {
        $data = $request->validate([
            'area_id' => ['required', 'integer', 'exists:areas,id'],
            'asset_type_id' => ['required', 'integer', Rule::exists('asset_types', 'id')->where('is_active', true)],
            'node_id' => ['required', 'integer', Rule::exists('sensor_nodes', 'id')->where('area_id', $request->integer('area_id'))],
            'asset_name' => ['required', 'string', 'max:255'],
            'estimated_value' => ['required', 'numeric', 'min:0'],
            'asset_status' => ['required', 'in:Active,Maintenance,Inactive'],
        ]);
        $area = Area::query()->findOrFail($data['area_id']);
        $type = AssetType::query()->findOrFail($data['asset_type_id']);

        return $data + ['location' => $area->name, 'asset_type' => $type->name];
    }
}
