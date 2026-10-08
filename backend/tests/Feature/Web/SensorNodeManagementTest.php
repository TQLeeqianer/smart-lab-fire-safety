<?php

namespace Tests\Feature\Web;

use App\Models\Area;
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
            ->assertSee('Thresholds are managed in System Settings')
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

        Livewire::test('admin.sensor-nodes')->assertSee('No Data · Active');
    }

    private function administrator(): User
    {
        $role = Role::query()->create(['role_name' => 'System Administrator', 'description' => 'Admin']);

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
