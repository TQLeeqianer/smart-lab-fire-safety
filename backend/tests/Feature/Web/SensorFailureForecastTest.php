<?php

namespace Tests\Feature\Web;

use App\Models\Area;
use App\Models\Building;
use App\Models\Role;
use App\Models\SensorHealthEvent;
use App\Models\SensorHeartbeat;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\SensorFailureForecast;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SensorFailureForecastTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_battery_running_down_is_forecast_with_how_long_it_has_left(): void
    {
        $node = $this->node('NODE-CHEM');
        // 3% a minute for 5 minutes, ending at 40%.
        $this->beats($node, 31, fn (int $i) => ['battery_percentage' => 55 - intdiv($i, 2)]);

        $forecast = app(SensorFailureForecast::class)->forNode($node->fresh());
        $this->assertSame('high', $forecast['risk']);
        $this->assertSame(40, $forecast['battery']);
        $this->assertStringContainsString('Battery 40%, falling about 3% a minute: likely to stop within the hour', $forecast['reasons'][0]['text']);

        $slope = SensorFailureForecast::batteryTrend(SensorHeartbeat::query()->orderBy('reported_at')->get());
        $this->assertEqualsWithDelta(-180, $slope, 10);
    }

    public function test_steady_sensors_are_fine_and_weak_signals_missed_check_ins_and_drops_are_flagged(): void
    {
        $healthy = $this->node('NODE-OK');
        $this->beats($healthy, 31);
        $weak = $this->node('NODE-WIFI');
        $this->beats($weak, 31, fn () => ['wifi_rssi' => -79]);
        $patchy = $this->node('NODE-PATCHY');
        // Only every third heartbeat arrives.
        $this->beats($patchy, 31, fn () => [], fn (int $i) => $i % 3 === 0);
        $flaky = $this->node('NODE-FLAKY');
        $this->beats($flaky, 31);
        foreach (range(1, 3) as $day) {
            SensorHealthEvent::query()->create(['node_id' => $flaky->id, 'from_status' => 'Online', 'to_status' => 'Offline', 'reason' => 'No heartbeat', 'observed_at' => now()->subDays($day)]);
        }
        $off = $this->node('NODE-OFF', 'Inactive');
        $this->beats($off, 31, fn () => ['battery_percentage' => 5]);

        $atRisk = app(SensorFailureForecast::class)->atRisk()->keyBy(fn (array $forecast) => $forecast['node']->node_code);
        $this->assertSame(['NODE-PATCHY', 'NODE-FLAKY', 'NODE-WIFI'], $atRisk->keys()->all(), 'high risk first; healthy and switched-off sensors left out');
        $this->assertSame('medium', $atRisk['NODE-WIFI']['risk']);
        $this->assertSame('Wi-Fi signal weak (-79 dBm)', $atRisk['NODE-WIFI']['reasons'][0]['text']);
        $this->assertSame('high', $atRisk['NODE-PATCHY']['risk']);
        $this->assertStringContainsString('Missed 20 of 31 check-ins', $atRisk['NODE-PATCHY']['reasons'][0]['text']);
        $this->assertSame('Dropped offline 3 times in the past week', $atRisk['NODE-FLAKY']['reasons'][0]['text']);
    }

    public function test_the_sensors_page_and_home_point_out_sensors_that_may_go_offline(): void
    {
        $node = $this->node('NODE-CHEM');
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);

        Livewire::actingAs($admin)->test('admin.sensor-nodes')->assertSee('May go offline soon')->assertSee('Every sensor that is online looks healthy');

        $this->beats($node, 31, fn () => ['battery_percentage' => 8]);
        Livewire::actingAs($admin)->test('admin.sensor-nodes')
            ->assertSeeInOrder(['May go offline soon', 'NODE-CHEM', 'Likely soon', 'Battery almost empty (8%)', 'Charge or replace the battery.']);
        Livewire::actingAs($admin)->test('admin.dashboard')->assertSee('1 sensor may go offline soon');
    }

    private function node(string $code, string $status = 'Active'): SensorNode
    {
        $building = Building::query()->firstOrCreate(['code' => 'SCI'], ['name' => 'Science Block', 'status' => 'Active']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => $code, 'name' => 'Lab '.$code, 'area_type' => 'Laboratory']);

        return SensorNode::query()->create(['area_id' => $room->id, 'node_code' => $code, 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => $status, 'last_heartbeat_at' => now()]);
    }

    /** One heartbeat every 10 seconds for the last ($count - 1) * 10 seconds. */
    private function beats(SensorNode $node, int $count, ?callable $values = null, ?callable $arrives = null): void
    {
        foreach (range(0, $count - 1) as $i) {
            if ($arrives && ! $arrives($i)) {
                continue;
            }
            SensorHeartbeat::query()->create([
                'node_id' => $node->id,
                'device_sequence' => $i + 1,
                'battery_percentage' => 96,
                'wifi_rssi' => -55,
                'firmware_version' => 'test',
                'reported_at' => now()->subSeconds(($count - 1 - $i) * 10),
                ...($values ? $values($i) : []),
            ]);
        }
    }
}
