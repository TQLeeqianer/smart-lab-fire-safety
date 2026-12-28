<?php

namespace App\Livewire\Admin;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\SensorNode;
use App\Services\ActivityLogger;
use App\Services\AssetStatusService;
use App\Services\ChemicalStorage;
use App\Support\RoomLinks;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class Assets extends Component
{
    #[Url(except: '')]
    public string $search = '';

    public string $status = 'All';

    public string $lab = 'All';

    public ?int $buildingId = null;

    public ?int $roomId = null;

    public string $category = 'All';

    /** Shown after a save that put chemicals together that must be kept apart. */
    public ?string $storageWarning = null;

    public string $assetCategory = '';

    public string $viewMode = 'table';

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

    /** What a cabinet or store holds, e.g. "Ethanol 4 L, Acetone 2 L": read to the fire brigade. */
    public string $contents = '';

    /** Bought on, for the insurance claim. */
    public ?string $purchaseDate = null;

    protected function rules(): array
    {
        return [
            'buildingId' => ['required', 'exists:buildings,id'],
            'areaId' => ['required', Rule::exists('areas', 'id')->where('building_id', $this->buildingId)],
            'assetCategory' => ['required', 'string', 'max:255'],
            'assetTypeId' => ['required', Rule::exists('asset_types', 'id')->where('category', $this->assetCategory)],
            'nodeId' => ['required', Rule::exists('sensor_nodes', 'id')->where('area_id', $this->areaId)],
            'assetName' => ['required', 'max:255'],
            'estimatedValue' => ['required', 'numeric', 'min:0'],
            'assetStatus' => ['required', 'in:Active,Maintenance,Inactive'],
            'contents' => ['nullable', 'string', 'max:500'],
            'purchaseDate' => ['nullable', 'date', 'before_or_equal:today'],
        ];
    }

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function updatedBuildingId(): void
    {
        $this->roomId = null;
        $this->areaId = null;
        $this->nodeId = null;
    }

    public function updatedAreaId(): void
    {
        // The item is watched by its room's sensor, so pick it instead of asking; it can still be changed.
        $this->nodeId = $this->areaId ? SensorNode::query()->where('area_id', $this->areaId)->where('node_status', '!=', 'Inactive')->orderBy('node_code')->value('id') : null;
    }

    public function updatedAssetCategory(): void
    {
        $this->assetTypeId = null;
    }

    public function updatedViewMode(string $mode): void
    {
        if (! in_array($mode, ['table', 'tree'], true)) {
            $this->viewMode = 'table';
        }
    }

    public function edit(int $id): void
    {
        $asset = Asset::findOrFail($id);
        $this->editingId = $asset->id;
        $this->buildingId = $asset->area?->building_id;
        $this->nodeId = $asset->node_id;
        $this->areaId = $asset->area_id;
        $this->assetTypeId = $asset->asset_type_id;
        $this->assetCategory = $asset->assetType?->category ?? '';
        $this->assetName = $asset->asset_name;
        $this->assetType = $asset->asset_type;
        $this->location = $asset->location;
        $this->estimatedValue = $asset->estimated_value;
        $this->assetStatus = $asset->asset_status;
        $this->contents = (string) $asset->contents;
        $this->purchaseDate = $asset->purchase_date?->toDateString();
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
            'asset_code' => $existing?->asset_code ?? Asset::nextCodeFor($type),
            'asset_name' => $data['assetName'],
            'asset_type' => $type->name,
            'location' => $area->name,
            'estimated_value' => $data['estimatedValue'],
            'asset_status' => $data['assetStatus'],
            'contents' => trim((string) $data['contents']) ?: null,
            'purchase_date' => $data['purchaseDate'] ?: null,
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
        $clashes = app(ChemicalStorage::class)->clashesWith($asset);
        $this->storageWarning = $clashes === [] ? null : 'Saved. '.collect($clashes)->map(fn (array $clash) => $clash['a']->asset_name.' and '.$clash['b']->asset_name.' are both in '.$area->name.'. '.$clash['why'].' '.$clash['fix'])->join(' ');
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
        $visibleAssets = Asset::withTrashed()->inUse()->with(['area', 'assetType', 'floorPlanZone', 'sensorNode.alerts' => fn ($query) => $query->whereIn('alert_status', ['New', 'Acknowledged'])])
            ->when(! $this->showDeleted, fn ($q) => $q->whereNull('deleted_at'))
            ->when($this->search !== '', fn ($q) => $q->where(fn ($a) => $a->where('asset_name', 'like', "%{$this->search}%")->orWhere('location', 'like', "%{$this->search}%")))
            ->when($this->buildingId, fn ($q, $id) => $q->whereHas('area', fn ($room) => $room->where('building_id', $id)))
            ->when($this->roomId, fn ($q, $id) => $q->where('area_id', $id))
            ->when($this->lab !== 'All', fn ($q) => $q->where('location', $this->lab))
            ->when($this->category !== 'All', fn ($q) => $q->where(function ($query): void {
                $query->whereHas('assetType', fn ($type) => $type->where('category', $this->category))
                    ->orWhere(fn ($legacy) => $legacy->whereNull('asset_type_id')->where('asset_type', $this->category));
            }))
            ->when($this->assetTypeId, fn ($q, $id) => $q->where('asset_type_id', $id))
            ->orderBy('location')->orderBy('asset_type')->orderBy('asset_name')->get()
            ->each(fn (Asset $asset) => $asset->setAttribute('display_status', $assetStatus->displayStatus($asset)));

        if ($this->status !== 'All') {
            $visibleAssets = $visibleAssets->where('display_status', $this->status)->values();
        }

        $buildings = Building::query()->inUse()->withCount('rooms')->orderBy('name')->get();
        $buildingNames = $buildings->pluck('name', 'id');
        $visibleAssets->each(fn (Asset $asset) => $asset->setAttribute('building_name', $buildingNames->get($asset->area?->building_id, 'Unassigned')));

        return view('livewire.admin.assets', [
            'storageClashes' => app(ChemicalStorage::class)->rooms()->when($this->buildingId, fn ($rooms, $id) => $rooms->where('room.building_id', $id))->values(),
            'roomLinks' => RoomLinks::for(auth()->user()),
            'assets' => $visibleAssets,
            'nodes' => SensorNode::when($this->areaId, fn ($query) => $query->where('area_id', $this->areaId))->orderBy('node_code')->get(),
            'buildings' => $buildings,
            'areas' => Area::query()->inUse()->when($this->buildingId, fn ($query, $id) => $query->where('building_id', $id))->where('status', '!=', 'Inactive')->orderBy('name')->get(),
            'assetTypes' => AssetType::query()->where('is_active', true)->orderBy('category')->orderBy('name')->get(),
            'formAssetTypes' => AssetType::query()->where('is_active', true)->when($this->assetCategory !== '', fn ($query) => $query->where('category', $this->assetCategory))->orderBy('name')->get(),
            'taxonomyGroups' => $visibleAssets->groupBy(fn (Asset $asset) => $asset->assetType?->category ?? $asset->asset_type)->map(fn ($categoryAssets) => $categoryAssets->groupBy(fn (Asset $asset) => $asset->assetType?->name ?? $asset->asset_type)),
            'labs' => Asset::query()->inUse()->select('location')->distinct()->orderBy('location')->pluck('location'),
            'categories' => AssetType::query()->where('is_active', true)->select('category')->distinct()->orderBy('category')->pluck('category'),
            'labSummaries' => Asset::query()->inUse()->selectRaw('location, COUNT(*) as total')->groupBy('location')->orderBy('location')->get(),
            'assetCount' => Asset::query()->inUse()->count(),
            'removedAssetCount' => Asset::onlyTrashed()->inUse()->count(),
            'atRiskAssetCount' => $assetStatus->atRiskCount(),
        ]);
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'nodeId', 'areaId', 'assetTypeId', 'assetCategory', 'assetName', 'assetType', 'location', 'contents', 'purchaseDate');
        $this->estimatedValue = 0;
        $this->assetStatus = 'Active';
        $this->resetValidation();
    }
}
