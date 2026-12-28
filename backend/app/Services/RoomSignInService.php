<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\ClassDay;
use App\Models\DoorCode;
use App\Models\LabClass;
use App\Models\RollCall;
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

    /** A class can be checked in to this long before it starts. */
    public const EARLY_CHECK_IN_MINUTES = 15;

    /**
     * Signing in to one room signs the same phone out of any other. A student or lecturer of the class held in that
     * room now is marked present, and where the phone was is kept for the fire check later.
     *
     * @param  array{latitude?: ?float, longitude?: ?float, accuracy_m?: ?int}  $where
     */
    public function signIn(Area $room, string $device, string $name, ?User $user, array $where = []): RoomPresence
    {
        $this->signOut($device, $user);

        return RoomPresence::query()->create([
            'area_id' => $room->id, 'user_id' => $user?->id, 'device' => $device,
            'lab_class_id' => $user ? $this->classFor($room, $user)?->id : null,
            'name' => Str::limit(trim($name), 80, ''), 'signed_in_at' => now(),
            'latitude' => $where['latitude'] ?? null, 'longitude' => $where['longitude'] ?? null, 'accuracy_m' => $where['accuracy_m'] ?? null,
        ]);
    }

    /** The class this person teaches or takes in this room now, or starting within a quarter of an hour. */
    public function classFor(Area $room, User $user): ?LabClass
    {
        return LabClass::query()->where('area_id', $room->id)
            ->where(fn ($query) => $query->inSession()->orWhere(fn ($soon) => $soon->inSession(now()->addMinutes(self::EARLY_CHECK_IN_MINUTES))))
            ->where(fn ($query) => $query->where('lecturer_id', $user->id)
                ->orWhereHas('students', fn ($students) => $students->where('users.id', $user->id))
                // Covering for a colleague today counts as teaching it.
                ->orWhereIn('id', ClassDay::query()->where('status', 'covered')->where('substitute_id', $user->id)
                    ->whereDate('date', ClassCoverService::today()->toDateString())->select('lab_class_id')))
            ->orderBy('starts_at')->first();
    }

    /** @param  string  $by  door, safe or class_ended */
    public function signOut(?string $device, ?User $user = null, string $by = 'door'): void
    {
        if (! $device && ! $user) {
            return;
        }
        RoomPresence::query()->whereNull('signed_out_at')
            ->where(fn ($query) => $query->when($device, fn ($query) => $query->where('device', $device))->when($user, fn ($query) => $query->orWhere('user_id', $user->id)))
            ->update(['signed_out_at' => now(), 'signed_out_by' => $by]);
    }

    /**
     * Signs out everyone whose class has ended. Never while a fire alarm or roll call runs in that building: then
     * everyone signed in stays on the list until they answer, are ticked off, or reach the assembly point.
     */
    public function endFinishedClasses(): int
    {
        $busy = RollCall::query()->whereNull('ended_at')->with('musterPoint')->get()->pluck('musterPoint.building_id')->filter()->all();
        $count = 0;
        RoomPresence::query()->inside()->whereNotNull('lab_class_id')->with(['labClass', 'room'])->get()
            ->each(function (RoomPresence $presence) use ($busy, &$count): void {
                $class = $presence->labClass;
                if (! $class || in_array($presence->room?->building_id, $busy, true)) {
                    return;
                }
                $day = $presence->signed_in_at->copy()->timezone(config('app.operational_timezone'));
                // A class moved onto this date ends at its new time.
                $end = $day->copy()->setTimeFromTimeString($class->sessionOn($day)['ends_at'] ?? (string) $class->ends_at);
                if ($end->lte(now())) {
                    $presence->update(['signed_out_at' => now(), 'signed_out_by' => 'class_ended']);
                    $count++;
                }
            });

        return $count;
    }

    /** @return Collection<int, RoomPresence> Everyone signed in somewhere in the building when the roll call began. */
    public function atStart(RollCall $call): Collection
    {
        $buildingId = $call->musterPoint?->building_id;
        $at = $call->started_at ?? now();

        return $buildingId ? RoomPresence::query()->with('room')
            ->whereHas('room', fn ($query) => $query->where('building_id', $buildingId))
            ->where('signed_in_at', '<=', $at)->where('signed_in_at', '>', $at->copy()->subHours(self::FORGOTTEN_AFTER_HOURS))
            ->where(fn ($query) => $query->whereNull('signed_out_at')->orWhere('signed_out_at', '>=', $at))
            ->get() : collect();
    }

    /** @return Collection<int, int> Who checked in to this class on the day of $at (students and lecturer). */
    public function attendance(LabClass $class, ?Carbon $at = null): Collection
    {
        $day = ($at ?? now())->copy()->timezone(config('app.operational_timezone'));

        return RoomPresence::query()->where('lab_class_id', $class->id)
            ->whereBetween('signed_in_at', [$day->copy()->startOfDay()->utc(), $day->copy()->endOfDay()->utc()])
            ->whereNotNull('user_id')->pluck('user_id')->unique()->values();
    }

    /**
     * The class list against today's door scans: who is in, who has left the room again and who never scanned.
     *
     * @return array{total: int, came: int, missing: list<string>, left: list<string>}
     */
    public function register(LabClass $class): array
    {
        $day = now()->timezone(config('app.operational_timezone'));
        $scans = RoomPresence::query()->where('lab_class_id', $class->id)->whereNotNull('user_id')
            ->whereBetween('signed_in_at', [$day->copy()->startOfDay()->utc(), $day->copy()->endOfDay()->utc()])
            ->get(['user_id', 'signed_in_at', 'signed_out_at', 'signed_out_by'])->groupBy('user_id');
        $students = $class->students->sortBy('full_name');
        $came = $students->filter(fn (User $student) => $scans->has($student->id));
        // Signed out when the class ended is not leaving early.
        $left = $came->filter(fn (User $student) => $scans[$student->id]->every(fn (RoomPresence $scan) => $scan->signed_out_at !== null && $scan->signed_out_by !== 'class_ended'));

        return [
            'total' => $students->count(),
            'came' => $came->count(),
            'missing' => $students->reject(fn (User $student) => $scans->has($student->id))->pluck('full_name')->values()->all(),
            'left' => $left->pluck('full_name')->values()->all(),
            // Everyone in name order: the phone app draws one seat for each student.
            'students' => $students->map(fn (User $student) => [
                'id' => $student->id,
                'name' => $student->full_name,
                'came_at' => $scans->has($student->id) ? $scans[$student->id]->min('signed_in_at')->copy()->timezone(config('app.operational_timezone'))->format('H:i') : null,
                'left' => $left->contains('id', $student->id),
            ])->values()->all(),
        ];
    }

    /** The last door sign-in today with a GPS fix: where this person was when they went in. */
    public function lastCheckIn(User $user, ?Carbon $before = null): ?RoomPresence
    {
        return RoomPresence::query()->where('user_id', $user->id)
            ->where('signed_in_at', '>', ($before ?? now())->copy()->subHours(self::FORGOTTEN_AFTER_HOURS))
            ->where('signed_in_at', '<=', $before ?? now())
            ->latest('signed_in_at')->first();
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
        // Also done every minute by the scheduler; done here too so a page never lists a class that has ended.
        $this->endFinishedClasses();

        return RoomPresence::query()->inside()->with('room')
            ->whereHas('room', fn ($query) => $query->where('building_id', $buildingId))
            ->orderBy('signed_in_at')->get();
    }
}
