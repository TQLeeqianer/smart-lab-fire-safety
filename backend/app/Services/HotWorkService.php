<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\HotWorkPermit;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Permits for welding, cutting, soldering or anything else with a flame or heat in a lab. Alerts in that room during
 * the work and its fire watch still go out as normal; they only say that hot work was going on, so the responder
 * knows what they may find.
 */
class HotWorkService
{
    /** Checked before the permit is issued, as on a paper hot work permit. */
    public const PRECAUTIONS = [
        'extinguisher' => 'A fire extinguisher is at the work area',
        'combustibles' => 'Flammable items are moved at least 11 m away or covered',
        'chemicals' => 'Gas cylinders and chemicals in the room are closed and put away',
        'watcher' => 'Someone is named to watch for fire during the work and after it',
    ];

    public const FIRE_WATCH_CHOICES = [30, 60, 120];

    public function __construct(private readonly ActivityLogger $activity) {}

    /** @param  array{work: string, done_by: string, starts_at: Carbon, ends_at: Carbon, fire_watch_minutes: int}  $details */
    public function issue(Area $room, array $details, User $user): HotWorkPermit
    {
        $permit = HotWorkPermit::query()->create([
            ...$details,
            'area_id' => $room->id,
            'issued_by' => $user->id,
            'precautions' => array_keys(self::PRECAUTIONS),
        ]);
        $this->activity->record('hot_work.issued', $permit, ['room' => $room->name, 'work' => $permit->work], $user);

        return $permit;
    }

    /** The work stopped early: the fire watch starts now. */
    public function finish(HotWorkPermit $permit, User $user): void
    {
        if ($permit->status() === 'active') {
            $permit->update(['ends_at' => now()]);
            $this->activity->record('hot_work.finished', $permit, [], $user);
        }
    }

    public function cancel(HotWorkPermit $permit, User $user): void
    {
        if ($permit->status() === 'scheduled') {
            $permit->update(['cancelled_at' => now()]);
            $this->activity->record('hot_work.cancelled', $permit, [], $user);
        }
    }

    /** After the fire watch, someone confirms the area is safe. */
    public function signOff(HotWorkPermit $permit, User $user): void
    {
        if ($permit->status() === 'sign off') {
            $permit->update(['signed_off_at' => now(), 'signed_off_by' => $user->id]);
            $this->activity->record('hot_work.signed_off', $permit, [], $user);
        }
    }

    /** The permit whose work or fire watch was going on in the alert's room when the alert started. */
    public function forAlert(AlertEvent $alert): ?HotWorkPermit
    {
        $roomId = $alert->sensorNode?->area_id;
        if (! $roomId || $alert->alert_type === 'Sensor Offline') {
            return null;
        }
        $at = $alert->triggered_at;

        return HotWorkPermit::query()->with('issuer')->covering($roomId, $at)->get()
            ->first(fn (HotWorkPermit $permit) => $at->lte($permit->watchEndsAt()) && ($permit->signed_off_at === null || $permit->signed_off_at->gt($at)));
    }

    /** Work going on or being watched now, and permits waiting for someone to sign off. @return Collection<int, HotWorkPermit> */
    public function needingAttention(): Collection
    {
        return HotWorkPermit::query()->with('room')
            ->whereNull('cancelled_at')->whereNull('signed_off_at')
            ->where('starts_at', '<=', now())
            ->orderBy('starts_at')->get()
            ->filter(fn (HotWorkPermit $permit) => in_array($permit->status(), ['active', 'fire watch', 'sign off'], true))
            ->values();
    }
}
