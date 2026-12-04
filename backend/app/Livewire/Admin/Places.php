<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\ManagesBuildingsAndRooms;
use App\Models\Building;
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

    public function render(BuildingSetupProgress $progress): View
    {
        $user = auth()->user();
        $buildings = Building::query()->orderBy('name')->get()
            ->map(fn (Building $building) => ['building' => $building, 'progress' => $progress->for($building, $user)]);

        return view('livewire.admin.places', [
            'buildings' => $buildings,
            'canManage' => $user->hasPermission('settings.manage'),
        ]);
    }
}
