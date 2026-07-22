<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AlertApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_authenticated_user_can_view_and_acknowledge_an_alert(): void
    {
        $user = User::factory()->create(['user_status' => 'Active']);
        Sanctum::actingAs($user);
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-002',
            'location' => 'Chemical Storage',
            'smoke_threshold' => 380,
            'temperature_threshold' => 40,
            'flame_threshold' => true,
            'node_status' => 'Warning',
        ]);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        $this->getJson('/api/alerts')
            ->assertOk()
            ->assertJsonPath('data.0.alert_type', 'High Temperature');

        $this->postJson("/api/alerts/{$alert->id}/acknowledgements", [
            'remarks' => 'Duty personnel inspected the storage area.',
        ])
            ->assertOk()
            ->assertJsonPath('alert_status', 'Acknowledged');

        $this->assertDatabaseHas('alert_acknowledgements', [
            'alert_id' => $alert->id,
            'user_id' => $user->id,
            'remarks' => 'Duty personnel inspected the storage area.',
        ]);
    }
}
