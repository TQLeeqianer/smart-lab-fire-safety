<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AlertEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AlertController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => AlertEvent::query()
                ->with(['sensorNode', 'acknowledgements.user'])
                ->latest('triggered_at')
                ->get(),
        ]);
    }

    public function show(AlertEvent $alertEvent): JsonResponse
    {
        return response()->json($alertEvent->load([
            'sensorNode.assets',
            'acknowledgements.user',
            'notifications',
        ]));
    }

    public function acknowledge(Request $request, AlertEvent $alertEvent): JsonResponse
    {
        $data = $request->validate([
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($alertEvent, $request, $data): void {
            $alertEvent->acknowledgements()->create([
                'user_id' => $request->user()->id,
                'remarks' => $data['remarks'] ?? null,
                'acknowledged_at' => now(),
            ]);
            $alertEvent->update(['alert_status' => 'Acknowledged']);
        });

        return response()->json(
            $alertEvent->fresh([
                'sensorNode.assets',
                'acknowledgements.user',
                'notifications',
            ]),
        );
    }
}
