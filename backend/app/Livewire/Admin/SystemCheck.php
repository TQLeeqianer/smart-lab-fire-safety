<?php

namespace App\Livewire\Admin;

use App\Services\ActivityLogger;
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

    /** Stop counting a problem the administrator knows about and accepts for now, such as demo passwords before a demo. */
    public function ignore(string $key, SystemReadiness $readiness, ActivityLogger $activity): void
    {
        $check = $readiness->checks($this->host)->firstWhere('key', $key);
        abort_unless($check && in_array($check['status'], ['warn', 'fail'], true), 422);
        $activity->record('system_check.ignored', SystemReadiness::setIgnored($key, true, auth()->id()), ['check' => $key, 'title' => $check['title']]);
    }

    public function stopIgnoring(string $key, ActivityLogger $activity): void
    {
        abort_unless(in_array($key, SystemReadiness::ignored(), true), 422);
        $activity->record('system_check.counted_again', SystemReadiness::setIgnored($key, false, auth()->id()), ['check' => $key]);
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
