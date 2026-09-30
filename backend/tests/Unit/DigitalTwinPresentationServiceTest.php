<?php

namespace Tests\Unit;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\FloorPlan;
use App\Models\SensorNode;
use App\Services\DigitalTwinPresentationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DigitalTwinPresentationServiceTest extends TestCase
{
    use RefreshDatabase;

    private Area $area;

    private FloorPlan $plan;

    private SensorNode $node;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-09-30 09:00:00');
        $this->area = Area::query()->create([
            'code' => 'LAB-01',
            'name' => 'Main Laboratory',
            'area_type' => 'Laboratory',
            'status' => 'Active',
        ]);
        $this->plan = $this->area->floorPlans()->create([
            'name' => 'Main Plan',
            'location' => 'Main Laboratory',
            'scan_source' => 'manual',
            'status' => 'Published',
        ]);
        $incidentZone = $this->plan->zones()->create([
            'name' => 'Chemical Workbench',
            'baseline_risk_level' => 'High',
            'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.5], [0.1, 0.5]],
        ]);
        $this->plan->zones()->create([
            'name' => 'Safety / Exit Area',
            'baseline_risk_level' => 'Low',
            'polygon' => [[0.7, 0.7], [0.9, 0.7], [0.9, 0.9], [0.7, 0.9]],
        ]);
        $this->node = SensorNode::query()->create([
            'area_id' => $this->area->id,
            'floor_plan_zone_id' => $incidentZone->id,
            'node_code' => 'NODE-001',
            'location' => 'Main Laboratory',
            'smoke_threshold' => 450,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'use_global_thresholds' => false,
            'node_status' => 'Active',
            'last_seen_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_temperature_at_warning_ratio_is_warning_but_threshold_value_is_not(): void
    {
        $this->reading(36.0, 100, false);
        $this->assertSame('warning', $this->presentation()['state']);

        $this->reading(45.0, 100, false);
        $this->assertSame('normal', $this->presentation()['state']);
    }

    public function test_missing_stale_or_disabled_threshold_data_never_becomes_warning(): void
    {
        $this->assertSame('normal', $this->presentation()['state']);

        $this->reading(40.0, 100, false, now()->subSeconds(61));
        $this->assertSame('normal', $this->presentation()['state']);

        $this->node->update(['temperature_threshold' => 0, 'smoke_threshold' => 0, 'last_seen_at' => now()]);
        $this->reading(40.0, 400, false);
        $this->assertSame('normal', $this->presentation()['state']);
    }

    public function test_flame_has_no_warning_state(): void
    {
        $this->reading(27.0, 120, true);

        $this->assertSame('normal', $this->presentation()['state']);
    }

    public function test_active_incident_drives_state_evidence_route_and_preview_lights(): void
    {
        $reading = $this->reading(60.0, 700, true);
        $alert = AlertEvent::query()->create([
            'node_id' => $this->node->id,
            'sensor_reading_id' => $reading->id,
            'threshold_snapshot' => ['temperature_threshold' => 45, 'smoke_threshold' => 450, 'flame_threshold' => true],
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'New',
            'source' => 'simulation',
            'triggered_at' => now(),
        ]);

        $presentation = $this->presentation();

        $this->assertSame('critical', $presentation['state']);
        $this->assertSame($alert->id, $presentation['incident_id']);
        $this->assertSame('simulation', $presentation['source']);
        $this->assertSame('available', $presentation['exit_guidance_status']);
        $this->assertSame('Configured exit guidance', $presentation['exit_guidance']['label']);
        $this->assertSame(['x' => 0.3, 'y' => 0.3], $presentation['exit_guidance']['from']);
        $this->assertSame(['x' => 0.8, 'y' => 0.8], $presentation['exit_guidance']['to']);
        $this->assertContains('flame', array_column($presentation['evidence'], 'metric'));
        $this->assertSame('critical', collect($presentation['physical_link']['zone_lights'])->firstWhere('zone_id', $this->node->floor_plan_zone_id)['state']);
    }

    public function test_acknowledged_and_recently_resolved_incidents_drive_response_states(): void
    {
        $reading = $this->reading(60.0, 700, true);
        $alert = AlertEvent::query()->create([
            'node_id' => $this->node->id,
            'sensor_reading_id' => $reading->id,
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'Acknowledged',
            'source' => 'physical',
            'triggered_at' => now()->subMinute(),
        ]);

        $this->assertSame('response', $this->presentation()['state']);

        $alert->update(['alert_status' => 'Resolved', 'resolved_at' => now()->subSeconds(119)]);
        $this->assertSame('resolved', $this->presentation()['state']);

        $alert->update(['resolved_at' => now()->subSeconds(121)]);
        $this->assertSame('normal', $this->presentation()['state']);
    }

    public function test_missing_incident_zone_or_exit_never_fabricates_guidance(): void
    {
        $reading = $this->reading(60.0, 700, true);
        AlertEvent::query()->create([
            'node_id' => $this->node->id,
            'sensor_reading_id' => $reading->id,
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        $this->node->update(['floor_plan_zone_id' => null]);
        $withoutIncidentZone = $this->presentation();
        $this->assertNull($withoutIncidentZone['exit_guidance']);
        $this->assertSame('no_incident_zone', $withoutIncidentZone['exit_guidance_status']);

        $this->node->update(['floor_plan_zone_id' => $this->plan->zones()->where('name', 'Chemical Workbench')->value('id')]);
        $this->plan->zones()->where('name', 'Safety / Exit Area')->delete();
        $withoutExit = $this->presentation();
        $this->assertNull($withoutExit['exit_guidance']);
        $this->assertSame('not_configured', $withoutExit['exit_guidance_status']);
    }

    private function reading(float $temperature, int $smoke, bool $flame, $recordedAt = null)
    {
        return $this->node->readings()->create([
            'temperature' => $temperature,
            'humidity' => 55,
            'smoke_level' => $smoke,
            'flame_detected' => $flame,
            'recorded_at' => $recordedAt ?? now(),
            'source' => 'simulation',
        ]);
    }

    /** @return array<string, mixed> */
    private function presentation(): array
    {
        return app(DigitalTwinPresentationService::class)->forArea($this->area, $this->plan);
    }
}
