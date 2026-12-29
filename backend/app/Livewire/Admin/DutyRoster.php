<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\UploadsTimetable;
use App\Models\Building;
use App\Models\DutyRoster as Roster;
use App\Models\NotificationRecipient;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class DutyRoster extends Component
{
    use UploadsTimetable;
    use WithPagination;

    /** The timetable upload is open above the roster. */
    public bool $showUpload = false;

    public int $weekOffset = 0;

    public int $monthOffset = 0;

    /** The day picked in the header (Y-m-d): shown marked in Week and Month, and alone in List. */
    public string $pickedDate = '';

    public string $viewMode = 'week';

    public string $search = '';

    public string $status = 'All';

    public bool $showForm = false;

    public ?int $editingRosterId = null;

    public ?int $userId = null;

    public string $shiftDate = '';

    public string $startTime = '08:00';

    public string $endTime = '16:00';

    public string $rosterStatus = 'Scheduled';

    /** The building this shift looks after; empty means every building. */
    public ?int $buildingId = null;

    /** none, daily, weekdays or weekly: adds the same shift on more days, up to $repeatUntil. */
    public string $repeat = 'none';

    public string $repeatUntil = '';

    public const REPEATS = ['none' => 'Does not repeat', 'daily' => 'Every day', 'weekdays' => 'Every weekday (Mon to Fri)', 'weekly' => 'Every week on the same day'];

    public const MAX_REPEAT_DAYS = 92;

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

    /** Shows the week and month of the picked day. A date that is still being typed is left alone. */
    public function goToDate(string $date): void
    {
        if ($date === '') {
            $this->pickedDate = '';
            $this->resetPage();

            return;
        }
        if (! Carbon::hasFormat($date, 'Y-m-d')) {
            return;
        }
        $day = Carbon::parse($date, config('app.operational_timezone'));
        if ($day->year < 2000 || $day->year > 2100) {
            return;
        }
        $today = today(config('app.operational_timezone'));
        $this->pickedDate = $day->toDateString();
        $this->weekOffset = (int) round($today->copy()->startOfWeek()->diffInWeeks($day->copy()->startOfWeek()));
        $this->monthOffset = ($day->year - $today->year) * 12 + $day->month - $today->month;
        $this->resetPage();
    }

    public function previousPeriod(): void
    {
        $this->pickedDate = '';
        $this->resetPage();
        $this->viewMode === 'week' ? $this->previousWeek() : $this->monthOffset--;
    }

    public function nextPeriod(): void
    {
        $this->pickedDate = '';
        $this->resetPage();
        $this->viewMode === 'week' ? $this->nextWeek() : $this->monthOffset++;
    }

    public function goToCurrentPeriod(): void
    {
        $this->pickedDate = '';
        $this->resetPage();
        $this->weekOffset = 0;
        $this->monthOffset = 0;
    }

    public function updatedViewMode(string $mode): void
    {
        if (! in_array($mode, ['week', 'month', 'list'], true)) {
            $this->viewMode = 'week';
        }
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function openForm(): void
    {
        $this->successMessage = null;
        $this->reset('editingRosterId', 'userId', 'buildingId', 'repeat', 'repeatUntil');
        $this->resetValidation();
        $this->shiftDate = $this->pickedDate ?: today(config('app.operational_timezone'))->addWeeks($this->weekOffset)->toDateString();
        $this->startTime = '08:00';
        $this->endTime = '16:00';
        $this->rosterStatus = 'Scheduled';
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $roster = Roster::query()->findOrFail($id);
        $this->resetValidation();
        $this->reset('repeat', 'repeatUntil');
        $this->editingRosterId = $roster->id;
        $this->userId = $roster->user_id;
        $this->buildingId = $roster->building_id;
        $this->shiftDate = $roster->shift_date->toDateString();
        $this->startTime = substr((string) $roster->start_time, 0, 5);
        $this->endTime = substr((string) $roster->end_time, 0, 5);
        $this->rosterStatus = $roster->roster_status;
        $this->showForm = true;
    }

    public function save(ActivityLogger $activityLogger): void
    {
        $repeating = $this->editingRosterId === null && $this->repeat !== 'none';
        $data = $this->validate([
            'userId' => ['required', Rule::exists('users', 'id')->where('user_status', 'Active')],
            'buildingId' => ['nullable', 'integer', 'exists:buildings,id'],
            'shiftDate' => ['required', 'date'],
            'startTime' => ['required', 'date_format:H:i'],
            'endTime' => ['required', 'date_format:H:i', 'different:startTime'],
            'rosterStatus' => ['required', 'in:Scheduled,Inactive'],
            'repeat' => ['required', Rule::in(array_keys(self::REPEATS))],
            'repeatUntil' => $repeating
                ? ['required', 'date', 'after:shiftDate', 'before_or_equal:'.Carbon::parse($this->shiftDate ?: 'today')->addDays(self::MAX_REPEAT_DAYS)->toDateString()]
                : ['nullable'],
        ], [
            'endTime.different' => 'The end time must be different from the start time.',
            'repeatUntil.required' => 'Choose the last day to repeat this shift on.',
            'repeatUntil.after' => 'The last day must be after the first shift.',
            'repeatUntil.before_or_equal' => 'Repeat a shift for up to 3 months at a time.',
        ]);

        $attributes = [
            'user_id' => $data['userId'],
            'building_id' => $data['buildingId'] ?: null,
            'shift_date' => $data['shiftDate'],
            'start_time' => $data['startTime'],
            'end_time' => $data['endTime'],
            'roster_status' => $data['rosterStatus'],
        ];
        if (! $this->isActiveDutyPersonnel($attributes['user_id'])) {
            throw ValidationException::withMessages(['userId' => 'Only active duty personnel can be assigned to a shift.']);
        }
        if ($repeating) {
            $this->saveRepeating($attributes, $activityLogger);

            return;
        }
        $original = $this->editingRosterId ? Roster::query()->find($this->editingRosterId) : null;
        $timesChanged = ! $original
            || $original->shift_date->toDateString() !== $attributes['shift_date']
            || Roster::normalizeTime($original->start_time) !== Roster::normalizeTime($attributes['start_time'])
            || Roster::normalizeTime($original->end_time) !== Roster::normalizeTime($attributes['end_time']);
        if ($attributes['roster_status'] === 'Scheduled' && $timesChanged && Roster::hasEnded($attributes['shift_date'], $attributes['end_time'], $attributes['start_time'])) {
            throw ValidationException::withMessages(['shiftDate' => 'This shift would already be over. Choose a date and end time in the future.']);
        }
        $this->ensureNoOverlap($attributes);

        $wasEditing = $this->editingRosterId !== null;
        $roster = $wasEditing
            ? tap(Roster::query()->findOrFail($this->editingRosterId))->update($attributes)
            : Roster::query()->create($attributes);
        $activityLogger->record($wasEditing ? 'roster.updated' : 'roster.created', $roster);

        $this->closeForm($wasEditing ? 'Shift updated successfully.' : 'Shift assigned successfully.');
    }

    /**
     * Adds the shift on every matching day up to the last day. Days that are already over, or that clash with this
     * person's other shifts, are left out and named in the message rather than stopping the rest.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function saveRepeating(array $attributes, ActivityLogger $activityLogger): void
    {
        $created = 0;
        $skipped = [];
        foreach ($this->repeatDates(Carbon::parse($this->shiftDate), Carbon::parse($this->repeatUntil)) as $date) {
            $shift = ['shift_date' => $date->toDateString()] + $attributes;
            if ($shift['roster_status'] === 'Scheduled'
                && (Roster::hasEnded($date, $shift['end_time'], $shift['start_time']) || Roster::clashes($shift['user_id'], $date, $shift['start_time'], $shift['end_time']))) {
                $skipped[] = $date->format('j M');

                continue;
            }
            $activityLogger->record('roster.created', Roster::query()->create($shift));
            $created++;
        }
        if ($created === 0) {
            throw ValidationException::withMessages(['repeatUntil' => 'No shifts were added: every one of these days is already over or clashes with this person\'s other shifts.']);
        }

        $message = $created.' '.str('shift')->plural($created).' assigned.';
        if ($skipped !== []) {
            $message .= ' Skipped '.implode(', ', $skipped).' (already over or clashing with this person\'s other shifts).';
        }
        $this->closeForm($message);
    }

    /** @return list<Carbon> */
    private function repeatDates(Carbon $first, Carbon $last): array
    {
        $dates = [];
        for ($day = $first->copy()->startOfDay(); $day->lte($last); $day->addDay()) {
            if ($this->repeat === 'daily' || ($this->repeat === 'weekdays' && $day->isWeekday()) || ($this->repeat === 'weekly' && $day->dayOfWeek === $first->dayOfWeek)) {
                $dates[] = $day->copy();
            }
        }

        return $dates;
    }

    private function closeForm(string $message): void
    {
        $this->reset('showForm', 'userId', 'editingRosterId', 'buildingId', 'repeat', 'repeatUntil');
        $this->startTime = '08:00';
        $this->endTime = '16:00';
        $this->rosterStatus = 'Scheduled';
        $this->successMessage = $message;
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
        $month = $today->copy()->startOfMonth()->addMonths($this->monthOffset);
        $periodStart = $this->viewMode === 'week' ? $weekStart->copy() : $month->copy()->startOfMonth();
        $periodEnd = $this->viewMode === 'week' ? $weekStart->copy()->addDays(6) : $month->copy()->endOfMonth();
        if ($this->viewMode === 'list' && $this->pickedDate !== '') {
            $periodStart = $periodEnd = Carbon::parse($this->pickedDate, config('app.operational_timezone'));
        }
        $query = Roster::query()->with(['user.role', 'building'])
            ->betweenDates($periodStart, $periodEnd)
            ->when($this->search !== '', fn ($builder) => $builder->whereHas('user', fn ($user) => $user->where('full_name', 'like', "%{$this->search}%")))
            ->when($this->status !== 'All', fn ($builder) => $builder->where('roster_status', $this->status))
            ->orderBy('shift_date')->orderBy('start_time');
        $rosters = $this->viewMode === 'list' ? $query->paginate(12) : $query->get();
        $rosterCollection = $this->viewMode === 'list' ? $rosters->getCollection() : $rosters;
        $rosterCollection->each(fn (Roster $roster) => $roster->setAttribute('display_status', $roster->displayStatus()));

        return view('livewire.admin.duty-roster', [
            'today' => $today,
            'weekStart' => $weekStart,
            'month' => $month,
            'periodStart' => $periodStart,
            'periodEnd' => $periodEnd,
            'rosters' => $rosters,
            'personnel' => User::query()->dutyEligible()->orderBy('full_name')->get(),
            // People on duty only get Telegram alerts through a recipient linked to them in Notifications.
            'telegramUserIds' => NotificationRecipient::query()->where('is_active', true)->whereNotNull('user_id')->pluck('user_id')->unique(),
            'buildings' => Building::query()->inUse()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function isActiveDutyPersonnel(int $userId): bool
    {
        return User::query()->whereKey($userId)->dutyEligible()->exists();
    }

    /** @param array<string, mixed> $attributes */
    private function ensureNoOverlap(array $attributes): void
    {
        if ($attributes['roster_status'] === 'Scheduled'
            && Roster::clashes($attributes['user_id'], $attributes['shift_date'], $attributes['start_time'], $attributes['end_time'], $this->editingRosterId)) {
            throw ValidationException::withMessages(['startTime' => 'This personnel already has an overlapping scheduled or active shift.']);
        }
    }
}
