<?php

namespace App\Livewire\Admin;

use App\Models\ClassDay;
use App\Models\LabClass;
use App\Models\User;
use App\Services\ClassCoverService;
use App\Services\RoomSignInService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

/**
 * A lecturer's own classes for the next two weeks: say they are away on a date and who covers, answer "are you there?"
 * when they forgot to scan in, see who has come to today's class, and see the classes they cover for colleagues.
 */
class MyClasses extends Component
{
    public const DAYS_AHEAD = 14;

    public ?int $leaveClassId = null;

    public ?string $leaveDate = null;

    public ?int $substituteId = null;

    public ?string $successMessage = null;

    /** The class and date being moved, and where to. */
    public ?int $moveClassId = null;

    public ?string $moveFrom = null;

    public ?string $moveTo = null;

    public string $moveStart = '';

    public string $moveEnd = '';

    public function mount(ClassCoverService $cover): void
    {
        abort_unless($cover->mayTeach(auth()->user()), 403);
    }

    public function here(int $classId, ClassCoverService $cover): void
    {
        $class = LabClass::query()->findOrFail($classId);
        $cover->confirmHere($class, auth()->user());
        $this->successMessage = 'Thanks. '.$class->name.' is marked as taught by you today.';
    }

    public function startLeave(int $classId, string $date): void
    {
        $this->closeMove();
        $this->leaveClassId = $classId;
        $this->leaveDate = Carbon::parse($date)->toDateString();
        $this->substituteId = null;
        $this->successMessage = null;
    }

    public function closeLeave(): void
    {
        $this->reset('leaveClassId', 'leaveDate', 'substituteId');
    }

    public function saveLeave(ClassCoverService $cover): void
    {
        $this->validate(['leaveClassId' => ['required', 'integer'], 'leaveDate' => ['required', 'date', 'after_or_equal:today'], 'substituteId' => ['nullable', 'integer', 'exists:users,id']]);
        $class = LabClass::query()->with(['room', 'lecturer'])->findOrFail($this->leaveClassId);
        $substitute = $this->substituteId ? User::query()->findOrFail($this->substituteId) : null;
        $cover->takeLeave($class, Carbon::parse($this->leaveDate), auth()->user(), $substitute);
        $this->successMessage = $substitute
            ? "Saved. {$substitute->full_name} covers {$class->name} on ".Carbon::parse($this->leaveDate)->format('D j M').' and has been told.'
            : "Saved. You are away from {$class->name} on ".Carbon::parse($this->leaveDate)->format('D j M').'; the lab manager holds the class list in a fire.';
        $this->closeLeave();
    }

    public function cancelLeave(int $classId, string $date, ClassCoverService $cover): void
    {
        $class = LabClass::query()->findOrFail($classId);
        $cover->cancelLeave($class, Carbon::parse($date), auth()->user());
        $this->successMessage = 'Back to normal: you teach '.$class->name.' on '.Carbon::parse($date)->format('D j M').'.';
    }

    public function startMove(int $classId, string $date): void
    {
        $class = LabClass::query()->findOrFail($classId);
        $this->closeLeave();
        $this->moveClassId = $classId;
        $this->moveFrom = Carbon::parse($date)->toDateString();
        $this->moveTo = null;
        $this->moveStart = substr((string) $class->starts_at, 0, 5);
        $this->moveEnd = substr((string) $class->ends_at, 0, 5);
        $this->successMessage = null;
        $this->resetErrorBag();
    }

    public function closeMove(): void
    {
        $this->reset('moveClassId', 'moveFrom', 'moveTo', 'moveStart', 'moveEnd');
        $this->resetErrorBag();
    }

    public function saveMove(ClassCoverService $cover): void
    {
        $this->validate([
            'moveClassId' => ['required', 'integer'], 'moveFrom' => ['required', 'date'], 'moveTo' => ['required', 'date', 'after_or_equal:today'],
            'moveStart' => ['required', 'date_format:H:i'], 'moveEnd' => ['required', 'date_format:H:i', 'after:moveStart'],
        ], ['moveTo.required' => 'Pick the new date.', 'moveTo.after_or_equal' => 'Pick a date from today on.', 'moveEnd.after' => 'The class must end after it starts.']);
        $class = LabClass::query()->findOrFail($this->moveClassId);
        $from = Carbon::parse($this->moveFrom);
        $to = Carbon::parse($this->moveTo);
        try {
            $cover->move($class, $from, $to, $this->moveStart, $this->moveEnd, auth()->user());
        } catch (ValidationException $refused) {
            $this->addError('moveTo', $refused->validator->errors()->first('move'));

            return;
        }
        $this->successMessage = "Moved. {$class->name} is on {$to->format('D j M')} {$this->moveStart}–{$this->moveEnd} instead of {$from->format('D j M')}. "
            .'In a fire, its class list counts on the new date; the duty roster follows.';
        $this->closeMove();
    }

    public function undoMove(int $classId, string $date, ClassCoverService $cover): void
    {
        $class = LabClass::query()->findOrFail($classId);
        $cover->undoMove($class, Carbon::parse($date), auth()->user());
        $this->successMessage = 'Back to normal: '.$class->name.' is on '.Carbon::parse($date)->format('D j M').' as usual.';
    }

    public function render(ClassCoverService $cover, RoomSignInService $signIns): View
    {
        $user = auth()->user();
        $today = ClassCoverService::today();

        $dates = $this->dates($cover, $signIns, $user, $today);

        return view('livewire.admin.my-classes', [
            'dates' => $dates,
            'live' => $dates->contains(fn (array $row) => $row['register'] !== null && ! $row['ended']),
            'today' => $today,
            'colleagues' => User::query()->with('role')->where('user_status', 'Active')->where('id', '!=', $user->id)->orderBy('full_name')->get()
                ->filter(fn (User $person) => $cover->mayTeach($person))->values(),
        ]);
    }

    /** Every date in the next two weeks with a class this person teaches or covers, and what is planned for it. */
    private function dates(ClassCoverService $cover, RoomSignInService $signIns, User $user, Carbon $today): Collection
    {
        $classes = $cover->classesFor($user);
        $days = ClassDay::query()->with('substitute')->whereIn('lab_class_id', $classes->pluck('id'))
            ->whereBetween('date', [$today->toDateString(), $today->copy()->addDays(self::DAYS_AHEAD)->toDateString()])->get()
            ->keyBy(fn (ClassDay $day) => $day->lab_class_id.'|'.$day->date->toDateString());
        $rows = collect();
        for ($offset = 0; $offset <= self::DAYS_AHEAD; $offset++) {
            $date = $today->copy()->addDays($offset);
            foreach ($classes as $class) {
                $day = $days->get($class->id.'|'.$date->toDateString());
                $session = $class->sessionOn($date, $day, true);
                // A date the class was moved away from still shows, so the lecturer can see and undo it.
                if (! $session && $day?->session !== 'moved') {
                    continue;
                }
                $mine = (int) $class->lecturer_id === (int) $user->id;
                // A class of a colleague only shows on the dates this person covers it.
                if (! $mine && ! ($day?->status === 'covered' && (int) $day->substitute_id === (int) $user->id)) {
                    continue;
                }
                $isToday = $offset === 0;
                $clock = fn (int $minutes = 0) => now()->addMinutes($minutes)->timezone(config('app.operational_timezone'))->format('H:i:s');
                // Students can scan in a little before the class starts, so the count shows from then on.
                $open = $isToday && $session && $clock(RoomSignInService::EARLY_CHECK_IN_MINUTES) >= $session['starts_at'];
                $rows->push([
                    'class' => $class,
                    'date' => $date,
                    'day' => $day,
                    'mine' => $mine,
                    'isToday' => $isToday,
                    'scanned' => $scanned = $isToday && $cover->scannedIn($class, $user->id),
                    'asked' => $isToday && ! $scanned && $day?->asked_at && ! in_array($day->status, ['here', 'leave', 'covered'], true),
                    'ended' => $isToday && $clock() >= ($session['ends_at'] ?? (string) $class->ends_at),
                    'session' => $session,
                    'register' => $open ? $signIns->register($class) : null,
                ]);
            }
        }

        return $rows;
    }
}
