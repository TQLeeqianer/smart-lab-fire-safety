<?php

namespace App\Services;

use App\Models\Area;
use App\Models\ClassDay;
use App\Models\LabClass;
use App\Models\NotificationRecipient;
use App\Models\RoomPresence;
use App\Models\TelegramBotSetting;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Who teaches a class today. Normally its lecturer; on a day they are on leave, the colleague covering, or nobody (then
 * the lab manager holds the class list in a fire). A lecturer who has not scanned in 15 minutes after the start is
 * asked once whether they came; 10 minutes without an answer, the lab managers are told.
 */
class ClassCoverService
{
    public const ASK_AFTER_MINUTES = 15;

    public const ESCALATE_AFTER_MINUTES = 10;

    public function __construct(private readonly ActivityLogger $activity, private readonly TelegramBotApi $telegram) {}

    public static function today(): Carbon
    {
        return now()->timezone(config('app.operational_timezone'))->startOfDay();
    }

    public function dayOf(LabClass $class, ?CarbonInterface $date = null): ?ClassDay
    {
        return ClassDay::query()->where('lab_class_id', $class->id)->whereDate('date', ($date ?? self::today())->toDateString())->first();
    }

    /** The person who teaches this class on that date: the substitute, nobody (on leave, no cover) or the lecturer. */
    public function teacherFor(LabClass $class, ?CarbonInterface $date = null): ?User
    {
        $day = $this->dayOf($class, $date);

        return match ($day?->status) {
            'covered' => $day->substitute,
            'leave' => null,
            default => $class->lecturer,
        };
    }

    /** Puts today's teacher on each class as `teacher` and today's change as `today`, for lists and the fire board. */
    public function withTeachers(Collection $classes): Collection
    {
        $days = ClassDay::query()->with('substitute')->whereIn('lab_class_id', $classes->pluck('id'))
            ->whereDate('date', self::today()->toDateString())->get()->keyBy('lab_class_id');

        return $classes->each(function (LabClass $class) use ($days): void {
            $day = $days->get($class->id);
            $class->setAttribute('today', $day);
            $class->setRelation('teacher', match ($day?->status) {
                'covered' => $day->substitute,
                'leave' => null,
                default => $class->lecturer,
            });
            // Asked first, then answered or scanned in: the lab manager must see that the teacher is there.
            $class->setAttribute('teacher_here', $day?->status === 'here'
                || ($day?->asked_at && $class->teacher && $this->scannedIn($class, $class->teacher->id)));
        });
    }

    /** The lecturer is away on that date. With a substitute, the class is theirs that day; without, the lab manager's. */
    public function takeLeave(LabClass $class, CarbonInterface $date, User $by, ?User $substitute = null): ClassDay
    {
        $this->assertMayChange($class, $by);
        if ($substitute && ! $this->mayTeach($substitute)) {
            throw ValidationException::withMessages(['substitute' => 'Only a lecturer or lab manager can cover a class.']);
        }
        $day = $this->saveDay($class, $date, ['status' => $substitute ? 'covered' : 'leave', 'substitute_id' => $substitute?->id, 'changed_by' => $by->id]);
        $this->activity->record($substitute ? 'class.covered' : 'class.leave', $class, ['date' => $date->toDateString(), 'substitute' => $substitute?->full_name], $by);
        $when = $class->name.' on '.$date->format('D j M').' '.substr((string) $class->starts_at, 0, 5);
        if ($substitute) {
            $this->tell($substitute, "You are covering {$when} in {$class->room?->name} for {$class->lecturer?->full_name}. Scan the lab door QR when you arrive; the class list is yours that day.");
        } else {
            $this->tellManagers("{$class->lecturer?->full_name} is on leave for {$when} in {$class->room?->name}, with no cover. In a fire, the lab manager holds this class list.");
        }

        return $day;
    }

    /** Back to the timetable for that date. */
    public function cancelLeave(LabClass $class, CarbonInterface $date, User $by): void
    {
        $this->assertMayChange($class, $by);
        $day = $this->dayOf($class, $date);
        // A moved class keeps its new date; only who teaches goes back to normal.
        $day?->session ? $day->update(['status' => null, 'substitute_id' => null, 'changed_by' => $by->id]) : $day?->delete();
        $this->activity->record('class.leave_cancelled', $class, ['date' => $date->toDateString()], $by);
    }

    /**
     * One week's class moves to another date and time ("Tuesday's class is on next Thursday instead"). On the old date
     * nobody is expected in the lab for it; on the new date the class list counts in a fire, and the roster follows.
     */
    public function move(LabClass $class, CarbonInterface $from, CarbonInterface $to, string $start, string $end, User $by): void
    {
        $this->assertMayChange($class, $by);
        $today = self::today();
        $fail = fn (string $why) => throw ValidationException::withMessages(['move' => $why]);
        $fromDay = $this->dayOf($class, $from);
        if ($from->lt($today) || $to->lt($today)) {
            $fail('Pick dates from today on.');
        }
        if ($from->isSameDay($to)) {
            $fail('Pick a different date to move the class to.');
        }
        if ($class->weekday !== $from->isoWeekday() || $fromDay?->session !== null) {
            $fail($class->name.' does not run on '.$from->format('D j M').' as usual, so it cannot be moved from there.');
        }
        if ($class->weekday === $to->isoWeekday() || $this->dayOf($class, $to)?->session !== null) {
            $fail($class->name.' already runs on '.$to->format('D j M').'. Pick another date.');
        }
        if (! preg_match('/^\d{2}:\d{2}$/', $start) || ! preg_match('/^\d{2}:\d{2}$/', $end) || $start >= $end) {
            $fail('The new class must end after it starts, on the same day.');
        }
        $this->saveDay($class, $from, ['session' => 'moved', 'moved_to' => $to->toDateString(), 'changed_by' => $by->id]);
        $this->saveDay($class, $to, ['session' => 'extra', 'starts_at' => $start.':00', 'ends_at' => $end.':00', 'moved_from' => $from->toDateString(), 'changed_by' => $by->id]);
        $this->activity->record('class.moved', $class, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'starts_at' => $start, 'ends_at' => $end], $by);
    }

    /** Puts a moved class back on its usual date. */
    public function undoMove(LabClass $class, CarbonInterface $from, User $by): void
    {
        $this->assertMayChange($class, $by);
        $fromDay = $this->dayOf($class, $from);
        if ($fromDay?->session !== 'moved') {
            return;
        }
        $toDay = $fromDay->moved_to ? $this->dayOf($class, $fromDay->moved_to) : null;
        foreach ([$fromDay, $toDay] as $day) {
            if (! $day) {
                continue;
            }
            // Keep the row only while it still says something about who teaches that day.
            $day->status || $day->asked_at ? $day->update(['session' => null, 'starts_at' => null, 'ends_at' => null, 'moved_to' => null, 'moved_from' => null]) : $day->delete();
        }
        $this->activity->record('class.move_undone', $class, ['from' => $from->toDateString()], $by);
    }

    /** The lecturer answered "I am here, I forgot to scan". */
    public function confirmHere(LabClass $class, User $by): void
    {
        $this->assertMayChange($class, $by);
        $this->saveDay($class, self::today(), ['status' => 'here', 'substitute_id' => null, 'changed_by' => $by->id]);
        $this->activity->record('class.here', $class, [], $by);
    }

    /**
     * A colleague turned up and scanned the door with nobody else teaching: they take today's class. The lecturer and
     * lab managers are told, so a wrong claim is seen at once.
     */
    public function cover(LabClass $class, User $substitute): ClassDay
    {
        if (! $this->mayTeach($substitute)) {
            throw ValidationException::withMessages(['cover' => 'Only a lecturer or lab manager can cover a class.']);
        }
        if (! $this->coverable($class, $substitute)) {
            throw ValidationException::withMessages(['cover' => 'Someone is already teaching this class today.']);
        }
        $day = $this->saveDay($class, self::today(), ['status' => 'covered', 'substitute_id' => $substitute->id, 'changed_by' => $substitute->id]);
        $this->activity->record('class.covered', $class, ['date' => self::today()->toDateString(), 'substitute' => $substitute->full_name, 'at_door' => true], $substitute);
        $text = "{$substitute->full_name} is covering {$class->name} in {$class->room?->name} today.";
        if ($class->lecturer && $class->lecturer->id !== $substitute->id) {
            $this->tell($class->lecturer, $text.' If that is wrong, open My classes.');
        }
        $this->tellManagers($text);

        return $day;
    }

    /** The class in this room, now or about to start, that this person may take over today. */
    public function coverableIn(Area $room, User $user): ?LabClass
    {
        return LabClass::query()->with('lecturer')->where('area_id', $room->id)
            ->where(fn ($query) => $query->inSession()->orWhere(fn ($soon) => $soon->inSession(now()->addMinutes(RoomSignInService::EARLY_CHECK_IN_MINUTES))))
            ->orderBy('starts_at')->get()->first(fn (LabClass $class) => $this->coverable($class, $user));
    }

    /** May this person take over today's class at the door? Only when its lecturer is not in and nobody else covers. */
    public function coverable(LabClass $class, User $user): bool
    {
        if (! $this->mayTeach($user) || (int) $class->lecturer_id === (int) $user->id) {
            return false;
        }
        $day = $this->dayOf($class);
        if ($day?->status === 'covered') {
            return false;
        }
        if ($day?->status === 'leave') {
            return true;
        }

        return $day?->status !== 'here' && ! ($class->lecturer_id && $this->scannedIn($class, $class->lecturer_id));
    }

    /** Asks teachers who have not scanned in, and tells the lab managers when nobody answers. Runs every minute. */
    public function checkTeachers(): int
    {
        $now = now();
        $changed = 0;
        $classes = LabClass::query()->inSession()->with(['lecturer', 'room'])->get();
        foreach ($this->withTeachers($classes) as $class) {
            $teacher = $class->teacher;
            $day = $class->today;
            if (! $teacher || $day?->status === 'here' || $this->scannedIn($class, $teacher->id)) {
                continue;
            }
            $start = self::today()->setTimeFromTimeString($class->sessionOn(self::today(), $day, true)['starts_at'] ?? (string) $class->starts_at);
            if ($now->lt($start->copy()->addMinutes(self::ASK_AFTER_MINUTES)) || $day?->escalated_at) {
                continue;
            }
            if (! $day?->asked_at) {
                $day = $this->saveDay($class, self::today(), ['asked_at' => $now]);
                $this->tell($teacher, "{$class->name} in {$class->room?->name} started at ".substr((string) $class->starts_at, 0, 5).' and you have not scanned in. Are you there today? Open My classes to answer: '.route('admin.my-classes'));
                $changed++;
            } elseif ($now->gte($day->asked_at->copy()->addMinutes(self::ESCALATE_AFTER_MINUTES))) {
                $day->update(['escalated_at' => $now]);
                $this->tellManagers("{$teacher->full_name} has not scanned in to {$class->name} in {$class->room?->name} and did not answer for ".self::ESCALATE_AFTER_MINUTES.' minutes. Nobody may be holding this class list. Check Classes: '.route('admin.classes'));
                $changed++;
            }
        }

        return $changed;
    }

    /** Did this person scan the lab door for this class today? */
    public function scannedIn(LabClass $class, int $userId): bool
    {
        return RoomPresence::query()->where('lab_class_id', $class->id)->where('user_id', $userId)
            ->where('signed_in_at', '>=', self::today()->copy()->utc())->exists();
    }

    public function mayTeach(User $user): bool
    {
        return $user->user_status === 'Active' && ($user->hasPermission('class.manage') || $user->role?->role_name === 'Lecturer');
    }

    /** Classes this person teaches, or covers on a coming date. */
    public function classesFor(User $user): Collection
    {
        $covering = ClassDay::query()->where('substitute_id', $user->id)->whereDate('date', '>=', self::today()->toDateString())->pluck('lab_class_id');

        return LabClass::query()->with(['room', 'lecturer'])->where('is_active', true)
            ->where(fn ($query) => $query->where('lecturer_id', $user->id)->orWhereIn('id', $covering))
            ->orderBy('weekday')->orderBy('starts_at')->get();
    }

    /** The date column holds a time part on some databases, so match it by date, never by the exact string. */
    private function saveDay(LabClass $class, CarbonInterface $date, array $values): ClassDay
    {
        $day = $this->dayOf($class, $date) ?? new ClassDay(['lab_class_id' => $class->id, 'date' => $date->toDateString()]);
        $day->fill($values)->save();

        return $day;
    }

    private function assertMayChange(LabClass $class, User $by): void
    {
        if ((int) $class->lecturer_id !== (int) $by->id && ! $by->hasPermission('class.manage')) {
            throw ValidationException::withMessages(['leave' => 'Only this class\'s lecturer or a lab manager can change it.']);
        }
    }

    /** A Telegram message to one person, when they have linked a private chat. Never stops the work if it fails. */
    private function tell(User $user, string $text): void
    {
        $setting = TelegramBotSetting::query()->active()->latest('id')->first();
        if (! $setting?->bot_token) {
            return;
        }
        NotificationRecipient::query()->where('user_id', $user->id)->where('is_active', true)->pluck('telegram_chat_id')->unique()
            ->each(fn (string $chatId) => rescue(fn () => $this->telegram->send($setting, $chatId, $text), report: false));
    }

    private function tellManagers(string $text): void
    {
        User::query()->with('role')->where('user_status', 'Active')->get()
            ->filter(fn (User $user) => $user->hasPermission('class.manage'))
            ->each(fn (User $user) => $this->tell($user, $text));
    }
}
