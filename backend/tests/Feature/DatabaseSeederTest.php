<?php

namespace Tests\Feature;

use App\Models\Building;
use Database\Seeders\AreaDigitalTwinDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_area_demo_seeder_reuses_a_legacy_science_block_name(): void
    {
        $legacyBuilding = Building::query()->create([
            'code' => 'BLD-SCIENCE-BLOCK',
            'name' => 'Science Block',
            'status' => 'Active',
        ]);

        $this->seed(AreaDigitalTwinDemoSeeder::class);

        $this->assertDatabaseCount('buildings', 1);
        $this->assertDatabaseHas('buildings', [
            'id' => $legacyBuilding->id,
            'code' => 'BLD-SCI',
            'name' => 'Science Block',
        ]);
    }

    public function test_the_demo_data_represents_the_smart_lab_domain(): void
    {
        $this->seed();

        $this->assertDatabaseCount('roles', 4);
        $this->assertDatabaseHas('roles', [
            'role_name' => 'Lab Manager',
            'is_super_admin' => true,
        ]);
        $this->assertDatabaseHas('roles', ['role_name' => 'Lecturer', 'is_super_admin' => false]);
        $this->assertDatabaseHas('roles', ['role_name' => 'Student', 'is_super_admin' => false]);
        $this->assertDatabaseHas('users', ['email' => 'student@smartlab.test', 'user_status' => 'Active']);
        $this->assertDatabaseHas('roles', [
            'role_name' => 'Admin',
            'is_super_admin' => false,
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'admin@smartlab.test',
            'user_status' => 'Active',
        ]);
        $this->assertSame(
            'Lab Manager',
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
        $this->assertDatabaseHas('buildings', ['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $this->assertDatabaseHas('areas', ['room_code' => 'R01', 'name' => 'Chemical Preparation Room']);
        $this->assertDatabaseHas('areas', ['room_code' => 'R02', 'name' => 'Instrument Room']);
        $this->assertDatabaseHas('areas', ['room_code' => 'C01', 'name' => 'Common Safety Area']);
        $this->assertDatabaseHas('floor_plans', ['name' => 'Science Block Ground Floor', 'status' => 'Published', 'image_path' => 'floor-plans/main-laboratory.png']);
        foreach (['Chemical Preparation Room', 'Instrument Room', 'Common Safety Area'] as $zone) {
            $this->assertDatabaseHas('floor_plan_zones', ['name' => $zone]);
        }
        $r01 = DB::table('areas')->where('room_code', 'R01')->first();
        $this->assertDatabaseHas('assets', ['asset_name' => 'Acetone Stock', 'area_id' => $r01->id]);
        $this->assertSame(53970.0, (float) DB::table('assets')->sum('estimated_value'));
        $this->assertSame(1, DB::table('sensor_nodes')->where('node_code', 'NODE-001')->count());
        $this->assertNotNull(DB::table('sensor_nodes')->where('node_code', 'NODE-001')->value('map_x'));

        $counts = collect(['buildings', 'areas', 'floor_plans', 'floor_plan_zones', 'assets', 'sensor_nodes'])
            ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()]);
        $this->seed();
        $this->assertSame($counts->all(), $counts->keys()->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()])->all());
    }
}
