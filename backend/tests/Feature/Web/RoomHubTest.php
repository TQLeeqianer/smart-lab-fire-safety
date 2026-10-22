<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RoomHubTest extends TestCase
{
    use RefreshDatabase;

    public function test_room_page_explains_the_room_and_marks_items_at_risk(): void
    {
        [$building, $room, $node] = $this->room();
        $type = AssetType::query()->create(['name' => 'Server Rack', 'category' => 'Electrical / IT', 'default_risk_level' => 'High']);
        Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_type_id' => $type->id, 'asset_name' => 'Server Rack Alpha', 'asset_type' => 'Server Rack', 'location' => $room->name, 'estimated_value' => 45000, 'asset_status' => 'Active', 'map_x' => .4, 'map_y' => .4]);
        $alert = AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);
        $this->actingAs($this->user(['dashboard.view', 'alert.view']));

        $this->get(route('admin.buildings.rooms.twin-3d', [$building, $room]))
            ->assertOk()
            ->assertSee('href="'.route('admin.places').'">Places</a>', false)
            ->assertSee('href="'.route('admin.buildings.twin', $building).'">Science Block</a>', false)
            ->assertSee('About this room')
            ->assertSee('1 open alert')
            ->assertSee('1 item &middot; RM 45,000', false)
            ->assertSee('Room risk')
            ->assertSee('High')
            ->assertSee('Server Rack Alpha')
            ->assertSee('At risk')
            ->assertDontSee('Edit layout')
            ->assertDontSee('Add sensor');

        Livewire::test('admin.room-three-d-twin', ['building' => $building, 'room' => $room])
            ->call('showDetails', 'sensors')
            ->assertSee('NODE-1')
            ->assertSee('In alarm')
            ->call('showDetails', 'alerts')
            ->assertSee('Flame Detected')
            ->assertSee(route('admin.alerts', ['alert' => $alert->id]), false);
    }

    public function test_managers_get_add_sensor_and_edit_layout_shortcuts(): void
    {
        [$building, $room] = $this->room();
        $this->actingAs($this->user(['dashboard.view', 'settings.manage', 'sensor.manage']));

        $this->get(route('admin.buildings.rooms.twin-3d', [$building, $room]))
            ->assertOk()
            ->assertSee(route('admin.areas.twin.builder', $room), false)
            ->assertSee('Add sensor')
            ->assertSee('All clear');
    }

    private function room(): array
    {
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-R02', 'name' => 'Instrument Room', 'area_type' => 'Laboratory', 'room_code' => 'R02', 'floor' => 'Ground']);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ground Floor', 'floor_label' => 'Ground', 'location' => $building->name, 'scan_source' => 'manual', 'status' => 'Published']);
        $zone = $plan->zones()->create(['area_id' => $room->id, 'name' => $room->name, 'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY, 'polygon' => [[0.1, 0.1], [0.9, 0.1], [0.9, 0.9], [0.1, 0.9]]]);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'floor_plan_zone_id' => $zone->id, 'map_x' => .3, 'map_y' => .3, 'node_code' => 'NODE-1', 'location' => $room->name, 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active']);

        return [$building, $room, $node];
    }

    private function user(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Room Tester '.uniqid()]);
        foreach (['admin.access', ...$permissions] as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
