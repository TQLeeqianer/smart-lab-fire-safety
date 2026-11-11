<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\Building;
use App\Models\DutyRoster;
use App\Models\MusterPoint;
use App\Models\RollCall;
use App\Models\RollCallCheckIn;
use App\Models\RoomPresence;
use App\Models\User;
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
            $point = $buildingId ? MusterPoint::query()->where('building_id', $buildingId)->first() : null;
            if (! $point || $point->activeRollCall()->exists()) {
                return null;
            }

            return $point->rollCalls()->create([
                'alert_event_id' => $alert->id,
                'practice' => $alert->source === 'simulation',
                'started_at' => now(),
            ]);
        }, null);
    }

    public function start(MusterPoint $point, ?User $user): RollCall
    {
        $call = $point->activeRollCall ?? $point->rollCalls()->create(['started_by' => $user?->id, 'started_at' => now()]);
        $this->activity->record('roll_call.started', $call, ['building_id' => $point->building_id], $user);

        return $call;
    }

    public function end(RollCall $call, ?User $user): void
    {
        if ($call->ended_at === null) {
            $call->update(['ended_at' => now(), 'ended_by' => $user?->id]);
            $this->activity->record('roll_call.ended', $call, ['safe' => $call->checkIns()->where('needs_help', false)->count(), 'need_help' => $call->checkIns()->where('needs_help', true)->count()], $user);
        }
    }

    public function setUp(Building $building, string $name): MusterPoint
    {
        return MusterPoint::query()->updateOrCreate(['building_id' => $building->id], ['name' => $name]);
    }

    /** A person answering from their phone. Answering again from the same phone updates the earlier answer. */
    public function checkIn(RollCall $call, string $device, string $name, ?string $room, bool $needsHelp, ?User $user): RollCallCheckIn
    {
        $existing = $call->checkIns()
            ->where(fn ($query) => $query->where('device', $device)->when($user, fn ($query) => $query->orWhere('user_id', $user->id)))
            ->first();
        $values = ['user_id' => $user?->id, 'device' => $device, 'name' => Str::limit(trim($name), 80, ''), 'room' => $room ?: null, 'needs_help' => $needsHelp, 'checked_in_at' => now()];

        // Reaching the assembly point safely means they have left whichever lab they signed in to.
        if (! $needsHelp) {
            $this->signIns->signOut($device, $user);
        }

        return $existing ? tap($existing)->update($values) : $call->checkIns()->create($values);
    }

    /** @return array{safe: Collection, help: Collection, missing: Collection, inside: Collection, total: int} */
    public function board(RollCall $call): array
    {
        $checkIns = $call->checkIns()->orderBy('checked_in_at')->get();
        $answered = $checkIns->map(fn (RollCallCheckIn $checkIn) => $checkIn->user_id ? 'id:'.$checkIn->user_id : 'name:'.Str::lower(trim($checkIn->name)));
        $onDuty = DutyRoster::query()->onDutyAt()->covering($call->musterPoint?->building_id)->with(['user', 'substitute'])->get()
            ->map(fn (DutyRoster $shift) => $shift->substitute ?? $shift->user)
            ->filter()->unique('id')->values();
        $missing = $onDuty->reject(fn (User $person) => $answered->contains('id:'.$person->id) || $answered->contains('name:'.Str::lower(trim((string) $person->full_name))))->values();
        // Signed in at a lab door and not heard from: the first people to look for.
        $devices = $checkIns->pluck('device')->filter();
        $inside = $this->signIns->insideBuilding($call->musterPoint->building_id)
            ->reject(fn (RoomPresence $presence) => ($presence->device && $devices->contains($presence->device))
                || ($presence->user_id && $answered->contains('id:'.$presence->user_id))
                || $answered->contains('name:'.Str::lower(trim($presence->name))))
            ->values();

        return [
            'safe' => $checkIns->where('needs_help', false)->values(),
            'help' => $checkIns->where('needs_help', true)->values(),
            'missing' => $missing,
            'inside' => $inside,
            'total' => $checkIns->count(),
        ];
    }
}
