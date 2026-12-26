<?php

namespace App\Livewire\Admin;

use App\Models\DoorCode;
use App\Models\MusterPoint;
use App\Models\RoomPresence;
use App\Services\ClassCoverService;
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

    public function scan(string $text, RoomSignInService $signIns, ClassCoverService $cover, ?float $latitude = null, ?float $longitude = null, ?int $accuracy = null): void
    {
        $this->reset('notice', 'problem', 'confirmingLeave');
        $user = auth()->user();
        $token = preg_match('~/door/([A-Za-z0-9]{8,64})/?(?:[?#].*)?$~', trim($text), $found) ? $found[1] : null;
        $code = $token ? DoorCode::query()->with('room')->where('token', $token)->first() : null;
        if (! $code?->room) {
            $this->problem = $this->say('not_a_door');

            return;
        }
        $room = $code->room;
        $signIns->endFinishedClasses();
        if ($signIns->current(null, $user)?->area_id === $room->id) {
            $this->confirmingLeave = true;

            return;
        }
        if (MusterPoint::query()->where('building_id', $room->building_id)->whereHas('activeRollCall')->exists()) {
            $this->problem = $this->say('alarm_running');

            return;
        }
        // Taking over a class nobody is teaching is a choice, so it is made on the door page.
        if (! $signIns->classFor($room, $user) && $cover->coverableIn($room, $user)) {
            $this->redirectRoute('door.show', $token);

            return;
        }

        $device = request()->cookie('muster_device') ?: Str::random(40);
        Cookie::queue(Cookie::forever('muster_device', $device));
        $where = $latitude !== null && $longitude !== null && abs($latitude) <= 90 && abs($longitude) <= 180
            ? ['latitude' => $latitude, 'longitude' => $longitude, 'accuracy_m' => $accuracy !== null ? max(0, min(100000, $accuracy)) : null]
            : [];
        $presence = $signIns->signIn($room, $device, $user->full_name ?: $user->name, $user, $where);
        $this->notice = $this->say($presence->lab_class_id ? 'signed_in_class' : 'signed_in', ['room' => $room->name, 'class' => $presence->labClass?->name]);
    }

    public function leave(RoomSignInService $signIns): void
    {
        $room = $signIns->current(null, auth()->user())?->room;
        $signIns->signOut(null, auth()->user());
        $this->reset('problem', 'confirmingLeave');
        $this->notice = $room ? $this->say('signed_out', ['room' => $room->name]) : null;
    }

    public function stay(): void
    {
        $this->confirmingLeave = false;
    }

    /** @param  array<string, ?string>  $replace */
    private function say(string $key, array $replace = []): string
    {
        return SafetyLanguage::line('door.'.$key, $this->language(), array_filter($replace));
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
