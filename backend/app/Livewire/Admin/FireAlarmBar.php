<?php

namespace App\Livewire\Admin;

use App\Services\EmergencyResponseService;
use App\Support\SafetyLanguage;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Sits on every page for people who answer a fire alarm. When a roll call starts and they have not said they are out,
 * a red bar takes them to My safety, whichever page they were on. My safety itself shows the full alarm instead.
 */
class FireAlarmBar extends Component
{
    public bool $onMySafety = false;

    public function mount(): void
    {
        $this->onMySafety = request()->routeIs('admin.my-safety');
    }

    public function render(EmergencyResponseService $emergency): View
    {
        $alarm = $emergency->alarmFor(auth()->user());

        return view('livewire.admin.fire-alarm-bar', [
            'show' => ! $this->onMySafety && ($alarm['ringing'] ?? false),
            'alarm' => $alarm,
            't' => __('safety.bar', [], SafetyLanguage::for(auth()->user(), request()->header('Accept-Language'))),
        ]);
    }
}
