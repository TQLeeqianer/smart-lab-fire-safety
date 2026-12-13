<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Livewire\Admin\SensorHistory;
use App\Models\AlertEvent;
use App\Models\SensorNode;
use App\Services\HazardEvaluationService;
use App\Services\SensorPolicyService;
use App\Support\SensorHistoryChart;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** One sensor's temperature and smoke over the last hour, 6 hours, day or week, with its alerts, for the phone chart. */
class SensorHistoryController extends Controller
{
    public function show(Request $request, SensorNode $sensorNode, SensorPolicyService $policy): JsonResponse
    {
        $range = (string) $request->query('range', '');
        if (! array_key_exists($range, SensorHistory::RANGES)) {
            // Open on the shortest period that has data, like the web page.
            $latest = $sensorNode->readings()->fromDevices()->max('recorded_at');
            $age = $latest ? Carbon::parse($latest)->diffInSeconds(now()) : PHP_INT_MAX;
            $range = collect(SensorHistory::RANGES)->search(fn (array $option) => $age <= $option[1]) ?: '7d';
        }

        $to = now();
        $from = $to->copy()->subSeconds(SensorHistory::RANGES[$range][1]);
        $span = SensorHistory::RANGES[$range][1];
        $inRange = $sensorNode->readings()->fromDevices()->whereBetween('recorded_at', [$from, $to]);
        // Over a week, the database keeps each short slice's peak instead of sending every reading.
        $long = $span > SensorHistory::RANGES['7d'][1];
        $readings = $long ? SensorHistory::sliced($inRange, $span / 240)
            : (clone $inRange)->orderBy('recorded_at')->get(['recorded_at', 'temperature', 'smoke_level', 'flame_detected']);
        $alerts = AlertEvent::query()->fromDevices()->where('node_id', $sensorNode->id)
            ->whereBetween('triggered_at', [$from, $to])->orderBy('triggered_at')->get();
        $thresholds = $policy->thresholds($sensorNode);
        $sensorNode->loadMissing('area');

        return response()->json([
            'node' => ['id' => $sensorNode->id, 'code' => $sensorNode->node_code, 'room' => $sensorNode->area?->name ?? $sensorNode->location],
            'range' => $range,
            'ranges' => collect(SensorHistory::RANGES)->map(fn (array $option, string $key) => ['key' => $key, 'label' => $option[0]])->values()->all(),
            'from' => $from->toIso8601String(),
            'to' => $to->toIso8601String(),
            'temperature_limit' => (float) $thresholds['temperature_threshold'],
            'flame_alarm' => (bool) $thresholds['flame_threshold'],
            // The newest reading, so the phone can show each of the node's three sensors as it is now.
            'latest' => ($now = $sensorNode->readings()->fromDevices()->latest('recorded_at')->first()) ? [
                'at' => $now->recorded_at->toIso8601String(),
                'temperature' => (float) $now->temperature,
                'humidity' => $now->humidity === null ? null : (float) $now->humidity,
                'smoke' => (int) $now->smoke_level,
                'flame' => (bool) $now->flame_detected,
            ] : null,
            'smoke_limit' => (float) $thresholds['smoke_threshold'],
            'reading_count' => $long ? (clone $inRange)->count() : $readings->count(),
            'peak_temperature' => $readings->max('temperature') === null ? null : (float) $readings->max('temperature'),
            'peak_smoke' => $readings->max('smoke_level') === null ? null : (int) $readings->max('smoke_level'),
            // At most 120 points, keeping each slot's highest values so short peaks still show on a small screen.
            'points' => SensorHistoryChart::bucket($readings, $from, $to, 120)->map(fn (array $point) => [
                'at' => $point['at']->toIso8601String(),
                'temperature' => $point['temperature'],
                'smoke' => $point['smoke'],
                'flame' => $point['flame'],
            ])->values()->all(),
            'alerts' => $alerts->map(fn (AlertEvent $alert) => [
                'id' => $alert->id,
                'type' => $alert->alert_type,
                'at' => $alert->triggered_at->toIso8601String(),
                'early_warning' => in_array($alert->alert_type, HazardEvaluationService::PRE_ALARM_TYPES, true),
            ])->values()->all(),
        ]);
    }
}
