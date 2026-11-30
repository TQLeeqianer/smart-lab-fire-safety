<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\Asset;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Services\TelegramNotificationService;
use Illuminate\Support\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DeviceIngestionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_device_reading_is_stored_and_creates_an_alert_when_a_threshold_is_exceeded(): void
    {
        config([
            'services.device.api_key' => 'device-secret',
            'services.telegram.chat_id' => null,
            'services.telegram.bot_token' => null,
        ]);
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-001', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active', 'device_key_hash' => Hash::make('device-secret'),
        ]);
        Asset::query()->create([
            'node_id' => $node->id, 'asset_name' => 'Solvent Cabinet', 'asset_type' => 'Chemical',
            'location' => 'Main Laboratory', 'estimated_value' => 1200, 'asset_status' => 'High Risk',
        ]);

        $this->withHeader('X-Device-Key', 'device-secret')->postJson('/api/device/readings', [
            'node_code' => 'NODE-001', 'temperature' => 48.2, 'humidity' => 60.0,
            'smoke_level' => 180, 'flame_detected' => false, 'recorded_at' => now()->toIso8601String(),
        ])->assertCreated()->assertJsonPath('alert_created', true);

        $this->assertDatabaseCount('sensor_readings', 1);
        $this->assertDatabaseHas('alert_events', ['alert_type' => 'High Temperature', 'alert_status' => 'New']);
        $this->assertDatabaseHas('alert_events', ['sensor_reading_id' => 1]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'alert.created']);
        $this->assertDatabaseHas('notification_logs', ['message_status' => 'failed']);
        $this->assertDatabaseHas('alert_asset_snapshots', ['asset_name' => 'Solvent Cabinet', 'asset_status' => 'High Risk']);
    }

    public function test_a_device_key_must_be_sent(): void
    {
        $this->postJson('/api/device/readings', [])->assertUnauthorized();
    }

    public function test_device_endpoints_are_rate_limited(): void
    {
        foreach (['api/device/readings', 'api/device/heartbeat', 'api/device/configuration'] as $uri) {
            $route = collect(Route::getRoutes()->getRoutes())->first(fn ($route) => $route->uri() === $uri);
            $this->assertContains('throttle:240,1,device', $route->gatherMiddleware(), $uri);
        }
    }

    public function test_a_device_key_is_bound_to_its_own_sensor_node(): void
    {
        config(['services.device.api_key' => 'legacy-device-secret']);
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-BOUND', 'location' => 'Bound Lab',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active',
            'device_key_hash' => Hash::make('node-bound-secret'),
        ]);
        SensorNode::query()->create([
            'node_code' => 'NODE-OTHER', 'location' => 'Other Lab',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active',
            'device_key_hash' => Hash::make('node-other-secret'),
        ]);

        $this->withHeader('X-Device-Key', 'node-bound-secret')
            ->postJson('/api/device/readings', $this->reading('NODE-OTHER'))
            ->assertUnauthorized();

        $this->assertDatabaseCount('sensor_readings', 0);
    }

    public function test_a_valid_device_reading_records_when_the_node_was_last_seen(): void
    {
        config(['services.device.api_key' => 'legacy-device-secret']);
        SensorNode::query()->create([
            'node_code' => 'NODE-SEEN', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 80,
            'flame_threshold' => true, 'node_status' => 'Active',
            'device_key_hash' => Hash::make('node-seen-secret'),
        ]);

        $this->withHeader('X-Device-Key', 'node-seen-secret')
            ->postJson('/api/device/readings', $this->reading('NODE-SEEN', temperature: 25))
            ->assertCreated();

        $this->assertDatabaseHas('sensor_nodes', ['node_code' => 'NODE-SEEN']);
        $this->assertNotNull(SensorNode::query()->where('node_code', 'NODE-SEEN')->value('last_seen_at'));
    }

    public function test_a_reading_sent_in_malaysia_time_is_stored_at_the_same_moment(): void
    {
        $this->travelTo(Carbon::parse('2026-11-11 08:23:44', 'UTC'));
        SensorNode::query()->create([
            'node_code' => 'NODE-MYT', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 80,
            'flame_threshold' => true, 'node_status' => 'Active',
            'device_key_hash' => Hash::make('node-myt-secret'),
        ]);

        // The ESP32 sends its clock in Malaysia time with a +08:00 offset.
        $this->withHeader('X-Device-Key', 'node-myt-secret')
            ->postJson('/api/device/readings', [...$this->reading('NODE-MYT', temperature: 25), 'recorded_at' => '2026-11-11T16:23:44+08:00'])
            ->assertCreated();

        $reading = SensorReading::query()->firstOrFail();
        $this->assertSame('2026-11-11 08:23:44', $reading->recorded_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_a_device_reading_rejects_values_outside_the_sensor_range(): void
    {
        config(['services.device.api_key' => 'device-secret']);
        SensorNode::query()->create([
            'node_code' => 'NODE-RANGE', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active', 'device_key_hash' => Hash::make('device-secret'),
        ]);

        $this->withHeader('X-Device-Key', 'device-secret')->postJson('/api/device/readings', [
            ...$this->reading('NODE-RANGE'), 'humidity' => 101,
        ])->assertUnprocessable()->assertJsonValidationErrors('humidity');
    }

    public function test_an_inactive_sensor_node_cannot_submit_readings(): void
    {
        config(['services.device.api_key' => 'device-secret']);
        SensorNode::query()->create([
            'node_code' => 'NODE-OFF', 'location' => 'Offline Lab',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Inactive', 'device_key_hash' => Hash::make('device-secret'),
        ]);

        $this->withHeader('X-Device-Key', 'device-secret')->postJson('/api/device/readings', $this->reading('NODE-OFF'))
            ->assertConflict();

        $this->assertDatabaseCount('sensor_readings', 0);
    }

    public function test_a_device_reading_rejects_stale_or_future_timestamps(): void
    {
        config(['services.device.api_key' => 'device-secret']);
        SensorNode::query()->create([
            'node_code' => 'NODE-TIME', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active', 'device_key_hash' => Hash::make('device-secret'),
        ]);

        $this->withHeader('X-Device-Key', 'device-secret')->postJson('/api/device/readings', [
            ...$this->reading('NODE-TIME'), 'recorded_at' => now()->subDays(2)->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors('recorded_at');
        $this->withHeader('X-Device-Key', 'device-secret')->postJson('/api/device/readings', [
            ...$this->reading('NODE-TIME'), 'recorded_at' => now()->addMinutes(6)->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors('recorded_at');
    }

    public function test_repeated_threshold_breaches_keep_one_open_alert(): void
    {
        config(['services.device.api_key' => 'device-secret']);
        SensorNode::query()->create([
            'node_code' => 'NODE-003', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active', 'device_key_hash' => Hash::make('device-secret'),
        ]);

        $this->withHeader('X-Device-Key', 'device-secret')->postJson('/api/device/readings', $this->reading('NODE-003'))
            ->assertCreated()->assertJsonPath('alert_created', true);
        $this->withHeader('X-Device-Key', 'device-secret')->postJson('/api/device/readings', $this->reading('NODE-003'))
            ->assertCreated()->assertJsonPath('alert_created', false);

        $this->assertDatabaseCount('sensor_readings', 2);
        $this->assertDatabaseCount('alert_events', 1);
        $this->assertDatabaseCount('notification_logs', 1);
    }

    public function test_a_different_hazard_type_creates_its_own_open_alert_for_the_same_node(): void
    {
        config(['services.telegram.chat_id' => null, 'services.telegram.bot_token' => null]);
        SensorNode::query()->create([
            'node_code' => 'NODE-MULTI-HAZARD', 'location' => 'Chemical Storage',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active',
            'device_key_hash' => Hash::make('multi-hazard-secret'),
        ]);

        $this->withHeader('X-Device-Key', 'multi-hazard-secret')
            ->postJson('/api/device/readings', [
                ...$this->reading('NODE-MULTI-HAZARD', temperature: 55),
                'smoke_level' => 100,
            ])
            ->assertCreated()
            ->assertJsonPath('alert_created', true);

        $this->withHeader('X-Device-Key', 'multi-hazard-secret')
            ->postJson('/api/device/readings', [
                ...$this->reading('NODE-MULTI-HAZARD', temperature: 25),
                'smoke_level' => 100,
                'flame_detected' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('alert_created', true);

        $this->assertDatabaseHas('alert_events', [
            'node_id' => 1,
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'New',
        ]);
        $this->assertDatabaseHas('alert_events', [
            'node_id' => 1,
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'New',
        ]);
        $this->assertDatabaseCount('alert_events', 2);
    }

    public function test_a_stronger_same_type_hazard_escalates_the_open_alert_without_duplication(): void
    {
        config(['services.telegram.chat_id' => null, 'services.telegram.bot_token' => null]);
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-SEVERITY-UPGRADE', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active',
            'device_key_hash' => Hash::make('severity-upgrade-secret'),
        ]);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'High Temperature',
            'severity_level' => 'Warning',
            'alert_status' => 'New',
            'triggered_at' => now()->subMinute(),
        ]);

        $this->withHeader('X-Device-Key', 'severity-upgrade-secret')
            ->postJson('/api/device/readings', [
                ...$this->reading('NODE-SEVERITY-UPGRADE', temperature: 55),
                'smoke_level' => 100,
            ])
            ->assertCreated()
            ->assertJsonPath('alert_created', false);

        $this->assertDatabaseCount('alert_events', 1);
        $this->assertDatabaseHas('alert_events', [
            'id' => $alert->id,
            'severity_level' => 'High',
        ]);
    }

    public function test_an_acknowledged_alert_escalates_after_the_cooldown_when_the_hazard_persists(): void
    {
        config(['services.device.api_key' => 'device-secret']);
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-ESCALATE', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active', 'device_key_hash' => Hash::make('device-secret'),
        ]);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'Acknowledged',
            'triggered_at' => now()->subMinutes(6),
        ]);
        AlertEvent::query()->whereKey($alert->id)->update(['updated_at' => now()->subMinutes(6)]);

        $this->withHeader('X-Device-Key', 'device-secret')
            ->postJson('/api/device/readings', $this->reading('NODE-ESCALATE'))
            ->assertCreated()->assertJsonPath('alert_created', true);

        $this->assertDatabaseCount('alert_events', 2);
    }

    public function test_a_stale_active_node_creates_an_offline_alert_that_closes_when_readings_resume(): void
    {
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-STALE', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active',
            'device_key_hash' => Hash::make('stale-node-secret'),
        ]);
        SensorNode::query()->whereKey($node->id)->update([
            'created_at' => now()->subMinutes(6),
            'last_seen_at' => now()->subMinutes(6),
        ]);

        $this->artisan('safety:detect-stale-nodes')->assertExitCode(0);

        $this->assertDatabaseHas('alert_events', [
            'node_id' => $node->id, 'alert_type' => 'Sensor Offline', 'alert_status' => 'New',
        ]);

        $this->withHeader('X-Device-Key', 'stale-node-secret')
            ->postJson('/api/device/readings', $this->reading('NODE-STALE', temperature: 25))
            ->assertCreated();

        $this->assertDatabaseHas('alert_events', [
            'node_id' => $node->id, 'alert_type' => 'Sensor Offline', 'alert_status' => 'Resolved',
            'resolution_type' => 'System Restored',
        ]);
    }

    public function test_a_closed_offline_alert_is_not_raised_again_while_the_same_outage_continues(): void
    {
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-STILL-OFF', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active',
            'device_key_hash' => Hash::make('still-off-secret'),
        ]);
        SensorNode::query()->whereKey($node->id)->update([
            'created_at' => now()->subHour(),
            'last_heartbeat_at' => now()->subMinutes(6),
            'last_seen_at' => now()->subMinutes(6),
        ]);

        $this->artisan('safety:detect-stale-nodes')->assertExitCode(0);
        AlertEvent::query()->where('node_id', $node->id)->update(['alert_status' => 'Resolved', 'resolved_at' => now()]);
        $this->travel(2)->minutes();
        $this->artisan('safety:detect-stale-nodes')->assertExitCode(0);

        $this->assertSame(1, AlertEvent::query()->where('node_id', $node->id)->where('alert_type', 'Sensor Offline')->count());

        // The node comes back and then goes quiet again: that is a new outage and gets a new alert.
        $this->withHeader('X-Device-Key', 'still-off-secret')
            ->postJson('/api/device/readings', $this->reading('NODE-STILL-OFF', temperature: 25))
            ->assertCreated();
        $this->travel(5)->minutes();
        $this->artisan('safety:detect-stale-nodes')->assertExitCode(0);

        $this->assertSame(2, AlertEvent::query()->where('node_id', $node->id)->where('alert_type', 'Sensor Offline')->count());
    }

    public function test_a_node_that_still_sends_readings_is_not_marked_offline_when_heartbeats_stop(): void
    {
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-READING-ONLY', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active',
        ]);
        SensorNode::query()->whereKey($node->id)->update([
            'created_at' => now()->subHour(),
            'last_heartbeat_at' => now()->subMinutes(6),
            'last_seen_at' => now()->subSeconds(10),
        ]);

        $this->artisan('safety:detect-stale-nodes')->assertExitCode(0);

        $this->assertDatabaseMissing('alert_events', ['node_id' => $node->id, 'alert_type' => 'Sensor Offline']);
    }

    public function test_an_active_node_without_a_first_reading_is_not_marked_offline(): void
    {
        config(['services.telegram.chat_id' => 'test-chat', 'services.telegram.bot_token' => 'test-token']);
        Http::fake();
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-NOT-COMMISSIONED', 'location' => 'New Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active',
        ]);
        SensorNode::query()->whereKey($node->id)->update(['created_at' => now()->subHour()]);

        $this->artisan('safety:detect-stale-nodes')->assertExitCode(0);

        $this->assertDatabaseMissing('alert_events', [
            'node_id' => $node->id,
            'alert_type' => 'Sensor Offline',
        ]);
        $this->assertDatabaseCount('notification_logs', 0);
        Http::assertNothingSent();
    }

    public function test_readings_older_than_ninety_days_are_pruned(): void
    {
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-RETENTION', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active',
            'device_key_hash' => Hash::make('retention-secret'),
        ]);
        $alertReading = SensorReading::query()->create([
            'node_id' => $node->id, 'temperature' => 25, 'humidity' => 60,
            'smoke_level' => 100, 'flame_detected' => false, 'recorded_at' => now()->subDays(91),
        ]);
        AlertEvent::query()->create([
            'node_id' => $node->id, 'sensor_reading_id' => $alertReading->id,
            'alert_type' => 'High Temperature', 'severity_level' => 'High',
            'alert_status' => 'Resolved', 'triggered_at' => now()->subDays(91),
        ]);
        SensorReading::query()->create([
            'node_id' => $node->id, 'temperature' => 25, 'humidity' => 60,
            'smoke_level' => 100, 'flame_detected' => false, 'recorded_at' => now()->subDays(89),
        ]);

        $this->artisan('safety:prune-readings')->assertExitCode(0);

        $this->assertDatabaseCount('sensor_readings', 2);
        $this->assertDatabaseHas('sensor_readings', ['id' => $alertReading->id]);
    }

    public function test_a_missing_telegram_configuration_marks_the_notification_as_failed(): void
    {
        config(['services.telegram.chat_id' => null, 'services.telegram.bot_token' => null]);
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-NOTIFY', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active',
        ]);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id, 'alert_type' => 'High Temperature',
            'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now(),
        ]);

        $log = app(TelegramNotificationService::class)->send($alert);

        $this->assertSame('failed', $log->fresh()->message_status);
        $this->assertNotEmpty($log->fresh()->last_error);
    }

    public function test_a_failed_notification_cannot_be_retried_without_telegram_credentials(): void
    {
        config(['services.telegram.chat_id' => null, 'services.telegram.bot_token' => null]);
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-RETRY-CONFIG', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active',
        ]);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id, 'alert_type' => 'High Temperature',
            'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now(),
        ]);
        $log = $alert->notifications()->create(['message_status' => 'failed', 'attempt_count' => 1]);

        app(TelegramNotificationService::class)->retry($log);

        $this->assertDatabaseHas('notification_logs', [
            'id' => $log->id,
            'message_status' => 'failed',
            'attempt_count' => 1,
            'last_error' => 'Telegram credentials are not configured.',
        ]);
    }

    public function test_sensor_node_api_responses_do_not_expose_device_key_hashes(): void
    {
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-HIDDEN-KEY', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active',
            'device_key_hash' => Hash::make('hidden-secret'),
        ]);

        $this->assertArrayNotHasKey('device_key_hash', $node->fresh()->toArray());
    }

    public function test_an_alert_notification_contains_the_location_and_sensor_snapshot(): void
    {
        config([
            'services.device.api_key' => 'device-secret',
            'services.telegram.chat_id' => 'test-chat',
            'services.telegram.bot_token' => 'test-token',
        ]);
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        SensorNode::query()->create([
            'node_code' => 'NODE-002', 'location' => 'Chemical Storage',
            'smoke_threshold' => 380, 'temperature_threshold' => 40,
            'flame_threshold' => true, 'node_status' => 'Active', 'device_key_hash' => Hash::make('device-secret'),
        ]);

        $this->withHeader('X-Device-Key', 'device-secret')->postJson('/api/device/readings', [
            'node_code' => 'NODE-002', 'temperature' => 55, 'humidity' => 60,
            'smoke_level' => 500, 'flame_detected' => false, 'recorded_at' => now()->toIso8601String(),
        ])->assertCreated()->assertJsonPath('alert_created', true);

        Http::assertSent(function ($request): bool {
            $text = $request['text'];

            return str_contains($text, 'Location: Chemical Storage')
                && str_contains($text, "\u{1F534} FIRE SAFETY ALERT - High")
                && str_contains($text, 'Sensor Node: NODE-002')
                && str_contains($text, 'Temperature: 55.00 C')
                && str_contains($text, 'Smoke Level: 500');
        });
    }

    public function test_an_offline_node_notification_uses_a_connectivity_specific_title(): void
    {
        config(['services.telegram.chat_id' => 'test-chat', 'services.telegram.bot_token' => 'test-token']);
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-OFFLINE-TEXT', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active',
            'last_seen_at' => now()->subMinutes(6),
        ]);
        SensorNode::query()->whereKey($node->id)->update(['created_at' => now()->subMinutes(6)]);

        $this->artisan('safety:detect-stale-nodes')->assertExitCode(0);
        $log = AlertEvent::query()
            ->where('node_id', $node->id)
            ->where('alert_type', 'Sensor Offline')
            ->firstOrFail()
            ->notifications()
            ->firstOrFail();
        app(TelegramNotificationService::class)->deliver($log);

        Http::assertSent(fn ($request): bool => str_contains($request['text'], 'SENSOR OFFLINE'));
    }

    /** @return array<string, mixed> */
    private function reading(string $nodeCode, float $temperature = 55): array
    {
        return [
            'node_code' => $nodeCode, 'temperature' => $temperature, 'humidity' => 60,
            'smoke_level' => 500, 'flame_detected' => false, 'recorded_at' => now()->toIso8601String(),
        ];
    }
}
