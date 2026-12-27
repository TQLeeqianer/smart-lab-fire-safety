<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Support\SensorHistoryChart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class SensorHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
    }

    public function test_the_page_draws_both_charts_with_alarm_levels_and_alert_markers(): void
    {
        $node = $this->node();
        foreach ([[600, 26, 120], [300, 31, 180], [60, 47, 300]] as [$secondsAgo, $temperature, $smoke]) {
            $this->reading($node, $secondsAgo, $temperature, $smoke);
        }
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Rapid Temperature Rise', 'severity_level' => 'Warning', 'alert_status' => 'Resolved', 'resolution_type' => 'Escalated', 'triggered_at' => now()->subSeconds(300)]);
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'High Temperature', 'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now()->subSeconds(60)]);
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'source' => 'simulation', 'triggered_at' => now()->subSeconds(30)]);

        $this->actingAs($this->user(['dashboard.view']))->get(route('admin.sensor-nodes.history', $node))->assertOk()
            ->assertSee('<h1>NODE-HIST history</h1>', false)
            ->assertSee('Live, updates every 5 seconds')
            ->assertSee('Alarm level 45 °C')
            ->assertSee('Alarm level 400')
            ->assertSee('history-chart__marker is-warning', false)
            ->assertSee('history-chart__marker is-danger', false)
            ->assertSee('47 °C')
            ->assertSee(route('admin.alerts', ['alert' => 2, 'status' => 'All']))
            ->assertDontSee('Flame Detected');
    }

    public function test_each_reading_is_listed_with_its_time_newest_first(): void
    {
        $this->travelTo(Carbon::parse('2026-11-11 08:30:00', 'UTC'));
        $node = $this->node();
        $this->reading($node, 90, 21.3, 204);
        $this->reading($node, 60, 21.8, 192);

        $this->actingAs($this->user(['dashboard.view']))->get(route('admin.sensor-nodes.history', $node))->assertOk()
            ->assertSee('Each reading')
            // Shown in Malaysia time, newest first.
            ->assertSeeInOrder(['11 Nov, 16:29:00', '21.8 °C', '50%', '192', '11 Nov, 16:28:30', '21.3 °C', '204']);
    }

    public function test_a_quiet_sensor_opens_on_a_period_with_data_and_ranges_can_change(): void
    {
        $node = $this->node();
        $this->reading($node, 3 * 3600, 25, 110);

        Livewire::actingAs($this->user(['dashboard.view']))->test('admin.sensor-history', ['sensorNode' => $node])
            ->assertSet('range', '6h')
            ->assertDontSee('Live, updates every 5 seconds')
            ->call('setRange', '1h')
            ->assertSee('No readings in the last 1 hour.')
            ->call('setRange', '7d')
            ->assertSee('history-chart__line', false);
        $this->actingAs($this->user(['audit.view']))->get(route('admin.sensor-nodes.history', $node))->assertForbidden();
    }

    public function test_a_picked_day_shows_only_that_day_in_local_time(): void
    {
        $this->travelTo(Carbon::parse('2026-12-27 09:00:00', 'UTC'));
        $node = $this->node();
        // 22 Dec 16:51 and 23 Dec 00:30 in Malaysia fall on the same UTC day.
        foreach ([['2026-12-22 08:51:00', 24, 96], ['2026-12-22 16:30:00', 38, 210]] as [$at, $temperature, $smoke]) {
            $node->readings()->create(['temperature' => $temperature, 'humidity' => 50, 'smoke_level' => $smoke, 'flame_detected' => false, 'recorded_at' => Carbon::parse($at, 'UTC'), 'received_at' => now()]);
        }
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'High Smoke Level', 'severity_level' => 'High', 'alert_status' => 'Resolved', 'triggered_at' => Carbon::parse('2026-12-22 08:10:00', 'UTC')]);
        $user = $this->user(['dashboard.view']);

        $page = Livewire::actingAs($user)->test('admin.sensor-history', ['sensorNode' => $node])
            ->call('setRange', '6h')->assertSee('No readings in the last 6 hours.')->assertSee('The last reading was on 23 Dec 2026.')
            ->set('from', '2026-12-22')->call('showDates')->assertHasNoErrors()
            ->assertSee('22 Dec, 16:51:00')->assertDontSee('38.0 °C')->assertSee('High Smoke Level')
            ->set('to', '2026-12-23')->call('showDates')->assertSee('2 readings')->assertSee('38.0 °C')
            ->set('from', '2026-12-25')->set('to', '')->call('showDates')->assertSee('No readings on 25 Dec 2026.')
            ->call('showLastDay')->assertSet('from', '2026-12-23')->assertSee('38.0 °C')->assertDontSee('High Smoke Level');
        $page->call('setRange', '7d')->assertSet('from', '')->assertSee('2 readings');

        // A link to a day opens on that day, and a broken one falls back to a normal period.
        $history = fn (array $query) => $this->actingAs($user)->get(route('admin.sensor-nodes.history', ['sensorNode' => $node, ...$query]))->assertOk();
        $history(['range' => 'dates', 'from' => '2026-12-22'])->assertSee('22 Dec, 16:51:00')->assertDontSee('38.0 °C');
        $history(['range' => 'dates', 'from' => 'nonsense'])->assertSee('2 readings');
    }

    public function test_dates_that_make_no_sense_are_refused(): void
    {
        $this->travelTo(Carbon::parse('2026-12-27 09:00:00', 'UTC'));

        Livewire::actingAs($this->user(['dashboard.view']))->test('admin.sensor-history', ['sensorNode' => $this->node()])
            ->call('showDates')->assertHasErrors('from')->assertSee('Pick a date first.')
            ->set('from', '2026-12-28')->call('showDates')->assertHasErrors('from')
            ->set('from', '2026-12-20')->set('to', '2026-12-19')->call('showDates')->assertHasErrors('to')
            ->set('from', '2026-01-01')->set('to', '2026-12-19')->call('showDates')->assertHasErrors('to')
            ->assertSee('Pick 90 days or fewer.');
    }

    public function test_the_line_breaks_where_the_sensor_went_quiet(): void
    {
        $from = Carbon::parse('2026-10-20 08:00:00');
        $points = collect([0, 10, 20, 600, 610])->map(fn (int $seconds) => ['at' => $from->copy()->addSeconds($seconds), 'temperature' => 25.0, 'smoke' => 100, 'flame' => false]);

        $chart = SensorHistoryChart::build($points, 'temperature', 45, $from, $from->copy()->addHour(), [], '°C', 120);

        $this->assertSame(2, substr_count($chart['path'], 'M'));
        $this->assertSame(3, substr_count($chart['path'], 'L'));
    }

    public function test_readings_are_grouped_keeping_each_slots_peak(): void
    {
        $from = Carbon::parse('2026-10-20 08:00:00');
        $readings = collect([[5, 30, 100, false], [7, 34, 90, true], [400, 26, 120, false]])
            ->map(fn (array $row) => (object) ['recorded_at' => $from->copy()->addSeconds($row[0]), 'temperature' => $row[1], 'smoke_level' => $row[2], 'flame_detected' => $row[3]]);

        $points = SensorHistoryChart::bucket($readings, $from, $from->copy()->addHour(), 360);

        $this->assertCount(2, $points);
        $this->assertSame([34.0, 100, true], [$points[0]['temperature'], $points[0]['smoke'], $points[0]['flame']]);
    }

    public function test_the_node_shows_its_three_sensors_each_with_its_own_state(): void
    {
        $node = $this->node();
        // Gas from an unlit lighter: the MQ-2 sees it, the flame sensor does not.
        $node->readings()->create(['temperature' => 29.6, 'humidity' => 64, 'smoke_level' => 1594, 'flame_detected' => false, 'recorded_at' => now()->subSeconds(10), 'received_at' => now()]);
        $user = $this->user(['dashboard.view', 'sensor.manage']);

        $this->actingAs($user)->get(route('admin.sensor-nodes.history', $node))->assertOk()
            ->assertSeeInOrder(['Smoke or gas but no flame', 'Temperature', '29.6 °C', 'Normal', 'humidity 64%', 'DHT22 sensor', 'Smoke or gas', 'Detected', 'Above alarm level', 'Reading 1,594', 'MQ-2 sensor', 'Flame', 'No flame']);
        Livewire::actingAs($user)->test('admin.sensor-nodes')->assertSeeInOrder(['NODE-HIST', 'Smoke or gas but no flame', 'Temperature', 'Smoke or gas', 'Detected', 'Flame']);
    }

    public function test_a_fire_older_than_a_week_shows_on_the_30_and_90_day_views(): void
    {
        $node = $this->node();
        $this->reading($node, 20 * 86400, 52, 900);
        $this->reading($node, 20 * 86400 - 30, 40, 300);
        $this->reading($node, 60 * 86400, 33, 1500);
        $this->reading($node, 3600, 25, 100);
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'High Temperature', 'severity_level' => 'High', 'alert_status' => 'Resolved', 'triggered_at' => now()->subDays(20)]);

        $page = Livewire::actingAs($this->user(['dashboard.view']))->test('admin.sensor-history', ['sensorNode' => $node])
            ->call('setRange', '7d')->assertSee('25 °C')->assertDontSee('52 °C');
        // Twenty days ago: the peak of its slice, and its alert, are on the 30-day view.
        $page->call('setRange', '30d')->assertSee('52 °C')->assertSee('3 readings')->assertDontSee('1,500');
        $page->call('setRange', '90d')->assertSee('1,500')->assertSee('4 readings');
    }

    private function node(): SensorNode
    {
        return SensorNode::query()->create([
            'node_code' => 'NODE-HIST', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active', 'use_global_thresholds' => false,
        ]);
    }

    private function reading(SensorNode $node, int $secondsAgo, float $temperature, int $smoke): void
    {
        $node->readings()->create(['temperature' => $temperature, 'humidity' => 50, 'smoke_level' => $smoke, 'flame_detected' => false, 'recorded_at' => now()->subSeconds($secondsAgo), 'received_at' => now()]);
    }

    private function user(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'History Tester '.uniqid()]);
        foreach (['admin.access', ...$permissions] as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
