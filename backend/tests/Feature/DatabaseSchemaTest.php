<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_smart_lab_erd_tables_are_available(): void
    {
        foreach ([
            'roles', 'users', 'duty_rosters', 'sensor_nodes', 'sensor_readings',
            'assets', 'alert_events', 'alert_acknowledgements', 'notification_logs',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing {$table} table.");
        }
    }
}
