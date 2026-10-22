<?php

namespace Tests\Feature\Web;

use App\Models\Area;
use App\Models\Building;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Models\User;
use App\Services\SensorReadingCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class SensorReadingCheckTest extends TestCase
{
    use RefreshDatabase;

    private Area $room;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-22 10:00:00');
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);
        $this->room = Area::query()->create(['building_id' => $building->id, 'code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
    }

    public function test_a_healthy_sensor_with_normal_noise_has_no_problems(): void
    {
        $node = $this->sensor('NODE-OK');
        $this->readings($node, 40, fn (int $i) => [26 + ($i % 3) * 0.1, 55 + ($i % 2), 120 + ($i % 5)]);

        $this->assertSame([], app(SensorReadingCheck::class)->forNode($node));
    }

    public function test_a_smoke_value_stuck_for_hours_is_flagged_as_a_blind_sensor(): void
    {
        $node = $this->sensor('NODE-STUCK');
        // Every 5 minutes for 3 hours: temperature still moves, smoke never does.
        $this->readings($node, 37, fn (int $i) => [26 + ($i % 3) * 0.1, 55, 0], everySeconds: 300);

        $problems = app(SensorReadingCheck::class)->forNode($node);

        $this->assertSame('high', $problems[0]['risk']);
        $this->assertSame('Smoke has read exactly 0 for 3 hours (37 readings in a row)', $problems[0]['text']);
        $this->assertStringContainsString('MQ-2', $problems[0]['advice']);
        // Humidity is stuck too, a lesser problem, listed after.
        $this->assertSame('Humidity has read exactly 55% for 3 hours (37 readings in a row)', $problems[1]['text']);
        $this->assertSame('medium', $problems[1]['risk']);
    }

    public function test_impossible_values_jumps_and_a_flame_sensor_that_never_turns_off_are_flagged(): void
    {
        $cold = $this->sensor('NODE-COLD');
        $this->readings($cold, 20, fn (int $i) => [$i >= 17 ? -12 : 26 + ($i % 2) * 0.2, 55 + ($i % 2), 120 + $i]);
        $this->assertSame('3 readings that cannot be right for a lab, the latest 30 seconds ago: -12.0 °C', app(SensorReadingCheck::class)->forNode($cold)[0]['text']);

        $loose = $this->sensor('NODE-LOOSE');
        $this->readings($loose, 30, fn (int $i) => [in_array($i, [5, 12, 20, 26], true) ? 14.2 : 26.2 + ($i % 2) * 0.1, 55 + ($i % 2), 120 + $i]);
        $this->assertSame([['medium', 'Temperature jumped by up to 12.1 °C and straight back 4 times in the last 6 hours']], array_map(fn (array $problem) => [$problem['risk'], $problem['text']], app(SensorReadingCheck::class)->forNode($loose)));

        $sunny = $this->sensor('NODE-SUN');
        $this->readings($sunny, 40, fn (int $i) => [26 + ($i % 3) * 0.1, 55 + ($i % 2), 120 + $i, $i >= 9], everySeconds: 60);
        $this->assertSame('The flame sensor has seen a flame non-stop for 30 minutes with no heat or smoke', app(SensorReadingCheck::class)->forNode($sunny)[0]['text']);

        // A flame with heat and smoke is a fire, not a faulty sensor; and demo readings are never judged.
        $fire = $this->sensor('NODE-FIRE');
        $this->readings($fire, 40, fn (int $i) => [50 + $i * 0.3, 40, 600 + $i * 3, true], everySeconds: 60);
        $this->assertSame([], app(SensorReadingCheck::class)->forNode($fire));
        $demo = $this->sensor('NODE-DEMO');
        $this->readings($demo, 37, fn () => [26, 55, 0], everySeconds: 300, source: 'simulation');
        $this->assertSame([], app(SensorReadingCheck::class)->forNode($demo));
    }

    public function test_all_sensors_and_home_list_the_sensors_with_readings_that_look_wrong(): void
    {
        $this->readings($this->sensor('NODE-STUCK'), 37, fn (int $i) => [26 + ($i % 3) * 0.1, 55 + ($i % 2), 0], everySeconds: 300);
        $this->readings($this->sensor('NODE-OK'), 40, fn (int $i) => [26 + ($i % 3) * 0.1, 55 + ($i % 2), 120 + $i]);
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);

        Livewire::actingAs($admin)->test('admin.sensor-nodes')
            ->assertSeeInOrder(['Readings that look wrong', 'NODE-STUCK', 'Fix now', 'Smoke has read exactly 0 for 3 hours', 'See readings']);
        $this->assertSame(['NODE-STUCK'], app(SensorReadingCheck::class)->problems()->pluck('node.node_code')->all());
        Livewire::actingAs($admin)->test('admin.dashboard')->assertSee('1 sensor sending readings that look wrong');
    }

    private function sensor(string $code): SensorNode
    {
        return SensorNode::query()->create(['area_id' => $this->room->id, 'node_code' => $code, 'location' => 'Bench', 'smoke_threshold' => 450, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
    }

    /** @param  callable(int): array{0: float, 1: float, 2: int, 3?: bool}  $values  the last reading is 30 seconds ago */
    private function readings(SensorNode $node, int $count, callable $values, int $everySeconds = 30, string $source = 'device'): void
    {
        for ($i = 0; $i < $count; $i++) {
            [$temperature, $humidity, $smoke] = $values($i);
            SensorReading::query()->create(['node_id' => $node->id, 'temperature' => $temperature, 'humidity' => $humidity, 'smoke_level' => $smoke, 'flame_detected' => $values($i)[3] ?? false, 'recorded_at' => now()->subSeconds(30 + ($count - 1 - $i) * $everySeconds), 'source' => $source]);
        }
    }
}
