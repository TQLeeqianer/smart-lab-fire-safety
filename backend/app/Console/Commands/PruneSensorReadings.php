<?php

namespace App\Console\Commands;

use App\Models\SensorReading;
use Illuminate\Console\Command;

class PruneSensorReadings extends Command
{
    protected $signature = 'safety:prune-readings';

    protected $description = 'Delete sensor readings older than ninety days.';

    public function handle(): int
    {
        $deleted = SensorReading::query()
            ->where('recorded_at', '<', now()->subDays(90))
            ->whereDoesntHave('alerts')
            ->delete();
        $this->info("Pruned {$deleted} sensor reading(s).");

        return self::SUCCESS;
    }
}
