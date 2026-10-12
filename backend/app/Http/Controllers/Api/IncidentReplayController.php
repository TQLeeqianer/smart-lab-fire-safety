<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AlertEvent;
use App\Models\FloorPlan;
use App\Services\IncidentReplayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class IncidentReplayController extends Controller
{
    public function show(Request $request, AlertEvent $alertEvent, IncidentReplayService $service): JsonResponse
    {
        $alertEvent->load(['sensorNode.area', 'safetyDrill']);
        $area = $alertEvent->sensorNode?->area;

        abort_unless($area && $area->status !== 'Inactive', 404);
        abort_if($alertEvent->safetyDrill && ! $request->user()->hasPermission('drill.view'), 403);

        $canManage = $request->user()->hasPermission('settings.manage');
        $plan = FloorPlan::query()->coveringArea($area)
            ->when(! $canManage, fn ($query) => $query->where('status', 'Published'))
            ->latest()
            ->first();

        abort_if(! $plan && ! $canManage, 403, 'No published digital twin is available for this incident.');

        return response()->json(['data' => $service->forAlert($area, $plan, $alertEvent)]);
    }
}
