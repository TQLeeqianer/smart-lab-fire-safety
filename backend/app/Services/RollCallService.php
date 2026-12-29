<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\DutyRoster;
use App\Models\LabClass;
use App\Models\MusterPoint;
use App\Models\RollCall;
use App\Models\RollCallCheckIn;
use App\Models\RollCallPosition;
use App\Models\RoomPresence;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Headcounts at a building's fire assembly point. People scan the QR code there and say they are safe or need help;
 * the board shows who has answered and who on duty has not.
 */
class RollCallService
{
    /** Alerts that mean people should leave the building. Early warnings and offline sensors do not. */
    public const EVACUATION_TYPES = ['Flame Detected', 'High Temperature', 'High Smoke Level'];

    public function __construct(private readonly ActivityLogger $activity, private readonly RoomSignInService $signIns) {}

    /** Starts a roll call for a fire alert, unless the building has no assembly point or one is already running. */
    public function startForAlert(AlertEvent $alert): ?RollCall
    {
        if (! in_array($alert->alert_type, self::EVACUATION_TYPES, true)) {
            return null;
        }

        // Never let a roll call problem stop an alert from being saved.
        return rescue(function () use ($alert): ?RollCall {
            $buildingId = $alert->sensorNode()->with('area')->first()?->area?->building_id;
            // A building without an assembly point still gets one, so everyone's "I am safe" has somewhere to go.
            $point = $buildingId ? MusterPoint::query()->firstOrCreate(['building_id' => $buildingId], ['name' => 'Fire assembly point']) : null;
            if (! $point) {
                return null;
            }
            // A roll call left running after its own fire was closed must not keep the phones quiet for the next fire.
            if ($running = $point->activeRollCall()->with('alert')->first()) {
                if ($running->alert?->alert_status !== 'Resolved') {
                    return null;
                }
                $this->end($running, null);
            }

            return $point->rollCalls()->create([
                'alert_event_id' => $alert->id,
                'practice' => $alert->source === 'simulation',
                'started_at' => now(),
            ]);
        }, null);
    }

    /**
     * Closing the fire alert ends its roll call too, so nobody has to remember to. It keeps running while another fire
     * alert in the building is open, or while someone who asked for help has not been found.
     */
    public function endForAlert(AlertEvent $alert, ?User $user): void
    {
        if (! in_array($alert->alert_type, self::EVACUATION_TYPES, true)) {
            return;
        }

        rescue(function () use ($alert, $user): void {
            $buildingId = $alert->sensorNode()->with('area')->first()?->area?->building_id;
            $call = $buildingId ? MusterPoint::query()->where('building_id', $buildingId)->first()?->activeRollCall()->first() : null;
            // One started by hand is ended by hand.
            if (! $call || $call->alert_event_id === null) {
                return;
            }
            $stillBurning = AlertEvent::query()->whereIn('alert_type', self::EVACUATION_TYPES)->whereIn('alert_status', ['New', 'Acknowledged'])
                ->whereHas('sensorNode.area', fn ($area) => $area->where('building_id', $buildingId))->exists();
            $needsHelp = $call->checkIns()->where('needs_help', true)->whereNull('cancelled_at')->whereNull('confirmed_at')->exists();
            if (! $stillBurning && ! $needsHelp) {
                $this->end($call, $user);
            }
        });
    }

    public function start(MusterPoint $point, ?User $user): RollCall
    {
        $call = $point->activeRollCall ?? $point->rollCalls()->create(['started_by' => $user?->id, 'started_at' => now()]);
        $this->activity->record('roll_call.started', $call, ['building_id' => $point->building_id], $user);

        return $call;
    }

    /**
     * The main assembly point cannot be used (blocked, smoke, works going on): everyone is sent to the backup point.
     * Phones pick it up on their next poll. Pressing it again with $back sends everyone to the main point again.
     */
    public function moveToBackup(RollCall $call, User $user, bool $back = false): void
    {
        $call->loadMissing('musterPoint');
        abort_unless($call->ended_at === null && $call->musterPoint?->hasBackup(), 422);
        $call->update(['moved_to_backup_at' => $back ? null : now(), 'moved_by' => $back ? null : $user->id]);
        $this->activity->record($back ? 'roll_call.moved_back' : 'roll_call.moved_to_backup', $call, ['to' => $call->assemblyName()], $user);
        $point = $call->musterPoint;
        rescue(fn () => app(PushNotificationService::class)->broadcast(
            $back ? 'Assembly point: '.$point->name : 'ASSEMBLY POINT CHANGED',
            $back ? 'Go to '.$point->name.' again.' : $point->name.' cannot be used. Go to '.$point->backup_name.' instead.',
            ['type' => 'muster_changed', 'roll_call_id' => (string) $call->id, 'route' => '/alarm'],
        ));
    }

    public function end(RollCall $call, ?User $user): void
    {
        if ($call->ended_at === null) {
            $call->update(['ended_at' => now(), 'ended_by' => $user?->id]);
            $this->activity->record('roll_call.ended', $call, ['safe' => $call->checkIns()->where('needs_help', false)->count(), 'need_help' => $call->checkIns()->where('needs_help', true)->count()], $user);
        }
    }

    /**
     * @param  array{0: float, 1: float}|null|false  $location  Latitude and longitude; null clears it; false keeps what is saved.
     */
    public function setUp(Building $building, string $name, array|null|false $location = false): MusterPoint
    {
        $values = ['name' => $name];
        if ($location !== false) {
            $values += ['latitude' => $location[0] ?? null, 'longitude' => $location[1] ?? null];
        }

        return MusterPoint::query()->updateOrCreate(['building_id' => $building->id], $values);
    }

    /** A person answering from their phone. Answering again from the same phone updates the earlier answer. */
    public function checkIn(RollCall $call, string $device, string $name, ?string $room, bool $needsHelp, ?User $user): RollCallCheckIn
    {
        $existing = $call->checkIns()
            ->where(fn ($query) => $query->where('device', $device)->when($user, fn ($query) => $query->orWhere('user_id', $user->id)))
            ->first();
        $values = ['user_id' => $user?->id, 'device' => $device, 'name' => Str::limit(trim($name), 80, ''), 'room' => $room ?: null, 'needs_help' => $needsHelp, 'source' => 'self', 'cancelled_at' => null, 'checked_in_at' => now()];

        // Reaching the assembly point safely means they have left whichever lab they signed in to.
        if (! $needsHelp) {
            $this->signIns->signOut($device, $user);
        }

        return $existing ? tap($existing)->update($values) : $call->checkIns()->create($values);
    }

    /**
     * The headcount in three layers: what people said themselves, what their lecturer saw, and who is still signed in
     * at a lab door. A call for help that was taken back counts as no answer, so that person is looked for again.
     *
     * @return array{safe: Collection, help: Collection, missing: Collection, inside: Collection, total: int, unconfirmed: Collection, mismatch: Collection, maybe: Collection, atStart: Collection, atStartOut: Collection, classes: Collection}
     */
    public function board(RollCall $call): array
    {
        $call->loadMissing('musterPoint');
        $buildingId = $call->musterPoint?->building_id;
        $checkIns = $call->checkIns()->with(['user', 'area', 'heardArea', 'confirmer'])->orderBy('checked_in_at')->get()
            ->reject(fn (RollCallCheckIn $checkIn) => $checkIn->needs_help && $checkIn->cancelled_at !== null)->values();
        $answered = $checkIns->map(fn (RollCallCheckIn $checkIn) => $checkIn->user_id ? 'id:'.$checkIn->user_id : 'name:'.Str::lower(trim($checkIn->name)));
        $hasAnswered = fn (User $person) => $answered->contains('id:'.$person->id) || $answered->contains('name:'.Str::lower(trim((string) $person->full_name)));
        $onDuty = DutyRoster::query()->onDutyAt()->covering($buildingId)->with(['user', 'substitute'])->get()
            ->map(fn (DutyRoster $shift) => $shift->substitute ?? $shift->user)
            ->filter()->unique('id')->values();
        // Each class carries today's teacher: its lecturer, the colleague covering, or nobody (then the lab manager).
        $classes = $buildingId ? app(ClassCoverService::class)->withTeachers(LabClass::query()->inSession()->inBuilding($buildingId)->with(['students', 'lecturer', 'room'])->orderBy('name')->get()) : collect();
        $missing = $onDuty->concat($classes->flatMap->students)->unique('id')->reject($hasAnswered)->values();
        // Signed in at a lab door and not heard from: the first people to look for.
        $devices = $checkIns->pluck('device')->filter();
        $inside = $buildingId ? $this->signIns->insideBuilding($buildingId)
            ->reject(fn (RoomPresence $presence) => ($presence->device && $devices->contains($presence->device))
                || ($presence->user_id && $answered->contains('id:'.$presence->user_id))
                || $answered->contains('name:'.Str::lower(trim($presence->name))))
            ->values() : collect();

        $safe = $checkIns->where('needs_help', false)->values();
        // Everyone who scanned in at a lab door in this building and was still in when the alarm went off.
        $atStart = $this->signIns->atStart($call)->unique(fn (RoomPresence $presence) => $presence->user_id ? 'id:'.$presence->user_id : 'device:'.$presence->device)->values();
        // Asking for help is an answer, not being out.
        $safeDevices = $safe->pluck('device')->filter();
        $atStartOut = $atStart->filter(fn (RoomPresence $presence) => ($presence->device && $safeDevices->contains($presence->device))
            || ($presence->user_id && $safe->contains('user_id', $presence->user_id))
            || $safe->contains(fn (RollCallCheckIn $checkIn) => Str::lower(trim($checkIn->name)) === Str::lower(trim($presence->name))))->values();
        $positions = RollCallPosition::query()->with(['user', 'heardArea'])->where('roll_call_id', $call->id)->get()->keyBy('user_id');
        // Said "I am safe", yet the phone still hears a lab beacon in this building afterwards.
        $mismatch = $safe->filter(function (RollCallCheckIn $checkIn) use ($positions, $buildingId): bool {
            $position = $checkIn->user_id ? $positions->get($checkIn->user_id) : null;

            return ! $checkIn->confirmed_at && $position?->heardArea && (int) $position->heardArea->building_id === (int) $buildingId
                && $position->reported_at->gte($checkIn->checked_in_at);
        })->values();
        // No answer yet, but the phone's GPS puts them at the assembly point: a hint for the lecturer, never a tick.
        $maybe = $positions->filter(fn (RollCallPosition $position) => $position->user && ! $answered->contains('id:'.$position->user_id)
            && $call->musterPoint?->contains($position->latitude, $position->longitude, $position->accuracy_m))->values();

        return [
            'safe' => $safe,
            'help' => $checkIns->where('needs_help', true)->values(),
            'missing' => $missing,
            'inside' => $inside,
            'total' => $checkIns->count(),
            'unconfirmed' => $safe->filter(fn (RollCallCheckIn $checkIn) => $checkIn->confirmed_at === null && $checkIn->source !== 'lecturer')->values(),
            'mismatch' => $mismatch,
            'maybe' => $maybe,
            'atStart' => $atStart,
            'atStartOut' => $atStartOut,
            'classes' => $classes->map(function (LabClass $class) use ($call, $checkIns, $mismatch, $maybe, $inside) {
                $attended = $this->signIns->attendance($class, $call->started_at);

                return [
                    'class' => $class,
                    'attended' => $attended->count(),
                    'lecturerIn' => $class->teacher !== null && $attended->contains($class->teacher->id),
                    'students' => $class->students->sortBy('full_name')->map(fn (User $student) => [
                        'user' => $student,
                        'state' => $this->stateOf($student, $checkIns, $mismatch, $maybe, $inside),
                        'checkIn' => $checkIns->firstWhere('user_id', $student->id),
                        'scannedIn' => $attended->contains($student->id),
                    ])->values(),
                ];
            }),
        ];
    }

    /**
     * Every lab in the building, who is in it and since when. While a roll call runs it is everyone who was in when the
     * alarm went off or came in later, each with what is known about them now: safe, help, inside or left.
     *
     * @param  array<string, mixed>|null  $board  This roll call's board()
     * @return Collection<int, array{room: Area, in: int, people: Collection<int, array{id: int, name: string, since: Carbon, lecturer: bool, class: ?string, state: string}>}>
     */
    public function labs(Building $building, ?array $board = null): Collection
    {
        $presences = $board ? $board['atStart']->concat($board['inside'])->unique('id') : $this->signIns->insideBuilding($building->id);
        $presences = Collection::make($presences)->sortBy('signed_in_at')->groupBy('area_id');
        EloquentCollection::make($presences->flatten(1)->all())->loadMissing(['user.role', 'labClass']);
        $matches = fn (Collection $checkIns, RoomPresence $presence): bool => $checkIns->contains(fn (RollCallCheckIn $checkIn) => ($checkIn->user_id && $checkIn->user_id === $presence->user_id)
            || ($checkIn->device && $checkIn->device === $presence->device)
            || Str::lower(trim($checkIn->name)) === Str::lower(trim($presence->name)));

        return $building->rooms()->orderBy('room_code')->orderBy('name')->get()->map(function (Area $room) use ($presences, $board, $matches): array {
            $people = $presences->get($room->id, collect())->map(fn (RoomPresence $presence) => [
                'id' => $presence->id,
                'name' => $presence->name,
                'since' => $presence->signed_in_at,
                'lecturer' => $presence->user?->role?->role_name === 'Lecturer',
                'class' => $presence->labClass?->name,
                'state' => match (true) {
                    $board === null => 'inside',
                    $matches($board['help'], $presence) => 'help',
                    $matches($board['safe'], $presence) => 'safe',
                    $board['inside']->contains('id', $presence->id) => 'inside',
                    default => 'left',
                },
            ])->values();

            return ['room' => $room, 'in' => $people->whereIn('state', ['inside', 'help'])->count(), 'people' => $people];
        });
    }

    /** One person's place on the lecturer's list. */
    private function stateOf(User $person, Collection $checkIns, Collection $mismatch, Collection $maybe, Collection $inside): string
    {
        $checkIn = $checkIns->firstWhere('user_id', $person->id);

        return match (true) {
            $checkIn?->needs_help === true => 'help',
            $checkIn?->confirmed_at !== null => 'confirmed',
            $mismatch->contains('id', $checkIn?->id) => 'mismatch',
            $checkIn !== null && $checkIn->verified_by !== null => 'phone_out',
            $checkIn !== null => 'said_safe',
            $maybe->contains('user_id', $person->id) => 'maybe_here',
            $inside->contains('user_id', $person->id) => 'inside',
            default => 'no_answer',
        };
    }
}
