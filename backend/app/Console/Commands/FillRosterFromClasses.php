<?php

namespace App\Console\Commands;

use App\Models\ClassDay;
use App\Models\DutyRoster;
use App\Models\LabClass;
use Illuminate\Console\Command;

/**
 * Keeps the duty roster filled from the class timetable: whoever teaches a class is on duty in its building while it
 * runs. Runs every day and fills the coming days, so the roster never runs dry. Shifts already there are left alone,
 * and nobody gets a shift that overlaps one they already have.
 */
class FillRosterFromClasses extends Command
{
    protected $signature = 'roster:fill-from-classes {--days=7 : How many days ahead, today included}';

    protected $description = 'Add duty shifts for the coming days from the weekly class timetable';

    public function handle(): int
    {
        $days = max(1, min(31, (int) $this->option('days')));
        $today = now(config('app.operational_timezone'))->startOfDay();
        $classes = LabClass::query()->with('room')->where('is_active', true)->whereNotNull('lecturer_id')->get()
            ->filter(fn (LabClass $class) => $class->room?->building_id !== null)
            // Longest first: when one lecturer's classes overlap, the longer one becomes the shift.
            ->sortByDesc(fn (LabClass $class) => strtotime((string) $class->ends_at) - strtotime((string) $class->starts_at));
        $added = 0;

        for ($offset = 0; $offset < $days; $offset++) {
            $date = $today->copy()->addDays($offset);
            foreach ($classes as $class) {
                $day = ClassDay::query()->where('lab_class_id', $class->id)->whereDate('date', $date->toDateString())->first();
                // Its weekly times, or the new times when the class was moved onto this date; none if moved away.
                $session = $class->sessionOn($date, $day, true);
                if (! $session || $day?->status === 'leave') {
                    continue;
                }
                $teacherId = $day?->status === 'covered' && $day->substitute_id ? $day->substitute_id : $class->lecturer_id;
                $start = substr($session['starts_at'], 0, 5);
                $end = substr($session['ends_at'], 0, 5);
                // A shift someone cancelled stays cancelled: it is not added again the next morning.
                $made = DutyRoster::query()->where('user_id', $teacherId)->whereDate('shift_date', $date->toDateString())
                    ->whereTime('start_time', $start.':00')->exists();
                if ($made || DutyRoster::hasEnded($date, $end, $start) || DutyRoster::clashes($teacherId, $date, $start, $end)) {
                    continue;
                }
                DutyRoster::query()->create([
                    'user_id' => $teacherId,
                    'building_id' => $class->room->building_id,
                    'shift_date' => $date->toDateString(),
                    'start_time' => $start,
                    'end_time' => $end,
                    'roster_status' => 'Scheduled',
                    'attendance_status' => 'Not Started',
                ]);
                $added++;
            }
        }

        $this->info("Added {$added} duty shift(s) for the next {$days} day(s).");

        return self::SUCCESS;
    }
}
