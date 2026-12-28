<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\ManagesBuildingsAndRooms;
use App\Models\AlertEvent;
use App\Models\Building;
use App\Models\MusterPoint;
use App\Models\SensorNode;
use App\Services\ActivityLogger;
use App\Services\BuildingSetupProgress;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class Places extends Component
{
    use ManagesBuildingsAndRooms;

    /** The Add building form opens here instead of sending people to another page. */
    #[Url(as: 'add', except: false)]
    public bool $addingBuilding = false;

    public ?string $successMessage = null;

    public ?string $removeError = null;

    /** Removed buildings stay out of the way: they only show when the page is opened with ?removed=1. */
    #[Url(as: 'removed', except: false)]
    public bool $showRemoved = false;

    /** The building just removed, so a wrong click can be undone on the spot. */
    public ?int $justRemovedId = null;

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user?->hasPermission('dashboard.view') || $user?->hasPermission('settings.manage'), 403);
        $this->addingBuilding = $this->addingBuilding && $user->hasPermission('settings.manage');
    }

    public function openAddBuilding(): void
    {
        $this->authorizePlaceManagement();
        $this->cancelBuildingEdit();
        $this->addingBuilding = true;
    }

    public function closeAddBuilding(): void
    {
        $this->cancelBuildingEdit();
        $this->addingBuilding = false;
    }

    public function saveBuilding(ActivityLogger $logger): void
    {
        $building = $this->storeBuilding($logger);
        // A new building has nothing in it yet, so go straight to its page where the rooms and floor plan are added.
        $this->redirectRoute('admin.buildings.twin', ['building' => $building, 'new' => 1], navigate: true);
    }

    /**
     * Takes a building off the list. An empty building is deleted; one with rooms or a floor plan is hidden
     * and can be brought back. A building that still has sensors in use or an open alert is kept, so nothing
     * keeps sending alerts for a building nobody can see.
     */
    public function removeBuilding(int $id, ActivityLogger $logger): void
    {
        $this->authorizePlaceManagement();
        $this->reset('removeError', 'successMessage', 'justRemovedId');
        $building = Building::query()->withCount(['rooms', 'floorPlans'])->findOrFail($id);
        $roomIds = $building->rooms()->pluck('id');
        $sensors = SensorNode::query()->whereIn('area_id', $roomIds)->where('node_status', '!=', 'Inactive')->count();
        $openAlerts = AlertEvent::query()->whereIn('alert_status', ['New', 'Acknowledged'])->whereHas('sensorNode', fn ($query) => $query->whereIn('area_id', $roomIds))->count();
        if ($openAlerts > 0 || $sensors > 0) {
            $this->removeError = $building->name.' still has '.($openAlerts > 0 ? $openAlerts.' open '.str('alert')->plural($openAlerts) : $sensors.' '.str('sensor')->plural($sensors).' in use').'. '.($openAlerts > 0 ? 'Close the alerts first.' : 'Remove its sensors on the building page first, so nothing keeps sending alerts for a hidden building.');

            return;
        }
        if ($building->rooms_count === 0 && $building->floor_plans_count === 0 && ! MusterPoint::query()->where('building_id', $building->id)->exists()) {
            $logger->record('building.deleted', $building, ['code' => $building->code]);
            $building->delete();
            $this->successMessage = $building->name.' deleted.';

            return;
        }
        $building->update(['status' => 'Inactive']);
        $this->justRemovedId = $building->id;
        $logger->record('building.deactivated', $building, ['code' => $building->code]);
        $this->successMessage = $building->name.' removed. Its rooms, equipment and history are kept.';
    }

    public function restoreBuilding(int $id, ActivityLogger $logger): void
    {
        $this->authorizePlaceManagement();
        $building = Building::query()->where('status', 'Inactive')->findOrFail($id);
        $building->update(['status' => 'Active']);
        $this->justRemovedId = null;
        $logger->record('building.restored', $building, ['code' => $building->code]);
        $this->successMessage = $building->name.' is back.';
    }

    public function render(BuildingSetupProgress $progress): View
    {
        $user = auth()->user();
        $buildings = Building::query()->when(! $this->showRemoved, fn ($query) => $query->where('status', '!=', 'Inactive'))->orderBy('name')->get()
            ->map(fn (Building $building) => ['building' => $building, 'progress' => $progress->for($building, $user)]);

        return view('livewire.admin.places', [
            'buildings' => $buildings,
            'canManage' => $user->hasPermission('settings.manage'),
        ]);
    }
}
