<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AlertEvent;
use App\Models\RollCall;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Services\AlertDelivery;
use App\Services\HotWorkService;
use App\Services\RollCallService;
use App\Services\SensorHealthService;
use App\Services\TodayClasses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MonitoringController extends Controller
{
    public function dashboard(Request $request, SensorHealthService $sensorHealth, RollCallService $rollCalls, HotWorkService $hotWork, TodayClasses $classes): JsonResponse
    {
        $nodes = SensorNode::query()->orderBy('node_code')->get()->map(function (SensorNode $node) use ($sensorHealth): SensorNode {
            $node->setRelation('latest_reading', $node->readings()->fromDevices()->latest('recorded_at')->first());
            $node->setAttribute('health_status', $sensorHealth->status($node));

            return $node;
        });

        $open = AlertEvent::query()->whereIn('alert_status', ['New', 'Acknowledged']);
        $canSeeResponse = $request->user()->hasPermission('alert.view');
        // The home screen shows the open alert count, so this is when an alert first reached this person's app.
        AlertDelivery::shown((clone $open)->pluck('id'), $request->user()->id, AlertDelivery::APP);

        return response()->json([
            // The app shows a lecturer their classes first, and a lab manager the sensors.
            'viewer' => ['role' => $request->user()->role?->role_name, 'manages_sensors' => $request->user()->hasPermission('sensor.manage')],
            'classes' => $classes->for($request->user()),
            'metrics' => [
                // Demo and drill alerts stay on the alert list but are not counted, matching the web dashboard.
                'open_alerts' => (clone $open)->fromDevices()->count(),
                'practice_open_alerts' => (clone $open)->where('source', 'simulation')->count(),
                'active_nodes' => SensorNode::query()->where('node_status', 'Active')->count(),
                'hot_work' => $canSeeResponse ? $hotWork->needingAttention()->count() : 0,
            ],
            'roll_calls' => $canSeeResponse ? $this->rollCalls($rollCalls) : [],
            'nodes' => $nodes,
        ]);
    }

    /** Roll calls running now, with the headcount and the link people open to say they are safe. @return list<array<string, mixed>> */
    private function rollCalls(RollCallService $rollCalls): array
    {
        return RollCall::query()->with(['musterPoint.building', 'alert.sensorNode.area'])->whereNull('ended_at')->latest('started_at')->get()
            ->filter(fn (RollCall $call) => $call->musterPoint !== null)
            ->map(function (RollCall $call) use ($rollCalls): array {
                $board = $rollCalls->board($call);

                return [
                    'id' => $call->id,
                    'building' => $call->musterPoint->building?->name,
                    'point' => $call->assemblyName(),
                    'practice' => (bool) $call->practice,
                    'started_at' => $call->started_at->toIso8601String(),
                    'alert' => $call->alert ? ['id' => $call->alert->id, 'type' => $call->alert->alert_type, 'room' => $call->alert->sensorNode?->area?->name] : null,
                    'check_in_url' => $call->musterPoint->checkInUrl(),
                    'safe' => $board['safe']->count(),
                    'help' => $board['help']->pluck('name')->values()->all(),
                    'missing' => $board['missing']->pluck('full_name')->values()->all(),
                    'inside' => $board['inside']->map(fn ($presence) => ['name' => $presence->name, 'room' => $presence->room?->name])->values()->all(),
                ];
            })->values()->all();
    }

    public function readings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'node_id' => ['nullable', 'integer', 'exists:sensor_nodes,id'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $readings = SensorReading::query()
            ->when($data['node_id'] ?? null, fn ($query, $nodeId) => $query->where('node_id', $nodeId))
            ->latest('recorded_at')
            ->paginate($data['per_page'] ?? 50);

        return response()->json($readings);
    }
}
