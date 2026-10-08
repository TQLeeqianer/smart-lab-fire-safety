<?php

namespace App\Livewire\Admin;

use App\Models\AlertEvent;
use App\Models\SensorNode;
use Illuminate\View\View;
use Livewire\Component;

class Reports extends Component
{
    public ?string $startDate = null;

    public ?string $endDate = null;

    public ?int $nodeId = null;

    public function mount(): void
    {
        $this->startDate = today()->startOfMonth()->toDateString();
        $this->endDate = today()->toDateString();
    }

    public function render(): View
    {
        $filters = array_filter([
            'start_date' => $this->startDate,
            'end_date' => $this->endDate,
            'node_id' => $this->nodeId,
        ], fn ($value) => $value !== null && $value !== '');
        $alerts = AlertEvent::query()
            ->when($this->nodeId, fn ($query, $nodeId) => $query->where('node_id', $nodeId))
            ->when($this->startDate, fn ($query, $date) => $query->whereDate('triggered_at', '>=', $date))
            ->when($this->endDate, fn ($query, $date) => $query->whereDate('triggered_at', '<=', $date));

        return view('livewire.admin.reports', [
            'totalAlerts' => (clone $alerts)->count(),
            'openAlerts' => (clone $alerts)->whereIn('alert_status', ['New', 'Acknowledged'])->count(),
            'nodeCount' => SensorNode::count(),
            'severityCounts' => (clone $alerts)->selectRaw('severity_level, count(*) as total')->groupBy('severity_level')->pluck('total', 'severity_level'),
            'nodes' => SensorNode::query()->orderBy('node_code')->get(),
            'exportParameters' => $filters,
        ]);
    }
}
