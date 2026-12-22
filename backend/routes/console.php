<?php

use App\Services\AlertEscalationService;
use App\Services\DutyAttendanceService;
use App\Services\EmergencyResponseService;
use App\Services\ClassCoverService;
use App\Services\RoomSignInService;
use App\Services\ShiftHandoverService;
use App\Support\SchedulerStatus;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('safety:shift-handovers', function (ShiftHandoverService $handovers) {
    $this->info('Handovers made: '.$handovers->generateDue());
})->purpose('Make the handover sheet for rostered shifts that have ended');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Lets the device simulator page show whether these background checks are running.
Schedule::call(fn () => SchedulerStatus::markRun())->name('scheduler:heartbeat')->everyMinute();
Schedule::command('safety:detect-stale-nodes')->everyMinute()->withoutOverlapping();
Schedule::call(fn () => app(AlertEscalationService::class)->escalateOutstandingAlerts())
    ->name('safety:escalate-alerts')
    ->everyMinute()
    ->withoutOverlapping();
// A call for help nobody has followed up goes out again after a minute (phones checking in also trigger this).
Schedule::call(fn () => app(EmergencyResponseService::class)->escalateDue())
    ->name('safety:escalate-help')
    ->everyMinute()
    ->withoutOverlapping();
// Students and lecturers who scanned in to a class are signed out when it ends, but never during a fire alarm.
Schedule::call(fn () => app(RoomSignInService::class)->endFinishedClasses())
    ->name('safety:end-finished-classes')
    ->everyMinute()
    ->withoutOverlapping();

// A lecturer not scanned in 15 minutes into class is asked once; no answer in 10 more, the lab managers are told.
Schedule::call(fn () => app(ClassCoverService::class)->checkTeachers())
    ->name('safety:check-class-teachers')
    ->everyMinute()
    ->withoutOverlapping();
// The roster follows the class timetable: every morning the coming week is filled, so it never runs out.
Schedule::command('roster:fill-from-classes')->dailyAt('00:05')->timezone(config('app.operational_timezone'))->withoutOverlapping();
Schedule::command('safety:prune-readings')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('reports:run-scheduled')->dailyAt('06:00')->timezone(config('app.operational_timezone'))->withoutOverlapping();
Schedule::call(fn () => app(DutyAttendanceService::class)->markOverdueShiftsAbsent())
    ->name('safety:check-roster-attendance')
    ->everyMinute()
    ->withoutOverlapping();
// The next shift finds the handover ready within a few minutes of the last one ending.
Schedule::command('safety:shift-handovers')->everyFiveMinutes()->withoutOverlapping();
// Monday 08:00: last week's alerts, response times and offline sensors to the Telegram safety group (code, no AI).
Schedule::command('safety:weekly-telegram-report')->weeklyOn(1, '08:00')->timezone(config('app.operational_timezone'))->withoutOverlapping();
