<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class RateOfRiseWarningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.chat_id' => null, 'services.telegram.bot_token' => null]);
        $this->freezeTime();
    }

    public function test_a_fast_temperature_climb_warns_before_the_threshold(): void
    {
        $this->node();

        $this->send(30, 120, secondsAgo: 40)->assertJsonPath('alert_created', false);
        $this->send(37, 125)->assertCreated()->assertJsonPath('alert_created', true);

        $alert = AlertEvent::query()->sole();
        $this->assertSame('Rapid Temperature Rise', $alert->alert_type);
        $this->assertSame('Warning', $alert->severity_level);
        $this->assertSame(10.5, $alert->threshold_snapshot['rate_of_rise']['temperature_rise_per_minute']);
        $this->assertSame(40, $alert->threshold_snapshot['rate_of_rise']['over_seconds']);
    }

    public function test_a_climb_right_after_a_steady_spell_is_measured_over_its_own_span(): void
    {
        $this->node();
        $this->send(30, 120, secondsAgo: 58);
        $this->send(30, 120, secondsAgo: 40);
        $this->send(30, 120, secondsAgo: 25);

        $this->send(37, 120)->assertJsonPath('alert_created', true);

        $rise = AlertEvent::query()->sole()->threshold_snapshot['rate_of_rise'];
        $this->assertEquals([16.8, 30, 25], [$rise['temperature_rise_per_minute'], $rise['from_temperature'], $rise['over_seconds']]);
    }

    public function test_slow_warming_does_not_warn(): void
    {
        $this->node();

        $this->send(30, 120, secondsAgo: 50);
        $this->send(33, 120)->assertJsonPath('alert_created', false);

        $this->assertDatabaseCount('alert_events', 0);
    }

    public function test_readings_too_close_together_are_not_compared(): void
    {
        $this->node();

        $this->send(30, 120, secondsAgo: 5);
        $this->send(36, 120)->assertJsonPath('alert_created', false);
    }

    public function test_rising_smoke_warns_before_the_threshold(): void
    {
        $this->node();

        $this->send(28, 150, secondsAgo: 30);
        $this->send(28.5, 280)->assertJsonPath('alert_created', true);

        $alert = AlertEvent::query()->sole();
        $this->assertSame('Smoke Rising', $alert->alert_type);
        $this->assertSame(130, $alert->threshold_snapshot['rate_of_rise']['smoke_rise']);
    }

    public function test_crossing_the_threshold_replaces_the_warning_with_a_full_alert(): void
    {
        $this->node();
        $this->send(30, 120, secondsAgo: 60);
        $this->send(37, 120, secondsAgo: 30);

        $this->send(46, 130)->assertJsonPath('alert_created', true);

        $warning = AlertEvent::query()->where('alert_type', 'Rapid Temperature Rise')->sole();
        $alert = AlertEvent::query()->where('alert_type', 'High Temperature')->sole();
        $this->assertSame('Resolved', $warning->alert_status);
        $this->assertSame('Escalated', $warning->resolution_type);
        $this->assertSame("Became High Temperature alert #{$alert->id}.", $warning->resolution_remarks);
        $this->assertSame(['alert_id' => $warning->id, 'alert_type' => 'Rapid Temperature Rise', 'lead_seconds' => 30], $alert->threshold_snapshot['pre_alarm']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'alert.escalated', 'subject_id' => $warning->id]);
    }

    public function test_the_alert_detail_explains_the_warning_and_the_lead_time(): void
    {
        $this->node();
        $this->send(30, 120, secondsAgo: 60);
        $this->send(37, 120, secondsAgo: 30);
        $this->send(46, 130);
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);
        [$warning, $alert] = AlertEvent::query()->orderBy('id')->get();

        Livewire::actingAs($admin)->test('admin.alerts')
            ->set('status', 'All')
            ->call('selectAlert', $warning->id)
            ->assertSee('Temperature climbed from 30.0 °C at about 14.0 °C a minute, before reaching the 45.0 °C alarm level.')
            ->call('selectAlert', $alert->id)
            ->assertSee('A Rapid Temperature Rise warning came 30 seconds before this alert.');
    }

    public function test_the_alert_list_says_a_warning_is_still_below_the_alarm_level(): void
    {
        $this->node();
        $this->send(30, 120, secondsAgo: 40);
        $this->send(37, 125);
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);

        Livewire::actingAs($admin)->test('admin.alerts')
            ->assertSee('Readings in Lab are climbing fast, still below the alarm level.')
            ->assertDontSee('safety threshold has been exceeded');
    }

    public function test_a_warning_closes_itself_once_readings_stay_normal_for_five_minutes(): void
    {
        $this->node();
        $this->send(30, 120, secondsAgo: 460);
        $this->send(37, 125, secondsAgo: 420);
        $this->send(30, 120, secondsAgo: 360);
        $this->send(30, 120, secondsAgo: 180);

        $this->send(29, 118)->assertJsonPath('alert_created', false);

        $warning = AlertEvent::query()->sole();
        $this->assertSame(['Resolved', 'Cleared', 'Readings returned to normal.'], [$warning->alert_status, $warning->resolution_type, $warning->resolution_remarks]);
        $this->assertNull($warning->resolved_by);
        $this->assertDatabaseHas('activity_logs', ['action' => 'alert.cleared', 'subject_id' => $warning->id]);
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);
        Livewire::actingAs($admin)->test('admin.alerts')
            ->set('status', 'All')
            ->call('selectAlert', $warning->id)
            ->assertSee('Back to normal')
            ->assertSee('Readings returned to normal.');
    }

    public function test_a_warning_stays_open_while_readings_were_recently_high(): void
    {
        $this->node();
        $this->send(30, 120, secondsAgo: 460);
        $this->send(37, 125, secondsAgo: 420);
        $this->send(37, 380, secondsAgo: 180);

        $this->send(29, 118);
        $this->assertSame('New', AlertEvent::query()->where('alert_type', 'Rapid Temperature Rise')->sole()->alert_status);

        $this->travel(4)->minutes();
        $this->send(29, 118);
        $this->assertSame('Resolved', AlertEvent::query()->where('alert_type', 'Rapid Temperature Rise')->sole()->alert_status);
    }

    public function test_a_fresh_warning_is_not_closed_by_one_calm_reading(): void
    {
        $this->node();
        $this->send(30, 120, secondsAgo: 40);
        $this->send(37, 125, secondsAgo: 0);
        $this->travel(2)->minutes();
        AlertEvent::query()->sole()->update(['alert_status' => 'Acknowledged']);
        $this->send(29, 118);

        $this->assertSame('Acknowledged', AlertEvent::query()->sole()->alert_status);
    }

    public function test_simulated_readings_are_not_used_as_the_baseline(): void
    {
        $node = $this->node();
        $node->readings()->create(['temperature' => 20, 'humidity' => 50, 'smoke_level' => 100, 'flame_detected' => false, 'recorded_at' => now()->subSeconds(40), 'received_at' => now(), 'source' => 'simulation']);

        $this->send(30, 110)->assertJsonPath('alert_created', false);
    }

    private function node(): SensorNode
    {
        return SensorNode::query()->create([
            'node_code' => 'NODE-ROR', 'location' => 'Lab',
            'smoke_threshold' => 450, 'temperature_threshold' => 45, 'flame_threshold' => true,
            'node_status' => 'Active', 'use_global_thresholds' => false, 'device_key_hash' => Hash::make('device-secret'),
        ]);
    }

    private function send(float $temperature, int $smoke, int $secondsAgo = 0)
    {
        return $this->withHeader('X-Device-Key', 'device-secret')->postJson('/api/device/readings', [
            'node_code' => 'NODE-ROR', 'temperature' => $temperature, 'humidity' => 55,
            'smoke_level' => $smoke, 'flame_detected' => false, 'recorded_at' => now()->subSeconds($secondsAgo)->toIso8601String(),
        ]);
    }
}
