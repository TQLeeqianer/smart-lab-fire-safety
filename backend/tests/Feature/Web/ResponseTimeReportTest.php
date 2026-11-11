<?php

namespace Tests\Feature\Web;

use App\Models\AlertAcknowledgement;
use App\Models\AlertEvent;
use App\Models\AlertReceipt;
use App\Models\Area;
use App\Models\NotificationLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Models\User;
use App\Services\ResponseTimeReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class ResponseTimeReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_step_from_the_reading_to_closing_is_timed(): void
    {
        $detected = Carbon::parse('2026-11-11 08:00:00', 'UTC');
        $this->travelTo($detected->copy()->addSecond());
        $node = $this->node();
        $reading = SensorReading::query()->create(['node_id' => $node->id, 'temperature' => 52, 'humidity' => 60, 'smoke_level' => 300, 'flame_detected' => false, 'recorded_at' => $detected, 'received_at' => $detected->copy()->addSecond()]);
        $alert = AlertEvent::query()->create(['node_id' => $node->id, 'sensor_reading_id' => $reading->id, 'alert_type' => 'High Temperature', 'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => $detected]);
        NotificationLog::query()->create(['alert_id' => $alert->id, 'message_status' => 'sent', 'sent_at' => $detected->copy()->addSeconds(3)]);
        $admin = $this->administrator();
        $duty = $this->duty();

        // The admin's open web page picks the alert up on its next check.
        $this->travelTo($detected->copy()->addSeconds(4));
        Livewire::actingAs($admin)->test('admin.alert-watch')->call('check');
        // The duty officer's app home screen asks a few seconds later, then again; only the first time counts.
        $this->travelTo($detected->copy()->addSeconds(7));
        Sanctum::actingAs($duty);
        $this->getJson('/api/dashboard')->assertOk();
        $this->travelTo($detected->copy()->addSeconds(12));
        $this->getJson('/api/dashboard')->assertOk();
        $this->getJson('/api/alerts')->assertOk();

        AlertAcknowledgement::query()->create(['alert_id' => $alert->id, 'user_id' => $duty->id, 'acknowledged_at' => $detected->copy()->addSeconds(20)]);
        $alert->update(['alert_status' => 'Resolved', 'resolved_at' => $detected->copy()->addSeconds(90), 'resolved_by' => $duty->id, 'resolution_type' => 'Resolved']);
        // A drill is left out.
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'source' => 'simulation', 'triggered_at' => $detected]);

        $this->assertSame(1, AlertReceipt::query()->where('channel', 'mobile')->count());
        $report = app(ResponseTimeReport::class)->summarize('2026-11-11', '2026-11-11');

        $this->assertSame(1, $report['total']);
        $this->assertSame(
            ['upload' => 1, 'web' => 4, 'app' => 7, 'telegram' => 3, 'responding' => 20, 'closed' => 90],
            $report['recent'][0]['seconds'],
        );
        $this->assertSame(['measured' => 1, 'median' => 4, 'fastest' => 4, 'slowest' => 4], array_intersect_key(collect($report['stages'])->firstWhere('key', 'web'), array_flip(['measured', 'median', 'fastest', 'slowest'])));

        Livewire::actingAs($admin)->test('admin.reports')
            ->set('startDate', '2026-11-11')->set('endDate', '2026-11-11')->call('applyFilters')
            ->assertSee('How fast the system responds')
            ->assertSeeInOrder(['Shown on the web', '4 s', 'Shown in the mobile app', '7 s', 'Closed by a person', '1 min 30 s']);

        $csv = $this->actingAs($admin)->get(route('admin.reports.export.response-times', ['start_date' => '2026-11-11', 'end_date' => '2026-11-11']))->assertOk()->streamedContent();
        $this->assertStringContainsString('"Reached the server (s)","Shown on the web (s)"', $csv);
        $this->assertStringContainsString("{$alert->id},NODE-001,\"Chemistry Lab\",\"High Temperature\",\"2026-11-11 16:00:00\",1,4,7,3,20,90", $csv);
    }

    public function test_an_alert_from_before_timing_began_shows_dashes_not_zero(): void
    {
        $this->travelTo(Carbon::parse('2026-11-11 08:00:00', 'UTC'));
        AlertEvent::query()->create(['node_id' => $this->node()->id, 'alert_type' => 'Smoke Rising', 'severity_level' => 'Warning', 'alert_status' => 'New', 'triggered_at' => now()]);

        $row = app(ResponseTimeReport::class)->summarize('2026-11-11', '2026-11-11')['recent'][0];

        $this->assertSame(array_fill_keys(array_keys(ResponseTimeReport::STAGES), null), $row['seconds']);
        $this->assertSame('--', ResponseTimeReport::format(null));
        $this->assertSame('under 1 s', ResponseTimeReport::format(0));
    }

    private function node(): SensorNode
    {
        $area = Area::query()->create(['code' => 'LAB-CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);

        return SensorNode::query()->create(['area_id' => $area->id, 'node_code' => 'NODE-001', 'location' => 'Bench', 'smoke_threshold' => 800, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
    }

    private function administrator(): User
    {
        return User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);
    }

    private function duty(): User
    {
        $role = Role::query()->create(['role_name' => 'Duty Personnel']);
        $role->permissions()->attach(Permission::query()->whereIn('name', ['dashboard.view', 'alert.view', 'alert.acknowledge', 'alert.resolve'])->pluck('id'));

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active', 'full_name' => 'Hafiz Rahman']);
    }
}
