<?php

namespace App\Livewire\Admin;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\SensorNode;
use App\Services\ActivityLogger;
use App\Services\AssetStatusService;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

class Assets extends Component
{
    public string $search = '';

    public string $status = 'All';

    public string $lab = 'All';

    public string $category = 'All';

    public bool $showDeleted = false;

    public bool $showForm = false;

    public ?int $editingId = null;

    public ?int $nodeId = null;

    public ?int $areaId = null;

    public ?int $assetTypeId = null;

    public string $assetName = '';

    public string $assetType = '';

    public string $location = '';

    public int|float $estimatedValue = 0;

    public string $assetStatus = 'Active';

    protected function rules(): array
    {
        return [
            'areaId' => ['required', 'exists:areas,id'],
            'assetTypeId' => ['required', 'exists:asset_types,id'],
            'nodeId' => ['required', Rule::exists('sensor_nodes', 'id')->where('area_id', $this->areaId)],
            'assetName' => ['required', 'max:255'],
            'estimatedValue' => ['required', 'numeric', 'min:0'],
            'assetStatus' => ['required', 'in:Active,Maintenance,Inactive'],
        ];
    }

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $asset = Asset::findOrFail($id);
        $this->editingId = $asset->id;
        $this->nodeId = $asset->node_id;
        $this->areaId = $asset->area_id;
        $this->assetTypeId = $asset->asset_type_id;
        $this->assetName = $asset->asset_name;
        $this->assetType = $asset->asset_type;
        $this->location = $asset->location;
        $this->estimatedValue = $asset->estimated_value;
        $this->assetStatus = $asset->asset_status;
        $this->showForm = true;
    }

    public function save(ActivityLogger $activityLogger): void
    {
        $data = $this->validate();
        $area = Area::query()->findOrFail($data['areaId']);
        $type = AssetType::query()->findOrFail($data['assetTypeId']);
        $existing = $this->editingId ? Asset::query()->findOrFail($this->editingId) : null;
        $before = $existing?->only(['area_id', 'asset_type_id', 'node_id', 'floor_plan_zone_id', 'map_x', 'map_y', 'asset_name', 'estimated_value', 'asset_status']);
        $areaChanged = $existing && $existing->area_id !== $area->id;
        $attributes = [
            'node_id' => $data['nodeId'],
            'area_id' => $area->id,
            'asset_type_id' => $type->id,
            'asset_name' => $data['assetName'],
            'asset_type' => $type->name,
            'location' => $area->name,
            'estimated_value' => $data['estimatedValue'],
            'asset_status' => $data['assetStatus'],
        ];
        if ($areaChanged) {
            $attributes += ['floor_plan_zone_id' => null, 'map_x' => null, 'map_y' => null];
        }
        $asset = $this->editingId
            ? tap($existing)->update($attributes)
            : Asset::query()->create($attributes);
        $activityLogger->record($this->editingId ? 'asset.updated' : 'asset.created', $asset, ['area_id' => $asset->area_id, 'before' => $before, 'after' => $asset->only(['area_id', 'asset_type_id', 'node_id', 'floor_plan_zone_id', 'map_x', 'map_y', 'asset_name', 'estimated_value', 'asset_status'])]);
        $this->resetForm();
        $this->showForm = false;
    }

    public function delete(int $id, ActivityLogger $activityLogger): void
    {
        $asset = Asset::query()->findOrFail($id);
        $activityLogger->record('asset.deleted', $asset, ['area_id' => $asset->area_id, 'before' => $asset->only(['area_id', 'asset_type_id', 'node_id', 'floor_plan_zone_id', 'map_x', 'map_y', 'asset_name', 'estimated_value', 'asset_status'])]);
        $asset->delete();
    }

    public function restore(int $id, ActivityLogger $activityLogger): void
    {
        $asset = Asset::onlyTrashed()->findOrFail($id);
        $asset->restore();
        $activityLogger->record('asset.restored', $asset, ['asset_name' => $asset->asset_name]);
    }

    public function render(AssetStatusService $assetStatus): View
    {
        $visibleAssets = Asset::withTrashed()->with(['sensorNode.alerts' => fn ($query) => $query->whereIn('alert_status', ['New', 'Acknowledged'])])
            ->when(! $this->showDeleted, fn ($q) => $q->whereNull('deleted_at'))
            ->when($this->search !== '', fn ($q) => $q->where(fn ($a) => $a->where('asset_name', 'like', "%{$this->search}%")->orWhere('location', 'like', "%{$this->search}%")))
            ->when($this->lab !== 'All', fn ($q) => $q->where('location', $this->lab))
            ->when($this->category !== 'All', fn ($q) => $q->where('asset_type', $this->category))
            ->orderBy('location')->orderBy('asset_type')->orderBy('asset_name')->get()
            ->each(fn (Asset $asset) => $asset->setAttribute('display_status', $assetStatus->displayStatus($asset)));

        if ($this->status !== 'All') {
            $visibleAssets = $visibleAssets->where('display_status', $this->status)->values();
        }

        return view('livewire.admin.assets', [
            'assets' => $visibleAssets,
            'nodes' => SensorNode::when($this->areaId, fn ($query) => $query->where('area_id', $this->areaId))->orderBy('node_code')->get(),
            'areas' => Area::query()->where('status', '!=', 'Inactive')->orderBy('name')->get(),
            'assetTypes' => AssetType::query()->where('is_active', true)->orderBy('category')->orderBy('name')->get(),
            'labs' => Asset::query()->select('location')->distinct()->orderBy('location')->pluck('location'),
            'categories' => Asset::query()->select('asset_type')->distinct()->orderBy('asset_type')->pluck('asset_type'),
            'labSummaries' => Asset::query()->selectRaw('location, COUNT(*) as total')->groupBy('location')->orderBy('location')->get(),
            'assetCount' => Asset::query()->count(),
            'atRiskAssetCount' => $assetStatus->atRiskCount(),
        ]);
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'nodeId', 'areaId', 'assetTypeId', 'assetName', 'assetType', 'location');
        $this->estimatedValue = 0;
        $this->assetStatus = 'Active';
        $this->resetValidation();
    }
}
