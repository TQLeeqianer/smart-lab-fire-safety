<?php

namespace Tests\Feature\Web;

use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Support\SchedulerStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class DeviceSimulatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_lists_active_sensors_and_the_old_address_still_works(): void
    {
        $this->node('NODE-ON');
        $this->node('NODE-OFF', 'Inactive');
        $user = $this->user(['sensor.manage']);

        $this->actingAs($user)->get(route('admin.device-simulator'))->assertOk()
            ->assertSee('<h1>Device simulator</h1>', false)
            ->assertSee('data-node-code="NODE-ON"', false)
            ->assertDontSee('data-node-code="NODE-OFF"', false)
            ->assertSee('data-device-sim-scenario="fire"', false);
        $this->actingAs($user)->get('/admin/demo-simulator')->assertRedirect('/admin/device-simulator');
        $this->actingAs($this->user(['dashboard.view']))->get(route('admin.device-simulator'))->assertForbidden();
    }

    public function test_a_new_key_reaches_only_the_browser_and_works_on_the_real_device_api(): void
    {
        config(['services.telegram.chat_id' => null, 'services.telegram.bot_token' => null]);
        $node = $this->node('NODE-SIM');
        $oldHash = $node->device_key_hash;
        $key = null;

        Livewire::actingAs($this->user(['sensor.manage']))->test('admin.device-simulator')
            ->assertSet('nodeId', $node->id)
            ->call('generateKey')
            ->assertDispatched('device-simulator-key', function (string $event, array $params) use (&$key): bool {
                $key = $params['key'];

                return $params['nodeCode'] === 'NODE-SIM';
            })
            ->assertSee('New key made for NODE-SIM.')
            ->assertDontSee((string) $key);

        $node->refresh();
        $this->assertNotSame($oldHash, $node->device_key_hash);
        $this->assertTrue(Hash::check($key, $node->device_key_hash));
        $this->assertDatabaseHas('activity_logs', ['action' => 'sensor_node.device_key_rotated', 'subject_id' => $node->id]);

        $this->withHeader('X-Device-Key', $key)->getJson('/api/device/configuration?node_code=NODE-SIM')
            ->assertOk()->assertJsonPath('cadence.incident_reading_seconds', 2);
        $this->withHeader('X-Device-Key', $key)->postJson('/api/device/readings', [
            'node_code' => 'NODE-SIM', 'device_sequence_number' => 1760000000000, 'temperature' => 50, 'humidity' => 40,
            'smoke_level' => 200, 'flame_detected' => false, 'firmware_version' => 'virtual-esp32 1.0', 'recorded_at' => now()->toIso8601String(),
        ])->assertCreated()->assertJsonPath('alert_created', true);
        $this->assertDatabaseHas('alert_events', ['node_id' => $node->id, 'alert_type' => 'High Temperature', 'source' => 'device']);
    }

    public function test_clearing_old_demo_data_keeps_device_readings(): void
    {
        $node = $this->node('NODE-MIX');
        foreach (['device', 'simulation'] as $source) {
            $node->readings()->create(['temperature' => 25, 'humidity' => 50, 'smoke_level' => 100, 'flame_detected' => false, 'recorded_at' => now(), 'received_at' => now(), 'source' => $source]);
        }

        Livewire::actingAs($this->user(['sensor.manage']))->test('admin.device-simulator')
            ->call('clearDemoData')
            ->assertSee('Old demo data cleared.');

        $this->assertSame(['device'], $node->readings()->pluck('source')->all());
        $this->assertDatabaseHas('activity_logs', ['action' => 'demo.data_cleared']);
    }

    public function test_the_page_says_whether_background_checks_are_running(): void
    {
        $this->node('NODE-CHK');
        $user = $this->user(['sensor.manage']);

        $this->actingAs($user)->get(route('admin.device-simulator'))->assertSee('Background checks are not running');

        SchedulerStatus::markRun();
        $this->actingAs($user)->get(route('admin.device-simulator'))->assertSee('Background checks are running')
            ->assertDontSee('Background checks are not running');

        $this->travel(5)->minutes();
        $this->actingAs($user)->get(route('admin.device-simulator'))->assertSee('Background checks are not running');
    }

    public function test_the_scheduler_leaves_a_mark_every_minute(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('scheduler:heartbeat');
    }

    private function node(string $code, string $status = 'Active'): SensorNode
    {
        return SensorNode::query()->create([
            'node_code' => $code, 'location' => 'Lab', 'smoke_threshold' => 400, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => $status, 'use_global_thresholds' => false, 'device_key_hash' => Hash::make('old-key'),
        ]);
    }

    private function user(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Simulator Tester '.uniqid()]);
        foreach (['admin.access', ...$permissions] as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
