<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SensorNodeApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_authenticated_user_can_manage_sensor_nodes_and_thresholds(): void
    {
        Sanctum::actingAs(User::factory()->create(['user_status' => 'Active', 'role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id]));
        $area = Area::query()->create(['code' => 'LAB-01', 'name' => 'Main Laboratory', 'area_type' => 'Laboratory']);
        SensorNode::query()->create([
            'area_id' => $area->id,
            'node_code' => 'NODE-001',
            'location' => 'Main Laboratory',
            'smoke_threshold' => 450,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);

        $this->getJson('/api/sensor-nodes')
            ->assertOk()
            ->assertJsonPath('data.0.node_code', 'NODE-001');

        $nodeId = $this->postJson('/api/sensor-nodes', [
            'node_code' => 'NODE-002',
            'area_id' => $area->id,
            'smoke_threshold' => 380,
            'temperature_threshold' => 40,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ])
            ->assertCreated()
            ->assertJsonPath('node_code', 'NODE-002')
            ->json('id');

        $this->putJson("/api/sensor-nodes/{$nodeId}", [
            'node_code' => 'NODE-002',
            'area_id' => $area->id,
            'smoke_threshold' => 400,
            'temperature_threshold' => 42.5,
            'flame_threshold' => false,
            'node_status' => 'Active',
        ])
            ->assertOk()
            ->assertJsonPath('temperature_threshold', '42.50')
            ->assertJsonPath('flame_threshold', false);

        $this->deleteJson("/api/sensor-nodes/{$nodeId}")
            ->assertOk()
            ->assertJsonPath('node_status', 'Inactive');

        $this->assertDatabaseHas('sensor_nodes', ['id' => $nodeId, 'node_status' => 'Inactive']);
    }
}
