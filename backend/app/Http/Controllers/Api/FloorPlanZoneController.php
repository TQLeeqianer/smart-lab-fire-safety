<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FloorPlanZoneController extends Controller
{
    public function store(Request $request, FloorPlan $floorPlan, ActivityLogger $activityLogger): JsonResponse
    {
        $data = $request->validate($this->rules($floorPlan));
        $data['zone_type'] ??= FloorPlanZone::TYPE_OPERATIONAL;

        $zone = $floorPlan->zones()->create($data);
        $activityLogger->record('floor_plan_zone.created', $zone, ['area_id' => $floorPlan->area_id, 'floor_plan_id' => $floorPlan->id, 'after' => $zone->only(['name', 'zone_type', 'baseline_risk_level', 'sensor_node_id', 'polygon'])]);

        return response()->json($zone, 201);
    }

    public function update(Request $request, FloorPlanZone $floorPlanZone, ActivityLogger $activityLogger): JsonResponse
    {
        $plan = $floorPlanZone->floorPlan;
        $data = $request->validate($this->rules($plan, true));
        $before = $floorPlanZone->only(['name', 'zone_type', 'baseline_risk_level', 'sensor_node_id', 'polygon']);
        $floorPlanZone->update($data);
        $activityLogger->record('floor_plan_zone.updated', $floorPlanZone, ['area_id' => $plan->area_id, 'before' => $before, 'after' => $floorPlanZone->only(array_keys($before))]);

        return response()->json($floorPlanZone->fresh());
    }

    public function destroy(FloorPlanZone $floorPlanZone, ActivityLogger $activityLogger): JsonResponse
    {
        $floorPlanZone->assets()->update(['floor_plan_zone_id' => null, 'map_x' => null, 'map_y' => null]);
        $floorPlanZone->sensorNodes()->update(['floor_plan_zone_id' => null, 'map_x' => null, 'map_y' => null]);
        $activityLogger->record('floor_plan_zone.deleted', $floorPlanZone, ['area_id' => $floorPlanZone->floorPlan->area_id, 'before' => $floorPlanZone->only(['name', 'baseline_risk_level', 'sensor_node_id', 'polygon'])]);
        $floorPlanZone->delete();

        return response()->json(status: 204);
    }

    /** @return array<string, array<int, mixed>> */
    private function rules(FloorPlan $floorPlan, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'area_id' => [
                $partial ? 'sometimes' : 'nullable',
                'integer',
                Rule::exists('areas', 'id')->where('building_id', $floorPlan->building_id),
            ],
            'name' => [$required, 'required', 'string', 'max:255'],
            'zone_type' => ['sometimes', 'required', Rule::in([FloorPlanZone::TYPE_OPERATIONAL, FloorPlanZone::TYPE_HAZARD, FloorPlanZone::TYPE_EXIT])],
            'sensor_node_id' => ['nullable', 'integer', Rule::exists('sensor_nodes', 'id')->where('area_id', request()->input('area_id', $floorPlan->area_id))],
            'baseline_risk_level' => [$partial ? 'sometimes' : 'nullable', 'in:Low,Medium,High,Critical'],
            'polygon' => [$required, 'required', 'array', 'min:3'],
            'polygon.*' => ['required', 'array', 'size:2'],
            'polygon.*.*' => ['required', 'numeric', 'between:0,1'],
        ];
    }
}
