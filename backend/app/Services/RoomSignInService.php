<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\DoorCode;
use App\Models\RoomPresence;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Signing in and out at a lab door by scanning its QR code. During a roll call, anyone still signed in who has not
 * reached the assembly point is the first person to look for.
 */
class RoomSignInService
{
    public const FORGOTTEN_AFTER_HOURS = 12;

    public function __construct(private readonly ActivityLogger $activity) {}

    public function codeFor(Area $room): DoorCode
    {
        return DoorCode::query()->firstOrCreate(['area_id' => $room->id]);
    }

    /** @return Collection<int, DoorCode> one per room in the building */
    public function codesFor(Building $building): Collection
    {
        return $building->rooms()->orderBy('name')->get()->map(fn (Area $room) => $this->codeFor($room)->setRelation('room', $room));
    }

    /** Where this phone is signed in now, if anywhere. */
    public function current(?string $device, ?User $user = null): ?RoomPresence
    {
        if (! $device && ! $user) {
            return null;
        }

        return RoomPresence::query()->inside()->with('room')
            ->where(fn ($query) => $query->when($device, fn ($query) => $query->where('device', $device))->when($user, fn ($query) => $query->orWhere('user_id', $user->id)))
            ->latest('signed_in_at')->first();
    }

    /** Signing in to one room signs the same phone out of any other. */
    public function signIn(Area $room, string $device, string $name, ?User $user): RoomPresence
    {
        $this->signOut($device, $user);

        return RoomPresence::query()->create([
            'area_id' => $room->id, 'user_id' => $user?->id, 'device' => $device,
            'name' => Str::limit(trim($name), 80, ''), 'signed_in_at' => now(),
        ]);
    }

    public function signOut(?string $device, ?User $user = null): void
    {
        if (! $device && ! $user) {
            return;
        }
        RoomPresence::query()->whereNull('signed_out_at')
            ->where(fn ($query) => $query->when($device, fn ($query) => $query->where('device', $device))->when($user, fn ($query) => $query->orWhere('user_id', $user->id)))
            ->update(['signed_out_at' => now()]);
    }

    /**
     * Everyone signed in to the alert's room when it went off, or who signed in while it was open, and when each left.
     *
     * @return Collection<int, array{name: string, since: Carbon, left: ?Carbon, cameLater: bool}>
     */
    public function atAlert(AlertEvent $alert): Collection
    {
        $roomId = $alert->sensorNode?->area_id;
        if (! $roomId || ! $alert->triggered_at) {
            return collect();
        }
        $at = $alert->triggered_at;

        return RoomPresence::query()->where('area_id', $roomId)
            ->where('signed_in_at', '>', $at->copy()->subHours(self::FORGOTTEN_AFTER_HOURS))
            ->where('signed_in_at', '<=', $alert->resolved_at ?? now())
            ->where(fn ($query) => $query->whereNull('signed_out_at')->orWhere('signed_out_at', '>', $at))
            ->orderBy('signed_in_at')->get()
            ->map(fn (RoomPresence $presence) => [
                'name' => $presence->name,
                'since' => $presence->signed_in_at,
                'left' => $presence->signed_out_at,
                'cameLater' => $presence->signed_in_at->gt($at),
            ]);
    }

    /** @return Collection<int, RoomPresence> */
    public function insideBuilding(int $buildingId): Collection
    {
        return RoomPresence::query()->inside()->with('room')
            ->whereHas('room', fn ($query) => $query->where('building_id', $buildingId))
            ->orderBy('signed_in_at')->get();
    }
}
