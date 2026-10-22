<?php

namespace App\Livewire\Admin;

use App\Services\SystemReadiness;
use Illuminate\View\View;
use Livewire\Component;

/** One page that says whether the system is ready to protect a lab, and what to fix if not. */
class SystemCheck extends Component
{
    public string $host = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        // Livewire updates come in on their own requests, so keep the address the page was opened on.
        $this->host = request()->getHost();
    }

    public function render(SystemReadiness $readiness): View
    {
        $checks = $readiness->checks($this->host);

        return view('livewire.admin.system-check', [
            'checks' => $checks,
            'counts' => SystemReadiness::counts($checks),
        ]);
    }
}
