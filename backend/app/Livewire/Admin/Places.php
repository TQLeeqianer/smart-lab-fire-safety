<?php

namespace App\Livewire\Admin;

use App\Models\Building;
use App\Services\BuildingSetupProgress;
use Illuminate\View\View;
use Livewire\Component;

class Places extends Component
{
    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user?->hasPermission('dashboard.view') || $user?->hasPermission('settings.manage'), 403);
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
