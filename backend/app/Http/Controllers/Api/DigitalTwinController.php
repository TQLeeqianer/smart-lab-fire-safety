<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Services\DigitalTwinService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DigitalTwinController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('dashboard.view') || $request->user()->hasPermission('settings.manage'), 403);
        $canManage = $request->user()->hasPermission('settings.manage');
        $areas = Area::query()
            ->where('status', '!=', 'Inactive')
            ->whereHas('floorPlans', fn ($query) => $canManage ? $query : $query->where('status', 'Published'))
            ->with(['floorPlans' => fn ($query) => $query->when(! $canManage, fn ($plans) => $plans->where('status', 'Published'))->latest()])
            ->orderBy('name')->get();

        return response()->json(['data' => $areas->map(fn (Area $area) => [
            ...$area->only(['id', 'code', 'name', 'area_type', 'building', 'floor', 'room_code', 'status']),
            'plan_status' => $area->floorPlans->first()?->status,
        ])->values()]);
    }

    public function show(Request $request, Area $area, DigitalTwinService $service): JsonResponse
    {
        abort_unless($request->user()->hasPermission('dashboard.view') || $request->user()->hasPermission('settings.manage'), 403);
        $canManage = $request->user()->hasPermission('settings.manage');
        $plan = $area->floorPlans()->when(! $canManage, fn ($query) => $query->where('status', 'Published'))->latest()->first();
        abort_unless($plan, 403, 'No published digital twin is available for this area.');

        return response()->json(['data' => $service->data($area, $plan)]);
    }
}
