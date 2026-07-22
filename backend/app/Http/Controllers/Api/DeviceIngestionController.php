<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AlertEvent;
use App\Models\SensorNode;
use App\Services\TelegramNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeviceIngestionController extends Controller
{
    public function store(Request $request, TelegramNotificationService $telegram): JsonResponse
    {
        $deviceKey = config('services.device.api_key');
        if ($deviceKey && ! hash_equals($deviceKey, (string) $request->header('X-Device-Key'))) {
            abort(401, 'Invalid device key.');
        }

        $data = $request->validate([
            'node_code' => ['required', 'string', 'exists:sensor_nodes,node_code'],
            'temperature' => ['required', 'numeric'], 'humidity' => ['required', 'numeric'],
            'smoke_level' => ['required', 'integer', 'min:0'], 'flame_detected' => ['required', 'boolean'],
            'recorded_at' => ['required', 'date'],
        ]);
        $node = SensorNode::query()->where('node_code', $data['node_code'])->firstOrFail();
        $alertType = $data['flame_detected'] && $node->flame_threshold ? 'Flame Detected' : ($data['temperature'] >= $node->temperature_threshold ? 'High Temperature' : ($data['smoke_level'] >= $node->smoke_threshold ? 'High Smoke Level' : null));

        $alert = null;
        DB::transaction(function () use ($node, $data, $alertType, &$reading, &$alert): void {
            $reading = $node->readings()->create([
                'temperature' => $data['temperature'], 'humidity' => $data['humidity'],
                'smoke_level' => $data['smoke_level'], 'flame_detected' => $data['flame_detected'], 'recorded_at' => $data['recorded_at'],
            ]);
            if ($alertType) {
                $alert = AlertEvent::query()->create([
                    'node_id' => $node->id, 'alert_type' => $alertType, 'severity_level' => 'High',
                    'alert_status' => 'New', 'triggered_at' => $data['recorded_at'],
                ]);
            }
        });
        if ($alert) {
            $telegram->send($alert);
        }

        return response()->json(['reading' => $reading, 'alert_created' => $alertType !== null], 201);
    }
}
