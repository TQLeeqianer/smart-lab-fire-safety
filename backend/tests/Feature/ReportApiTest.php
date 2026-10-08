<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\Asset;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_authenticated_user_can_view_report_summary(): void
    {
        Sanctum::actingAs($this->administrator());
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-001', 'location' => 'Main Laboratory',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active',
        ]);
        Asset::query()->create([
            'node_id' => $node->id, 'asset_name' => 'Acetone Stock',
            'asset_type' => 'Chemical', 'location' => 'Main Laboratory',
            'estimated_value' => 120, 'asset_status' => 'High Risk',
        ]);
        AlertEvent::query()->create([
            'node_id' => $node->id, 'alert_type' => 'Smoke Level',
            'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now(),
        ]);

        $this->getJson('/api/reports/summary')
            ->assertOk()
            ->assertJsonPath('total_alerts', 1)
            ->assertJsonPath('most_frequent_alert_type', 'Smoke Level')
            ->assertJsonPath('assets_at_risk', 1);
    }

    public function test_an_authenticated_user_can_export_readings_for_excel(): void
    {
        Sanctum::actingAs($this->administrator());

        $this->get('/api/reports/export/excel')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_an_authenticated_user_can_export_a_pdf_summary(): void
    {
        Sanctum::actingAs($this->administrator());

        $this->get('/api/reports/export/pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_an_administrator_can_filter_excel_export_by_node_and_date_range(): void
    {
        Sanctum::actingAs($this->administrator());
        $includedNode = SensorNode::query()->create([
            'node_code' => 'NODE-IN', 'location' => 'Lab A', 'smoke_threshold' => 400,
            'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active',
        ]);
        $excludedNode = SensorNode::query()->create([
            'node_code' => 'NODE-OUT', 'location' => 'Lab B', 'smoke_threshold' => 400,
            'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active',
        ]);
        SensorReading::query()->create(['node_id' => $includedNode->id, 'temperature' => 25, 'humidity' => 50, 'smoke_level' => 10, 'flame_detected' => false, 'recorded_at' => today()->setTime(10, 0)]);
        SensorReading::query()->create(['node_id' => $excludedNode->id, 'temperature' => 30, 'humidity' => 50, 'smoke_level' => 10, 'flame_detected' => false, 'recorded_at' => today()->setTime(11, 0)]);

        $response = $this->get('/api/reports/export/excel?node_id='.$includedNode->id.'&start_date='.today()->toDateString().'&end_date='.today()->toDateString())
            ->assertOk();

        $csv = $response->streamedContent();
        $this->assertStringContainsString("\n{$includedNode->id},", $csv);
        $this->assertStringNotContainsString("\n{$excludedNode->id},", $csv);
    }

    public function test_report_date_filters_use_malaysia_calendar_boundaries_for_utc_readings(): void
    {
        Sanctum::actingAs($this->administrator());
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-TIMEZONE', 'location' => 'Lab A', 'smoke_threshold' => 400,
            'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active',
        ]);
        SensorReading::query()->create([
            'node_id' => $node->id,
            'temperature' => 26,
            'humidity' => 50,
            'smoke_level' => 10,
            'flame_detected' => false,
            'recorded_at' => Carbon::parse('2026-08-11 16:30:00', 'UTC'),
        ]);

        $response = $this->get('/api/reports/export/excel?start_date=2026-08-12&end_date=2026-08-12')
            ->assertOk();

        $this->assertStringContainsString("\n{$node->id},", $response->streamedContent());
    }

    private function administrator(): User
    {
        $role = Role::query()->firstOrCreate(['role_name' => 'System Administrator']);

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
