<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\NotificationLog;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class PhaseThreeRiskTest extends TestCase
{
    use RefreshDatabase;

    public function test_signing_out_other_sessions_revokes_mobile_tokens_but_preserves_current_web_session(): void
    {
        config(['session.driver' => 'database']);
        $administrator = $this->administrator();
        $administrator->createToken('other-mobile-device');
        DB::table('sessions')->insert([
            'id' => 'other-browser', 'user_id' => $administrator->id,
            'ip_address' => '127.0.0.1', 'user_agent' => 'Other browser',
            'payload' => '', 'last_activity' => now()->timestamp,
        ]);

        $this->actingAs($administrator);
        Livewire::test('admin.profile')->call('signOutOtherSessions')->assertHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['id' => 'other-browser']);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->get('/admin/profile')->assertOk();
        $this->assertDatabaseHas('activity_logs', ['action' => 'sessions.revoked', 'user_id' => $administrator->id]);
    }

    public function test_telegram_requires_both_token_and_default_chat_to_be_configured(): void
    {
        config(['services.telegram.bot_token' => 'token-only', 'services.telegram.chat_id' => null]);

        $this->actingAs($this->administrator());

        Livewire::test('admin.system-settings')
            ->assertViewHas('telegramConfigured', false);
    }

    public function test_notification_status_is_normalized_to_lowercase(): void
    {
        $node = SensorNode::query()->create($this->nodeAttributes('NODE-STATUS'));
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id, 'alert_type' => 'Smoke Level', 'severity_level' => 'High',
            'alert_status' => 'New', 'triggered_at' => now(),
        ]);

        $log = NotificationLog::query()->create(['alert_id' => $alert->id, 'message_status' => 'SENT']);

        $this->assertSame('sent', $log->fresh()->message_status);
    }

    public function test_a_device_can_fetch_only_its_own_current_threshold_configuration(): void
    {
        SensorNode::query()->create([
            ...$this->nodeAttributes('NODE-CONFIG'),
            'device_key_hash' => Hash::make('node-secret'),
        ]);

        $this->withHeader('X-Device-Key', 'node-secret')
            ->getJson('/api/device/configuration?node_code=NODE-CONFIG')
            ->assertOk()
            ->assertJsonPath('node_code', 'NODE-CONFIG')
            ->assertJsonPath('temperature_threshold', '45.00')
            ->assertJsonPath('smoke_threshold', 450)
            ->assertJsonPath('flame_threshold', true)
            ->assertJsonMissingPath('device_key_hash');

        $this->withHeader('X-Device-Key', 'wrong-secret')
            ->getJson('/api/device/configuration?node_code=NODE-CONFIG')
            ->assertUnauthorized();
    }

    public function test_duplicate_device_sequence_returns_the_existing_reading_without_a_second_alert(): void
    {
        SensorNode::query()->create([
            ...$this->nodeAttributes('NODE-SEQUENCE'),
            'device_key_hash' => Hash::make('node-secret'),
        ]);
        $payload = [
            'node_code' => 'NODE-SEQUENCE', 'device_sequence_number' => 42,
            'temperature' => 55, 'humidity' => 60, 'smoke_level' => 100,
            'flame_detected' => false, 'recorded_at' => now()->toIso8601String(),
        ];

        $firstId = $this->withHeader('X-Device-Key', 'node-secret')->postJson('/api/device/readings', $payload)->assertCreated()->json('reading.id');
        $this->withHeader('X-Device-Key', 'node-secret')->postJson('/api/device/readings', $payload)
            ->assertOk()->assertJsonPath('reading.id', $firstId)->assertJsonPath('duplicate', true);

        $this->assertDatabaseCount('sensor_readings', 1);
        $this->assertDatabaseCount('alert_events', 1);
    }

    public function test_root_redirects_to_the_admin_entry_point(): void
    {
        $this->get('/')->assertRedirect('/admin/login');
    }

    public function test_esp32_firmware_contains_runtime_thresholds_retry_and_sequence_support(): void
    {
        $firmware = file_get_contents(base_path('../firmware/esp32_sensor_node/esp32_sensor_node.ino'));

        $this->assertIsString($firmware);
        $this->assertStringContainsString('/api/device/configuration', $firmware);
        $this->assertStringContainsString('device_sequence_number', $firmware);
        $this->assertStringContainsString('retryDelayMs', $firmware);
        $this->assertStringContainsString('temperatureThreshold', $firmware);
        $this->assertStringContainsString('smokeThreshold', $firmware);
    }

    private function administrator(): User
    {
        return User::factory()->create([
            'role_id' => Role::query()->firstOrCreate(['role_name' => 'System Administrator'])->id,
            'user_status' => 'Active',
        ]);
    }

    /** @return array<string, mixed> */
    private function nodeAttributes(string $code): array
    {
        return [
            'node_code' => $code, 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active',
        ];
    }
}
