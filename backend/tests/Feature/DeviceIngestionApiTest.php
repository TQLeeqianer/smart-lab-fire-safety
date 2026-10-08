<?php

namespace Tests\Feature;

use App\Models\SensorNode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DeviceIngestionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_device_reading_is_stored_and_creates_an_alert_when_a_threshold_is_exceeded(): void
    {
        config(['services.device.api_key' => 'device-secret']);
        SensorNode::query()->create([
            'node_code' => 'NODE-001', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active', 'device_key_hash' => Hash::make('device-secret'),
        ]);

        $this->withHeader('X-Device-Key', 'device-secret')->postJson('/api/device/readings', [
            'node_code' => 'NODE-001', 'temperature' => 48.2, 'humidity' => 60.0,
            'smoke_level' => 180, 'flame_detected' => false, 'recorded_at' => now()->toIso8601String(),
        ])->assertCreated()->assertJsonPath('alert_created', true);

        $this->assertDatabaseCount('sensor_readings', 1);
        $this->assertDatabaseHas('alert_events', ['alert_type' => 'High Temperature', 'alert_status' => 'New']);
        $this->assertDatabaseHas('notification_logs', ['message_status' => 'failed']);
    }

    public function test_a_configured_device_key_is_required(): void
    {
        config(['services.device.api_key' => 'device-secret']);

        $this->postJson('/api/device/readings', [])->assertUnauthorized();
    }
}
