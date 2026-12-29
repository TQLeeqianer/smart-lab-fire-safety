<?php

namespace App\Livewire\Admin;

use App\Models\RoomPresence;
use App\Services\DoorScan;
use App\Services\RoomSignInService;
use App\Support\SafetyLanguage;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Scan a lab door's QR code inside the app: signs the person in, asks before signing them out, and lists their own
 * recent sign-ins. Only the code's token is used, so a sign printed with an old address still works here.
 */
class DoorCheckIn extends Component
{
    private const RECORDS = 10;

    public ?string $notice = null;

    public ?string $problem = null;

    public bool $confirmingLeave = false;

    public function mount(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function scan(string $text, DoorScan $door, ?float $latitude = null, ?float $longitude = null, ?int $accuracy = null): void
    {
        $this->reset('notice', 'problem', 'confirmingLeave');
        $device = request()->cookie('muster_device') ?: Str::random(40);
        $where = $latitude !== null && $longitude !== null && abs($latitude) <= 90 && abs($longitude) <= 180
            ? ['latitude' => $latitude, 'longitude' => $longitude, 'accuracy_m' => $accuracy !== null ? max(0, min(100000, $accuracy)) : null]
            : [];
        $result = $door->scan(auth()->user(), $text, $device, $this->language(), $where);

        match ($result['outcome']) {
            DoorScan::LEAVING => $this->confirmingLeave = true,
            DoorScan::REFUSED => $this->problem = $result['message'],
            DoorScan::COVER => $this->redirectRoute('door.show', $result['token']),
            default => $this->notice = $result['message'],
        };
        if ($result['outcome'] === DoorScan::SIGNED_IN) {
            Cookie::queue(Cookie::forever('muster_device', $device));
        }
    }

    public function leave(DoorScan $door): void
    {
        $this->reset('problem', 'confirmingLeave');
        $this->notice = $door->leave(auth()->user(), $this->language());
    }

    public function stay(): void
    {
        $this->confirmingLeave = false;
    }

    private function language(): string
    {
        return SafetyLanguage::for(auth()->user(), request()->header('Accept-Language'));
    }

    public function render(RoomSignInService $signIns): View
    {
        return view('livewire.admin.door-check-in', [
            't' => __('safety.door', [], $this->language()),
            'language' => $this->language(),
            'current' => $signIns->current(null, auth()->user()),
            'records' => RoomPresence::query()->with(['room', 'labClass'])->where('user_id', auth()->id())
                ->latest('signed_in_at')->latest('id')->limit(self::RECORDS)->get(),
        ]);
    }
}
