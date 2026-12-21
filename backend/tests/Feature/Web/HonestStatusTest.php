<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\FireDemo;
use App\Services\FirefightingAdvice;
use App\Services\SensorHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A silent sensor, old reading or drill must never be shown as "safe", "live" or "healthy". */
class HonestStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_says_unknown_not_safe_while_a_sensor_is_offline_or_has_never_reported(): void
    {
        $admin = $this->admin();
        $offline = $this->node('NODE-001', ['last_heartbeat_at' => now()->subWeek()]);
        $this->node('NODE-005');

        Livewire::actingAs($admin)->test('admin.dashboard')
            ->assertSee('Unknown.')->assertSee('2 rooms not reporting')->assertDontSee('All clear');

        $offline->update(['last_heartbeat_at' => now()]);
        SensorNode::query()->where('node_code', 'NODE-005')->update(['last_heartbeat_at' => now()]);
        Livewire::actingAs($admin)->test('admin.dashboard')->assertSee('Safe.')->assertSee('All clear');
    }

    public function test_the_sensors_page_does_not_call_silent_sensors_healthy(): void
    {
        $this->node('NODE-001', ['last_heartbeat_at' => now()->subWeek()]);
        $this->node('NODE-005');

        Livewire::actingAs($this->admin())->test('admin.sensor-nodes')
            ->assertSee('Cannot check 2 sensors: NODE-001, NODE-005.')
            ->assertSee('Not checked: NODE-001, NODE-005.')
            ->assertDontSee('Every sensor is online and looks healthy')
            ->assertDontSee('All readings look like a working sensor');
    }

    public function test_history_does_not_call_an_old_reading_live(): void
    {
        $node = $this->node('NODE-001', ['last_heartbeat_at' => now()->subWeek()]);
        $node->readings()->create(['temperature' => 26, 'humidity' => 60, 'smoke_level' => 110, 'flame_detected' => false, 'recorded_at' => now()->subWeek(), 'source' => 'device']);

        Livewire::actingAs($this->admin())->test('admin.sensor-history', ['sensorNode' => $node, 'range' => '1h'])
            ->assertDontSee('Live, updates every 5 seconds')
            ->assertSee('Not live: no reading since')
            ->assertSee('Last reading, not now')
            ->assertSee('the room right now is unknown');
    }

    public function test_a_drill_reading_does_not_bring_an_offline_sensor_back_online(): void
    {
        $node = $this->node('NODE-001', ['last_heartbeat_at' => now()->subWeek()]);
        $node->readings()->create(['temperature' => 26, 'humidity' => 60, 'smoke_level' => 110, 'flame_detected' => false, 'recorded_at' => now()->subWeek(), 'source' => 'device']);
        $node->readings()->create(['temperature' => 29, 'humidity' => 50, 'smoke_level' => 130, 'flame_detected' => false, 'recorded_at' => now(), 'source' => 'simulation']);

        $node = $node->fresh();
        $this->assertSame('Offline', app(SensorHealthService::class)->status($node));
        $this->assertSame(26.0, (float) $node->latestReading->temperature, 'the real last reading, not the drill one');
    }

    public function test_the_drill_early_warning_stays_under_a_low_alarm_level(): void
    {
        $user = $this->admin();
        $node = $this->node('NODE-001', ['last_heartbeat_at' => now(), 'use_global_thresholds' => false, 'temperature_threshold' => 30]);
        $demo = app(FireDemo::class);

        $normal = $demo->normal($node, $user);
        $warning = $demo->warning($node, $normal);

        $this->assertLessThan(30, (float) $normal->temperature);
        $this->assertLessThan(30, (float) $warning->triggerReading->temperature, 'an early warning must be under the alarm level');
        $this->assertSame(30.0, (float) $warning->threshold_snapshot['temperature_threshold'], 'the drill uses the sensor\'s own alarm level');
        $this->assertSame('simulation', $warning->source);
        $this->assertSame(0, AlertEvent::query()->fromDevices()->count());
    }

    public function test_fire_advice_does_not_suggest_water_in_a_mixed_room_and_flags_unrecorded_chemicals(): void
    {
        $item = fn (string $name, string $category, ?string $contents = null) => ['name' => $name, 'type' => null, 'category' => $category, 'contents' => $contents];
        $advice = app(FirefightingAdvice::class)->for([
            $item('Waste Bin A', 'General'),
            $item('Acetone Stock', 'Chemical'),
            $item('Ethanol Cabinet', 'Chemical', 'Ethanol, 5 L'),
        ]);

        $ordinary = collect($advice['hazards'])->firstWhere('key', 'ordinary');
        $this->assertStringContainsString('do not use water here', $ordinary['advice']);
        $this->assertStringNotContainsString('can be put out with water', $ordinary['advice']);
        $this->assertSame(['Acetone Stock'], $advice['unrecorded']);
        $this->assertSame(FirefightingAdvice::REVIEW_NOTE, $advice['review']);

        $paperOnly = app(FirefightingAdvice::class)->for([$item('Waste Bin A', 'General')]);
        $this->assertStringContainsString('can be put out with water', $paperOnly['hazards'][0]['advice']);
    }

    private function admin(): User
    {
        return User::factory()->create(['role_id' => Role::query()->firstOrCreate(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);
    }

    private function node(string $code, array $extra = []): SensorNode
    {
        $building = Building::query()->firstOrCreate(['code' => 'SCI'], ['name' => 'Science Block', 'status' => 'Active']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => $code, 'name' => 'Lab '.$code, 'area_type' => 'Laboratory']);

        return SensorNode::query()->create(['area_id' => $room->id, 'node_code' => $code, 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active', ...$extra]);
    }
}
