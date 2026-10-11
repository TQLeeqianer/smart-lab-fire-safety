<?php

namespace App\Livewire\Admin;

use App\Models\AlertEvent;
use App\Models\Asset;
use App\Models\Building;
use Illuminate\View\View;
use Livewire\Component;

class BuildingDigitalTwin extends Component
{
    public Building $building;

    public ?int $selectedFloorPlanId = null;

    public ?int $selectedRoomId = null;

    public ?int $selectedAssetId = null;

    public string $mode = 'live';

    public function mount(Building $building): void
    {
        $user = auth()->user();
        abort_unless($user?->hasPermission('dashboard.view') || $user?->hasPermission('settings.manage'), 403);

        $this->building = $building;
        $this->selectedFloorPlanId = $building->floorPlans()->latest()->value('id');
    }

    public function selectFloorPlan(int $id): void
    {
        $this->selectedFloorPlanId = $this->building->floorPlans()->findOrFail($id)->id;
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

    public function render(): View
    {
        $floorPlans = $this->building->floorPlans()->with('zones')->orderBy('floor_label')->orderBy('name')->get();
        $plan = $floorPlans->firstWhere('id', $this->selectedFloorPlanId) ?? $floorPlans->first();
        $rooms = $this->building->rooms()->withCount(['assets', 'sensorNodes'])->orderBy('floor')->orderBy('room_code')->get();
        $mappedRoomIds = $plan?->zones->pluck('area_id')->filter()->unique() ?? collect();
        $unmappedRooms = $rooms->whereNotIn('id', $mappedRoomIds)->values();
        $selectedRoom = $rooms->firstWhere('id', $this->selectedRoomId);
        $assets = $selectedRoom?->assets()->with(['assetType', 'sensorNode'])->orderBy('asset_name')->get() ?? collect();
        $nodes = $selectedRoom?->sensorNodes()->with('latestReading')->orderBy('node_code')->get() ?? collect();
        $alerts = AlertEvent::query()->whereIn('node_id', $nodes->pluck('id'))->whereIn('alert_status', ['New', 'Acknowledged'])->latest('triggered_at')->get();
        $selectedAsset = $assets->firstWhere('id', $this->selectedAssetId);
        $categories = $assets->groupBy(fn (Asset $asset) => $asset->assetType?->category ?? $asset->asset_type)->map->count();
        $criticalRoomIds = AlertEvent::query()
            ->whereIn('alert_status', ['New', 'Acknowledged'])
            ->whereHas('sensorNode.area', fn ($query) => $query->where('building_id', $this->building->id))
            ->with('sensorNode:id,area_id')
            ->get()->pluck('sensorNode.area_id')->filter()->unique();

        return view('livewire.admin.building-digital-twin', compact(
            'floorPlans', 'plan', 'rooms', 'mappedRoomIds', 'unmappedRooms', 'selectedRoom', 'assets', 'nodes',
            'alerts', 'selectedAsset', 'categories', 'criticalRoomIds'
        ));
    }
}
