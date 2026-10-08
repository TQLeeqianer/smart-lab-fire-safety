<?php

namespace App\Livewire\Admin;

use App\Models\DutyRoster as Roster;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class DutyRoster extends Component
{
    public int $weekOffset = 0;

    public bool $showForm = false;

    public ?int $editingRosterId = null;

    public ?int $userId = null;

    public string $shiftDate = '';

    public string $startTime = '08:00';

    public string $endTime = '16:00';

    public string $rosterStatus = 'Scheduled';

    public ?string $successMessage = null;

    public function previousWeek(): void
    {
        $this->weekOffset--;
    }

    public function nextWeek(): void
    {
        $this->weekOffset++;
    }

    public function goToCurrentWeek(): void
    {
        $this->weekOffset = 0;
    }

    public function openForm(): void
    {
        $this->successMessage = null;
        $this->reset('editingRosterId', 'userId');
        $this->shiftDate = today(config('app.operational_timezone'))->addWeeks($this->weekOffset)->toDateString();
        $this->startTime = '08:00';
        $this->endTime = '16:00';
        $this->rosterStatus = 'Scheduled';
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $roster = Roster::query()->findOrFail($id);
        $this->editingRosterId = $roster->id;
        $this->userId = $roster->user_id;
        $this->shiftDate = $roster->shift_date->toDateString();
        $this->startTime = substr((string) $roster->start_time, 0, 5);
        $this->endTime = substr((string) $roster->end_time, 0, 5);
        $this->rosterStatus = $roster->roster_status;
        $this->showForm = true;
    }

    public function save(ActivityLogger $activityLogger): void
    {
        $data = $this->validate([
            'userId' => ['required', Rule::exists('users', 'id')->where('user_status', 'Active')],
            'shiftDate' => ['required', 'date'],
            'startTime' => ['required', 'date_format:H:i'],
            'endTime' => ['required', 'date_format:H:i', 'after:startTime'],
            'rosterStatus' => ['required', 'in:Scheduled,Inactive'],
        ]);

        $attributes = [
            'user_id' => $data['userId'],
            'shift_date' => $data['shiftDate'],
            'start_time' => $data['startTime'],
            'end_time' => $data['endTime'],
            'roster_status' => $data['rosterStatus'],
        ];
        if (! $this->isActiveDutyPersonnel($attributes['user_id'])) {
            throw ValidationException::withMessages(['userId' => 'Only active duty personnel can be assigned to a shift.']);
        }
        $this->ensureNoOverlap($attributes);

        $wasEditing = $this->editingRosterId !== null;
        $roster = $wasEditing
            ? tap(Roster::query()->findOrFail($this->editingRosterId))->update($attributes)
            : Roster::query()->create($attributes);
        $activityLogger->record($wasEditing ? 'roster.updated' : 'roster.created', $roster);

        $this->reset('showForm', 'userId', 'editingRosterId');
        $this->startTime = '08:00';
        $this->endTime = '16:00';
        $this->rosterStatus = 'Scheduled';
        $this->successMessage = $wasEditing ? 'Shift updated successfully.' : 'Shift assigned successfully.';
    }

    public function cancel(int $id, ActivityLogger $activityLogger): void
    {
        $roster = Roster::query()->findOrFail($id);
        $roster->update(['roster_status' => 'Inactive']);
        $activityLogger->record('roster.cancelled', $roster);
    }

    public function render(): View
    {
        $today = today(config('app.operational_timezone'));
        $weekStart = $today->copy()->addWeeks($this->weekOffset)->startOfWeek();

        return view('livewire.admin.duty-roster', [
            'today' => $today,
            'weekStart' => $weekStart,
            'rosters' => Roster::query()->with('user.role')->whereBetween('shift_date', [$weekStart, $weekStart->copy()->addDays(6)])->orderBy('start_time')->get()
                ->each(fn (Roster $roster) => $roster->setAttribute('display_status', $roster->displayStatus())),
            'personnel' => User::query()->where('user_status', 'Active')->whereHas('role', fn ($query) => $query->where('role_name', 'Duty Personnel'))->orderBy('full_name')->get(),
        ]);
    }

    private function isActiveDutyPersonnel(int $userId): bool
    {
        return User::query()
            ->whereKey($userId)
            ->where('user_status', 'Active')
            ->whereHas('role', fn ($query) => $query->where('role_name', 'Duty Personnel'))
            ->exists();
    }

    /** @param array<string, mixed> $attributes */
    private function ensureNoOverlap(array $attributes): void
    {
        if ($attributes['roster_status'] !== 'Scheduled') {
            return;
        }

        $overlap = Roster::query()
            ->where('user_id', $attributes['user_id'])
            ->whereDate('shift_date', $attributes['shift_date'])
            ->where('roster_status', 'Scheduled')
            ->when($this->editingRosterId, fn ($query) => $query->whereKeyNot($this->editingRosterId))
            ->where('start_time', '<', $attributes['end_time'])
            ->where('end_time', '>', $attributes['start_time'])
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages(['startTime' => 'This personnel already has an overlapping scheduled or active shift.']);
        }
    }
}
