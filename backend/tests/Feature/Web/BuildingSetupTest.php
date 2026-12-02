<?php

namespace Tests\Feature\Web;

use App\Models\Area;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BuildingSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_setup_lists_buildings_with_their_progress(): void
    {
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $this->room($building, 'Chemical Room', 'C01');

        $this->actingAs($this->user(['settings.manage']))
            ->get(route('admin.setup'))
            ->assertOk()
            ->assertSee('New building setup')
            ->assertSee('Which building?')
            ->assertSee('Science Block')
            ->assertSee('0 of 5 done')
            ->assertSee(route('admin.buildings.setup', $building), false);
    }

    public function test_wizard_opens_on_the_first_open_step_and_links_to_the_tools(): void
    {
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $mapped = $this->room($building, 'Chemical Room', 'C01');
        $this->room($building, 'Store Room', 'S01');
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ground Floor', 'floor_label' => 'Ground', 'location' => $building->name, 'scan_source' => 'manual', 'status' => 'Draft']);
        $plan->zones()->create(['area_id' => $mapped->id, 'name' => $mapped->name, 'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY, 'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.5]]]);
        $admin = $this->user(['settings.manage', 'sensor.manage', 'asset.manage']);

        $this->actingAs($admin)->get(route('admin.buildings.setup', $building))
            ->assertOk()
            ->assertSee('Set up Science Block')
            ->assertSee('Step 2 of 5')
            ->assertSee('Mark the rooms on the plan')
            ->assertSee('Not on the plan')
            ->assertSee(route('admin.buildings.floor-plans.import', $building), false)
            ->assertSee('Next: Sensors');

        $this->actingAs($admin)->get(route('admin.buildings.setup', [$building, 'step' => 'sensors']))
            ->assertOk()
            ->assertSee('Step 3 of 5')
            // Sensors are added and placed on the building page, in the room's panel.
            ->assertSee(route('admin.buildings.twin', ['building' => $building, 'room' => $mapped->id]), false);

        $this->actingAs($admin)->get(route('admin.buildings.setup', [$building, 'step' => 'equipment']))
            ->assertOk()
            ->assertSee(route('admin.buildings.rooms.twin-3d', [$building, $mapped]), false)
            ->assertSee('Mark the room first');

        $this->actingAs($admin)->get(route('admin.buildings.setup', [$building, 'step' => 'publish']))
            ->assertOk()
            ->assertSee('Publish for staff')
            ->assertSee('Open building');
    }

    public function test_setup_needs_settings_access(): void
    {
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $viewer = $this->user(['dashboard.view']);

        $this->actingAs($viewer)->get(route('admin.setup'))->assertForbidden();
        $this->actingAs($viewer)->get(route('admin.buildings.setup', $building))->assertForbidden();
    }

    private function room(Building $building, string $name, string $code): Area
    {
        return Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-'.$code, 'name' => $name, 'area_type' => 'Laboratory', 'room_code' => $code]);
    }

    private function user(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Setup Tester '.uniqid()]);
        foreach (['admin.access', ...$permissions] as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
