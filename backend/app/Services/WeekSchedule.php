<?php

namespace App\Services;

use App\Models\Area;
use App\Models\ClassDay;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * One person's next seven days of classes, with moved classes on their new date: the classes a student is in, or the
 * ones a lecturer teaches or covers. Also what to know about a room before a fire starts there.
 */
class WeekSchedule
{
    public const DAYS = 7;

    public function __construct(private readonly ClassCoverService $cover, private readonly DoorSafetySign $signs) {}

    /**
     * @return array{days: Collection<int, array<string, mixed>>, classes: Collection<int, array<string, mixed>>, next: ?array<string, mixed>, teaches: bool}
     */
    public function for(User $user): array
    {
        $now = now()->timezone(config('app.operational_timezone'));
        $clock = $now->format('H:i:s');
        $teaching = $this->cover->mayTeach($user) ? $this->cover->classesFor($user) : collect();
        $teaches = $teaching->isNotEmpty() || $user->role?->role_name === 'Lecturer';
        $classes = $teaches ? $teaching : $user->labClasses()->where('is_active', true)->get();
        $classes->load('room')->loadCount('students');
        $changes = ClassDay::query()->whereIn('lab_class_id', $classes->pluck('id'))
            ->whereBetween('date', [$now->toDateString(), $now->copy()->addDays(self::DAYS - 1)->toDateString()])->get()
            ->keyBy(fn (ClassDay $day) => $day->lab_class_id.'|'.$day->date->toDateString());

        $rows = collect();
        $days = collect();
        for ($offset = 0; $offset < self::DAYS; $offset++) {
            $date = $now->copy()->startOfDay()->addDays($offset);
            $found = $classes->map(fn ($class) => $this->row($class, $date, $changes->get($class->id.'|'.$date->toDateString()), $user, $teaches, $offset === 0, $clock))
                ->filter()->sortBy('start')->values();
            $rows = $rows->concat($found);
            $days->push([
                'key' => $date->toDateString(),
                'day' => $date->isoWeekday(),
                'number' => $date->format('j'),
                'today' => $offset === 0,
                'count' => $found->whereNull('moved_to')->count(),
            ]);
        }
        $open = $rows->filter(fn (array $row) => ! $row['moved_to'] && ! $row['away'] && ! $row['over']);

        return [
            'days' => $days,
            'classes' => $rows,
            // Two classes running at once: the one that started last is the one to be in.
            'next' => $open->where('now', true)->sortByDesc('start')->first() ?? $open->first(),
            'teaches' => $teaches,
        ];
    }

    /** @return array<string, mixed>|null */
    private function row($class, Carbon $date, ?ClassDay $day, User $user, bool $teaches, bool $isToday, string $clock): ?array
    {
        $session = $class->sessionOn($date, $day, true);
        if (! $session && $day?->session !== 'moved') {
            return null;
        }
        $covering = $teaches && (int) $class->lecturer_id !== (int) $user->id;
        // A colleague's class is only this person's on the dates they cover it.
        if ($covering && ! ($day?->status === 'covered' && (int) $day->substitute_id === (int) $user->id)) {
            return null;
        }
        $times = $session ?? ['starts_at' => (string) $class->starts_at, 'ends_at' => (string) $class->ends_at];

        return [
            'id' => $class->id,
            'key' => $class->id.'-'.$date->toDateString(),
            'date_key' => $date->toDateString(),
            'name' => $class->name,
            'day' => $date->isoWeekday(),
            'date' => $date->format('j/n'),
            'time' => substr($times['starts_at'], 0, 5).'–'.substr($times['ends_at'], 0, 5),
            'start' => $times['starts_at'],
            'end' => substr($times['ends_at'], 0, 5),
            'room' => $class->room,
            'building' => $class->room?->buildingName(),
            'students' => $class->students_count,
            'moved_to' => $session ? null : $day->moved_to?->format('j/n'),
            'moved_from' => $day?->session === 'extra' ? $day->moved_from?->format('j/n') : null,
            'covering' => $covering,
            'away' => $teaches && ! $covering && in_array($day?->status, ['leave', 'covered'], true),
            'today' => $isToday,
            'now' => $isToday && $session && $times['starts_at'] <= $clock && $times['ends_at'] > $clock,
            'over' => $isToday && $times['ends_at'] <= $clock,
        ];
    }

    /**
     * The three things to know about a room before anything happens. Only what the system has on record.
     *
     * @return array{exit: ?string, point: ?string, no_water: bool}|null
     */
    public function roomFacts(?Area $room): ?array
    {
        $building = $room?->building()->first();
        if (! $building) {
            return null;
        }
        $screen = $this->signs->for($building, '', $room->id);
        $sign = $screen['signs']->first();
        $facts = [
            'exit' => $sign ? ($sign['exits']->first()['label'] ?? null) : null,
            'point' => $screen['point']?->name,
            'no_water' => (bool) $sign && $sign['recorded'] && $sign['advice']['hazards'] !== [] && ! $sign['advice']['water'],
        ];

        return array_filter($facts) === [] ? null : $facts;
    }
}
