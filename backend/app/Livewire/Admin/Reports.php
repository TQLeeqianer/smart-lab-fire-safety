<?php

namespace App\Livewire\Admin;

use App\Models\AlertEvent;
use App\Models\SensorNode;
use App\Services\AlertAnalytics;
use App\Services\EarlyWarningImpact;
use App\Services\ResponseTimeReport;
use Illuminate\View\View;
use Livewire\Component;

class Reports extends Component
{
    public ?string $startDate = null;

    public ?string $endDate = null;

    public ?int $nodeId = null;

    public ?string $appliedStartDate = null;

    public ?string $appliedEndDate = null;

    public ?int $appliedNodeId = null;

    public function mount(): void
    {
        $this->startDate = today(config('app.operational_timezone'))->startOfMonth()->toDateString();
        $this->endDate = today(config('app.operational_timezone'))->toDateString();
        $this->applyFilters();
    }

    public function applyFilters(): void
    {
        $this->validate([
            'startDate' => ['required', 'date'],
            'endDate' => ['required', 'date', 'after_or_equal:startDate'],
            'nodeId' => ['nullable', 'exists:sensor_nodes,id'],
        ]);
        $this->appliedStartDate = $this->startDate;
        $this->appliedEndDate = $this->endDate;
        $this->appliedNodeId = $this->nodeId;
    }

    public function resetFilters(): void
    {
        $this->startDate = today(config('app.operational_timezone'))->startOfMonth()->toDateString();
        $this->endDate = today(config('app.operational_timezone'))->toDateString();
        $this->nodeId = null;
        $this->resetValidation();
        $this->applyFilters();
    }

    public function render(EarlyWarningImpact $earlyWarning, AlertAnalytics $analytics, ResponseTimeReport $responseTimes): View
    {
        $filters = array_filter([
            'start_date' => $this->appliedStartDate,
            'end_date' => $this->appliedEndDate,
            'node_id' => $this->appliedNodeId,
        ], fn ($value) => $value !== null && $value !== '');
        $alerts = AlertEvent::query()->fromDevices()
            ->when($this->appliedNodeId, fn ($query, $nodeId) => $query->where('node_id', $nodeId))
            ->triggeredBetweenOperationalDates($this->appliedStartDate, $this->appliedEndDate);

        return view('livewire.admin.reports', [
            'totalAlerts' => (clone $alerts)->count(),
            'openAlerts' => (clone $alerts)->whereIn('alert_status', ['New', 'Acknowledged'])->count(),
            'nodeCount' => SensorNode::count(),
            'severityCounts' => (clone $alerts)->selectRaw('severity_level, count(*) as total')->groupBy('severity_level')->pluck('total', 'severity_level'),
            'nodes' => SensorNode::query()->orderBy('node_code')->get(),
            'exportParameters' => $filters,
            'earlyWarning' => $earlyWarning->summarize($this->appliedStartDate, $this->appliedEndDate, $this->appliedNodeId),
            'analytics' => $analytics->summarize($this->appliedStartDate, $this->appliedEndDate, $this->appliedNodeId),
            'responseTimes' => $responseTimes->summarize($this->appliedStartDate, $this->appliedEndDate, $this->appliedNodeId),
        ]);
    }
}
