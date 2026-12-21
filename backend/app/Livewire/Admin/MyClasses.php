<?php

namespace App\Livewire\Admin;

use App\Models\ClassDay;
use App\Models\LabClass;
use App\Models\User;
use App\Services\ClassCoverService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Component;

/**
 * A lecturer's own classes for the next two weeks: say they are away on a date and who covers, answer "are you there?"
 * when they forgot to scan in, and see the classes they cover for colleagues.
 */
class MyClasses extends Component
{
    public const DAYS_AHEAD = 14;

    public ?int $leaveClassId = null;

    public ?string $leaveDate = null;

    public ?int $substituteId = null;

    public ?string $successMessage = null;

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

    public function render(ClassCoverService $cover): View
    {
        $user = auth()->user();
        $today = ClassCoverService::today();

        return view('livewire.admin.my-classes', [
            'dates' => $this->dates($cover, $user, $today),
            'today' => $today,
            'colleagues' => User::query()->with('role')->where('user_status', 'Active')->where('id', '!=', $user->id)->orderBy('full_name')->get()
                ->filter(fn (User $person) => $cover->mayTeach($person))->values(),
        ]);
    }

    /** Every date in the next two weeks with a class this person teaches or covers, and what is planned for it. */
    private function dates(ClassCoverService $cover, User $user, Carbon $today): Collection
    {
        $classes = $cover->classesFor($user);
        $days = ClassDay::query()->with('substitute')->whereIn('lab_class_id', $classes->pluck('id'))
            ->whereBetween('date', [$today->toDateString(), $today->copy()->addDays(self::DAYS_AHEAD)->toDateString()])->get()
            ->keyBy(fn (ClassDay $day) => $day->lab_class_id.'|'.$day->date->toDateString());
        $rows = collect();
        for ($offset = 0; $offset <= self::DAYS_AHEAD; $offset++) {
            $date = $today->copy()->addDays($offset);
            foreach ($classes->where('weekday', $date->isoWeekday()) as $class) {
                $day = $days->get($class->id.'|'.$date->toDateString());
                $mine = (int) $class->lecturer_id === (int) $user->id;
                // A class of a colleague only shows on the dates this person covers it.
                if (! $mine && ! ($day?->status === 'covered' && (int) $day->substitute_id === (int) $user->id)) {
                    continue;
                }
                $isToday = $offset === 0;
                $rows->push([
                    'class' => $class,
                    'date' => $date,
                    'day' => $day,
                    'mine' => $mine,
                    'isToday' => $isToday,
                    'scanned' => $isToday && $cover->scannedIn($class, $user->id),
                    'asked' => $isToday && $day?->asked_at && ! in_array($day->status, ['here', 'leave', 'covered'], true),
                    'ended' => $isToday && now()->timezone(config('app.operational_timezone'))->format('H:i:s') >= (string) $class->ends_at,
                ]);
            }
        }

        return $rows;
    }
}
