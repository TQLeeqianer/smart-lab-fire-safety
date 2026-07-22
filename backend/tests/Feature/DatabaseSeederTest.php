<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_data_represents_the_smart_lab_domain(): void
    {
        $this->seed();

        $this->assertDatabaseCount('roles', 2);
        $this->assertDatabaseHas('users', [
            'email' => 'admin@smartlab.test',
            'user_status' => 'Active',
        ]);
        $this->assertDatabaseCount('sensor_nodes', 2);
        $this->assertDatabaseCount('assets', 3);
        $this->assertDatabaseCount('alert_events', 1);
        $this->assertDatabaseCount('notification_logs', 1);
        $this->assertSame(1, DB::table('alert_acknowledgements')->count());
    }
}
