<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AlertEventResource;
use App\Models\AlertEvent;
use App\Services\AlertLifecycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlertController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'pagination' => ['nullable', 'in:page,cursor'],
            'cursor' => ['nullable', 'string'],
        ]);

        $query = AlertEvent::query()
            ->with(['sensorNode', 'triggerReading', 'acknowledgements.user', 'resolver', 'assetSnapshots'])
            ->orderByDesc('triggered_at')
            ->orderByDesc('id');
        if (($data['pagination'] ?? 'page') === 'cursor') {
            $alerts = $query->cursorPaginate($data['per_page'] ?? 20);

            return response()->json([
                'data' => AlertEventResource::collection($alerts->items())->resolve(),
                'meta' => [
                    'per_page' => $alerts->perPage(),
                    'has_more' => $alerts->hasMorePages(),
                    'next_cursor' => $alerts->nextCursor()?->encode(),
                    'previous_cursor' => $alerts->previousCursor()?->encode(),
                ],
            ]);
        }
        $alerts = $query->paginate($data['per_page'] ?? 50);

        return response()->json([
            'data' => AlertEventResource::collection($alerts->items())->resolve(),
            'meta' => [
                'current_page' => $alerts->currentPage(),
                'last_page' => $alerts->lastPage(),
                'per_page' => $alerts->perPage(),
                'total' => $alerts->total(),
                'has_more' => $alerts->hasMorePages(),
            ],
        ]);
    }

    public function show(Request $request, AlertEvent $alertEvent): JsonResponse
    {
        $receipt = $alertEvent->receipts()->firstOrCreate(
            ['user_id' => $request->user()->id, 'channel' => 'mobile'],
            ['opened_at' => now()],
        );
        if ($receipt->opened_at === null) {
            $receipt->update(['opened_at' => now()]);
        }
        $data = (new AlertEventResource($alertEvent->load([
            'sensorNode', 'triggerReading', 'resolver', 'assetSnapshots',
            'acknowledgements.user',
            'notifications',
        ])))->resolve();
        $data['read_receipt'] = ['opened_at' => $receipt->fresh()->opened_at?->toIso8601String()];

        return response()->json($data);
    }

    public function acknowledge(Request $request, AlertEvent $alertEvent, AlertLifecycleService $lifecycle): JsonResponse
    {
        $data = $request->validate([
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $alert = $lifecycle->acknowledge($alertEvent, $request->user(), $data['remarks'] ?? null)
            ->load(['sensorNode', 'triggerReading', 'assetSnapshots', 'acknowledgements.user', 'notifications']);

        return response()->json((new AlertEventResource($alert))->resolve());
    }

    public function resolve(Request $request, AlertEvent $alertEvent, AlertLifecycleService $lifecycle): JsonResponse
    {
        $data = $request->validate([
            'resolution_type' => ['required', 'in:Resolved,False Alarm'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $alert = $lifecycle->resolve($alertEvent, $request->user(), $data['resolution_type'], $data['remarks'] ?? null)
            ->load(['sensorNode', 'triggerReading', 'assetSnapshots', 'resolver', 'acknowledgements.user']);

        return response()->json((new AlertEventResource($alert))->resolve());
    }

    public function updateRemarks(Request $request, AlertEvent $alertEvent, AlertLifecycleService $lifecycle): JsonResponse
    {
        $data = $request->validate([
            'remarks' => ['required', 'string', 'max:2000'],
        ]);

        $alert = $lifecycle->updateRemarks($alertEvent, $request->user(), $data['remarks'])
            ->load(['sensorNode', 'triggerReading', 'assetSnapshots', 'acknowledgements.user', 'notifications']);

        return response()->json((new AlertEventResource($alert))->resolve());
    }
}
