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
        $node = SensorNode::query()->firstOrFail();
        $node->readings()->create([
            'temperature' => 37.5,
            'humidity' => 60,
            'smoke_level' => 120,
            'flame_detected' => false,
            'recorded_at' => now(),
        ]);

        $this->getJson('/api/sensor-nodes')
            ->assertOk()
            ->assertJsonPath('data.0.node_code', 'NODE-001')
            ->assertJsonPath('data.0.latest_reading.temperature', '37.50');

        $nodeId = $this->postJson('/api/sensor-nodes', [
            'node_code' => 'NODE-002',
            'area_id' => $area->id,
            'smoke_threshold' => 380,
            'temperature_threshold' => 40,
            'flame_threshold' => true,
            'node_status' => 'Warning',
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

    public function test_a_sensor_node_rejects_unknown_status_values(): void
    {
        Sanctum::actingAs(User::factory()->create(['user_status' => 'Active', 'role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id]));

        $this->postJson('/api/sensor-nodes', [
            'node_code' => 'NODE-X', 'location' => 'Lab', 'smoke_threshold' => 400,
            'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Disabled',
        ])->assertUnprocessable()->assertJsonValidationErrors('node_status');
    }

    public function test_moving_sensor_to_another_area_clears_old_zone_and_coordinates(): void
    {
        Sanctum::actingAs(User::factory()->create(['user_status' => 'Active', 'role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id]));
        $first = Area::query()->create(['code' => 'LAB-01', 'name' => 'First Lab', 'area_type' => 'Laboratory']);
        $second = Area::query()->create(['code' => 'LAB-02', 'name' => 'Second Lab', 'area_type' => 'Laboratory']);
        $zone = $first->floorPlans()->create(['name' => 'First Plan', 'location' => $first->name, 'scan_source' => 'manual'])->zones()->create(['name' => 'Bench', 'polygon' => [[.1, .1], [.8, .1], [.5, .8]]]);
        $node = SensorNode::query()->create([
            'area_id' => $first->id, 'floor_plan_zone_id' => $zone->id, 'map_x' => .2, 'map_y' => .3,
            'node_code' => 'NODE-MOVE', 'location' => $first->name, 'smoke_threshold' => 400,
            'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active',
        ]);

        $this->putJson("/api/sensor-nodes/{$node->id}", [
            'area_id' => $second->id, 'node_code' => 'NODE-MOVE', 'smoke_threshold' => 400,
            'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active',
        ])->assertOk()->assertJsonPath('location', 'Second Lab');

        $node->refresh();
        $this->assertNull($node->floor_plan_zone_id);
        $this->assertNull($node->map_x);
        $this->assertNull($node->map_y);
    }
}
