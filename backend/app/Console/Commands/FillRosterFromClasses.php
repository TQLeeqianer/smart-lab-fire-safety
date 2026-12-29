<?php

namespace App\Console\Commands;

use App\Services\RosterFromClasses;
use Illuminate\Console\Command;

/** Runs every day and fills the coming days, so the roster never runs dry. */
class FillRosterFromClasses extends Command
{
    protected $signature = 'roster:fill-from-classes {--days=7 : How many days ahead, today included}';

    protected $description = 'Add duty shifts for the coming days from the weekly class timetable';

    public function handle(RosterFromClasses $roster): int
    {
        $days = max(1, min(31, (int) $this->option('days')));
        $this->info("Added {$roster->fill($days)} duty shift(s) for the next {$days} day(s).");

        return self::SUCCESS;
    }
}
