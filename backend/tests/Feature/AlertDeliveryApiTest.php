<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\Permission;
use App\Models\PushDevice;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\PushNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AlertDeliveryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_alerts_support_stable_cursor_pagination_for_incremental_loading(): void
    {
        Sanctum::actingAs($this->user());
        $node = $this->node();
        foreach ([1, 2, 3] as $minute) {
            AlertEvent::query()->create([
                'node_id' => $node->id,
                'alert_type' => 'Alert '.$minute,
                'severity_level' => 'High',
                'alert_status' => 'New',
                'triggered_at' => "2026-08-25 10:0{$minute}:00",
            ]);
        }

        $first = $this->getJson('/api/alerts?pagination=cursor&per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.has_more', true);
        $cursor = $first->json('meta.next_cursor');
        $this->assertNotEmpty($cursor);

        $this->getJson('/api/alerts?pagination=cursor&per_page=2&cursor='.urlencode($cursor))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.has_more', false);
    }

    public function test_opening_an_alert_records_an_idempotent_mobile_read_receipt(): void
    {
        $user = $this->user();
        Sanctum::actingAs($user);
        $alert = AlertEvent::query()->create([
            'node_id' => $this->node()->id,
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        $this->getJson("/api/alerts/{$alert->id}")->assertOk()->assertJsonPath('read_receipt.opened_at', fn ($value) => $value !== null);
        $this->getJson("/api/alerts/{$alert->id}")->assertOk();

        $this->assertDatabaseCount('alert_receipts', 1);
        $this->assertDatabaseHas('alert_receipts', ['alert_id' => $alert->id, 'user_id' => $user->id, 'channel' => 'mobile']);
    }

    public function test_user_can_register_and_remove_an_encrypted_push_device_token(): void
    {
        $user = $this->user();
        Sanctum::actingAs($user);

        $deviceId = $this->postJson('/api/push-devices', [
            'platform' => 'android',
            'device_token' => 'fcm-test-token-123',
        ])->assertCreated()->assertJsonPath('platform', 'android')->json('id');

        $this->assertDatabaseHas('push_devices', [
            'id' => $deviceId,
            'user_id' => $user->id,
            'token_hash' => hash('sha256', 'fcm-test-token-123'),
            'is_active' => true,
        ]);
        $this->assertDatabaseMissing('push_devices', ['device_token' => 'fcm-test-token-123']);

        $this->deleteJson("/api/push-devices/{$deviceId}")->assertNoContent();
        $this->assertDatabaseHas('push_devices', ['id' => $deviceId, 'is_active' => false]);
    }

    public function test_fire_alert_push_uses_platform_specific_high_priority_sound_payloads(): void
    {
        Http::fake(['https://fcm.googleapis.com/*' => Http::response(['name' => 'messages/1'])]);
        config(['services.firebase.project_id' => 'smart-lab-test', 'services.firebase.access_token' => 'short-lived-test-token']);
        $user = $this->user();
        foreach (['android', 'ios'] as $platform) {
            PushDevice::query()->create([
                'user_id' => $user->id,
                'platform' => $platform,
                'device_token' => $platform.'-token',
                'token_hash' => hash('sha256', $platform.'-token'),
                'is_active' => true,
            ]);
        }
        $alert = AlertEvent::query()->create([
            'node_id' => $this->node()->id,
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        app(PushNotificationService::class)->send($alert);

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request['message']['android']['notification']['channel_id'] === 'fire_alerts'
            && $request['message']['android']['notification']['sound'] === 'fire_alarm');
        Http::assertSent(fn ($request) => $request['message']['apns']['payload']['aps']['interruption-level'] === 'time-sensitive'
            && $request['message']['apns']['payload']['aps']['sound'] === 'fire_alarm.aiff');
        $this->assertDatabaseHas('alert_receipts', ['alert_id' => $alert->id, 'user_id' => $user->id, 'channel' => 'push']);
    }

    public function test_new_device_alert_is_immediately_sent_to_registered_push_devices(): void
    {
        Http::fake(['https://fcm.googleapis.com/*' => Http::response(['name' => 'messages/2'])]);
        config(['services.firebase.project_id' => 'smart-lab-test', 'services.firebase.access_token' => 'short-lived-test-token']);
        $user = $this->user();
        PushDevice::query()->create([
            'user_id' => $user->id,
            'platform' => 'android',
            'device_token' => 'live-alert-token',
            'token_hash' => hash('sha256', 'live-alert-token'),
            'is_active' => true,
        ]);
        $node = $this->node();
        $node->update(['device_key_hash' => Hash::make('device-secret')]);

        $this->withHeader('X-Device-Key', 'device-secret')->postJson('/api/device/readings', [
            'node_code' => $node->node_code,
            'temperature' => 60,
            'humidity' => 55,
            'smoke_level' => 700,
            'flame_detected' => true,
            'recorded_at' => now()->toIso8601String(),
        ])->assertCreated()->assertJsonPath('alert_created', true);

        Http::assertSentCount(1);
        $alert = AlertEvent::query()->latest('id')->firstOrFail();
        $this->assertDatabaseHas('alert_receipts', ['alert_id' => $alert->id, 'channel' => 'push']);
    }

    private function user(): User
    {
        $role = Role::query()->firstOrCreate(['role_name' => 'Duty Personnel']);
        $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('name', ['alert.view', 'dashboard.view'])->get());

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }

    private function node(): SensorNode
    {
        return SensorNode::query()->create([
            'node_code' => 'NODE-ALERT-DELIVERY-'.SensorNode::query()->count(),
            'location' => 'Main Laboratory',
            'smoke_threshold' => 450,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);
    }
}
