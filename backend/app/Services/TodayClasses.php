<?php

namespace App\Services;

use App\Models\User;

/** A lecturer's classes today with who has come, for the phone app's Home. The web's My classes page shows two weeks. */
class TodayClasses
{
    public function __construct(private readonly ClassCoverService $cover, private readonly RoomSignInService $signIns) {}

    /**
     * @return list<array{id: int, name: string, room: ?string, starts_at: string, ends_at: string, state: string, covers_for: ?string, away: bool, register: array{total: int, came: int, missing: list<string>, left: list<string>, students: list<array{id: int, name: string, came_at: ?string, left: bool}>}|null}>
     */
    public function for(User $user): array
    {
        if (! $this->cover->mayTeach($user)) {
            return [];
        }
        $today = ClassCoverService::today();
        $clock = fn (int $minutes = 0): string => now()->addMinutes($minutes)->timezone(config('app.operational_timezone'))->format('H:i:s');
        $rows = [];
        foreach ($this->cover->classesFor($user) as $class) {
            $day = $this->cover->dayOf($class, $today);
            $session = $class->sessionOn($today, $day, true);
            $mine = (int) $class->lecturer_id === (int) $user->id;
            if (! $session || (! $mine && ! ($day?->status === 'covered' && (int) $day->substitute_id === (int) $user->id))) {
                continue;
            }
            $rows[] = [
                'id' => $class->id,
                'name' => $class->name,
                'room' => $class->room?->name,
                'starts_at' => substr((string) $session['starts_at'], 0, 5),
                'ends_at' => substr((string) $session['ends_at'], 0, 5),
                'state' => match (true) {
                    $clock() >= $session['ends_at'] => 'ended',
                    $clock() >= $session['starts_at'] => 'now',
                    default => 'later',
                },
                'covers_for' => $mine ? null : $class->lecturer?->full_name,
                'away' => $mine && in_array($day?->status, ['leave', 'covered'], true),
                // Students can scan in a little before the class starts, so the count shows from then on.
                'register' => $clock(RoomSignInService::EARLY_CHECK_IN_MINUTES) >= $session['starts_at'] ? $this->signIns->register($class) : null,
            ];
        }
        $order = ['now' => 0, 'later' => 1, 'ended' => 2];
        usort($rows, fn (array $a, array $b): int => [$order[$a['state']], $a['starts_at']] <=> [$order[$b['state']], $b['starts_at']]);

        return $rows;
    }
}
