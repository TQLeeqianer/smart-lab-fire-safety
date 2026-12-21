<?php

namespace App\Livewire\Admin;

use App\Models\Area;
use App\Models\Building;
use App\Models\SensorNode;
use App\Models\SystemSetting;
use App\Services\ActivityLogger;
use App\Services\SensorFailureForecast;
use App\Services\SensorHealthService;
use App\Services\SensorPolicyService;
use App\Services\SensorReadingCheck;
use App\Support\RoomLinks;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class SensorNodes extends Component
{
    public string $nodeCode = '';

    public string $location = '';

    public ?int $buildingId = null;

    public string $roomSearch = '';

    public string $firmwareVersion = '';

    public string $calibratedAt = '';

    public ?int $areaId = null;

    public int|float $temperatureThreshold = 45;

    public int|float $smokeThreshold = 450;

    public bool $flameThreshold = true;

    public bool $useGlobalThresholds = true;

    public string $nodeStatus = 'Active';

    public ?int $editingId = null;

    public bool $showForm = false;

    #[Url(except: '')]
    public string $search = '';

    public ?string $generatedDeviceKey = null;

    public bool $showDeleted = false;

    /** The system-wide alarm levels, edited here beside the sensors that use them. */
    public int|float $globalTemperature = 45;

    public int|string $globalSmoke = 450;

    public bool $globalFlame = true;

    public bool $editingGlobal = false;

    public ?string $levelsMessage = null;

    public function mount(): void
    {
        $global = $this->globalThresholds();
        $this->globalTemperature = $global['temperature_threshold'];
        $this->globalSmoke = $global['smoke_threshold'];
        $this->globalFlame = $global['flame_threshold'];
    }

    public function saveGlobalLevels(ActivityLogger $activityLogger): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        $data = $this->validate([
            'globalTemperature' => ['required', 'numeric', 'gt:0', 'lte:125'],
            'globalSmoke' => ['required', 'integer', 'min:0', 'max:4095'],
            'globalFlame' => ['required', 'boolean'],
        ], [], ['globalTemperature' => 'temperature', 'globalSmoke' => 'smoke level']);
        $setting = SystemSetting::putValue('sensor_thresholds', [
            'temperature_threshold' => (float) $data['globalTemperature'],
            'smoke_threshold' => (int) $data['globalSmoke'],
            'flame_threshold' => (bool) $data['globalFlame'],
        ], updatedBy: auth()->id());
        $activityLogger->record('settings.sensor_thresholds_updated', $setting);
        $this->editingGlobal = false;
        $own = SensorNode::query()->where('use_global_thresholds', false)->where('node_status', '!=', 'Inactive')->count();
        $this->levelsMessage = 'System-wide alarm levels saved.'.($own ? " {$own} ".str('sensor')->plural($own).' with '.($own === 1 ? 'its' : 'their').' own levels did not change.' : '');
    }

    /** Puts a sensor back on the system-wide alarm levels. */
    public function followGlobal(int $id, ActivityLogger $activityLogger): void
    {
        abort_unless(auth()->user()?->hasPermission('sensor.manage'), 403);
        $node = SensorNode::query()->findOrFail($id);
        $before = $node->only(['temperature_threshold', 'smoke_threshold', 'use_global_thresholds']);
        $node->update(['use_global_thresholds' => true]);
        $activityLogger->record('sensor_node.thresholds_changed', $node, ['node_code' => $node->node_code, 'before' => $before, 'after' => ['use_global_thresholds' => true]]);
        $this->levelsMessage = $node->node_code.' now uses the system-wide alarm levels.';
    }

    protected function rules(): array
    {
        return [
            'nodeCode' => ['required', 'string', 'max:100', 'unique:sensor_nodes,node_code,'.$this->editingId],
            'buildingId' => ['nullable', 'integer', 'exists:buildings,id'],
            'areaId' => ['required', 'integer', Rule::exists('areas', 'id')->when($this->buildingId, fn ($rule) => $rule->where('building_id', $this->buildingId))],
            'location' => ['nullable', 'string', 'max:255'],
            'firmwareVersion' => ['nullable', 'string', 'max:80'],
            'calibratedAt' => ['nullable', 'date'],
            'temperatureThreshold' => ['required', 'numeric', 'gt:0', 'lte:125'],
            'smokeThreshold' => ['required', 'integer', 'min:0', 'max:4095'],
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
        $this->buildingId = $node->area?->building_id;
        $this->firmwareVersion = $node->firmware_version ?? '';
        $this->calibratedAt = $node->calibrated_at?->toDateString() ?? '';
        $this->temperatureThreshold = $node->temperature_threshold;
        $this->smokeThreshold = $node->smoke_threshold;
        $this->flameThreshold = $node->flame_threshold;
        $this->useGlobalThresholds = $node->use_global_thresholds;
        $this->nodeStatus = $node->node_status;
        $this->showForm = true;
    }

    public function updatedUseGlobalThresholds(bool $value): void
    {
        if (! $value && ! $this->editingId) {
            $global = $this->globalThresholds();
            $this->temperatureThreshold = $global['temperature_threshold'];
            $this->smokeThreshold = $global['smoke_threshold'];
            $this->flameThreshold = $global['flame_threshold'];
        }
    }

    /** @return array{temperature_threshold: float, smoke_threshold: int, flame_threshold: bool} */
    private function globalThresholds(): array
    {
        $global = SystemSetting::settingValue('sensor_thresholds', []);

        return [
            'temperature_threshold' => (float) ($global['temperature_threshold'] ?? 45),
            'smoke_threshold' => (int) ($global['smoke_threshold'] ?? 450),
            'flame_threshold' => (bool) ($global['flame_threshold'] ?? true),
        ];
    }

    public function updatedBuildingId(): void
    {
        $this->areaId = null;
        $this->roomSearch = '';
    }

    public function save(ActivityLogger $activityLogger): void
    {
        $data = $this->validate();
        $area = Area::query()->findOrFail($data['areaId']);
        $deviceKey = null;
        $attributes = [
            'node_code' => $data['nodeCode'],
            'area_id' => $area->id,
            'location' => trim($data['location'] ?? '') ?: $area->name,
            'firmware_version' => trim($data['firmwareVersion'] ?? '') ?: null,
            'calibrated_at' => $data['calibratedAt'] ?: null,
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

    /** Takes a deactivated sensor off the list. Its readings and alerts are kept and it can be brought back. */
    public function delete(int $id, ActivityLogger $activityLogger): void
    {
        $node = SensorNode::query()->findOrFail($id);
        abort_unless($node->node_status === 'Inactive', 422, 'Deactivate the sensor before removing it.');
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
            ->with(['area:id,name', 'latestReading'])
            ->when(! $this->showDeleted, fn ($query) => $query->whereNull('deleted_at'))
            ->when($this->search !== '', fn ($query) => $query->where(fn ($nodes) => $nodes
                ->where('node_code', 'like', "%{$this->search}%")
                ->orWhere('location', 'like', "%{$this->search}%")))
            ->latest()
            ->get()
            ->each(function (SensorNode $node) use ($sensorHealth): void {
                $node->setAttribute('connectivity_status', $sensorHealth->status($node));
                $node->setAttribute('alarm_levels', app(SensorPolicyService::class)->thresholds($node));
            });

        return view('livewire.admin.sensor-nodes', [
            'roomLinks' => RoomLinks::for(auth()->user()),
            'nodes' => $nodes,
            'forecast' => app(SensorFailureForecast::class)->atRisk(),
            'readingProblems' => app(SensorReadingCheck::class)->problems(),
            'uncheckedNodes' => app(SensorReadingCheck::class)->unchecked(),
            // Offline or never reported: the health forecast only covers sensors that are online.
            'silentNodes' => SensorNode::query()->where('node_status', '!=', 'Inactive')->with('latestReading')->orderBy('node_code')->get()
                ->filter(fn (SensorNode $node) => $sensorHealth->status($node) !== 'Online')->values(),
            'globalThresholds' => $this->globalThresholds(),
            'canEditGlobal' => auth()->user()?->hasPermission('settings.manage') ?? false,
            'ownLevelNodes' => $nodes->filter(fn (SensorNode $node) => ! $node->trashed() && ! $node->use_global_thresholds && $node->node_status !== 'Inactive')->values(),
            'buildings' => Building::query()->where('status', '!=', 'Inactive')->orWhereNull('status')->orderBy('name')->get(),
            'areas' => Area::query()
                ->when($this->buildingId, fn ($query, $id) => $query->where('building_id', $id))
                ->when($this->roomSearch !== '', fn ($query) => $query->where(fn ($rooms) => $rooms->where('name', 'like', "%{$this->roomSearch}%")->orWhere('room_code', 'like', "%{$this->roomSearch}%")))
                ->where('status', '!=', 'Inactive')->orderBy('name')->limit(50)->get(),
            'removedNodeCount' => SensorNode::onlyTrashed()->count(),
            'activeNodeCount' => SensorNode::query()->where('node_status', 'Active')->count(),
            'maintenanceNodeCount' => SensorNode::query()->where('node_status', 'Warning')->count(),
            'onlineNodeCount' => $nodes->where('connectivity_status', 'Online')->count(),
            'monitoringNodeCount' => $nodes->whereNotIn('connectivity_status', ['Inactive'])->count(),
        ]);
    }

    private function resetForm(): void
    {
        $this->reset('nodeCode', 'location', 'buildingId', 'roomSearch', 'areaId', 'firmwareVersion', 'calibratedAt', 'editingId', 'generatedDeviceKey');
        $this->temperatureThreshold = 45;
        $this->smokeThreshold = 450;
        $this->flameThreshold = true;
        $this->useGlobalThresholds = true;
        $this->nodeStatus = 'Active';
        $this->resetValidation();
    }
}
