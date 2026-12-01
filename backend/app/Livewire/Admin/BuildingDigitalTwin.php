<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\ManagesBuildingsAndRooms;
use App\Models\AlertEvent;
use App\Models\Asset;
use App\Models\Building;
use App\Services\ActivityLogger;
use App\Services\BuildingSetupProgress;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class BuildingDigitalTwin extends Component
{
    use ManagesBuildingsAndRooms;

    public Building $building;

    public ?int $selectedFloorPlanId = null;

    public ?int $selectedRoomId = null;

    public ?int $selectedAssetId = null;

    public string $mode = 'live';

    /** Set when the user arrives straight after creating the building. */
    #[Url(as: 'new', except: false)]
    public bool $justCreated = false;

    public bool $editingBuilding = false;

    public ?string $successMessage = null;

    public function mount(Building $building): void
    {
        $user = auth()->user();
        abort_unless($user?->hasPermission('dashboard.view') || $user?->hasPermission('settings.manage'), 403);

        $this->building = $building;
        $this->selectedFloorPlanId = $building->floorPlans()->visibleTo($user)->latest()->value('id');
        $this->areaFloor = $building->floorPlans()->whereNull('area_id')->orderBy('floor_label')->value('floor_label') ?? 'Ground';
    }

    protected function scopedBuildingId(): ?int
    {
        return $this->building->id;
    }

    public function startEditingBuilding(): void
    {
        $this->editBuilding($this->building->id);
        $this->editingBuilding = true;
    }

    public function stopEditingBuilding(): void
    {
        $this->cancelBuildingEdit();
        $this->editingBuilding = false;
    }

    public function saveBuilding(ActivityLogger $logger): void
    {
        $this->buildingEditId = $this->building->id;
        $this->building = $this->storeBuilding($logger);
        $this->editingBuilding = false;
    }

    public function saveArea(ActivityLogger $logger): void
    {
        $room = $this->storeArea($logger);
        $this->justCreated = false;
        $this->selectedRoomId = $room->id;
    }

    public function selectFloorPlan(int $id): void
    {
        $this->selectedFloorPlanId = $this->building->floorPlans()->visibleTo(auth()->user())->findOrFail($id)->id;
        $this->selectedRoomId = null;
        $this->selectedAssetId = null;
    }

    public function selectRoom(int $id): void
    {
        $this->selectedRoomId = $this->building->rooms()->findOrFail($id)->id;
        $this->selectedAssetId = null;
    }

    public function selectAsset(int $id): void
    {
        $asset = Asset::query()->whereHas('area', fn ($query) => $query->where('building_id', $this->building->id))->findOrFail($id);
        $this->selectedAssetId = $asset->id;
        $this->selectedRoomId = $asset->area_id;
    }

    public function setMode(string $mode): void
    {
        $this->mode = in_array($mode, ['live', 'assets', 'risk'], true) ? $mode : 'live';
    }

    public function render(BuildingSetupProgress $setupProgress): View
    {
        $floorPlans = $this->building->floorPlans()->visibleTo(auth()->user())->with('zones')->orderBy('floor_label')->orderBy('name')->get();
        $plan = $floorPlans->firstWhere('id', $this->selectedFloorPlanId) ?? $floorPlans->first();
        $rooms = $this->building->rooms()->withCount(['assets', 'sensorNodes'])->orderBy('floor')->orderBy('room_code')->get();
        $roomBoundaryZones = $plan?->zones->where('geometry_role', 'RoomBoundary') ?? collect();
        $displayZones = $roomBoundaryZones->isNotEmpty() ? $roomBoundaryZones : ($plan?->zones ?? collect());
        $mappedRoomIds = $displayZones->pluck('area_id')->filter()->unique();
        $threeDReadyRoomIds = $roomBoundaryZones->pluck('area_id')->filter()->unique();
        $unmappedRooms = $rooms->whereNotIn('id', $mappedRoomIds)->values();
        $selectedRoom = $rooms->firstWhere('id', $this->selectedRoomId);
        $assets = $selectedRoom?->assets()->with(['assetType', 'sensorNode'])->orderBy('asset_name')->get() ?? collect();
        $nodes = $selectedRoom?->sensorNodes()->with('latestReading')->orderBy('node_code')->get() ?? collect();
        $alerts = AlertEvent::query()->whereIn('node_id', $nodes->pluck('id'))->whereIn('alert_status', ['New', 'Acknowledged'])->mostUrgentFirst()->get();
        $selectedAsset = $assets->firstWhere('id', $this->selectedAssetId);
        $categories = $assets->groupBy(fn (Asset $asset) => $asset->assetType?->category ?? $asset->asset_type)->map->count();
        $criticalRoomIds = AlertEvent::query()
            ->whereIn('alert_status', ['New', 'Acknowledged'])
            ->whereHas('sensorNode.area', fn ($query) => $query->where('building_id', $this->building->id))
            ->with('sensorNode:id,area_id')
            ->get()->pluck('sensorNode.area_id')->filter()->unique();
        $canManage = auth()->user()?->hasPermission('settings.manage') ?? false;
        $setup = $setupProgress->for($this->building, auth()->user());
        $setupMappedRoomIds = collect($setup['roomList'])->where('mapped', true)->map(fn (array $row) => $row['room']->id)->values();

        return view('livewire.admin.building-digital-twin', compact(
            'floorPlans', 'plan', 'rooms', 'mappedRoomIds', 'unmappedRooms', 'selectedRoom', 'assets', 'nodes',
            'alerts', 'selectedAsset', 'categories', 'criticalRoomIds', 'threeDReadyRoomIds', 'canManage', 'displayZones', 'setup', 'setupMappedRoomIds'
        ));
    }
}
