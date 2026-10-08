<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MonitoringApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_authenticated_user_can_view_dashboard_and_readings(): void
    {
        $role = Role::query()->create(['role_name' => 'Duty Personnel']);
        $role->permissions()->attach(Permission::query()->where('name', 'dashboard.view')->get());
        Sanctum::actingAs(User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']));
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-001', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active',
        ]);
        SensorReading::query()->create([
            'node_id' => $node->id, 'temperature' => 28.4, 'humidity' => 61.5,
            'smoke_level' => 180, 'flame_detected' => false, 'recorded_at' => now(),
        ]);
        AlertEvent::query()->create([
            'node_id' => $node->id, 'alert_type' => 'Smoke Level',
            'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now(),
        ]);

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('metrics.open_alerts', 1)
            ->assertJsonPath('nodes.0.health_status', 'Online')
            ->assertJsonPath('nodes.0.latest_reading.temperature', '28.40');

        $node->update(['last_seen_at' => now()]);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('nodes.0.health_status', 'Online');

        $this->getJson('/api/sensor-readings?node_id='.$node->id)
            ->assertOk()
            ->assertJsonPath('data.0.node_id', $node->id);
    }
}
