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

        $this->assertDatabaseCount('roles', 3);
        $this->assertDatabaseHas('roles', [
            'role_name' => 'Super Admin',
            'is_super_admin' => true,
        ]);
        $this->assertDatabaseHas('roles', [
            'role_name' => 'Admin',
            'is_super_admin' => false,
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'admin@smartlab.test',
            'user_status' => 'Active',
        ]);
        $this->assertSame(
            'Super Admin',
            DB::table('users')
                ->join('roles', 'roles.id', '=', 'users.role_id')
                ->where('users.email', 'admin@smartlab.test')
                ->value('roles.role_name'),
        );
        $this->assertDatabaseCount('sensor_nodes', 3);
        $this->assertDatabaseCount('assets', 4);
        $this->assertDatabaseCount('alert_events', 1);
        $this->assertDatabaseCount('notification_logs', 1);
        $this->assertSame(1, DB::table('alert_acknowledgements')->count());
        $this->assertDatabaseHas('areas', ['code' => 'LAB-01', 'name' => 'Main Laboratory']);
        $this->assertDatabaseHas('floor_plans', ['name' => 'Main Laboratory Plan', 'status' => 'Published', 'image_path' => 'floor-plans/main-laboratory.png']);
        foreach (['Chemical Workbench', 'Equipment Area', 'Safety / Exit Area'] as $zone) {
            $this->assertDatabaseHas('floor_plan_zones', ['name' => $zone]);
        }
        $this->assertDatabaseHas('assets', ['asset_name' => 'Fire Extinguisher', 'location' => 'Main Laboratory']);
        $this->assertNotNull(DB::table('sensor_nodes')->where('node_code', 'NODE-001')->value('map_x'));
    }
}
