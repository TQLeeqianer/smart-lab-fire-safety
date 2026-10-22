<?php

namespace Tests\Feature\Web;

use App\Models\Area;
use App\Models\Asset;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PlacesListsTest extends TestCase
{
    use RefreshDatabase;

    public function test_equipment_and_sensor_lists_link_each_item_to_its_room(): void
    {
        $this->actingAs($this->administrator());
        [$building, $room] = $this->mappedRoom();
        $node = SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-1', 'location' => 'North wall', 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active']);
        Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_name' => 'Server Rack Alpha', 'asset_type' => 'Server', 'location' => $room->name, 'asset_status' => 'Active']);
        $roomPage = route('admin.buildings.rooms.twin-3d', [$building, $room]);

        $this->get(route('admin.assets'))->assertOk()->assertSee('All equipment')
            ->assertSee('href="'.$roomPage.'">Instrument Room</a>', false)
            ->assertSee('Equipment kinds');
        $this->get(route('admin.sensor-nodes'))->assertOk()->assertSee('All sensors')
            ->assertSee('href="'.$roomPage.'">Instrument Room</a>', false)
            ->assertSee('North wall');
    }

    public function test_equipment_kinds_is_its_own_page_and_still_an_operations_tab(): void
    {
        $this->actingAs($this->administrator());

        $this->get(route('admin.equipment-kinds'))->assertOk()
            ->assertSee('<h1>Equipment kinds</h1>', false)
            ->assertSee('Add asset type')
            ->assertDontSee('Operations Management');

        Livewire::test('admin.operations-management')
            ->assertSee('Equipment kinds')
            ->set('tab', 'asset-types')
            ->assertSee('Controlled Asset Types');

        Livewire::test('admin.operations-management', ['page' => 'asset-types'])
            ->assertSet('standalone', true)
            ->set('tab', 'maintenance')
            ->assertForbidden();
    }

    private function mappedRoom(): array
    {
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-R02', 'name' => 'Instrument Room', 'area_type' => 'Laboratory', 'room_code' => 'R02']);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ground Floor', 'floor_label' => 'Ground', 'location' => $building->name, 'scan_source' => 'manual', 'status' => 'Published']);
        $plan->zones()->create(['area_id' => $room->id, 'name' => $room->name, 'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY, 'polygon' => [[0.1, 0.1], [0.9, 0.1], [0.9, 0.9]]]);

        return [$building, $room];
    }

    private function administrator(): User
    {
        $role = Role::query()->create(['role_name' => 'System Administrator', 'description' => 'System Administrator']);

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
