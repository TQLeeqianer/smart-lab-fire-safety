<?php

namespace Tests\Feature\Web;

use App\Livewire\Admin\BuildingDigitalTwin;
use App\Livewire\Admin\BuildingFloorPlanImporter;
use App\Livewire\Admin\Places;
use App\Models\Area;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
