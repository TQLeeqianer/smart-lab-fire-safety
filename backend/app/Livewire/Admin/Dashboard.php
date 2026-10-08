<?php

namespace App\Livewire\Admin;

use App\Models\AlertEvent;
use App\Models\DutyRoster;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Services\AssetStatusService;
use Illuminate\View\View;
use Livewire\Component;

class Dashboard extends Component
{
    public function render(AssetStatusService $assetStatus): View
    {
        $now = now(config('app.operational_timezone'));
        $nodes = SensorNode::query()->get(['id', 'node_status', 'last_seen_at']);
        $sensorHealth = [
            'online' => $nodes->filter(fn (SensorNode $node): bool => $node->node_status === 'Active'
                && $node->last_seen_at?->gte(now()->subMinutes(5)))->count(),
            'maintenance' => $nodes->where('node_status', 'Warning')->count(),
            'offline' => $nodes->filter(fn (SensorNode $node): bool => $node->node_status === 'Inactive'
                || ($node->node_status === 'Active' && (! $node->last_seen_at || $node->last_seen_at->lt(now()->subMinutes(5)))))->count(),
        ];

        return view('livewire.admin.dashboard', [
            'openAlertCount' => AlertEvent::query()->whereIn('alert_status', ['New', 'Acknowledged'])->count(),
            'criticalAlertCount' => AlertEvent::query()
                ->whereIn('alert_status', ['New', 'Acknowledged'])
                ->whereIn('severity_level', ['Critical', 'High'])
                ->count(),
            'activeNodeCount' => SensorNode::query()->where('node_status', 'Active')->count(),
            'atRiskAssetCount' => $assetStatus->atRiskCount(),
            'personnelOnDutyCount' => DutyRoster::query()
                ->whereDate('shift_date', $now->toDateString())
                ->where('roster_status', 'Scheduled')
                ->where('start_time', '<=', $now->format('H:i:s'))
                ->where('end_time', '>', $now->format('H:i:s'))
                ->count(),
            'openAlerts' => AlertEvent::query()
                ->with('sensorNode')
                ->whereIn('alert_status', ['New', 'Acknowledged'])
                ->latest('triggered_at')
                ->limit(8)
                ->get(),
            'sensorHealth' => $sensorHealth,
            'sensorHealthTotal' => array_sum($sensorHealth),
            'lastReadingAt' => SensorReading::query()->latest('recorded_at')->value('recorded_at'),
            'recentAlerts' => AlertEvent::query()
                ->with('sensorNode')
                ->latest('triggered_at')
                ->limit(3)
                ->get(),
        ]);
    }
}
