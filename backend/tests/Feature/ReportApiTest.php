<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\Asset;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    private function administrator(): User
    {
        $role = Role::query()->firstOrCreate(['role_name' => 'System Administrator']);

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
