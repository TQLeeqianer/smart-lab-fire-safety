<?php

namespace App\Livewire\Admin;

use App\Services\EmergencyResponseService;
use App\Support\SafetyLanguage;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Sits on every page for people who answer a fire alarm. When a roll call starts and they have not said they are out,
 * a red bar takes them to My safety, whichever page they were on. My safety itself shows the full alarm instead.
 * A lecturer is in the lab with the class, so their page opens the full alarm by itself, as the phone app does. The
 * lab manager stays on Home, which turns red and shows the room.
 */
class FireAlarmBar extends Component
{
    public bool $onMySafety = false;

    public function mount(): void
    {
        $this->onMySafety = request()->routeIs('admin.my-safety');
    }

    /** Once per roll call, so a lecturer who goes on to the roll call page is not pulled away from it. */
    public function check(EmergencyResponseService $emergency): void
    {
        if ($this->onMySafety || auth()->user()->role?->role_name !== 'Lecturer') {
            return;
        }
        $alarm = $emergency->alarmFor(auth()->user());
        $rollCall = $alarm['situation']['roll_call_id'] ?? null;
        if (($alarm['my_status'] ?? null) !== 'waiting' || session('alarm_opened_for') === $rollCall) {
            return;
        }
        session(['alarm_opened_for' => $rollCall]);
        $this->redirectRoute('admin.my-safety', navigate: true);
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
