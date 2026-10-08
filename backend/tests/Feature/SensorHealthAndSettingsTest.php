<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SensorHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SensorHealthAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_authenticated_heartbeat_records_health_and_returns_required_cadence(): void
    {
        $node = $this->node();
        Carbon::setTestNow('2026-08-25 10:00:00');

        $this->withHeader('X-Device-Key', 'device-secret')->postJson('/api/device/heartbeat', [
            'node_code' => $node->node_code,
            'device_sequence' => 10,
            'incident_mode' => false,
            'battery_percentage' => 88,
            'wifi_rssi' => -54,
            'firmware_version' => '1.2.0',
            'reported_at' => now()->toIso8601String(),
        ])->assertCreated()
            ->assertJsonPath('health_status', 'Online')
            ->assertJsonPath('cadence.heartbeat_seconds', 10)
            ->assertJsonPath('cadence.normal_reading_seconds', 30)
            ->assertJsonPath('cadence.incident_reading_seconds', 2)
            ->assertJsonPath('cadence.offline_after_seconds', 60);

        $this->assertDatabaseHas('sensor_heartbeats', ['node_id' => $node->id, 'device_sequence' => 10]);
        $this->assertDatabaseHas('sensor_health_events', ['node_id' => $node->id, 'to_status' => 'Online']);
    }

    public function test_global_thresholds_are_returned_to_opted_in_devices(): void
    {
        $node = $this->node(['use_global_thresholds' => true]);
        SystemSetting::putValue('sensor_thresholds', [
            'temperature_threshold' => 50,
            'smoke_threshold' => 600,
            'flame_threshold' => true,
        ]);

        $this->withHeader('X-Device-Key', 'device-secret')
            ->getJson('/api/device/configuration?node_code='.$node->node_code)
            ->assertOk()
            ->assertJsonPath('temperature_threshold', 50)
            ->assertJsonPath('smoke_threshold', 600)
            ->assertJsonPath('use_global_thresholds', true)
            ->assertJsonPath('cadence.offline_after_seconds', 60);
    }

    public function test_global_thresholds_are_used_for_hazard_evaluation(): void
    {
        $node = $this->node(['use_global_thresholds' => true]);
        SystemSetting::putValue('sensor_thresholds', [
            'temperature_threshold' => 50,
            'smoke_threshold' => 600,
            'flame_threshold' => true,
        ]);

        $this->withHeader('X-Device-Key', 'device-secret')->postJson('/api/device/readings', [
            'node_code' => $node->node_code,
            'temperature' => 47,
            'humidity' => 60,
            'smoke_level' => 500,
            'flame_detected' => false,
            'recorded_at' => now()->toIso8601String(),
        ])->assertCreated()->assertJsonPath('alert_created', false);
    }

    public function test_node_is_offline_after_sixty_seconds_without_heartbeat_and_event_is_exportable(): void
    {
        Carbon::setTestNow('2026-08-25 10:02:01');
        $node = $this->node([
            'health_status' => 'Online',
            'last_heartbeat_at' => Carbon::parse('2026-08-25 10:01:00'),
        ]);

        $this->artisan('safety:detect-stale-nodes')->assertExitCode(0);

        $this->assertDatabaseHas('sensor_nodes', ['id' => $node->id, 'health_status' => 'Offline']);
        $this->assertDatabaseHas('sensor_health_events', [
            'node_id' => $node->id,
            'from_status' => 'Online',
            'to_status' => 'Offline',
        ]);

        $role = Role::query()->create(['role_name' => 'Health Report Administrator']);
        $role->permissions()->attach(Permission::query()->whereIn('name', ['admin.access', 'report.export'])->get());
        Sanctum::actingAs(User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']));
        $response = $this->get('/api/reports/sensor-health.csv?node_id='.$node->id)
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->assertStringContainsString('Offline', $response->streamedContent());
    }

    public function test_recent_reading_is_online_but_stale_reading_is_offline(): void
    {
        Carbon::setTestNow('2026-08-25 10:02:00');
        $node = $this->node();
        $node->readings()->create(['temperature' => 27, 'humidity' => 55, 'smoke_level' => 120, 'flame_detected' => false, 'recorded_at' => now()]);
        $node->load('latestReading');

        $this->assertSame('Online', app(SensorHealthService::class)->status($node));

        $node->readings()->update(['recorded_at' => now()->subSeconds(61)]);
        $node->unsetRelation('latestReading');
        $this->assertSame('Offline', app(SensorHealthService::class)->status($node));
    }

    /** @param array<string, mixed> $overrides */
    private function node(array $overrides = []): SensorNode
    {
        return SensorNode::query()->create(array_merge([
            'node_code' => 'NODE-HEALTH',
            'location' => 'Main Laboratory',
            'smoke_threshold' => 450,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
            'device_key_hash' => Hash::make('device-secret'),
        ], $overrides));
    }
}
