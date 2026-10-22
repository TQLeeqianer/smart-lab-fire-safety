<?php

namespace App\Livewire\Admin;

use App\Models\FloorPlan;
use App\Models\SafetyDrill;
use App\Support\RoomLinks;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Every safety drill with its result. Drills are planned and run from the mobile app. */
class Drills extends Component
{
    #[Url(except: 'All')]
    public string $status = 'All';

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasPermission('drill.view'), 403);
    }

    public function render(): View
    {
        $user = auth()->user();
        $drills = SafetyDrill::query()
            ->with('area')
            ->when($this->status !== 'All', fn ($query) => $query->where('status', $this->status))
            ->latest()
            ->get();
        $canOpenTwin = $user->hasPermission('dashboard.view') || $user->hasPermission('settings.manage');
        $twinAreas = $drills->pluck('area')->filter()->unique('id')
            ->filter(fn ($area) => $canOpenTwin && ($user->hasPermission('settings.manage') || FloorPlan::resolveForArea($area, $user)))
            ->pluck('id')->all();

        return view('livewire.admin.drills', [
            'drills' => $drills,
            'statuses' => [SafetyDrill::STATUS_DRAFT, SafetyDrill::STATUS_READY, SafetyDrill::STATUS_RUNNING, SafetyDrill::STATUS_COMPLETED, SafetyDrill::STATUS_CANCELLED],
            'twinAreas' => $twinAreas,
            'canReplay' => $user->hasPermission('alert.view'),
            'roomLinks' => RoomLinks::for($user),
        ]);
    }
}
