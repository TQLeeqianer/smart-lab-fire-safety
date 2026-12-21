<?php

namespace Tests\Feature;

use App\Models\SensorNode;
use App\Models\TelegramBotSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** The exact requests firmware/esp32_sensor_node sends, so a server change cannot silently break the real node. */
class Esp32FirmwarePayloadTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_configuration_gives_the_cadence_and_per_node_thresholds_the_firmware_reads(): void
    {
        $this->node(['use_global_thresholds' => false, 'temperature_threshold' => 52]);

        $this->withHeader('X-Device-Key', 'device-secret')
            ->getJson('/api/device/configuration?node_code=NODE-ESP32')
            ->assertOk()
            // Per-node temperature comes back as text, which the firmware parses with atof().
            ->assertJsonPath('temperature_threshold', '52.00')
            ->assertJsonPath('smoke_threshold', 450)
            ->assertJsonPath('flame_threshold', true)
            ->assertJsonPath('cadence.heartbeat_seconds', 10)
            ->assertJsonPath('cadence.normal_reading_seconds', 30)
            ->assertJsonPath('cadence.incident_reading_seconds', 2)
            // No Telegram set up: the node has nothing to fall back on.
            ->assertJsonPath('telegram_fallback', null);
    }

    public function test_the_node_gets_the_safety_group_so_it_can_raise_the_alarm_when_the_server_is_down(): void
    {
        $this->node();
        TelegramBotSetting::query()->create(['name' => 'SafeLab', 'bot_token' => '123:abc', 'default_chat_id' => '-100group', 'is_active' => true]);

        $this->withHeader('X-Device-Key', 'device-secret')
            ->getJson('/api/device/configuration?node_code=NODE-ESP32')
            ->assertOk()
            ->assertJsonPath('telegram_fallback.bot_token', '123:abc')
            ->assertJsonPath('telegram_fallback.chat_id', '-100group');
        // Without the node's own key, nothing.
        $this->withHeader('X-Device-Key', 'wrong')->getJson('/api/device/configuration?node_code=NODE-ESP32')->assertUnauthorized();
    }

    public function test_heartbeats_and_readings_from_the_second_boot_are_accepted_with_signal_strength(): void
    {
        $node = $this->node();
        Carbon::setTestNow('2026-10-28 10:00:00');

        $this->withHeader('X-Device-Key', 'device-secret')->postJson('/api/device/heartbeat', [
            'node_code' => 'NODE-ESP32',
            'device_sequence' => 2000000,
            'incident_mode' => false,
            'wifi_rssi' => -58,
            'firmware_version' => 'safelab-node-1.1',
            'reported_at' => '2026-10-28T10:00:00+08:00',
        ])->assertCreated()->assertJsonPath('health_status', 'Online');

        $reading = [
            'node_code' => 'NODE-ESP32',
            'device_sequence_number' => 2000000,
            'temperature' => 28.4,
            'humidity' => 71.25,
            'smoke_level' => 812,
            'flame_detected' => false,
            'wifi_rssi' => -58,
            'firmware_version' => 'safelab-node-1.1',
            'recorded_at' => '2026-10-28T10:00:00+08:00',
        ];
        $this->withHeader('X-Device-Key', 'device-secret')->postJson('/api/device/readings', $reading)->assertCreated();
        // A retry of the same reading after a lost reply is not stored twice.
        $this->withHeader('X-Device-Key', 'device-secret')->postJson('/api/device/readings', $reading)->assertOk();

        $node->refresh();
        $this->assertSame([-58, 'safelab-node-1.1', 1], [$node->wifi_rssi, $node->firmware_version, $node->readings()->count()]);
    }

    private function node(array $overrides = []): SensorNode
    {
        return SensorNode::query()->create(array_merge([
            'node_code' => 'NODE-ESP32',
            'location' => 'Main Laboratory',
            'smoke_threshold' => 450,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
            'device_key_hash' => Hash::make('device-secret'),
        ], $overrides));
    }
}
