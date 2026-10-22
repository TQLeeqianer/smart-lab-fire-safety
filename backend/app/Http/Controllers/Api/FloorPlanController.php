<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\FloorPlanResource;
use App\Models\Area;
use App\Models\Asset;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\SensorNode;
use App\Services\ActivityLogger;
use App\Services\TwinReadinessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class FloorPlanController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(FloorPlanResource::collection(
            FloorPlan::query()->with(['building', 'zones.sensorNode'])->orderBy('name')->get()
        )->resolve());
    }

    public function store(Request $request, ActivityLogger $activityLogger): JsonResponse
    {
        $data = $request->validate([
            'building_id' => ['required_without:area_id', 'integer', 'exists:buildings,id'],
            'area_id' => ['nullable', 'integer', 'exists:areas,id'],
            'name' => ['required', 'string', 'max:255'],
            'floor_label' => ['nullable', 'string', 'max:100'],
            'image' => ['nullable', 'image', 'max:10240'],
            'scan_source' => ['required', 'in:manual'],
            'status' => ['sometimes', 'in:Draft,Ready,Published'],
        ]);
        $area = isset($data['area_id']) ? Area::query()->findOrFail($data['area_id']) : null;
        $building = isset($data['building_id'])
            ? Building::query()->findOrFail($data['building_id'])
            : $area?->building()->first();
        if ($building === null && $area !== null) {
            $building = Building::query()->firstOrCreate(
                ['code' => 'BLD-UNASSIGNED'],
                ['name' => 'Unassigned Building', 'status' => 'Active'],
            );
            $area->update(['building_id' => $building->id]);
        }
        if ($area !== null && $area->building_id !== null && $area->building_id !== $building->id) {
            throw ValidationException::withMessages(['area_id' => 'The selected room belongs to another building.']);
        }
        $data['building_id'] = $building->id;
        $data['location'] = $request->filled('building_id') ? $building->name : ($area?->name ?? $building->name);
        if (($data['status'] ?? 'Draft') !== 'Draft' && ! $request->hasFile('image')) {
            throw ValidationException::withMessages(['status' => 'Upload an image before marking a floor plan ready.']);
        }
        if (($data['status'] ?? 'Draft') === 'Published') {
            throw ValidationException::withMessages(['status' => 'Create zones before publishing the floor plan.']);
        }
        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('floor-plans', 'public');
        }
        $plan = FloorPlan::query()->create([...$data, 'created_by' => $request->user()->id]);
        $activityLogger->record('floor_plan.created', $plan, ['building_id' => $building->id, 'area_id' => $area?->id, 'after' => $plan->only(['name', 'floor_label', 'location', 'scan_source', 'status', 'image_path'])]);

        return response()->json((new FloorPlanResource($plan->load('building')))->resolve(), 201);
    }

    public function update(Request $request, FloorPlan $floorPlan, ActivityLogger $activityLogger, TwinReadinessService $readinessService): JsonResponse
    {
        $data = $request->validate([
            'building_id' => ['sometimes', 'required', 'integer', 'exists:buildings,id'],
            'area_id' => ['sometimes', 'required', 'integer', 'exists:areas,id'],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'floor_label' => ['sometimes', 'nullable', 'string', 'max:100'],
            'image' => ['nullable', 'image', 'max:10240'],
            'confirm_image_replacement' => [$request->hasFile('image') && $floorPlan->image_path ? 'accepted' : 'nullable'],
            'scan_source' => ['sometimes', 'in:manual'],
            'status' => ['sometimes', 'in:Draft,Ready,Published'],
        ]);
        unset($data['confirm_image_replacement']);
        $before = $floorPlan->only(['building_id', 'area_id', 'name', 'floor_label', 'location', 'scan_source', 'status', 'image_path']);
        if (isset($data['building_id']) && $data['building_id'] !== $floorPlan->building_id && $floorPlan->zones()->exists()) {
            throw ValidationException::withMessages(['building_id' => 'Remove this plan\'s zones before moving it to another building.']);
        }
        if (isset($data['area_id']) && $data['area_id'] !== $floorPlan->area_id && $floorPlan->zones()->exists()) {
            throw ValidationException::withMessages(['area_id' => 'Remove this plan\'s zones before moving it to another area.']);
        }
        $nextStatus = $data['status'] ?? $floorPlan->status;
        $hasImage = $request->hasFile('image') || (bool) $floorPlan->image_path;
        if ($nextStatus !== 'Draft' && ! $hasImage) {
            throw ValidationException::withMessages(['status' => 'Upload an image before marking a floor plan ready.']);
        }
        if ($nextStatus === 'Published') {
            $readiness = $readinessService->evaluate($floorPlan->area, $floorPlan);
            if (! $readiness['is_ready']) {
                throw ValidationException::withMessages([
                    'status' => collect($readiness['checks'])->pluck('message')->implode(' '),
                ]);
            }
        }
        if (isset($data['area_id'])) {
            $area = Area::query()->findOrFail($data['area_id']);
            $targetBuildingId = $data['building_id'] ?? $floorPlan->building_id;
            if ($area->building_id !== null && $targetBuildingId !== null && $area->building_id !== $targetBuildingId) {
                throw ValidationException::withMessages(['area_id' => 'The selected room belongs to another building.']);
            }
            $data['building_id'] ??= $area->building_id;
        }
        if (isset($data['building_id'])) {
            $data['location'] = Building::query()->findOrFail($data['building_id'])->name;
        }
        if ($request->hasFile('image')) {
            $oldImagePath = $floorPlan->image_path;
            $data['image_path'] = $request->file('image')->store('floor-plans', 'public');
            if ($floorPlan->image_path) {
                Storage::disk('public')->delete($oldImagePath);
            }
            $areaIds = $floorPlan->zones()->whereNotNull('area_id')->pluck('area_id')
                ->push($floorPlan->area_id)->filter()->unique();
            SensorNode::query()->whereIn('area_id', $areaIds)->update(['floor_plan_zone_id' => null, 'map_x' => null, 'map_y' => null]);
            Asset::query()->whereIn('area_id', $areaIds)->update(['floor_plan_zone_id' => null, 'map_x' => null, 'map_y' => null]);
            $data['status'] = 'Draft';
        }
        $floorPlan->update($data);
        $activityLogger->record('floor_plan.updated', $floorPlan, ['area_id' => $floorPlan->area_id, 'before' => $before, 'after' => $floorPlan->only(array_keys($before))]);

        return response()->json((new FloorPlanResource($floorPlan->fresh()->load('building')))->resolve());
    }

    public function destroy(FloorPlan $floorPlan, ActivityLogger $activityLogger): JsonResponse
    {
        if ($floorPlan->image_path) {
            Storage::disk('public')->delete($floorPlan->image_path);
        }
        $activityLogger->record('floor_plan.deleted', $floorPlan, ['area_id' => $floorPlan->area_id, 'before' => $floorPlan->only(['name', 'location', 'scan_source', 'status', 'image_path'])]);
        $floorPlan->delete();

        return response()->json(status: 204);
    }
}
