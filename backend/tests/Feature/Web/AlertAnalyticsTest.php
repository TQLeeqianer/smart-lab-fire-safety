<?php

namespace Tests\Feature\Web;

use App\Models\AlertAcknowledgement;
use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\AlertAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class AlertAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_works_out_answer_times_false_alarms_people_and_when_alerts_happen(): void
    {
        $this->travelTo($this->at('2026-10-21 18:00'));
        $kitchen = $this->node('NODE-KITCHEN', 'Pantry Lab');
        $chemistry = $this->node('NODE-CHEM', 'Chemistry Lab');
        $siti = $this->person('Siti Aminah');
        $ravi = $this->person('Ravi Kumar');

        // Wednesday 14:00 in Malaysia, three times: two false alarms and one real.
        $this->alert($kitchen, 'High Temperature', '2026-10-21 14:00', $siti, 60, 'False Alarm');
        $this->alert($kitchen, 'High Temperature', '2026-10-21 14:20', $siti, 120, 'False Alarm');
        $this->alert($kitchen, 'Flame Detected', '2026-10-21 14:40', $ravi, 30, 'Resolved');
        $this->alert($chemistry, 'Smoke Rising', '2026-10-20 09:00', $ravi, 600, 'Cleared');
        $this->alert($chemistry, 'Flame Detected', '2026-10-19 22:00');
        // Not counted: a drill, and a sensor that went offline.
        AlertEvent::query()->create(['node_id' => $kitchen->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'source' => 'simulation', 'triggered_at' => $this->at('2026-10-21 10:00')]);
        AlertEvent::query()->create(['node_id' => $kitchen->id, 'alert_type' => 'Sensor Offline', 'severity_level' => 'Warning', 'alert_status' => 'New', 'triggered_at' => $this->at('2026-10-21 11:00')]);

        $a = app(AlertAnalytics::class)->summarize('2026-10-01', '2026-10-21');

        $this->assertSame(5, $a['total']);
        $this->assertSame(4, $a['response']['answered']);
        $this->assertSame(1, $a['response']['unanswered']);
        $this->assertSame(90, $a['response']['median'], 'median of 30, 60, 120 and 600 seconds');
        $this->assertSame(3, $a['response']['within'], 'answered within the escalation time');
        $pantry = collect($a['rooms'])->firstWhere('room', 'Pantry Lab');
        $this->assertSame(['alerts' => 3, 'fires' => 3, 'judged' => 3, 'falseAlarms' => 2, 'falseRate' => 67], array_intersect_key($pantry, array_flip(['alerts', 'fires', 'judged', 'falseAlarms', 'falseRate'])));
        $this->assertNull(collect($a['rooms'])->firstWhere('room', 'Chemistry Lab')['falseRate'], 'an alert that cleared by itself was not judged by a person');
        $this->assertSame(['name' => 'Siti Aminah', 'answered' => 2, 'median' => 90], $a['people'][0]);
        $this->assertSame(['day' => 'Wed', 'hour' => 14, 'count' => 3], $a['heatmap']['busiest']);
        $this->assertSame('day', $a['trend']['unit']);
        $this->assertCount(21, $a['trend']['points']);
        $this->assertSame(['label' => '21 Oct', 'alerts' => 3, 'fires' => 3], end($a['trend']['points']));
        $this->assertSame('NODE-KITCHEN', $a['sensors'][0]['code']);
        $this->assertSame('week', app(AlertAnalytics::class)->summarize('2026-08-01', '2026-10-21')['trend']['unit']);
        $this->assertSame(45, AlertAnalytics::percentile(collect([10, 20, 70, 80]), 50));
    }

    public function test_the_reports_page_shows_the_analysis(): void
    {
        $this->travelTo($this->at('2026-10-21 18:00'));
        $kitchen = $this->node('NODE-KITCHEN', 'Pantry Lab');
        $siti = $this->person('Siti Aminah');
        $this->alert($kitchen, 'High Temperature', '2026-10-21 14:00', $siti, 60, 'False Alarm');
        $this->alert($kitchen, 'High Temperature', '2026-10-21 14:20', $siti, 60, 'False Alarm');
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);

        Livewire::actingAs($admin)->test('admin.reports')
            ->assertSee('How alerts were handled')
            ->assertSee('Typical time to answer')
            ->assertSeeInOrder(['By room', 'Pantry Lab', '100%'])
            ->assertSee('Half or more of the alerts closed in these rooms were false alarms')
            ->assertSeeInOrder(['Who answered', 'Siti Aminah', '2'])
            ->assertSee('Busiest: Wed 14:00 to 15:00 (2)');
    }

    private function at(string $time): Carbon
    {
        return Carbon::parse($time, config('app.operational_timezone'))->utc();
    }

    private function node(string $code, string $room): SensorNode
    {
        $area = Area::query()->create(['code' => $code, 'name' => $room, 'area_type' => 'Laboratory']);

        return SensorNode::query()->create(['area_id' => $area->id, 'node_code' => $code, 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
    }

    private function person(string $name): User
    {
        return User::factory()->create(['role_id' => Role::query()->firstOrCreate(['role_name' => 'Duty Staff'])->id, 'user_status' => 'Active', 'full_name' => $name]);
    }

    private function alert(SensorNode $node, string $type, string $at, ?User $by = null, ?int $answerAfter = null, ?string $outcome = null): void
    {
        $time = $this->at($at);
        $alert = AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => $type, 'severity_level' => 'Critical', 'alert_status' => $outcome ? 'Resolved' : 'New', 'triggered_at' => $time, 'resolved_at' => $outcome ? $time->copy()->addMinutes(15) : null, 'resolution_type' => $outcome]);
        if ($by) {
            AlertAcknowledgement::query()->create(['alert_id' => $alert->id, 'user_id' => $by->id, 'acknowledged_at' => $time->copy()->addSeconds($answerAfter)]);
        }
    }
}
