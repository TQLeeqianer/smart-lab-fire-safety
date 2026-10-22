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

class RoomThreeDTwinTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_room_scene_is_visible_to_dashboard_viewer(): void
    {
        [$building, $room] = $this->roomScene('Published');

        $this->actingAs($this->userWithPermissions(['admin.access', 'dashboard.view']))
            ->get(route('admin.buildings.rooms.twin-3d', [$building, $room]))
            ->assertOk()
            ->assertSee('Interactive 3D Room')
            ->assertSee('data-room-three-d-scene', false)
            ->assertSee('data-room-three-d-roof', false)
            ->assertSee('data-room-three-d-loading', false)
            ->assertSee('data-room-three-d-fallback', false)
            ->assertSee('Room map')
            ->assertSee('data-room-three-d-exit-url=""', false)
            ->assertSee('data-room-three-d-sensor-url=""', false);
    }

    public function test_safety_fix_links_are_only_given_to_people_who_can_make_the_change(): void
    {
        [$building, $room] = $this->roomScene('Published');

        $this->actingAs($this->userWithPermissions(['admin.access', 'dashboard.view', 'settings.manage', 'sensor.manage']))
            ->get(route('admin.buildings.rooms.twin-3d', [$building, $room]))
            ->assertOk()
            ->assertSee('data-room-three-d-exit-url="'.route('admin.buildings.floor-plans.import', $building).'"', false)
            ->assertSee('data-room-three-d-sensor-url="'.route('admin.sensor-nodes').'"', false);
    }

    public function test_draft_scene_is_hidden_from_viewer_but_available_to_manager(): void
    {
        [$building, $room] = $this->roomScene('Draft');
        $viewer = $this->userWithPermissions(['admin.access', 'dashboard.view']);
        $manager = $this->userWithPermissions(['admin.access', 'settings.manage']);

        $this->actingAs($viewer)
            ->get(route('admin.buildings.rooms.twin-3d', [$building, $room]))
            ->assertNotFound();

        $this->actingAs($manager)
            ->get(route('admin.buildings.rooms.twin-3d', [$building, $room]))
            ->assertOk()
            ->assertSee('Draft preview');
    }

    public function test_room_must_belong_to_route_building(): void
    {
        [$building] = $this->roomScene('Published');
        $other = Building::query()->create(['code' => 'BLD-OTHER-3D', 'name' => 'Other Block']);
        $otherRoom = Area::query()->create(['building_id' => $other->id, 'code' => 'OTHER-R', 'name' => 'Other Room', 'area_type' => 'Laboratory']);

        $this->actingAs($this->userWithPermissions(['admin.access', 'dashboard.view']))
            ->get(route('admin.buildings.rooms.twin-3d', [$building, $otherRoom]))
            ->assertNotFound();
    }

    private function roomScene(string $status): array
    {
        $building = Building::query()->create(['code' => 'BLD-SCENE-'.strtoupper($status), 'name' => 'Scene Block']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-SCENE', 'name' => 'Scene Room', 'area_type' => 'Laboratory']);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Scene Plan', 'location' => $building->name, 'status' => $status]);
        $plan->zones()->create([
            'area_id' => $room->id,
            'name' => $room->name,
            'zone_type' => FloorPlanZone::TYPE_OPERATIONAL,
            'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY,
            'polygon' => [[0.1, 0.1], [0.9, 0.1], [0.9, 0.9], [0.1, 0.9]],
        ]);

        return [$building, $room, $plan];
    }

    private function userWithPermissions(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => '3D '.uniqid()]);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
