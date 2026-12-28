<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LabClass;
use App\Services\RoomSignInService;
use App\Services\WeekSchedule;
use App\Support\SafetyLanguage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Today on a student's phone: their classes, and whether their door scan is on the list their lecturer sees.
 * Both sides read the same attendance, so the two phones cannot disagree.
 */
class MyDayController extends Controller
{
    public function __invoke(Request $request, WeekSchedule $schedule, RoomSignInService $signIns): JsonResponse
    {
        $user = $request->user();
        $language = SafetyLanguage::for($user, $request->header('Accept-Language'));
        $signIns->endFinishedClasses();
        $current = $signIns->current(null, $user);
        $today = $schedule->for($user)['classes']->where('today', true)->values();
        $classes = LabClass::query()->findMany($today->pluck('id'))->keyBy('id');

        return response()->json([
            'labels' => [...__('safety.my_day', [], $language), 'free_day' => __('safety.week.free_day', [], $language)],
            'signed_in' => $current ? [
                'title' => SafetyLanguage::line('door.inside', $language, ['room' => $current->room?->name ?? '']),
                'note' => SafetyLanguage::line('door.since', $language, ['time' => $current->signed_in_at->local()->format('H:i')]),
            ] : null,
            'classes' => $today->map(fn (array $row): array => [
                'id' => $row['id'],
                'name' => $row['name'],
                'room' => $row['room']?->name,
                'time' => $row['time'],
                'now' => $row['now'],
                'over' => $row['over'],
                'moved_to' => $row['moved_to'],
                'scanned_in' => $signIns->attendance($classes[$row['id']])->contains($user->id),
            ])->all(),
        ]);
    }
}
