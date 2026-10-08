<?php

use App\Services\AlertEscalationService;
use App\Services\DutyAttendanceService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('safety:detect-stale-nodes')->everyMinute()->withoutOverlapping();
Schedule::call(fn () => app(AlertEscalationService::class)->escalateOutstandingAlerts())
    ->name('safety:escalate-alerts')
    ->everyMinute()
    ->withoutOverlapping();
Schedule::command('safety:prune-readings')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('reports:run-scheduled')->dailyAt('06:00')->withoutOverlapping();
Schedule::call(fn () => app(DutyAttendanceService::class)->markOverdueShiftsAbsent())
    ->name('safety:check-roster-attendance')
    ->everyMinute()
    ->withoutOverlapping();
