<?php

namespace App\Livewire\Admin;

use App\Models\ClassDay;
use App\Services\EmergencyResponseService;
use App\Support\SafetyLanguage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

/**
 * A student's page, and the web twin of the phone alarm: during a fire it asks "I am safe" or "I need help" and
 * stays red until answered. A call for help can be taken back, and the bot's questions answered with one tap.
 */
class MySafety extends Component
{
    public ?int $helpRoomId = null;

    public bool $confirmingHelp = false;

    public ?string $message = null;

    /** Why the last "I am safe" was refused. Kept as state, because the page polls and an error bag is cleared by the next poll. */
    public ?string $refusal = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasPermission('safety.respond'), 403);
    }

    /** The page reads the browser's location first, so "I am safe" can be checked against where the person is. */
    public function safe(EmergencyResponseService $emergency, ?float $latitude = null, ?float $longitude = null, ?int $accuracy = null, bool $demo = false): void
    {
        $where = $latitude !== null && $longitude !== null && abs($latitude) <= 90 && abs($longitude) <= 180
            ? ['latitude' => $latitude, 'longitude' => $longitude, 'accuracy_m' => $accuracy !== null ? max(0, $accuracy) : null]
            : [];
        try {
            $checkIn = $emergency->markSafe(auth()->user(), null, array_filter($where, fn ($value) => $value !== null), $demo);
        } catch (ValidationException $refused) {
            $this->refusal = $refused->validator->errors()->first('safe') ?: $refused->getMessage();
            $this->addError('safe', $this->refusal);

            return;
        }
        $this->refusal = null;
        $this->confirmingHelp = false;
        $this->message = $this->say($checkIn->verified_by ? 'messages.marked_safe' : 'messages.not_confirmed');
    }

    /** Where the page should send the person's location while the alarm runs. */
    public function report(EmergencyResponseService $emergency, float $latitude, float $longitude, ?int $accuracy = null): void
    {
        if (abs($latitude) <= 90 && abs($longitude) <= 180) {
            $emergency->recordPosition(auth()->user(), array_filter(['latitude' => $latitude, 'longitude' => $longitude, 'accuracy_m' => $accuracy], fn ($value) => $value !== null));
        }
        $this->skipRender();
    }

    public function askHelp(): void
    {
        $this->confirmingHelp = true;
    }

    public function help(EmergencyResponseService $emergency): void
    {
        $this->validate(['helpRoomId' => ['nullable', 'exists:areas,id']]);
        $emergency->askForHelp(auth()->user(), null, $this->helpRoomId);
        $this->refusal = null;
        $this->confirmingHelp = false;
        $this->message = $this->say('messages.help_sent');
    }

    public function cancelHelp(EmergencyResponseService $emergency): void
    {
        $emergency->cancelHelp(auth()->user(), null);
        $this->message = $this->say('messages.taken_back');
    }

    public function answer(string $question, bool $yes, EmergencyResponseService $emergency): void
    {
        abort_unless(array_key_exists($question, EmergencyResponseService::QUESTIONS), 422);
        $emergency->answer(auth()->user(), null, [$question => $yes]);
    }

    /** The language switch at the top of the page. It is remembered for the app too. */
    public function setLanguage(string $language): void
    {
        abort_unless(isset(SafetyLanguage::SUPPORTED[$language]), 422);
        auth()->user()->update(['language' => $language]);
        $this->message = null;
    }

    private function say(string $key): string
    {
        return SafetyLanguage::line($key, SafetyLanguage::for(auth()->user(), request()->header('Accept-Language')));
    }

    public function render(EmergencyResponseService $emergency): View
    {
        $alarm = $emergency->alarmFor(auth()->user());
        $rooms = [];
        if ($alarm['active'] ?? false) {
            $rooms = collect($alarm['beacons'])->unique('area_id')->map(fn (array $beacon) => ['id' => $beacon['area_id'], 'name' => $beacon['room']])->values()->all();
        }

        // The student's next seven days, with moved classes on their new date, so the phone shows where they should
        // be and the roll call's class list matches it.
        $now = now()->timezone(config('app.operational_timezone'));
        $classes = auth()->user()->labClasses()->with('room')->where('is_active', true)->orderBy('starts_at')->get();
        $days = ClassDay::query()->whereIn('lab_class_id', $classes->pluck('id'))
            ->whereBetween('date', [$now->toDateString(), $now->copy()->addDays(6)->toDateString()])->get()
            ->keyBy(fn (ClassDay $day) => $day->lab_class_id.'|'.$day->date->toDateString());
        $week = collect();
        for ($offset = 0; $offset < 7; $offset++) {
            $date = $now->copy()->startOfDay()->addDays($offset);
            foreach ($classes as $class) {
                $day = $days->get($class->id.'|'.$date->toDateString());
                $session = $class->sessionOn($date, $day, true);
                if (! $session && $day?->session !== 'moved') {
                    continue;
                }
                $times = $session ?? ['starts_at' => (string) $class->starts_at, 'ends_at' => (string) $class->ends_at];
                $week->push([
                    'name' => $class->name,
                    'day' => $date->isoWeekday(),
                    'date' => $date->format('j/n'),
                    'time' => substr($times['starts_at'], 0, 5).'–'.substr($times['ends_at'], 0, 5),
                    'start' => $times['starts_at'],
                    'room' => $class->room?->name,
                    'building' => $class->room?->buildingName(),
                    'moved_to' => $session ? null : $day->moved_to?->format('j/n'),
                    'moved_from' => $day?->session === 'extra' ? $day->moved_from?->format('j/n') : null,
                    'today' => $offset === 0,
                    'now' => $offset === 0 && $session && $session['starts_at'] <= $now->format('H:i:s') && $session['ends_at'] > $now->format('H:i:s'),
                ]);
            }
        }

        return view('livewire.admin.my-safety', ['alarm' => $alarm, 'rooms' => $rooms, 'week' => $week]);
    }
}
