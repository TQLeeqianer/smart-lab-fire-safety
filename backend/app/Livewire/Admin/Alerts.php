<?php

namespace App\Livewire\Admin;

use App\Models\AlertEvent;
use App\Models\SensorNode;
use App\Services\AlertLifecycleService;
use Illuminate\View\View;
use Livewire\Component;

class Alerts extends Component
{
    public string $status = 'All';

    public string $severity = 'All';

    public ?int $nodeId = null;

    public ?int $selectedAlertId = null;

    public string $resolutionRemarks = '';

    public string $incidentRemarks = '';

    public ?string $successMessage = null;

    public function mount(): void
    {
        $this->selectedAlertId = null;
        $this->incidentRemarks = '';
    }

    public function selectAlert(int $id): void
    {
        $this->selectedAlertId = $id;
        $this->incidentRemarks = (string) (AlertEvent::query()->findOrFail($id)
            ->acknowledgements()->latest('acknowledged_at')->value('remarks') ?? '');
        $this->successMessage = null;
    }

    public function acknowledge(int $id, AlertLifecycleService $lifecycle): void
    {
        $lifecycle->acknowledge(AlertEvent::query()->findOrFail($id), auth()->user(), $this->incidentRemarks ?: null);
        $this->successMessage = 'Alert acknowledged and remarks recorded.';
    }

    public function updateRemarks(int $id, AlertLifecycleService $lifecycle): void
    {
        $this->validate(['incidentRemarks' => ['required', 'string', 'max:2000']]);
        $lifecycle->updateRemarks(AlertEvent::query()->findOrFail($id), auth()->user(), $this->incidentRemarks);
        $this->successMessage = 'Incident remarks updated.';
    }

    public function resolve(int $id, string $resolutionType, AlertLifecycleService $lifecycle): void
    {
        $lifecycle->resolve(AlertEvent::query()->findOrFail($id), auth()->user(), $resolutionType, $this->resolutionRemarks ?: null);
        $this->resolutionRemarks = '';
        $this->successMessage = 'Alert marked as '.$resolutionType.'.';
    }

    public function render(): View
    {
        $alerts = AlertEvent::query()
            ->with(['sensorNode.area.floorPlans', 'triggerReading', 'resolver', 'assetSnapshots', 'acknowledgements'])
            ->when($this->status !== 'All', fn ($query) => $query->where('alert_status', $this->status))
            ->when($this->severity !== 'All', fn ($query) => $query->where('severity_level', $this->severity))
            ->when($this->nodeId, fn ($query, $nodeId) => $query->where('node_id', $nodeId))
            ->latest('triggered_at')
            ->get();

        $selectedAlert = $alerts->firstWhere('id', $this->selectedAlertId);

        return view('livewire.admin.alerts', [
            'alerts' => $alerts,
            'selectedAlert' => $selectedAlert,
            'nodes' => SensorNode::query()->orderBy('node_code')->get(),
        ]);
    }
}
