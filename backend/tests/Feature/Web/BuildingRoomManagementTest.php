<?php

namespace Tests\Feature\Web;

use App\Models\Area;
use App\Models\Building;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BuildingRoomManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_building_and_a_room_inside_it(): void
    {
        $this->actingAs($this->administrator());

        Livewire::test('admin.operations-management')
            ->set('buildingCode', 'BLD-SCI')
            ->set('buildingName', 'Science Block')
            ->call('saveBuilding')
            ->assertHasNoErrors();

        $building = Building::query()->firstOrFail();

        Livewire::test('admin.operations-management')
            ->set('buildingId', $building->id)
            ->set('areaName', 'Chemical Preparation Room')
            ->set('areaRoomCode', 'R01')
            ->set('areaType', 'Laboratory')
            ->set('areaFloor', 'Ground')
            ->call('saveArea')
            ->assertHasNoErrors()
            ->assertSee('Buildings & Rooms');

        $this->assertDatabaseHas('areas', [
            'building_id' => $building->id,
            'room_code' => 'R01',
            'code' => 'BLD-SCI-R01',
            'name' => 'Chemical Preparation Room',
        ]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'building.created']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'room.created']);
    }

    public function test_room_code_is_unique_within_a_building_but_reusable_in_another_building(): void
    {
        $this->actingAs($this->administrator());
        $science = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $engineering = Building::query()->create(['code' => 'BLD-ENG', 'name' => 'Engineering Block']);
        Area::query()->create([
            'building_id' => $science->id,
            'code' => 'ROOM-SCI-R01',
            'name' => 'Science Room 1',
            'area_type' => 'Laboratory',
            'room_code' => 'R01',
            'status' => 'Active',
        ]);

        Livewire::test('admin.operations-management')
            ->set('buildingId', $science->id)
            ->set('areaName', 'Duplicate Room')
            ->set('areaRoomCode', 'R01')
            ->set('areaFloor', 'Ground')
            ->call('saveArea')
            ->assertHasErrors(['areaRoomCode' => 'unique']);

        Livewire::test('admin.operations-management')
            ->set('buildingId', $engineering->id)
            ->set('areaName', 'Engineering Room 1')
            ->set('areaRoomCode', 'R01')
            ->set('areaFloor', 'Ground')
            ->call('saveArea')
            ->assertHasNoErrors();
    }

    public function test_system_code_is_made_from_the_building_and_room_codes(): void
    {
        $this->actingAs($this->administrator());
        $science = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $room = Area::query()->create(['building_id' => $science->id, 'code' => 'LAB-OLD', 'name' => 'Old Lab', 'area_type' => 'Laboratory', 'room_code' => 'G-01', 'floor' => 'Ground', 'status' => 'Active']);
        Area::query()->create(['code' => 'BLD-SCI-R 02', 'name' => 'Clash', 'area_type' => 'Laboratory']);
        Area::query()->create(['code' => 'BLD-SCI-R-02', 'name' => 'Clash', 'area_type' => 'Laboratory']);

        Livewire::test('admin.operations-management')
            ->call('editArea', $room->id)
            ->set('areaName', 'Renamed Lab')
            ->call('saveArea')
            ->assertHasNoErrors()
            ->call('editArea', $room->id)
            ->set('areaRoomCode', 'g-02')
            ->call('saveArea')
            ->assertHasNoErrors()
            ->set('buildingId', $science->id)
            ->set('areaName', 'Second Lab')
            ->set('areaRoomCode', 'r 02')
            ->set('areaFloor', 'Ground')
            ->call('saveArea')
            ->assertHasNoErrors();

        $this->assertSame('BLD-SCI-G-02', $room->fresh()->code);
        $this->assertDatabaseHas('areas', ['name' => 'Second Lab', 'room_code' => 'R 02', 'code' => 'BLD-SCI-R-02-2']);
    }

    public function test_building_and_linked_room_are_deactivated_without_losing_dependencies(): void
    {
        $this->actingAs($this->administrator());
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $room = Area::query()->create([
            'building_id' => $building->id,
            'code' => 'ROOM-R01',
            'name' => 'Main Laboratory',
            'area_type' => 'Laboratory',
            'room_code' => 'R01',
            'status' => 'Active',
        ]);
        SensorNode::query()->create([
            'area_id' => $room->id,
            'node_code' => 'NODE-001',
            'location' => 'Main Laboratory',
            'smoke_threshold' => 400,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);

        Livewire::test('admin.operations-management')
            ->call('deactivateBuilding', $building->id)
            ->call('deleteArea', $room->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('buildings', ['id' => $building->id, 'status' => 'Inactive']);
        $this->assertDatabaseHas('areas', ['id' => $room->id, 'status' => 'Inactive']);
        $this->assertDatabaseHas('sensor_nodes', ['area_id' => $room->id, 'node_code' => 'NODE-001']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'building.deactivated']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'room.deactivated']);
    }

    private function administrator(): User
    {
        $role = Role::query()->create(['role_name' => 'System Administrator']);

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
