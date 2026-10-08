<?php

namespace App\Livewire\Admin;

use App\Models\Area;
use App\Models\SensorNode;
use App\Services\ActivityLogger;
use App\Services\SensorHealthService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Component;

class SensorNodes extends Component
{
    public string $nodeCode = '';

    public string $location = '';

    public ?int $areaId = null;

    public int|float $temperatureThreshold = 45;

    public int|float $smokeThreshold = 450;

    public bool $flameThreshold = true;

    public bool $useGlobalThresholds = true;

    public string $nodeStatus = 'Active';

    public ?int $editingId = null;

    public bool $showForm = false;

    public string $search = '';

    public ?string $generatedDeviceKey = null;

    public bool $showDeleted = false;

    protected function rules(): array
    {
        return [
            'nodeCode' => ['required', 'string', 'max:100', 'unique:sensor_nodes,node_code,'.$this->editingId],
            'areaId' => ['required', 'integer', 'exists:areas,id'],
            'temperatureThreshold' => ['required', 'numeric', 'gt:0'],
            'smokeThreshold' => ['required', 'integer', 'min:0'],
            'flameThreshold' => ['required', 'boolean'],
            'nodeStatus' => ['required', 'in:Active,Warning,Inactive'],
        ];
    }

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $node = SensorNode::query()->findOrFail($id);
        $this->editingId = $node->id;
        $this->nodeCode = $node->node_code;
        $this->location = $node->location;
        $this->areaId = $node->area_id;
        $this->temperatureThreshold = $node->temperature_threshold;
        $this->smokeThreshold = $node->smoke_threshold;
        $this->flameThreshold = $node->flame_threshold;
        $this->useGlobalThresholds = $node->use_global_thresholds;
        $this->nodeStatus = $node->node_status;
        $this->showForm = true;
    }

    public function save(ActivityLogger $activityLogger): void
    {
        $data = $this->validate();
        $area = Area::query()->findOrFail($data['areaId']);
        $deviceKey = null;
        $attributes = [
            'node_code' => $data['nodeCode'],
            'area_id' => $area->id,
            'location' => $area->name,
            'temperature_threshold' => $data['temperatureThreshold'],
            'smoke_threshold' => $data['smokeThreshold'],
            'flame_threshold' => $data['flameThreshold'],
            'use_global_thresholds' => $this->useGlobalThresholds,
            'node_status' => $data['nodeStatus'],
        ];

        if ($this->editingId) {
            $node = SensorNode::query()->findOrFail($this->editingId);
            $before = $node->only(['area_id', 'floor_plan_zone_id', 'map_x', 'map_y', 'node_code', 'node_status']);
            if ($node->area_id !== $area->id) {
                $attributes += ['floor_plan_zone_id' => null, 'map_x' => null, 'map_y' => null];
            }
            $node->update($attributes);
        } else {
            $before = null;
            $deviceKey = Str::random(40);
            $node = SensorNode::query()->create([
                ...$attributes,
                'device_key_hash' => Hash::make($deviceKey),
            ]);
        }
        $activityLogger->record($this->editingId ? 'sensor_node.updated' : 'sensor_node.created', $node, ['area_id' => $node->area_id, 'before' => $before, 'after' => $node->only(['area_id', 'floor_plan_zone_id', 'map_x', 'map_y', 'node_code', 'node_status'])]);

        $this->resetForm();
        $this->generatedDeviceKey = $deviceKey;
        $this->showForm = false;
    }

    public function deactivate(int $id, ActivityLogger $activityLogger): void
    {
        $node = SensorNode::query()->findOrFail($id);
        $node->update(['node_status' => 'Inactive']);
        $activityLogger->record('sensor_node.deactivated', $node, ['node_code' => $node->node_code]);
    }

    public function delete(int $id, ActivityLogger $activityLogger): void
    {
        $node = SensorNode::query()->findOrFail($id);
        $activityLogger->record('sensor_node.deleted', $node, ['node_code' => $node->node_code]);
        $node->delete();
    }

    public function restore(int $id, ActivityLogger $activityLogger): void
    {
        $node = SensorNode::onlyTrashed()->findOrFail($id);
        $node->restore();
        $activityLogger->record('sensor_node.restored', $node, ['node_code' => $node->node_code]);
    }

    public function rotateDeviceKey(int $id, ActivityLogger $activityLogger): void
    {
        $this->generatedDeviceKey = Str::random(40);
        $node = SensorNode::query()->findOrFail($id);
        $node->update(['device_key_hash' => Hash::make($this->generatedDeviceKey)]);
        $activityLogger->record('sensor_node.device_key_rotated', $node);
    }

    public function render(): View
    {
        $sensorHealth = app(SensorHealthService::class);
        $nodes = SensorNode::withTrashed()
            ->with(['readings' => fn ($query) => $query->latest('recorded_at')])
            ->when(! $this->showDeleted, fn ($query) => $query->whereNull('deleted_at'))
            ->when($this->search !== '', fn ($query) => $query->where(fn ($nodes) => $nodes
                ->where('node_code', 'like', "%{$this->search}%")
                ->orWhere('location', 'like', "%{$this->search}%")))
            ->latest()
            ->get()
            ->each(function (SensorNode $node) use ($sensorHealth): void {
                $node->setAttribute('connectivity_status', $sensorHealth->status($node));
            });

        return view('livewire.admin.sensor-nodes', [
            'nodes' => $nodes,
            'areas' => Area::query()->where('status', '!=', 'Inactive')->orderBy('name')->get(),
            'activeNodeCount' => SensorNode::query()->where('node_status', 'Active')->count(),
            'maintenanceNodeCount' => SensorNode::query()->where('node_status', 'Warning')->count(),
            'onlineNodeCount' => $nodes->where('connectivity_status', 'Online')->count(),
            'monitoringNodeCount' => $nodes->whereNotIn('connectivity_status', ['Inactive'])->count(),
        ]);
    }

    private function resetForm(): void
    {
        $this->reset('nodeCode', 'location', 'areaId', 'editingId', 'generatedDeviceKey');
        $this->temperatureThreshold = 45;
        $this->smokeThreshold = 450;
        $this->flameThreshold = true;
        $this->useGlobalThresholds = true;
        $this->nodeStatus = 'Active';
        $this->resetValidation();
    }
}
