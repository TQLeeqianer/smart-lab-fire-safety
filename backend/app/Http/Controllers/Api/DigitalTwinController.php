<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\User;
use App\Services\DigitalTwinService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DigitalTwinController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('dashboard.view') || $request->user()->hasPermission('settings.manage'), 403);
        $areas = Area::query()->inUse()->where('status', '!=', 'Inactive')->orderBy('name')->get()
            ->map(fn (Area $area) => [$area, $this->planFor($area, $request->user())])
            ->filter(fn (array $pair) => $pair[1] !== null);

        return response()->json(['data' => $areas->map(fn (array $pair) => [
            ...$pair[0]->only(['id', 'code', 'name', 'area_type', 'building', 'floor', 'room_code', 'status']),
            'plan_status' => $pair[1]->status,
        ])->values()]);
    }

    public function show(Request $request, Area $area, DigitalTwinService $service): JsonResponse
    {
        abort_unless($request->user()->hasPermission('dashboard.view') || $request->user()->hasPermission('settings.manage'), 403);
        $plan = $this->planFor($area, $request->user());
        abort_unless($plan, 403, 'No published digital twin is available for this area.');

        return response()->json(['data' => $service->data($area, $plan)]);
    }

    /**
     * The plan the web shows for this room: the building floor plan the room is drawn on, else the room's own older plan.
     * Sensors and equipment are placed on that shared plan, so the room's own plan put them in the wrong spot.
     */
    private function planFor(Area $area, User $user): ?FloorPlan
    {
        $plans = FloorPlan::query()->visibleTo($user)->with('zones')
            ->where(fn ($query) => $query->where('area_id', $area->id)->orWhereHas('zones', fn ($zones) => $zones->where('area_id', $area->id)))
            ->latest()->get();
        $drawsRoom = fn (FloorPlan $plan, ?string $role = null) => $plan->zones->contains(
            fn (FloorPlanZone $zone) => (int) $zone->area_id === $area->id && ($role === null || $zone->geometry_role === $role)
        );

        return $plans->first(fn (FloorPlan $plan) => $drawsRoom($plan, FloorPlanZone::ROLE_ROOM_BOUNDARY))
            ?? $plans->first(fn (FloorPlan $plan) => $drawsRoom($plan))
            ?? $plans->first();
    }
}
