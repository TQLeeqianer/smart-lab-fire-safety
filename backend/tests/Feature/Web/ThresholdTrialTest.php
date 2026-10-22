<?php

namespace Tests\Feature\Web;

use App\Models\ActivityLog;
use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Models\User;
use App\Services\ThresholdTrial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ThresholdTrialTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_trial_shows_false_alarms_avoided_and_real_fires_caught_later_or_missed(): void
    {
        $node = $this->sensorWithADayOfReadings();
        $trial = app(ThresholdTrial::class);

        $current = $trial->run($node, 45, 450, 7);
        $this->assertTrue($current['enough']);
        $this->assertSame(2, $current['counts']['current']);
        $this->assertSame(['falseTotal' => 1, 'falseAvoided' => 0, 'realTotal' => 1, 'realMissed' => 0, 'realFlameOnly' => 0, 'realLater' => 0, 'realLaterMax' => 0, 'extra' => 0, 'unchecked' => 1], $current['summary']);

        $raised = $trial->run($node, 48, 450, 7);
        $this->assertSame(1, $raised['counts']['trial']);
        $this->assertSame(1, $raised['summary']['falseAvoided']);
        $this->assertSame(0, $raised['summary']['realMissed']);
        // The fire climbs 1 C every 30 seconds from 45 C, so 48 C is reached 90 seconds later.
        $this->assertSame(['realLater' => 1, 'realLaterMax' => 90], array_intersect_key($raised['summary'], ['realLater' => 0, 'realLaterMax' => 0]));

        $tooHigh = $trial->run($node, 65, 450, 7);
        $this->assertSame(1, $tooHigh['summary']['realMissed']);

        $lowered = $trial->run($node, 26, 450, 7);
        $this->assertGreaterThan(0, $lowered['summary']['extra']);

        // Just above the false alarm, below the real fire, and smoke left alone because it never gave a false alarm.
        $this->assertSame(48.0, $current['recommend']['temperature']);
        $this->assertSame(450, $current['recommend']['smoke']);
        $this->assertTrue($current['recommend']['changed']);
    }

    public function test_staff_try_thresholds_on_the_page_and_apply_them(): void
    {
        $node = $this->sensorWithADayOfReadings();
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);

        $page = Livewire::actingAs($admin)->test('admin.threshold-tuning')
            ->assertSet('nodeId', $node->id)
            ->assertSet('temperature', 45.0)
            ->assertSee('Suggested for NODE-LAB')
            ->assertSee('Temperature: 48 °C.')
            ->call('useRecommended')
            ->assertSet('temperature', 48.0)
            ->assertSee('Avoided')
            ->assertSee('Still alerts, 90 s later')
            ->set('temperature', 65)
            ->assertSee('Missed')
            ->assertSee('Cannot check')
            ->set('temperature', 48)
            ->call('apply')
            ->assertSee('NODE-LAB now alerts at 48 °C or smoke 450.');

        $node->refresh();
        $this->assertSame(48.0, (float) $node->temperature_threshold);
        $this->assertFalse((bool) $node->use_global_thresholds);
        $this->assertEquals(['temperature' => 45, 'smoke' => 450], ActivityLog::query()->where('action', 'sensor_node.thresholds_changed')->sole()->metadata['before']);

        $viewer = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'Viewer'])->id, 'user_status' => 'Active']);
        $this->actingAs($viewer)->get(route('admin.threshold-trial'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.threshold-trial', ['sensor' => $node->id]))->assertOk()->assertSee('Try thresholds');
    }

    public function test_too_few_readings_say_so_and_simulated_readings_can_be_included(): void
    {
        $node = $this->sensor();
        SensorReading::query()->create(['node_id' => $node->id, 'temperature' => 25, 'humidity' => 60, 'smoke_level' => 150, 'flame_detected' => false, 'recorded_at' => now()->subHour(), 'source' => 'device']);
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);

        Livewire::actingAs($admin)->test('admin.threshold-tuning')
            ->assertSee('Only 1 reading from NODE-LAB in the last 30 days')
            ->assertSee('tick Include Device simulator readings')
            ->assertDontSee('Suggested for');

        $this->assertSame(0, app(ThresholdTrial::class)->run($node, 45, 450, 7)['readings'] - 1);
        SensorReading::query()->create(['node_id' => $node->id, 'temperature' => 25, 'humidity' => 60, 'smoke_level' => 150, 'flame_detected' => false, 'recorded_at' => now()->subMinutes(30), 'source' => 'simulation']);
        $this->assertSame(2, app(ThresholdTrial::class)->run($node, 45, 450, 7, simulated: true)['readings']);
    }

    private function sensor(): SensorNode
    {
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'LAB', 'name' => 'Physics Lab', 'area_type' => 'Laboratory']);

        return SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-LAB', 'location' => 'Bench', 'smoke_threshold' => 450, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active', 'use_global_thresholds' => false]);
    }

    /** A day of readings every 30 seconds: a hot plate that reached 47 C (closed as a false alarm) and a fire that climbed to 60 C. */
    private function sensorWithADayOfReadings(): SensorNode
    {
        $node = $this->sensor();
        $start = now()->subDay()->startOfMinute();
        $falseAt = $start->copy()->addHours(6);
        $fireAt = $start->copy()->addHours(18);
        $rows = [];
        for ($i = 0; $i < 2880; $i++) {
            $at = $start->copy()->addSeconds($i * 30);
            $temperature = 25 + ($i % 7) * 0.2;
            $sinceFalse = $falseAt->diffInSeconds($at, false);
            if ($sinceFalse >= 0 && $sinceFalse < 120) {
                $temperature = 47;
            }
            $sinceFire = $fireAt->diffInSeconds($at, false);
            if ($sinceFire >= 0 && $sinceFire <= 450) {
                $temperature = 45 + $sinceFire / 30;
            }
            $rows[] = ['node_id' => $node->id, 'temperature' => $temperature, 'humidity' => 60, 'smoke_level' => 150, 'flame_detected' => false, 'recorded_at' => $at, 'received_at' => $at, 'source' => 'device', 'created_at' => $at, 'updated_at' => $at];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            SensorReading::query()->insert($chunk);
        }
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'High Temperature', 'severity_level' => 'High', 'alert_status' => 'Resolved', 'resolution_type' => 'False Alarm', 'triggered_at' => $falseAt, 'resolved_at' => $falseAt->copy()->addMinutes(4)]);
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'High Temperature', 'severity_level' => 'High', 'alert_status' => 'Resolved', 'resolution_type' => 'Resolved', 'triggered_at' => $fireAt, 'resolved_at' => $fireAt->copy()->addMinutes(20)]);

        // Raised while the thresholds were lower: today's thresholds cannot explain it, so it is left out of the counts.
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'High Temperature', 'severity_level' => 'High', 'alert_status' => 'Resolved', 'resolution_type' => 'Resolved', 'triggered_at' => $start->copy()->addHours(3), 'resolved_at' => $start->copy()->addHours(3)->addMinutes(5)]);

        return $node;
    }
}
