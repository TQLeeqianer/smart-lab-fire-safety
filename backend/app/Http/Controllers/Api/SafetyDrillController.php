<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SafetyDrillResource;
use App\Models\SafetyDrill;
use App\Services\SafetyDrillService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SafetyDrillController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'area_id' => ['nullable', 'integer', 'exists:areas,id'],
            'status' => ['nullable', Rule::in([
                SafetyDrill::STATUS_DRAFT,
                SafetyDrill::STATUS_READY,
                SafetyDrill::STATUS_RUNNING,
                SafetyDrill::STATUS_COMPLETED,
                SafetyDrill::STATUS_CANCELLED,
            ])],
        ]);
        $drills = SafetyDrill::query()
            ->with(['area', 'tasks.assignee.role', 'tasks.drill'])
            ->when($data['area_id'] ?? null, fn ($query, $areaId) => $query->where('area_id', $areaId))
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->latest('id')
            ->get();

        return response()->json(['data' => SafetyDrillResource::collection($drills)->resolve($request)]);
    }

    public function show(Request $request, SafetyDrill $safetyDrill): JsonResponse
    {
        $user = $request->user();
        $canView = $user->hasPermission('drill.view');
        $canRespond = $user->hasPermission('drill.respond')
            && $safetyDrill->tasks()->where('assigned_to', $user->id)->exists();
        abort_unless($canView || $canRespond, 403);

        $taskScope = fn ($query) => $query
            ->when(! $canView, fn ($tasks) => $tasks->where('assigned_to', $user->id))
            ->with(['assignee.role', 'drill']);

        return response()->json((new SafetyDrillResource(
            $safetyDrill->load(['area', 'tasks' => $taskScope])
        ))->resolve($request));
    }

    public function assigned(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $drills = SafetyDrill::query()
            ->whereNotIn('status', [SafetyDrill::STATUS_COMPLETED, SafetyDrill::STATUS_CANCELLED])
            ->whereHas('tasks', fn ($query) => $query->where('assigned_to', $userId))
            ->with([
                'area',
                'tasks' => fn ($query) => $query->where('assigned_to', $userId)->with(['assignee.role', 'drill']),
            ])
            ->latest('id')
            ->get();

        return response()->json(['data' => SafetyDrillResource::collection($drills)->resolve($request)]);
    }

    public function store(Request $request, SafetyDrillService $service): JsonResponse
    {
        $drill = $service->create($request->all(), $request->user());

        return response()->json(
            (new SafetyDrillResource($drill->load(['area', 'tasks.assignee.role', 'tasks.drill'])))->resolve($request),
            201,
        );
    }

    public function markReady(Request $request, SafetyDrill $safetyDrill, SafetyDrillService $service): JsonResponse
    {
        $drill = $service->markReady($safetyDrill, $request->user());

        return response()->json((new SafetyDrillResource($drill->load(['area', 'tasks.assignee.role', 'tasks.drill'])))->resolve($request));
    }

    public function start(Request $request, SafetyDrill $safetyDrill, SafetyDrillService $service): JsonResponse
    {
        $data = $request->validate(['send_telegram' => ['sometimes', 'boolean']]);
        $drill = $service->start($safetyDrill, $request->user(), (bool) ($data['send_telegram'] ?? false));

        return response()->json((new SafetyDrillResource($drill->load(['area', 'tasks.assignee.role', 'tasks.drill'])))->resolve($request));
    }

    public function complete(Request $request, SafetyDrill $safetyDrill, SafetyDrillService $service): JsonResponse
    {
        $data = $request->validate([
            'resolution_outcome' => ['required', 'string', 'max:1000'],
            'resolution_remarks' => ['required', 'string', 'max:4000'],
        ]);
        $drill = $service->complete(
            $safetyDrill,
            $data['resolution_outcome'],
            $data['resolution_remarks'],
            $request->user(),
        );

        return response()->json((new SafetyDrillResource($drill->load(['area', 'tasks.assignee.role', 'tasks.drill'])))->resolve($request));
    }

    public function cancel(Request $request, SafetyDrill $safetyDrill, SafetyDrillService $service): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:4000']]);
        $drill = $service->cancel($safetyDrill, $data['reason'], $request->user());

        return response()->json((new SafetyDrillResource($drill->load(['area', 'tasks.assignee.role', 'tasks.drill'])))->resolve($request));
    }
}
