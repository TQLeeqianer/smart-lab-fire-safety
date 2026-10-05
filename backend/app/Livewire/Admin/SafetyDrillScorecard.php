<?php

namespace App\Livewire\Admin;

use App\Models\SafetyDrill;
use Illuminate\View\View;
use Livewire\Component;

class SafetyDrillScorecard extends Component
{
    public SafetyDrill $drill;

    public function mount(SafetyDrill $drill): void
    {
        abort_unless(auth()->user()?->hasPermission('drill.view'), 403);
        abort_unless($drill->scorecard_snapshot !== null, 404);
        $this->drill = $drill;
    }

    public function render(): View
    {
        return view('livewire.admin.safety-drill-scorecard', [
            'scorecard' => $this->drill->scorecard_snapshot,
        ]);
    }
}
