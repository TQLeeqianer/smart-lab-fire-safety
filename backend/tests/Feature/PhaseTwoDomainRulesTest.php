<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\Asset;
use App\Models\DutyRoster;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class PhaseTwoDomainRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_asset_risk_is_derived_from_open_alerts_instead_of_editable_asset_state(): void
    {
        Sanctum::actingAs($this->administrator());
        $node = SensorNode::query()->create($this->nodeAttributes('NODE-RISK'));
        $asset = Asset::query()->create([
            'node_id' => $node->id,
            'asset_name' => 'Solvent Cabinet',
            'asset_type' => 'Chemical',
            'location' => 'Chemical Store',
            'estimated_value' => 500,
            'asset_status' => 'Active',
        ]);
        AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'High Smoke Level',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        $this->getJson('/api/assets')
            ->assertOk()
            ->assertJsonPath('data.0.asset_status', 'At Risk');
        $this->getJson('/api/reports/summary')
            ->assertOk()
            ->assertJsonPath('assets_at_risk', 1);

        $this->putJson("/api/assets/{$asset->id}", [
            'node_id' => $node->id,
            'asset_name' => 'Solvent Cabinet',
            'asset_type' => 'Chemical',
            'location' => 'Chemical Store',
            'estimated_value' => 500,
            'asset_status' => 'High Risk',
        ])->assertUnprocessable()->assertJsonValidationErrors('asset_status');
    }

    public function test_critical_alert_overrides_asset_active_state_but_not_maintenance_or_inactive(): void
    {
        Sanctum::actingAs($this->administrator());
        $node = SensorNode::query()->create($this->nodeAttributes('NODE-CRITICAL'));
        foreach (['Active', 'Maintenance', 'Inactive'] as $index => $status) {
            Asset::query()->create([
                'node_id' => $node->id,
                'asset_name' => "Asset {$index}",
                'asset_type' => 'Equipment',
                'location' => 'Main Lab',
                'estimated_value' => 100,
                'asset_status' => $status,
            ]);
        }
        AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        $this->getJson('/api/assets')->assertOk()
            ->assertJsonPath('data.0.asset_status', 'Critical')
            ->assertJsonPath('data.1.asset_status', 'Maintenance')
            ->assertJsonPath('data.2.asset_status', 'Inactive');
    }

    public function test_dashboard_assets_and_reports_show_the_same_asset_risk_count(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin);
        Sanctum::actingAs($admin);
        $node = SensorNode::query()->create($this->nodeAttributes('NODE-CONSISTENT'));
        Asset::query()->create([
            'node_id' => $node->id,
            'asset_name' => 'Gas Cylinder',
            'asset_type' => 'Chemical',
            'location' => 'Storage',
            'estimated_value' => 200,
            'asset_status' => 'Active',
        ]);
        AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        Livewire::test('admin.assets')->assertSee('Critical');
        Livewire::test('admin.dashboard')->assertViewHas('atRiskAssetCount', 1);
        $this->getJson('/api/reports/summary')->assertJsonPath('assets_at_risk', 1);
    }

    public function test_roster_display_status_is_derived_from_operational_time(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-12 02:00:00', 'UTC')); // 10:00 Malaysia
        Sanctum::actingAs($this->administrator());
        $duty = User::factory()->create([
            'role_id' => Role::query()->create(['role_name' => 'Duty Personnel'])->id,
            'user_status' => 'Active',
        ]);
        foreach ([
            ['2026-08-11', '08:00:00', '16:00:00'],
            ['2026-08-12', '08:00:00', '16:00:00'],
            ['2026-08-13', '08:00:00', '16:00:00'],
        ] as [$date, $start, $end]) {
            DutyRoster::query()->create([
                'user_id' => $duty->id,
                'shift_date' => $date,
                'start_time' => $start,
                'end_time' => $end,
                'roster_status' => 'Scheduled',
            ]);
        }

        $this->getJson('/api/duty-rosters')->assertOk()
            ->assertJsonPath('data.0.roster_status', 'Completed')
            ->assertJsonPath('data.1.roster_status', 'Active')
            ->assertJsonPath('data.2.roster_status', 'Scheduled');
        $this->getJson('/api/duty-rosters/on-duty')
            ->assertOk()->assertJsonPath('data.roster_status', 'Active');
    }

    public function test_false_alarm_is_a_resolved_alert_with_a_separate_resolution_type(): void
    {
        Sanctum::actingAs($admin = $this->administrator());
        $node = SensorNode::query()->create($this->nodeAttributes('NODE-FALSE'));
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'Acknowledged',
            'triggered_at' => now(),
        ]);

        $this->postJson("/api/alerts/{$alert->id}/resolve", [
            'resolution_type' => 'False Alarm',
            'remarks' => 'Steam from cleaning activity.',
        ])->assertOk()
            ->assertJsonPath('alert_status', 'Resolved')
            ->assertJsonPath('resolution_type', 'False Alarm');

        $this->assertDatabaseHas('alert_events', [
            'id' => $alert->id,
            'alert_status' => 'Resolved',
            'resolution_type' => 'False Alarm',
            'resolved_by' => $admin->id,
        ]);
    }

    public function test_alerts_and_readings_return_complete_pagination_metadata_beyond_fifty_rows(): void
    {
        Sanctum::actingAs($this->administrator());
        $node = SensorNode::query()->create($this->nodeAttributes('NODE-PAGE'));
        for ($i = 1; $i <= 51; $i++) {
            AlertEvent::query()->create([
                'node_id' => $node->id,
                'alert_type' => "Alert {$i}",
                'severity_level' => 'Warning',
                'alert_status' => 'Resolved',
                'triggered_at' => now()->subSeconds($i),
            ]);
            SensorReading::query()->create([
                'node_id' => $node->id,
                'temperature' => 25,
                'humidity' => 60,
                'smoke_level' => 100,
                'flame_detected' => false,
                'recorded_at' => now()->subSeconds($i),
            ]);
        }

        $this->getJson('/api/alerts?per_page=50&page=1')->assertOk()
            ->assertJsonCount(50, 'data')
            ->assertJsonPath('meta.total', 51)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.has_more', true);
        $this->getJson('/api/alerts?per_page=50&page=2')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.has_more', false);
        $this->getJson('/api/sensor-readings?per_page=50&page=1')->assertOk()
            ->assertJsonPath('total', 51)
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('last_page', 2);
    }

    private function administrator(): User
    {
        return User::factory()->create([
            'role_id' => Role::query()->firstOrCreate(['role_name' => 'System Administrator'])->id,
            'user_status' => 'Active',
        ]);
    }

    /** @return array<string, mixed> */
    private function nodeAttributes(string $code): array
    {
        return [
            'node_code' => $code,
            'location' => 'Main Lab',
            'smoke_threshold' => 400,
            'temperature_threshold' => 40,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ];
    }
}
