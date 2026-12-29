<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LabClass;
use App\Models\RoomPresence;
use App\Models\User;
use App\Services\DoorScan;
use App\Services\RoomSignInService;
use App\Services\WeekSchedule;
use App\Support\SafetyLanguage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A student's page in the phone app, with the same parts and words as the web page: door sign-in, their own records,
 * the next seven days, what to know about the lab, and the fire question of the day. The lecturer's list reads the
 * same attendance, so the two phones cannot disagree.
 */
class MyDayController extends Controller
{
    private const RECORDS = 10;

    public function __invoke(Request $request, WeekSchedule $schedule, RoomSignInService $signIns): JsonResponse
    {
        $user = $request->user();
        $language = $this->language($request);
        $settings = __('safety.settings', [], $language);
        $signIns->endFinishedClasses();
        $current = $signIns->current(null, $user);
        $week = $schedule->for($user);
        $today = $week['classes']->where('today', true)->values();
        $classes = LabClass::query()->findMany($today->pluck('id'))->keyBy('id');

        return response()->json([
            'language' => $language,
            'person' => ['name' => $user->full_name ?: $user->name, 'role' => $settings['role_'.strtolower((string) $user->role?->role_name)] ?? $user->role?->role_name],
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
            'door' => __('safety.door', [], $language),
            'records' => $this->records($user, $current, $language),
            'week' => $this->week($week, $language),
            'facts' => $this->facts($schedule->roomFacts($week['next']['room'] ?? null), $week['next'], $language),
            'quiz' => $this->quiz($language),
            'settings' => $settings,
            'languages' => SafetyLanguage::SUPPORTED,
        ]);
    }

    /** Scanning a lab door inside the app. Scanning the door of the lab they are in asks first, and signs nobody out. */
    public function scan(Request $request, DoorScan $door): JsonResponse
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'accuracy_m' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
        $user = $request->user();
        $result = $door->scan($user, $data['text'], 'app-'.$user->id, $this->language($request), array_diff_key($data, ['text' => true]));

        return response()->json([
            'outcome' => $result['outcome'],
            'message' => $result['message'],
            'open' => $result['outcome'] === DoorScan::COVER ? route('door.show', $result['token']) : null,
        ]);
    }

    public function leave(Request $request, DoorScan $door): JsonResponse
    {
        return response()->json(['outcome' => 'signed_out', 'message' => $door->leave($request->user(), $this->language($request))]);
    }

    private function language(Request $request): string
    {
        return SafetyLanguage::for($request->user(), $request->header('Accept-Language'));
    }

    /** @return list<array<string, ?string>> Their own last sign-ins, newest first. */
    private function records(User $user, ?RoomPresence $current, string $language): array
    {
        $t = __('safety.door', [], $language);

        return RoomPresence::query()->with(['room', 'labClass'])->where('user_id', $user->id)
            ->latest('signed_in_at')->latest('id')->limit(self::RECORDS)->get()
            ->map(fn (RoomPresence $record): array => [
                'room' => $record->room?->name ?? '-',
                'class' => $record->labClass?->name,
                'date' => $record->signed_in_at->local()->format('j/n/Y'),
                'time' => $record->signed_in_at->local()->format('H:i').' – '.match (true) {
                    $record->signed_out_at !== null => $record->signed_out_at->local()->format('H:i'),
                    (bool) $current?->is($record) => $t['now'],
                    default => $t['no_sign_out'],
                },
            ])->all();
    }

    /**
     * @param  array<string, mixed>  $week
     * @return array<string, mixed>
     */
    private function week(array $week, string $language): array
    {
        $t = [...SafetyLanguage::labels($language), ...__('safety.week', [], $language)];
        $next = $week['next'];

        return [
            'title' => $week['teaches'] ? $t['teaching_week'] : $t['my_week'],
            'empty' => $week['teaches'] ? $t['no_teaching'] : $t['no_classes'],
            'free_day' => $t['free_day'],
            'now' => $t['class_now'],
            'next' => $next ? [
                'badge' => $next['now'] ? str_replace(':time', $next['end'], $t['now_until']) : $t['next_class'],
                'name' => $next['name'],
                'line' => implode(' · ', array_filter([
                    ...($next['now'] ? [] : [$next['today'] ? $t['today'] : $t['day_'.$next['day']].' '.$next['date'], $next['time']]),
                    $next['room']?->name,
                ])),
                'now' => $next['now'],
            ] : null,
            'days' => $week['days']->map(fn (array $day): array => [
                'key' => $day['key'], 'label' => $t['day_'.$day['day']], 'number' => $day['number'], 'today' => $day['today'], 'count' => $day['count'],
            ])->all(),
            'classes' => $week['classes']->map(fn (array $class): array => [
                'day_key' => $class['date_key'],
                'day' => $t['day_'.$class['day']],
                'date' => $class['date'],
                'name' => $class['name'],
                'line' => $class['time'].' · '.implode(', ', array_filter([$class['room']?->name, $class['building']])),
                'note' => $class['moved_to'] ? str_replace(':date', $class['moved_to'], $t['moved_to'])
                    : ($class['moved_from'] ? str_replace(':date', $class['moved_from'], $t['moved_from']) : null),
                'today' => $class['today'],
                'now' => $class['now'],
                'moved' => (bool) $class['moved_to'],
            ])->values()->all(),
        ];
    }

    /**
     * @param  array{exit?: ?string, point?: ?string, no_water?: bool}|null  $facts
     * @param  array<string, mixed>|null  $next
     * @return array{title: string, items: list<array{icon: string, label: string, value: string}>}|null
     */
    private function facts(?array $facts, ?array $next, string $language): ?array
    {
        if (! $facts) {
            return null;
        }
        $t = __('safety.week', [], $language);

        return [
            'title' => str_replace(':room', $next['room']->name, $t['room_facts']),
            'items' => array_values(array_filter([
                ($facts['exit'] ?? null) ? ['icon' => 'exit', 'label' => $t['nearest_exit'], 'value' => $facts['exit']] : null,
                ($facts['point'] ?? null) ? ['icon' => 'point', 'label' => $t['meet_at'], 'value' => $facts['point']] : null,
                ($facts['no_water'] ?? false) ? ['icon' => 'warning', 'label' => $t['extinguish'], 'value' => $t['no_water']] : null,
            ])),
        ];
    }

    /** @return array<string, mixed> The same question the web page shows today. */
    private function quiz(string $language): array
    {
        $t = __('safety.week', [], $language);
        $questions = __('safety.quiz', [], $language);

        return [
            ...$questions[now()->timezone(config('app.operational_timezone'))->dayOfYear % count($questions)],
            'title' => $t['quiz_title'],
            'right_label' => $t['right'],
            'wrong_label' => $t['wrong'],
        ];
    }
}
