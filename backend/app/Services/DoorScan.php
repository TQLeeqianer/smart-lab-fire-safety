<?php

namespace App\Services;

use App\Models\DoorCode;
use App\Models\MusterPoint;
use App\Models\User;
use App\Support\SafetyLanguage;

/**
 * What happens when someone scans a lab door's QR code inside SafeLab, the same on the web page and in the phone app.
 * Only the code's token is used, so a sign printed with an old address still works.
 */
class DoorScan
{
    public const SIGNED_IN = 'signed_in';

    /** Already signed in to this lab: ask before signing out. */
    public const LEAVING = 'leaving';

    public const REFUSED = 'refused';

    /** A class nobody is teaching: taking it over is a choice, so it is made on the door page. */
    public const COVER = 'cover';

    public function __construct(private readonly RoomSignInService $signIns, private readonly ClassCoverService $cover) {}

    /**
     * @param  array{latitude?: ?float, longitude?: ?float, accuracy_m?: ?int}  $where
     * @return array{outcome: string, message: ?string, token: ?string}
     */
    public function scan(User $user, string $text, string $device, string $language, array $where = []): array
    {
        $token = preg_match('~/door/([A-Za-z0-9]{8,64})/?(?:[?#].*)?$~', trim($text), $found) ? $found[1] : null;
        $room = $token ? DoorCode::query()->with('room')->where('token', $token)->first()?->room : null;
        if (! $room) {
            return $this->result(self::REFUSED, SafetyLanguage::line('door.not_a_door', $language));
        }
        $this->signIns->endFinishedClasses();
        if ($this->signIns->current(null, $user)?->area_id === $room->id) {
            return $this->result(self::LEAVING, SafetyLanguage::line('door.leaving', $language), $token);
        }
        if (MusterPoint::query()->where('building_id', $room->building_id)->whereHas('activeRollCall')->exists()) {
            return $this->result(self::REFUSED, SafetyLanguage::line('door.alarm_running', $language), $token);
        }
        if (! $this->signIns->classFor($room, $user) && $this->cover->coverableIn($room, $user)) {
            return $this->result(self::COVER, null, $token);
        }
        $presence = $this->signIns->signIn($room, $device, $user->full_name ?: $user->name, $user, $where);

        return $this->result(self::SIGNED_IN, SafetyLanguage::line(
            $presence->lab_class_id ? 'door.signed_in_class' : 'door.signed_in',
            $language,
            array_filter(['room' => $room->name, 'class' => $presence->labClass?->name]),
        ), $token);
    }

    /** Signs the person out of the lab they are in, and says so. */
    public function leave(User $user, string $language): ?string
    {
        $room = $this->signIns->current(null, $user)?->room;
        $this->signIns->signOut(null, $user);

        return $room ? SafetyLanguage::line('door.signed_out', $language, ['room' => $room->name]) : null;
    }

    /** @return array{outcome: string, message: ?string, token: ?string} */
    private function result(string $outcome, ?string $message, ?string $token = null): array
    {
        return ['outcome' => $outcome, 'message' => $message, 'token' => $token];
    }
}
