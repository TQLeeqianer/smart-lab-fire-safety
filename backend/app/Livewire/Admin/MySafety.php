<?php

namespace App\Livewire\Admin;

use App\Services\EmergencyResponseService;
use Illuminate\View\View;
use Livewire\Component;

/**
 * A student's page, and the web twin of the phone alarm: during a fire it asks "I am safe" or "I need help" and
 * stays red until answered. A call for help can be taken back, and the bot's questions answered with one tap.
 */
class MySafety extends Component
{
    public ?int $helpRoomId = null;

    public bool $confirmingHelp = false;

    public ?string $message = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasPermission('safety.respond'), 403);
    }

    public function safe(EmergencyResponseService $emergency): void
    {
        $emergency->markSafe(auth()->user(), null);
        $this->confirmingHelp = false;
        $this->message = 'Thank you. You are marked safe.';
    }

    public function askHelp(): void
    {
        $this->confirmingHelp = true;
    }

    public function help(EmergencyResponseService $emergency): void
    {
        $this->validate(['helpRoomId' => ['nullable', 'exists:areas,id']]);
        $emergency->askForHelp(auth()->user(), null, $this->helpRoomId);
        $this->confirmingHelp = false;
        $this->message = 'Help is on the way. Everyone has been told where you are.';
    }

    public function cancelHelp(EmergencyResponseService $emergency): void
    {
        $emergency->cancelHelp(auth()->user(), null);
        $this->message = 'Taken back. Please answer again.';
    }

    public function answer(string $question, bool $yes, EmergencyResponseService $emergency): void
    {
        abort_unless(array_key_exists($question, EmergencyResponseService::QUESTIONS), 422);
        $emergency->answer(auth()->user(), null, [$question => $yes]);
    }

    public function render(EmergencyResponseService $emergency): View
    {
        $alarm = $emergency->alarmFor(auth()->user());
        $rooms = [];
        if ($alarm['active'] ?? false) {
            $rooms = collect($alarm['beacons'])->unique('area_id')->map(fn (array $beacon) => ['id' => $beacon['area_id'], 'name' => $beacon['room']])->values()->all();
        }

        return view('livewire.admin.my-safety', ['alarm' => $alarm, 'rooms' => $rooms]);
    }
}
