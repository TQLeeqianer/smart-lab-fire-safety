<?php

namespace Tests\Feature\Web;

use App\Http\Controllers\Web\MobileRoomThreeDController;
use App\Livewire\Admin\BuildingDigitalTwin;
use App\Livewire\Admin\BuildingFloorPlanImporter;
use App\Livewire\Admin\Places;
use App\Models\Area;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/** A building is set up in one place: added on Places, then rooms and floor plan on its own page. */
class BuildingWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_places_adds_a_building_in_place_and_opens_its_page(): void
    {
        $manager = $this->userWithPermissions(['admin.access', 'settings.manage']);

        $this->actingAs($manager)->get(route('admin.places'))->assertOk()->assertDontSee(route('admin.operations'));

        $component = Livewire::actingAs($manager)
            ->test(Places::class)
            ->call('openAddBuilding')
            ->assertSet('addingBuilding', true)
            ->set('buildingName', 'Engineering Block')
            ->set('buildingCode', 'bld-eng')
            ->call('saveBuilding')
            ->assertHasNoErrors();

        $building = Building::query()->where('code', 'BLD-ENG')->sole();
        $component->assertRedirect(route('admin.buildings.twin', ['building' => $building, 'new' => 1]));
        $this->assertDatabaseHas('activity_logs', ['action' => 'building.created', 'subject_id' => $building->id]);
    }

    public function test_a_viewer_cannot_add_a_building_from_places(): void
    {
        $viewer = $this->userWithPermissions(['admin.access', 'dashboard.view']);

        Livewire::actingAs($viewer)->test(Places::class)->call('openAddBuilding')->assertForbidden();
        Livewire::actingAs($viewer)->test(Places::class)
            ->set('buildingName', 'Sneaky Block')->set('buildingCode', 'SNK')
            ->call('saveBuilding')->assertForbidden();
        $this->assertDatabaseMissing('buildings', ['code' => 'SNK']);
    }

    public function test_building_page_adds_edits_and_removes_its_own_rooms(): void
    {
        $building = Building::query()->create(['code' => 'BLD-ENG', 'name' => 'Engineering Block']);
        $manager = $this->userWithPermissions(['admin.access', 'settings.manage']);

        $this->actingAs($manager)->get(route('admin.buildings.twin', $building))->assertOk()->assertSee('Rooms in Engineering Block');

        $component = Livewire::actingAs($manager)
            ->test(BuildingDigitalTwin::class, ['building' => $building])
            ->assertSet('areaFloor', 'Ground')
            ->set('areaRoomCode', 'l101')
            ->set('areaName', 'Chemistry Lab')
            ->call('saveArea')
            ->assertHasNoErrors()
            ->assertSet('areaFloor', 'Ground');

        $room = Area::query()->where('room_code', 'L101')->sole();
        $this->assertSame($building->id, $room->building_id);
        $this->assertSame('BLD-ENG-L101', $room->code);
        $component->assertSet('selectedRoomId', $room->id);

        $component->call('editArea', $room->id)
            ->set('areaName', 'Organic Chemistry Lab')
            ->call('saveArea')
            ->assertHasNoErrors();
        $this->assertSame('Organic Chemistry Lab', $room->refresh()->name);

        $component->call('deleteArea', $room->id);
        $this->assertModelMissing($room);
    }

    public function test_building_page_cannot_touch_rooms_of_another_building(): void
    {
        $building = Building::query()->create(['code' => 'BLD-ENG', 'name' => 'Engineering Block']);
        $other = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $otherRoom = Area::query()->create(['building_id' => $other->id, 'code' => 'BLD-SCI-R01', 'room_code' => 'R01', 'name' => 'Other Room', 'area_type' => 'Laboratory', 'floor' => 'Ground']);
        $manager = $this->userWithPermissions(['admin.access', 'settings.manage']);

        Livewire::actingAs($manager)->test(BuildingDigitalTwin::class, ['building' => $building])
            ->call('editArea', $otherRoom->id)->assertNotFound();
        Livewire::actingAs($manager)->test(BuildingDigitalTwin::class, ['building' => $building])
            ->call('deleteArea', $otherRoom->id)->assertNotFound();
        $this->assertModelExists($otherRoom);
    }

    public function test_a_viewer_sees_the_building_but_cannot_manage_rooms(): void
    {
        $building = Building::query()->create(['code' => 'BLD-ENG', 'name' => 'Engineering Block']);
        $viewer = $this->userWithPermissions(['admin.access', 'dashboard.view']);

        $this->actingAs($viewer)->get(route('admin.buildings.twin', $building))->assertOk()->assertDontSee('Rooms in Engineering Block');
        Livewire::actingAs($viewer)->test(BuildingDigitalTwin::class, ['building' => $building])
            ->set('areaRoomCode', 'R01')->set('areaName', 'Lab')
            ->call('saveArea')->assertForbidden();
        $this->assertDatabaseCount('areas', 0);
    }

    public function test_a_room_can_be_created_from_a_floor_plan_outline(): void
    {
        $building = Building::query()->create(['code' => 'BLD-ENG', 'name' => 'Engineering Block']);
        FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ground floor', 'floor_label' => 'Level 2', 'location' => $building->name, 'image_path' => 'floor-plans/eng.png', 'scan_source' => 'contour-import', 'status' => 'Draft']);
        $manager = $this->userWithPermissions(['admin.access', 'settings.manage']);

        $component = Livewire::actingAs($manager)
            ->test(BuildingFloorPlanImporter::class, ['building' => $building])
            ->call('setProposals', [['id' => 'room-1', 'confidence' => 0.9, 'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.5], [0.1, 0.5]]]])
            ->set('assignments.room-1', 'new')
            ->assertSeeHtml('data-new-room-form="room-1"')
            ->set('newRooms.room-1.code', 'l201')
            ->set('newRooms.room-1.name', 'Physics Lab')
            ->call('createRoomFromOutline', 'room-1')
            ->assertHasNoErrors();

        $room = Area::query()->where('room_code', 'L201')->sole();
        $this->assertSame($building->id, $room->building_id);
        $this->assertSame('Level 2', $room->floor);
        $component->assertSet('assignments.room-1', $room->id)
            ->call('confirmRoomBoundaries')
            ->assertHasNoErrors()
            ->assertSet('stage', 'complete');
        $this->assertDatabaseHas('floor_plan_zones', ['area_id' => $room->id, 'geometry_role' => 'RoomBoundary']);
    }

    public function test_an_outline_room_needs_a_unique_code_and_a_name(): void
    {
        $building = Building::query()->create(['code' => 'BLD-ENG', 'name' => 'Engineering Block']);
        Area::query()->create(['building_id' => $building->id, 'code' => 'BLD-ENG-L201', 'room_code' => 'L201', 'name' => 'Physics Lab', 'area_type' => 'Laboratory', 'floor' => 'Ground']);
        FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ground floor', 'floor_label' => 'Ground', 'location' => $building->name, 'image_path' => 'floor-plans/eng.png', 'scan_source' => 'contour-import', 'status' => 'Draft']);
        $manager = $this->userWithPermissions(['admin.access', 'settings.manage']);

        Livewire::actingAs($manager)
            ->test(BuildingFloorPlanImporter::class, ['building' => $building])
            ->call('setProposals', [['id' => 'room-1', 'confidence' => 0.9, 'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.5], [0.1, 0.5]]]])
            ->set('newRooms.room-1.code', 'L201')
            ->call('createRoomFromOutline', 'room-1')
            ->assertHasErrors(['newRooms.room-1.code', 'newRooms.room-1.name']);
        $this->assertDatabaseCount('areas', 1);
    }

    public function test_a_published_plan_can_be_moved_back_to_draft_from_the_importer(): void
    {
        $building = Building::query()->create(['code' => 'BLD-ENG', 'name' => 'Engineering Block']);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ground floor', 'floor_label' => 'Ground', 'location' => $building->name, 'image_path' => 'floor-plans/eng.png', 'scan_source' => 'contour-import', 'status' => 'Published']);
        $manager = $this->userWithPermissions(['admin.access', 'settings.manage']);

        Livewire::actingAs($manager)->test(BuildingFloorPlanImporter::class, ['building' => $building])->call('unpublishPlan');

        $this->assertSame('Draft', $plan->refresh()->status);
    }

    public function test_the_old_operations_page_sends_managers_to_places(): void
    {
        $manager = $this->userWithPermissions(['admin.access', 'settings.manage']);

        $this->actingAs($manager)->get('/admin/operations')->assertRedirect(route('admin.places'));
        $this->actingAs($manager)->get('/admin/operations?tab=floor-plans')->assertRedirect(route('admin.places'));
    }

    public function test_building_page_warns_that_a_draft_plan_is_not_in_the_app_and_publishes_it(): void
    {
        [$building, $room, $plan] = $this->buildingWithMarkedRoom('Draft');
        Area::query()->create(['building_id' => $building->id, 'code' => 'BLD-ENG-S103', 'room_code' => 'S103', 'name' => 'Chemical Store', 'area_type' => 'Storage', 'floor' => 'Ground']);
        $manager = $this->userWithPermissions(['admin.access', 'settings.manage']);

        $this->actingAs($manager)->get(route('admin.buildings.twin', $building))->assertOk()
            ->assertSee('The staff app cannot see Ground yet')
            ->assertSee('Floor plan is a draft')
            ->assertSee('Not on the floor plan');

        Livewire::actingAs($manager)->test(BuildingDigitalTwin::class, ['building' => $building])
            ->call('publishFloorPlan', $plan->id)
            ->assertHasNoErrors();
        $this->assertSame('Published', $plan->refresh()->status);
        $this->actingAs($manager)->get(route('admin.buildings.twin', $building))->assertDontSee('The staff app cannot see Ground yet');
    }

    public function test_a_sensor_is_added_and_placed_inside_its_room_on_the_building_page(): void
    {
        [$building, $room] = $this->buildingWithMarkedRoom('Published');
        $manager = $this->userWithPermissions(['admin.access', 'settings.manage']);

        $component = Livewire::actingAs($manager)
            ->test(BuildingDigitalTwin::class, ['building' => $building])
            ->call('selectRoom', $room->id)
            ->set('newSensorCode', 'node-009')
            ->call('addSensor')
            ->assertHasNoErrors();
        $node = SensorNode::query()->where('node_code', 'NODE-009')->sole();
        $this->assertSame($room->id, $node->area_id);
        $component->assertSet('placingSensorId', $node->id)->assertSet('newDeviceKeyFor', 'NODE-009');
        $this->assertTrue(Hash::check($component->get('newDeviceKey'), $node->device_key_hash));

        $component->call('placeSensorAt', 0.9, 0.9)->assertHasErrors(['placement']);
        $this->assertNull($node->refresh()->map_x);

        $component->call('placeSensorAt', 0.3, 0.3)->assertHasNoErrors()->assertSet('placingSensorId', null);
        $node->refresh();
        $this->assertSame(0.3, (float) $node->map_x);
        $this->assertNotNull($node->floor_plan_zone_id);
    }

    public function test_a_viewer_cannot_add_or_place_sensors(): void
    {
        [$building, $room] = $this->buildingWithMarkedRoom('Published');
        $viewer = $this->userWithPermissions(['admin.access', 'dashboard.view']);

        Livewire::actingAs($viewer)->test(BuildingDigitalTwin::class, ['building' => $building])
            ->call('selectRoom', $room->id)
            ->set('newSensorCode', 'NODE-010')
            ->call('addSensor')->assertForbidden();
        $this->assertDatabaseCount('sensor_nodes', 0);
    }

    public function test_the_app_api_sends_the_part_of_the_floor_plan_that_is_the_room(): void
    {
        [, $room] = $this->buildingWithMarkedRoom('Published');
        Sanctum::actingAs($this->userWithPermissions(['admin.access', 'dashboard.view']));

        $this->getJson("/api/areas/{$room->id}/digital-twin")->assertOk()
            ->assertJsonPath('data.plan.viewport.x', 0.04)
            ->assertJsonPath('data.plan.viewport.w', 0.52);
    }

    public function test_the_app_gets_a_signed_link_to_a_read_only_3d_room(): void
    {
        [, $room] = $this->buildingWithMarkedRoom('Published');
        Sanctum::actingAs($this->userWithPermissions(['admin.access', 'dashboard.view']));

        $link = $this->getJson("/api/areas/{$room->id}/digital-twin")->assertOk()->json('data.three_d_url');
        $this->assertNotNull($link);
        $path = parse_url($link, PHP_URL_PATH).'?'.parse_url($link, PHP_URL_QUERY);

        $this->get($path)->assertOk()->assertSee('Chemistry Lab')->assertSee('data-room-three-d-scene', false)->assertDontSee('Add item');
        $this->get("/m/rooms/{$room->id}/3d")->assertForbidden();
    }

    public function test_the_dashboard_shows_rooms_in_3d_and_switches_between_them(): void
    {
        [$building, $room, $plan] = $this->buildingWithMarkedRoom('Published');
        $store = Area::query()->create(['building_id' => $building->id, 'code' => 'BLD-ENG-L102', 'room_code' => 'L102', 'name' => 'Store Room', 'area_type' => 'Laboratory', 'floor' => 'Ground']);
        $plan->zones()->create(['area_id' => $store->id, 'name' => $store->name, 'zone_type' => 'Operational', 'geometry_role' => 'RoomBoundary', 'polygon' => [[0.5, 0.1], [0.9, 0.1], [0.9, 0.5], [0.5, 0.5]]]);
        $user = $this->userWithPermissions(['admin.access', 'dashboard.view']);

        $page = Livewire::actingAs($user)->test(\App\Livewire\Admin\Dashboard::class)
            ->assertSee('Chemistry Lab in 3D')->assertSee('Store Room')->assertSee('embed=1', false);
        $page->call('showRoomIn3d', $store->id)->assertSee('Store Room in 3D');

        // The embedded page leaves out its own heading; the dashboard names the room.
        $link = MobileRoomThreeDController::link($store, embed: true);
        $this->get(parse_url($link, PHP_URL_PATH).'?'.parse_url($link, PHP_URL_QUERY))->assertOk()
            ->assertSee('room-3d--embedded', false)->assertDontSee('room-3d-mobile__header', false);
    }

    public function test_a_draft_floor_plan_gives_no_3d_link(): void
    {
        [, $room] = $this->buildingWithMarkedRoom('Draft');

        $this->assertNull(MobileRoomThreeDController::link($room));
    }

    /** @return array{0: Building, 1: Area, 2: FloorPlan} */
    private function buildingWithMarkedRoom(string $status): array
    {
        $building = Building::query()->create(['code' => 'BLD-ENG', 'name' => 'Engineering Block']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'BLD-ENG-L101', 'room_code' => 'L101', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory', 'floor' => 'Ground']);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ground floor', 'floor_label' => 'Ground', 'location' => $building->name, 'image_path' => 'floor-plans/eng.png', 'scan_source' => 'contour-import', 'status' => $status]);
        $plan->zones()->create(['area_id' => $room->id, 'name' => $room->name, 'zone_type' => 'Operational', 'geometry_role' => 'RoomBoundary', 'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.5], [0.1, 0.5]]]);

        return [$building, $room, $plan];
    }

    /** @param list<string> $permissions */
    private function userWithPermissions(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Workspace '.uniqid()]);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
