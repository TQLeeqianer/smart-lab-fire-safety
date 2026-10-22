<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/** Whether the background checks (php artisan schedule:work) are running, from a mark they leave every minute. */
class SchedulerStatus
{
    public const CACHE_KEY = 'scheduler.last_run';

    public static function markRun(): void
    {
        Cache::put(self::CACHE_KEY, now()->toIso8601String(), now()->addHour());
    }

    /** @return array{running: bool, lastRun: ?Carbon} */
    public static function current(): array
    {
        $value = Cache::get(self::CACHE_KEY);
        $lastRun = $value ? Carbon::parse($value) : null;

        return ['running' => $lastRun !== null && $lastRun->gt(now()->subMinutes(3)), 'lastRun' => $lastRun];
    }
}
