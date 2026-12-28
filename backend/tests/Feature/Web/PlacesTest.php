<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\MusterPoint;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\BuildingSetupProgress;
use App\Services\RollCallService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PlacesTest extends TestCase
{
    use RefreshDatabase;

    public function test_places_lists_buildings_with_setup_progress_and_the_next_step(): void
    {
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $mapped = $this->room($building, 'Chemical Room', 'C01');
        $this->room($building, 'Store Room', 'S01');
        $plan = $this->plan($building, 'Draft');
        $zone = $this->boundary($plan, $mapped);
        $this->node('NODE-1', $mapped, $zone);

        $this->actingAs($this->user(['dashboard.view', 'settings.manage', 'asset.manage']))
            ->get(route('admin.places'))
            ->assertOk()
            ->assertSee('Science Block')
            ->assertSee('Setting up')
            ->assertSee('2 of 6 steps done')
            ->assertSee('Mark Store Room on the plan')
            ->assertSee(route('admin.buildings.floor-plans.import', $building), false)
            ->assertSee('Add building');
    }

    public function test_finished_buildings_are_all_clear_and_alerts_are_called_out(): void
    {
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $room = $this->room($building, 'Chemical Room', 'C01');
        $zone = $this->boundary($this->plan($building, 'Published'), $room);
        $node = $this->node('NODE-1', $room, $zone);
        Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_name' => 'Acetone', 'asset_type' => 'Chemical', 'location' => $room->name, 'asset_status' => 'Active']);
        $viewer = $this->user(['dashboard.view']);
        $this->assertSame('assembly', app(BuildingSetupProgress::class)->for($building, $viewer)['next']['step']);
        MusterPoint::query()->create(['building_id' => $building->id, 'name' => 'Car park A', 'token' => 'abc']);

        $progress = app(BuildingSetupProgress::class)->for($building, $viewer);
        $this->assertTrue($progress['complete']);
        $this->assertNull($progress['next']);

        $this->actingAs($viewer)->get(route('admin.places'))->assertOk()->assertSee('All clear')->assertDontSee('Add building');

        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);
        $this->actingAs($viewer)->get(route('admin.places'))->assertSee('Alert in 1 room');
    }

    public function test_one_sensor_finishes_the_step_and_a_lab_without_one_is_still_named(): void
    {
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $lab = $this->room($building, 'Chemical Room', 'LAB01');
        $corridor = $this->room($building, 'Main Corridor', 'C01');
        $corridor->update(['area_type' => 'Other']);
        $second = $this->room($building, 'Instrument Room', 'LAB02');
        $plan = $this->plan($building, 'Published');
        $zone = $this->boundary($plan, $lab);
        $this->boundary($plan, $corridor);
        $this->boundary($plan, $second);
        $viewer = $this->user(['dashboard.view', 'settings.manage']);

        $before = app(BuildingSetupProgress::class)->for($building, $viewer);
        $this->assertFalse($before['steps']['sensors']['done']);
        $this->assertSame('Place a sensor in Chemical Room', $before['next']['title']);
        $this->assertSame([], $before['unwatched']);

        $this->node('NODE-1', $lab, $zone);
        $after = app(BuildingSetupProgress::class)->for($building, $viewer);
        $this->assertTrue($after['steps']['sensors']['done']);
        $this->assertSame('1 of 3 rooms have a placed sensor', $after['steps']['sensors']['detail']);
        $this->assertSame(['LAB02 Instrument Room'], $after['unwatched']);
        $this->actingAs($viewer)->get(route('admin.buildings.twin', $building))
            ->assertSee('No sensor in LAB02 Instrument Room.')->assertDontSee('Place a sensor in');
        $this->actingAs($viewer)->get(route('admin.places'))->assertSee('No sensor in LAB02 Instrument Room.');
    }

    public function test_places_needs_the_same_access_as_the_building_map(): void
    {
        $this->actingAs($this->user(['alert.view']))->get(route('admin.places'))->assertForbidden();
    }

    public function test_building_page_shows_where_you_are_and_what_to_finish(): void
    {
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $this->room($building, 'Chemical Room', 'C01');

        $this->actingAs($this->user(['dashboard.view', 'settings.manage']))
            ->get(route('admin.buildings.twin', $building))
            ->assertOk()
            ->assertSee('href="'.route('admin.places').'">Places</a>', false)
            ->assertSee('Setup 0 of 6')->assertSee('Upload a floor plan');
    }

    public function test_a_building_can_be_removed_from_its_card_and_brought_back(): void
    {
        $empty = Building::query()->create(['code' => 'BLD-EMPTY', 'name' => 'Empty Block']);
        $demo = Building::query()->create(['code' => 'BLD-DEMO', 'name' => 'Demo Block']);
        $this->room($demo, 'Corridor', 'R01');
        $live = Building::query()->create(['code' => 'BLD-LIVE', 'name' => 'Live Block']);
        $plan = $this->plan($live, 'Published');
        $room = $this->room($live, 'Lab', 'R02');
        $this->node('NODE-LIVE', $room, $this->boundary($plan, $room));

        Livewire::actingAs($this->user(['dashboard.view', 'settings.manage']))
            ->test('admin.places')
            ->assertSee('Remove Empty Block')
            ->call('removeBuilding', $empty->id)
            ->assertSee('Empty Block deleted.')
            ->call('removeBuilding', $demo->id)
            ->assertSee('Demo Block removed.')
            ->assertDontSee('Remove Demo Block')
            ->assertDontSee('Show removed')
            ->assertSee('Undo')
            ->call('restoreBuilding', $demo->id)
            ->assertSee('Remove Demo Block')
            ->assertDontSee('Undo')
            ->call('removeBuilding', $demo->id)
            ->call('removeBuilding', $live->id)
            ->assertSee('Live Block still has 1 sensor in use')
            ->set('showRemoved', true)
            ->assertSee('Bring back Demo Block')
            ->call('restoreBuilding', $demo->id)
            ->set('showRemoved', false)
            ->assertSee('Remove Demo Block');

        $this->assertModelMissing($empty);
        $this->assertSame('Active', $demo->fresh()->status);
        $this->assertSame('Active', $live->fresh()->status);

        Livewire::actingAs($this->user(['dashboard.view']))
            ->test('admin.places')
            ->assertDontSee('Remove Demo Block')
            ->call('removeBuilding', $demo->id)
            ->assertForbidden();
    }

    public function test_a_removed_building_leaves_every_other_page_too(): void
    {
        $live = Building::query()->create(['code' => 'BLD-LIVE', 'name' => 'Live Block']);
        $this->room($live, 'Live Lab', 'L01');
        $gone = Building::query()->create(['code' => 'BLD-GONE', 'name' => 'Gone Block', 'status' => 'Inactive']);
        $room = $this->room($gone, 'Gone Lab', 'G01');
        $node = $this->node('NODE-GONE', $room, $this->boundary($this->plan($gone, 'Published'), $room));
        $node->update(['node_status' => 'Inactive']);
        Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_name' => 'Gone Cabinet', 'asset_type' => 'Storage', 'location' => 'Gone Lab', 'estimated_value' => 10, 'asset_status' => 'Active']);
        $point = MusterPoint::query()->create(['building_id' => $gone->id, 'name' => 'Gone Car Park']);
        $role = Role::query()->create(['role_name' => 'System Administrator']);
        $admin = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);

        foreach (['places', 'assets', 'sensor-nodes', 'roll-call', 'dashboard', 'setup', 'room-risk', 'fire-safety', 'duty-roster', 'classes', 'drills', 'hot-work', 'claims', 'system-check'] as $page) {
            $this->actingAs($admin)->get('/admin/'.$page)->assertOk()->assertDontSeeText('Gone ')->assertDontSeeText('NODE-GONE');
        }

        // People may still be told to gather there, so a running roll call is never hidden.
        app(RollCallService::class)->start($point, $admin);
        $this->actingAs($admin)->get('/admin/roll-call')->assertSee('Gone Block');

        // Nor is a sensor that is still switched on.
        $node->update(['node_status' => 'Active']);
        $this->actingAs($admin)->get('/admin/sensor-nodes')->assertSee('NODE-GONE');
    }

    private function room(Building $building, string $name, string $code): Area
    {
        return Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-'.$code, 'name' => $name, 'area_type' => 'Laboratory', 'room_code' => $code]);
    }

    private function plan(Building $building, string $status): FloorPlan
    {
        return FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ground Floor', 'floor_label' => 'Ground', 'location' => $building->name, 'scan_source' => 'manual', 'status' => $status]);
    }

    private function boundary(FloorPlan $plan, Area $room): FloorPlanZone
    {
        return $plan->zones()->create(['area_id' => $room->id, 'name' => $room->name, 'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY, 'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.5]]]);
    }

    private function node(string $code, Area $room, FloorPlanZone $zone): SensorNode
    {
        return SensorNode::query()->create(['area_id' => $room->id, 'floor_plan_zone_id' => $zone->id, 'map_x' => .2, 'map_y' => .3, 'node_code' => $code, 'location' => $room->name, 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active']);
    }

    private function user(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Places Tester '.uniqid()]);
        foreach (['admin.access', ...$permissions] as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
