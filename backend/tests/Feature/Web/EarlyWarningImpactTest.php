<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Asset;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\EarlyWarningImpact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EarlyWarningImpactTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_counts_warned_alerts_head_start_settled_warnings_and_equipment_value(): void
    {
        [$lab, $store] = $this->nodes();
        $today = now(config('app.operational_timezone'))->toDateString();

        $warned = $this->alert($lab, 'High Temperature', ['pre_alarm' => ['alert_id' => 1, 'alert_type' => 'Rapid Temperature Rise', 'lead_seconds' => 40]]);
        $this->snapshot($warned, $this->asset($lab, 'Fume hood', 30000));
        $this->snapshot($warned, $this->asset($lab, 'Spectrometer', 90000));
        $this->alert($lab, 'Flame Detected', ['pre_alarm' => ['alert_id' => 2, 'alert_type' => 'Smoke Rising', 'lead_seconds' => 80]]);
        $this->alert($lab, 'High Smoke Level');
        $this->alert($store, 'Smoke Rising', [], ['alert_status' => 'Resolved', 'resolution_type' => 'Cleared']);
        $this->asset($store, 'Solvent cabinet', 5000);

        // Not counted: demo alerts, offline sensors, warnings still open and alerts outside the dates.
        $this->alert($lab, 'Flame Detected', ['pre_alarm' => ['lead_seconds' => 999]], ['source' => 'simulation']);
        $this->alert($lab, 'Sensor Offline');
        $this->alert($store, 'Rapid Temperature Rise');
        $this->alert($lab, 'High Temperature', ['pre_alarm' => ['lead_seconds' => 999]], ['triggered_at' => now()->subYear()]);

        $this->assertSame([
            'fireAlerts' => 3,
            'warnedAlerts' => 2,
            'averageLeadSeconds' => 60,
            'longestLeadSeconds' => 80,
            'settledWarnings' => 1,
            'equipmentCount' => 3,
            'equipmentValue' => 125000.0,
        ], app(EarlyWarningImpact::class)->summarize($today, $today));

        $this->assertSame(0, app(EarlyWarningImpact::class)->summarize($today, $today, $store->id)['fireAlerts']);
        $this->assertSame('1 min 5 s', EarlyWarningImpact::duration(65));
        $this->assertSame('--', EarlyWarningImpact::duration(null));
    }

    public function test_reports_and_home_show_the_early_warning_figures(): void
    {
        [$lab] = $this->nodes();
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);

        $this->actingAs($admin)->get(route('admin.reports'))->assertOk()->assertSee('No fire alerts or warnings from sensors in this period.');

        $alert = $this->alert($lab, 'High Temperature', ['pre_alarm' => ['alert_type' => 'Rapid Temperature Rise', 'lead_seconds' => 45]]);
        $this->snapshot($alert, $this->asset($lab, 'Fume hood', 120000));

        $this->actingAs($admin)->get(route('admin.reports'))
            ->assertOk()
            ->assertSeeInOrder(['Early warning', '1 of 1', 'fire alert had a warning first, on average <b>45 s</b> earlier.', 'RM 120,000'], false)
            ->assertDontSee('@if', false);
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['Early warning this month', '45 s', 'average head start', '1 of 1', 'RM 120,000']);
        $this->actingAs($admin)->get(route('admin.reports.export.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    /** @return array{0: SensorNode, 1: SensorNode} */
    private function nodes(): array
    {
        $node = fn (string $code) => SensorNode::query()->create(['node_code' => $code, 'location' => 'Lab', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);

        return [$node('NODE-LAB'), $node('NODE-STORE')];
    }

    private function alert(SensorNode $node, string $type, array $snapshot = [], array $attributes = []): AlertEvent
    {
        return AlertEvent::query()->create([
            'node_id' => $node->id, 'alert_type' => $type, 'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now(),
            'threshold_snapshot' => $snapshot, ...$attributes,
        ]);
    }

    private function snapshot(AlertEvent $alert, Asset $asset): void
    {
        $alert->assetSnapshots()->create(['asset_id' => $asset->id, 'asset_name' => $asset->asset_name, 'asset_type' => $asset->asset_type, 'location' => $asset->location, 'estimated_value' => $asset->estimated_value, 'asset_status' => $asset->asset_status]);
    }

    private function asset(SensorNode $node, string $name, float $value): Asset
    {
        return Asset::query()->create(['node_id' => $node->id, 'asset_name' => $name, 'asset_type' => 'Equipment', 'location' => 'Lab', 'estimated_value' => $value, 'asset_status' => 'Active']);
    }
}
