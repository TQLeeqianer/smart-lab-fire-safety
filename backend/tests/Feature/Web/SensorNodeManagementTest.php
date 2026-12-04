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

class SensorNodeManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_administrator_can_create_a_sensor_node_from_the_web_portal(): void
    {
        $administrator = $this->administrator();
        $this->actingAs($administrator);
        $area = Area::query()->create(['code' => 'LAB-01', 'name' => 'Testing Laboratory', 'area_type' => 'Laboratory']);

        Livewire::test('admin.sensor-nodes')
            ->set('nodeCode', 'NODE-010')
            ->set('areaId', $area->id)
            ->set('temperatureThreshold', 45)
            ->set('smokeThreshold', 450)
            ->set('flameThreshold', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('NODE-010');

        $this->assertDatabaseHas('sensor_nodes', ['node_code' => 'NODE-010', 'location' => 'Testing Laboratory']);
    }

    public function test_the_sensor_list_refreshes_itself_except_while_a_form_is_open(): void
    {
        $this->actingAs($this->administrator());

        Livewire::test('admin.sensor-nodes')
            ->assertSeeHtml('wire:poll.5s')
            ->call('create')
            ->assertDontSeeHtml('wire:poll.5s');
    }

    public function test_sensor_node_thresholds_are_validated(): void
    {
        $this->actingAs($this->administrator());
        $area = Area::query()->create(['code' => 'LAB-01', 'name' => 'Testing Laboratory', 'area_type' => 'Laboratory']);

        Livewire::test('admin.sensor-nodes')
            ->set('nodeCode', 'NODE-011')
            ->set('areaId', $area->id)
            ->set('temperatureThreshold', 0)
            ->set('smokeThreshold', -1)
            ->call('save')
            ->assertHasErrors(['temperatureThreshold', 'smokeThreshold']);
    }

    public function test_new_nodes_use_the_global_sensor_policy_by_default(): void
    {
        $this->actingAs($this->administrator());
        $area = Area::query()->create(['code' => 'LAB-01', 'name' => 'Main Laboratory', 'area_type' => 'Laboratory']);

        Livewire::test('admin.sensor-nodes')
            ->call('create')
            ->assertSee('This sensor uses the system-wide alarm levels')
            ->set('nodeCode', 'NODE-GLOBAL')
            ->set('areaId', $area->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('sensor_nodes', ['node_code' => 'NODE-GLOBAL', 'use_global_thresholds' => true]);
    }

    public function test_node_without_contact_is_shown_as_no_data_not_offline_or_healthy(): void
    {
        $this->actingAs($this->administrator());
        SensorNode::query()->create([
            'node_code' => 'NODE-EMPTY', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active',
        ]);

        Livewire::test('admin.sensor-nodes')->assertSee('No data yet')->assertDontSee('No Data · Active');
    }

    public function test_sensor_registration_scales_to_one_hundred_rooms_with_building_first_search(): void
    {
        $this->actingAs($this->administrator());
        $building = Building::query()->create(['code' => 'BLD-100', 'name' => 'Centennial Science Block']);
        foreach (range(1, 100) as $number) {
            Area::query()->create([
                'building_id' => $building->id,
                'code' => sprintf('ROOM-%03d', $number),
                'room_code' => sprintf('R%03d', $number),
                'name' => sprintf('Laboratory Room %03d', $number),
                'area_type' => 'Laboratory',
                'status' => 'Active',
            ]);
        }

        Livewire::test('admin.sensor-nodes')
            ->call('create')
            ->set('buildingId', $building->id)
            ->set('roomSearch', 'Room 099')
            ->assertSee('Laboratory Room 099')
            ->assertDontSee('Laboratory Room 001')
            ->assertSee('ESP32')
            ->assertSee('DHT22')
            ->assertSee('MQ-2')
            ->assertSee('Flame Sensor');
    }

    public function test_sensor_registration_records_real_device_commissioning_details(): void
    {
        $this->actingAs($this->administrator());
        $building = Building::query()->create(['code' => 'BLD-IOT', 'name' => 'IoT Block']);
        $area = Area::query()->create(['building_id' => $building->id, 'code' => 'LAB-IOT', 'name' => 'IoT Laboratory', 'area_type' => 'Laboratory', 'status' => 'Active']);

        Livewire::test('admin.sensor-nodes')
            ->call('create')
            ->set('buildingId', $building->id)
            ->set('areaId', $area->id)
            ->set('nodeCode', 'NODE-IOT-001')
            ->set('location', 'North wall above emergency exit')
            ->set('firmwareVersion', '1.0.0')
            ->set('calibratedAt', '2026-10-18')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Device key generated')
            ->assertSee('Commissioning checklist');

        $this->assertDatabaseHas('sensor_nodes', [
            'node_code' => 'NODE-IOT-001',
            'area_id' => $area->id,
            'location' => 'North wall above emergency exit',
            'firmware_version' => '1.0.0',
        ]);
    }

    public function test_a_deactivated_sensor_can_be_removed_and_restored(): void
    {
        $this->actingAs($this->administrator());
        $old = SensorNode::query()->create(['node_code' => 'NODE-OLD', 'location' => 'Store room', 'smoke_threshold' => 450, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Inactive']);
        $live = SensorNode::query()->create(['node_code' => 'NODE-LIVE', 'location' => 'Main Laboratory', 'smoke_threshold' => 450, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);

        $page = Livewire::test('admin.sensor-nodes')
            ->assertSeeHtml('wire:click="delete('.$old->id.')"')
            ->assertDontSeeHtml('wire:click="delete('.$live->id.')"')
            ->assertDontSee('Show removed (')
            ->call('delete', $old->id)
            ->assertDontSee('NODE-OLD')
            ->assertSee('Show removed (1)');
        $this->assertSoftDeleted('sensor_nodes', ['id' => $old->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'sensor_node.deleted', 'subject_id' => $old->id]);

        $page->toggle('showDeleted')
            ->assertSee('NODE-OLD')
            ->assertSee('Removed')
            ->assertSeeHtml('wire:click="restore('.$old->id.')"')
            ->call('restore', $old->id)
            ->assertSee('NODE-OLD');
        $this->assertNotSoftDeleted('sensor_nodes', ['id' => $old->id]);

        // A sensor that is still in use has to be deactivated first.
        Livewire::test('admin.sensor-nodes')->call('delete', $live->id)->assertStatus(422);
        $this->assertNotSoftDeleted('sensor_nodes', ['id' => $live->id]);
    }

    private function administrator(): User
    {
        $role = Role::query()->create(['role_name' => 'System Administrator', 'description' => 'Admin']);

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
