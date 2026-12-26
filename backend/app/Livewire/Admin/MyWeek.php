<?php

namespace App\Livewire\Admin;

use App\Services\WeekSchedule;
use App\Support\SafetyLanguage;
use Illuminate\View\View;
use Livewire\Component;

/**
 * A student's or lecturer's week on their phone: the next class, seven days to tap through, what to know about that
 * lab before a fire, and one quick fire question a day. Nothing here is saved or scored.
 */
class MyWeek extends Component
{
    public function mount(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function render(WeekSchedule $schedule): View
    {
        $user = auth()->user();
        $language = SafetyLanguage::for($user, request()->header('Accept-Language'));
        $week = $schedule->for($user);
        $questions = __('safety.quiz', [], $language);
        $today = now()->timezone(config('app.operational_timezone'));

        return view('livewire.admin.my-week', [
            ...$week,
            'language' => $language,
            't' => [...SafetyLanguage::labels($language), ...__('safety.week', [], $language)],
            'facts' => $schedule->roomFacts($week['next']['room'] ?? null),
            'quiz' => $questions[$today->dayOfYear % count($questions)],
        ]);
    }
}
