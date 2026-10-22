<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\IncidentReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class IncidentReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_alert_detail_downloads_a_one_page_record_of_the_incident(): void
    {
        $this->travelTo(now()->setTime(10, 0));
        $admin = $this->administrator();
        $node = $this->node();
        $alert = $this->alert($node, ['triggered_at' => now()]);
        $alert->acknowledgements()->create(['user_id' => $admin->id, 'remarks' => 'Small fire in the bin, used the CO2 extinguisher', 'acknowledged_at' => now()->addSeconds(45)]);
        $alert->update(['alert_status' => 'Resolved', 'resolution_type' => 'Resolved', 'resolved_by' => $admin->id, 'resolved_at' => now()->addMinutes(4), 'resolution_remarks' => 'Fire out, room aired']);

        Livewire::actingAs($admin)->test('admin.alerts', ['status' => 'All'])->call('selectAlert', $alert->id)
            ->assertSee('Incident report (PDF)')
            ->assertSee(route('admin.alerts.incident-report', $alert), false);

        $response = $this->actingAs($admin)->get(route('admin.alerts.incident-report', $alert))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('incident-AL-'.str_pad((string) $alert->id, 4, '0', STR_PAD_LEFT).'-', $response->headers->get('Content-Disposition'));

        $html = view('pdf.incident-report', app(IncidentReport::class)->for($alert->fresh(), $admin))->render();
        foreach (['Flame Detected', 'Chemistry Lab', 'NODE-CHEM', 'Resolved by Aina Responder', 'Fire out, room aired', '45 s', '4m',
            'Aina Responder is responding', 'Small fire in the bin', 'Acetone Stock', 'RM 1,200.00', 'Do not use water', 'CO2 Extinguisher', '(alert raised)', 'Reviewed by'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('Practice alert', $html);
    }

    public function test_long_incidents_keep_the_reading_that_raised_the_alert_and_practice_alerts_say_so(): void
    {
        $node = $this->node();
        $start = now()->subMinutes(20);
        foreach (range(0, 59) as $second) {
            $node->readings()->create(['temperature' => 30 + $second, 'humidity' => 40, 'smoke_level' => 100, 'flame_detected' => false, 'recorded_at' => $start->copy()->addSeconds($second * 10 - 60)]);
        }
        $trigger = $node->readings()->where('temperature', 37)->first();
        $alert = $this->alert($node, ['triggered_at' => $trigger->recorded_at, 'sensor_reading_id' => $trigger->id, 'source' => 'simulation']);

        $report = app(IncidentReport::class)->for($alert, null);

        $this->assertCount(IncidentReport::MAX_SAMPLES, $report['samples']);
        $this->assertCount(1, array_filter(array_column($report['samples'], 'trigger')));
        $this->assertSame(89.0, $report['peaks']['temperature']);
        $this->assertStringContainsString('Practice alert', view('pdf.incident-report', $report)->render());
    }

    public function test_only_people_who_can_see_alerts_can_download_the_report(): void
    {
        $alert = $this->alert($this->node(), ['triggered_at' => now()]);
        $viewer = Role::query()->create(['role_name' => 'Viewer']);
        $viewer->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'dashboard.view'])->id);

        $this->actingAs(User::factory()->create(['role_id' => $viewer->id, 'user_status' => 'Active']))
            ->get(route('admin.alerts.incident-report', $alert))->assertForbidden();
    }

    private function node(): SensorNode
    {
        $room = Area::query()->create(['code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        $chemical = AssetType::query()->create(['name' => 'Flammable Chemical', 'category' => 'Chemical', 'default_risk_level' => 'High']);
        $safety = AssetType::query()->create(['name' => 'Fire Safety Equipment', 'category' => 'Safety Equipment', 'default_risk_level' => 'Low']);
        Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_type_id' => $chemical->id, 'asset_name' => 'Acetone Stock', 'asset_type' => 'Flammable Chemical', 'location' => 'Bench', 'estimated_value' => 1200, 'asset_status' => 'Active']);
        Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_type_id' => $safety->id, 'asset_name' => 'CO2 Extinguisher', 'asset_type' => 'Fire Safety Equipment', 'location' => 'Door', 'asset_status' => 'Active']);

        return $node;
    }

    private function alert(SensorNode $node, array $attributes): AlertEvent
    {
        $attributes['sensor_reading_id'] ??= $node->readings()->create(['temperature' => 62, 'humidity' => 40, 'smoke_level' => 120, 'flame_detected' => true, 'recorded_at' => $attributes['triggered_at']])->id;

        return AlertEvent::query()->create([
            'node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New',
            'threshold_snapshot' => ['temperature_threshold' => 45, 'smoke_threshold' => 400, 'flame_threshold' => true],
            ...$attributes,
        ]);
    }

    private function administrator(): User
    {
        return User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active', 'full_name' => 'Aina Responder']);
    }
}
