<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Models\User;
use App\Services\AlertConfidence;
use App\Services\HotWorkService;
use App\Services\TelegramNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class AlertConfidenceTest extends TestCase
{
    use RefreshDatabase;

    private Area $room;

    private SensorNode $node;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-22 10:00:00');
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);
        $this->room = Area::query()->create(['building_id' => $building->id, 'code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        $this->node = $this->sensor('NODE-CHEM');
    }

    public function test_a_flame_with_smoke_and_heat_that_stays_high_is_likely_real(): void
    {
        $alert = $this->alertWith('Flame Detected', [[30, 200, false], [52, 520, true], [58, 610, true], [61, 650, true]], triggerIndex: 1);

        $confidence = app(AlertConfidence::class)->for($alert);

        $this->assertSame('likely', $confidence['level']);
        $this->assertSame([
            'The flame sensor saw a flame.',
            'Smoke (520) and temperature (52.0 °C) were both over the alarm level.',
            'Stayed over the alarm level for 1 minute (3 readings in a row).',
        ], $confidence['for']);
        $this->assertSame([], $confidence['against']);
    }

    public function test_one_hot_reading_during_hot_work_is_possibly_a_false_alarm(): void
    {
        $admin = $this->admin();
        app(HotWorkService::class)->issue($this->room, ['work' => 'Welding a bracket', 'done_by' => 'Ravi Kumar', 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'fire_watch_minutes' => 60], $admin);
        $alert = $this->alertWith('High Temperature', [[30, 100, false], [47, 120, false], [31, 110, false]], triggerIndex: 1);

        $confidence = app(AlertConfidence::class)->for($alert);

        $this->assertSame('doubtful', $confidence['level']);
        $this->assertSame([
            'Only one reading went over the alarm level; the next one was back to normal.',
            'Hot work was booked in this room (Welding a bracket), which can set off heat and smoke alarms.',
        ], $confidence['against']);
    }

    public function test_a_second_sensor_agreeing_raises_it_and_past_false_alarms_and_a_flat_battery_lower_it(): void
    {
        $other = $this->sensor('NODE-CHEM-2');
        SensorReading::query()->create(['node_id' => $other->id, 'temperature' => 50, 'smoke_level' => 150, 'flame_detected' => false, 'humidity' => 60, 'recorded_at' => now()->addMinute(), 'source' => 'device']);
        foreach (['False Alarm', 'False Alarm', 'Resolved'] as $i => $type) {
            AlertEvent::query()->create(['node_id' => $this->node->id, 'alert_type' => 'High Smoke Level', 'severity_level' => 'High', 'alert_status' => 'Resolved', 'resolution_type' => $type, 'triggered_at' => now()->subDays(10 + $i), 'resolved_at' => now()->subDays(10 + $i)]);
        }
        $this->node->update(['battery_percentage' => 12]);
        $alert = $this->alertWith('High Smoke Level', [[30, 480, false], [31, 500, false]], triggerIndex: 0);

        $confidence = app(AlertConfidence::class)->for($alert);

        $this->assertContains('Another sensor in the room (NODE-CHEM-2) also read high.', $confidence['for']);
        $this->assertContains('2 of the last 3 closed alerts in this room in the past 90 days were false alarms.', $confidence['against']);
        $this->assertContains("The sensor's battery is at 12%, which can give false readings.", $confidence['against']);
        $this->assertSame('check', $confidence['level']);
        // Early warnings and offline sensors are not rated.
        $this->assertNull(app(AlertConfidence::class)->for(AlertEvent::query()->create(['node_id' => $this->node->id, 'alert_type' => 'Sensor Offline', 'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now()])));
    }

    public function test_the_alerts_page_and_telegram_say_how_sure_the_alert_is(): void
    {
        config(['services.telegram.chat_id' => 'test-chat', 'services.telegram.bot_token' => 'test-token']);
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        $alert = $this->alertWith('Flame Detected', [[52, 520, true], [58, 610, true], [61, 650, true]], triggerIndex: 0);

        Livewire::actingAs($this->admin())->test('admin.alerts')
            ->assertSee('Likely real')
            ->call('selectAlert', $alert->id)
            ->assertSeeInOrder(['How sure is this alert?', 'Likely real', 'The flame sensor saw a flame.', 'Treat every alert as real']);

        app(TelegramNotificationService::class)->send($alert);
        Http::assertSent(fn ($request) => str_contains($request['text'], 'How Sure: Likely real (The flame sensor saw a flame.'));
    }

    public function test_an_open_alert_whose_readings_stay_normal_for_five_minutes_asks_someone_to_close_it(): void
    {
        $readings = [[30, 500, false]];
        for ($i = 0; $i < 14; $i++) {
            $readings[] = [30, 200, false];
        }
        $alert = $this->alertWith('High Smoke Level', $readings, triggerIndex: 0);
        $settled = app(\App\Services\AlertSettled::class);

        Carbon::setTestNow(now()->addMinutes(3));
        $this->assertNull($settled->since($alert), 'Only 2.5 minutes normal so far.');

        Carbon::setTestNow(now()->addMinutes(4));
        $this->assertSame('10:00:30', $settled->since($alert)?->format('H:i:s'));

        Livewire::actingAs($this->admin())
            ->test('admin.alerts')
            ->call('selectAlert', $alert->id)
            ->assertSee('Readings back to normal since')
            ->assertSee('It stays open until someone does.');

        $alert->update(['alert_status' => 'Resolved', 'resolved_at' => now()]);
        $this->assertNull($settled->since($alert->fresh()), 'A closed alert needs no reminder.');
    }

    public function test_no_reminder_while_readings_are_still_high_or_the_sensor_went_quiet(): void
    {
        $alert = $this->alertWith('High Smoke Level', [[30, 500, false], [30, 200, false], [30, 200, false], [30, 520, false]], triggerIndex: 0);
        Carbon::setTestNow(now()->addSeconds(100));
        $this->assertNull(app(\App\Services\AlertSettled::class)->since($alert), 'The latest reading is high again.');

        $quiet = $this->alertWith('High Smoke Level', [[30, 500, false], [30, 200, false], [30, 200, false]], triggerIndex: 0);
        Carbon::setTestNow(now()->addMinutes(20));
        $this->assertNull(app(\App\Services\AlertSettled::class)->since($quiet), 'No reading for 20 minutes says nothing about the room.');
    }

    private function sensor(string $code): SensorNode
    {
        return SensorNode::query()->create(['area_id' => $this->room->id, 'node_code' => $code, 'location' => 'Bench', 'smoke_threshold' => 450, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
    }

    private function admin(): User
    {
        return User::factory()->create(['role_id' => Role::query()->firstOrCreate(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);
    }

    /** @param  list<array{0: float, 1: int, 2: bool}>  $readings  one every 30 seconds, the trigger reading at now() */
    private function alertWith(string $type, array $readings, int $triggerIndex): AlertEvent
    {
        $trigger = null;
        foreach ($readings as $i => [$temperature, $smoke, $flame]) {
            $reading = SensorReading::query()->create(['node_id' => $this->node->id, 'temperature' => $temperature, 'smoke_level' => $smoke, 'flame_detected' => $flame, 'humidity' => 60, 'recorded_at' => now()->addSeconds(($i - $triggerIndex) * 30), 'source' => 'device']);
            $trigger = $i === $triggerIndex ? $reading : $trigger;
        }

        return AlertEvent::query()->create(['node_id' => $this->node->id, 'sensor_reading_id' => $trigger->id, 'threshold_snapshot' => ['temperature_threshold' => 45, 'smoke_threshold' => 450], 'alert_type' => $type, 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);
    }
}
