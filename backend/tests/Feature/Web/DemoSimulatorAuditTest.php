<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\SensorNode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DemoSimulatorAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_runs_and_clear_actions_are_audited(): void
    {
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-DEMO',
            'location' => 'Demo Lab',
            'smoke_threshold' => 400,
            'temperature_threshold' => 40,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);

        Livewire::test('admin.demo-simulator')
            ->set('nodeId', $node->id)
            ->call('run', 'normal')
            ->assertSee('Normal demo reading recorded')
            ->call('clearDemoData')
            ->assertSee('Simulation data cleared');

        $this->assertDatabaseHas('activity_logs', ['action' => 'demo.simulation_run', 'subject_id' => $node->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'demo.data_cleared', 'subject_id' => $node->id]);
    }

    public function test_demo_and_device_flame_scenarios_use_critical_severity(): void
    {
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-DEMO-FLAME',
            'location' => 'Demo Lab',
            'smoke_threshold' => 400,
            'temperature_threshold' => 40,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);

        Livewire::test('admin.demo-simulator')
            ->set('nodeId', $node->id)
            ->call('run', 'flame');

        $this->assertSame('Critical', AlertEvent::query()->sole()->severity_level);
    }

    public function test_demo_alerts_do_not_create_notifications_without_explicit_consent(): void
    {
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-DEMO-NOTIFY',
            'location' => 'Demo Lab',
            'smoke_threshold' => 400,
            'temperature_threshold' => 40,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);

        Livewire::test('admin.demo-simulator')
            ->set('nodeId', $node->id)
            ->set('sendTelegram', false)
            ->call('run', 'flame');

        $this->assertDatabaseCount('notification_logs', 0);
    }

    public function test_classic_demo_simulator_remains_independent_from_drill_lifecycle(): void
    {
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-CLASSIC-DEMO',
            'location' => 'Demo Lab',
            'smoke_threshold' => 400,
            'temperature_threshold' => 40,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);

        Livewire::test('admin.demo-simulator')
            ->set('nodeId', $node->id)
            ->call('run', 'temperature');

        $this->assertDatabaseCount('safety_drills', 0);
        $this->assertDatabaseHas('alert_events', [
            'node_id' => $node->id,
            'alert_type' => 'High Temperature',
            'source' => 'simulation',
        ]);
    }

    public function test_demo_fire_snapshots_only_assets_in_the_triggering_sensor_zone(): void
    {
        $area = Area::query()->create(['code' => 'LAB-01', 'name' => 'Main Laboratory', 'area_type' => 'Laboratory']);
        $plan = $area->floorPlans()->create(['name' => 'Main Plan', 'location' => $area->name, 'scan_source' => 'manual']);
        $triggerZone = $plan->zones()->create(['name' => 'Workbench', 'polygon' => [[.1, .1], [.4, .1], [.3, .4]]]);
        $otherZone = $plan->zones()->create(['name' => 'Storage', 'polygon' => [[.6, .1], [.9, .1], [.8, .4]]]);
        $node = SensorNode::query()->create([
            'area_id' => $area->id, 'floor_plan_zone_id' => $triggerZone->id,
            'node_code' => 'NODE-ZONED', 'location' => $area->name, 'smoke_threshold' => 400,
            'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active',
        ]);
        foreach ([['Inside Asset', $triggerZone->id], ['Other Asset', $otherZone->id]] as [$name, $zoneId]) {
            Asset::query()->create(['node_id' => $node->id, 'area_id' => $area->id, 'floor_plan_zone_id' => $zoneId, 'asset_name' => $name, 'asset_type' => 'Equipment', 'location' => $area->name, 'estimated_value' => 100, 'asset_status' => 'Active']);
        }

        Livewire::test('admin.demo-simulator')->set('nodeId', $node->id)->call('run', 'flame');

        $alert = AlertEvent::query()->sole();
        $this->assertSame(['Inside Asset'], $alert->assetSnapshots()->pluck('asset_name')->all());
    }
}
