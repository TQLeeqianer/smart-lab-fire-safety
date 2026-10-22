<?php

namespace App\Services;

use App\Models\DutyAttendanceEvent;
use App\Models\DutyRoster;
use App\Models\RosterHandover;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class DutyAttendanceService
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function clockIn(DutyRoster $roster, User $user): DutyRoster
    {
        $this->assertAssigned($roster, $user);
        if ($roster->roster_status !== 'Scheduled') {
            throw ValidationException::withMessages(['attendance' => 'This shift was cancelled and cannot be clocked in.']);
        }
        if ($roster->attendanceEvents()->where('event_type', 'Clock In')->exists()) {
            throw ValidationException::withMessages(['attendance' => 'This shift has already been clocked in.']);
        }

        $now = now(config('app.operational_timezone'));
        $start = $this->shiftTime($roster, $roster->start_time);
        $status = $now->gt($start->copy()->addMinutes(15)) ? 'Late' : 'Present';
        $roster->update(['attendance_status' => $status]);
        $this->event($roster, $user, 'Clock In', $now, context: ['attendance_status' => $status]);
        $this->activityLogger->record('roster.clock_in', $roster, ['attendance_status' => $status], $user);

        return $roster->fresh(['user.role', 'substitute.role']);
    }

    public function clockOut(DutyRoster $roster, User $user, ?string $handoverNotes = null): DutyRoster
    {
        $this->assertAssigned($roster, $user);
        if (! $roster->attendanceEvents()->where('event_type', 'Clock In')->exists()) {
            throw ValidationException::withMessages(['attendance' => 'Clock in before clocking out.']);
        }
        if ($roster->attendanceEvents()->where('event_type', 'Clock Out')->exists()) {
            throw ValidationException::withMessages(['attendance' => 'This shift has already been clocked out.']);
        }

        $now = now(config('app.operational_timezone'));
        $roster->update(['attendance_status' => 'Clocked Out']);
        $this->event($roster, $user, 'Clock Out', $now);
        if ($handoverNotes !== null && trim($handoverNotes) !== '') {
            RosterHandover::query()->create([
                'duty_roster_id' => $roster->id,
                'from_user_id' => $user->id,
                'to_user_id' => null,
                'notes' => trim($handoverNotes),
            ]);
        }
        $this->activityLogger->record('roster.clock_out', $roster, [], $user);

        return $roster->fresh(['user.role', 'substitute.role']);
    }

    public function assignSubstitute(DutyRoster $roster, User $substitute, User $actor): DutyRoster
    {
        if ($roster->roster_status !== 'Scheduled') {
            throw ValidationException::withMessages(['user_id' => 'This shift was cancelled, so no substitute can be assigned.']);
        }
        $isDutyPersonnel = $substitute->isDutyEligible();
        if (! $isDutyPersonnel) {
            throw ValidationException::withMessages(['user_id' => 'Only active duty personnel can be assigned as a substitute.']);
        }

        $roster->update(['substitute_user_id' => $substitute->id, 'attendance_status' => 'Substituted']);
        $this->event($roster, $substitute, 'Substitute Assigned', now(config('app.operational_timezone')), recordedBy: $actor);
        $this->activityLogger->record('roster.substitute_assigned', $roster, ['substitute_user_id' => $substitute->id], $actor);

        return $roster->fresh(['user.role', 'substitute.role']);
    }

    public function markOverdueShiftsAbsent(): int
    {
        $now = now(config('app.operational_timezone'));
        $count = 0;
        DutyRoster::query()
            ->whereDate('shift_date', $now->toDateString())
            ->where('roster_status', 'Scheduled')
            ->where('attendance_status', 'Not Started')
            ->get()
            ->each(function (DutyRoster $roster) use ($now, &$count): void {
                if ($now->lte($this->shiftTime($roster, $roster->start_time)->addMinutes(15))) {
                    return;
                }
                $roster->update(['attendance_status' => 'Absent', 'absence_escalated_at' => $now]);
                $this->event($roster, $roster->user, 'Absent', $now, reason: 'No clock-in within the 15-minute grace period.');
                $this->activityLogger->record('roster.absence_escalated', $roster, ['user_id' => $roster->user_id]);
                $count++;
            });

        return $count;
    }

    private function assertAssigned(DutyRoster $roster, User $user): void
    {
        if (! in_array($user->id, array_filter([$roster->user_id, $roster->substitute_user_id]), true)) {
            abort(403, 'This shift is assigned to another person.');
        }
    }

    private function shiftTime(DutyRoster $roster, string $time): Carbon
    {
        return Carbon::parse($roster->shift_date->toDateString().' '.$time, config('app.operational_timezone'));
    }

    /** @param array<string, mixed>|null $context */
    private function event(DutyRoster $roster, User $user, string $type, Carbon $occurredAt, ?string $reason = null, ?array $context = null, ?User $recordedBy = null): void
    {
        DutyAttendanceEvent::query()->create([
            'duty_roster_id' => $roster->id,
            'user_id' => $user->id,
            'event_type' => $type,
            'occurred_at' => $occurredAt,
            'reason' => $reason,
            'context' => $context,
            'recorded_by' => $recordedBy?->id,
        ]);
    }
}
