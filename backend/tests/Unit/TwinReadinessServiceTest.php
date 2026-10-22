<?php

namespace Tests\Unit;

use App\Models\Area;
use App\Models\Asset;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\SensorNode;
use App\Services\TwinReadinessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TwinReadinessServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_complete_twin_is_ready(): void
    {
        [$area, $plan] = $this->readyTwin('READY');

        $this->assertSame([
            'is_ready' => true,
            'checks' => [],
        ], app(TwinReadinessService::class)->evaluate($area, $plan));
    }

    public function test_each_invalid_configuration_returns_a_stable_blocker_code(): void
    {
        $cases = [
            'missing image' => ['plan.image_missing', fn (FloorPlan $plan) => $plan->update(['image_path' => null])],
            'missing zones' => ['zone.none', fn (FloorPlan $plan) => $plan->zones()->delete()],
            'missing exit' => ['exit.missing', fn (FloorPlan $plan) => $plan->zones()->where('zone_type', FloorPlanZone::TYPE_EXIT)->delete()],
            'unzoned sensor' => ['sensor.zone_missing', fn (FloorPlan $plan, Area $area) => $area->sensorNodes()->where('node_status', 'Active')->update(['floor_plan_zone_id' => null])],
            'invalid sensor coordinates' => ['sensor.position_invalid', fn (FloorPlan $plan, Area $area) => $area->sensorNodes()->where('node_status', 'Active')->update(['map_x' => 1.2])],
            'monitored zone without sensor' => ['zone.sensor_missing', fn (FloorPlan $plan, Area $area) => $area->sensorNodes()->where('node_status', 'Active')->delete()],
            'unpositioned asset' => ['asset.zone_missing', fn (FloorPlan $plan, Area $area) => $area->assets()->where('asset_status', 'Active')->update(['floor_plan_zone_id' => null])],
            'invalid asset coordinates' => ['asset.position_invalid', fn (FloorPlan $plan, Area $area) => $area->assets()->where('asset_status', 'Active')->update(['map_y' => -0.1])],
            'polygon outside bounds' => ['zone.polygon_invalid', fn (FloorPlan $plan) => $plan->zones()->where('zone_type', FloorPlanZone::TYPE_OPERATIONAL)->update(['polygon' => json_encode([[0.1, 0.1], [1.2, 0.1], [0.4, 0.4]])])],
        ];

        foreach ($cases as $index => $case) {
            [$expectedCode, $mutate] = $case;
            [$area, $plan] = $this->readyTwin('CASE-'.$index);
            $mutate($plan, $area);

            $result = app(TwinReadinessService::class)->evaluate($area, $plan->fresh());
            $codes = array_column($result['checks'], 'code');

            $this->assertFalse($result['is_ready'], (string) $index);
            $this->assertContains($expectedCode, $codes, (string) $index);
            $this->assertContains(false, array_column($result['checks'], 'passed'), (string) $index);
        }
    }

    public function test_inactive_sensors_and_assets_do_not_block_readiness(): void
    {
        [$area, $plan, $zone, $node] = $this->readyTwin('INACTIVE');
        $this->createNode($area, null, 'INACTIVE-EXTRA', 'Inactive', null, null);
        Asset::query()->create([
            'node_id' => $node->id,
            'area_id' => $area->id,
            'floor_plan_zone_id' => null,
            'asset_name' => 'Retired Cabinet',
            'asset_type' => 'Storage',
            'location' => $area->name,
            'asset_status' => 'Inactive',
            'map_x' => null,
            'map_y' => null,
        ]);

        $result = app(TwinReadinessService::class)->evaluate($area, $plan);

        $this->assertTrue($result['is_ready']);
        $this->assertSame([], $result['checks']);
        $this->assertSame(FloorPlanZone::TYPE_OPERATIONAL, $zone->zone_type);
    }

    public function test_three_d_readiness_requires_room_boundary_not_internal_hazard_zone(): void
    {
        [$area, $plan, $zone] = $this->readyTwin('3D-ROLE');
        $zone->update(['geometry_role' => FloorPlanZone::ROLE_INTERNAL_ZONE, 'zone_type' => FloorPlanZone::TYPE_HAZARD]);

        $result = app(TwinReadinessService::class)->evaluateThreeDRoom($area, $plan);
        $this->assertFalse($result['is_ready']);
        $this->assertContains('room_boundary.missing', array_column($result['checks'], 'code'));

        $zone->update(['geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY]);
        $this->assertTrue(app(TwinReadinessService::class)->evaluateThreeDRoom($area, $plan)['is_ready']);
    }

    public function test_internal_overlay_does_not_require_a_second_sensor_when_room_boundary_is_monitored(): void
    {
        [$area, $plan, $boundary] = $this->readyTwin('OVERLAY');
        $boundary->update([
            'area_id' => $area->id,
            'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY,
        ]);
        $plan->zones()->create([
            'area_id' => $area->id,
            'name' => 'Affected Zone Visualization',
            'zone_type' => FloorPlanZone::TYPE_HAZARD,
            'geometry_role' => FloorPlanZone::ROLE_INTERNAL_ZONE,
            'polygon' => [[0.2, 0.2], [0.35, 0.2], [0.35, 0.35], [0.2, 0.35]],
        ]);

        $result = app(TwinReadinessService::class)->evaluate($area, $plan);

        $this->assertTrue($result['is_ready']);
        $this->assertNotContains('zone.sensor_missing', array_column($result['checks'], 'code'));
    }

    /** @return array{Area, FloorPlan, FloorPlanZone, SensorNode} */
    private function readyTwin(string $suffix): array
    {
        $area = Area::query()->create([
            'code' => 'LAB-'.$suffix,
            'name' => 'Main Laboratory '.$suffix,
            'area_type' => 'Laboratory',
        ]);
        $plan = FloorPlan::query()->create([
            'area_id' => $area->id,
            'name' => 'Main Plan '.$suffix,
            'location' => $area->name,
            'image_path' => 'floor-plans/'.$suffix.'.png',
            'scan_source' => 'manual',
        ]);
        $zone = $plan->zones()->create([
            'name' => 'Electronics Lab',
            'zone_type' => FloorPlanZone::TYPE_OPERATIONAL,
            'polygon' => [[0.1, 0.1], [0.45, 0.1], [0.45, 0.45], [0.1, 0.45]],
        ]);
        $plan->zones()->create([
            'name' => 'Emergency Exit',
            'zone_type' => FloorPlanZone::TYPE_EXIT,
            'polygon' => [[0.1, 0.7], [0.45, 0.7], [0.45, 0.9], [0.1, 0.9]],
        ]);
        $node = $this->createNode($area, $zone, $suffix, 'Active', 0.2, 0.2);
        Asset::query()->create([
            'node_id' => $node->id,
            'area_id' => $area->id,
            'floor_plan_zone_id' => $zone->id,
            'asset_name' => 'Server Rack '.$suffix,
            'asset_type' => 'IT Infrastructure',
            'location' => $area->name,
            'asset_status' => 'Active',
            'map_x' => 0.3,
            'map_y' => 0.3,
        ]);

        return [$area, $plan, $zone, $node];
    }

    private function createNode(
        Area $area,
        ?FloorPlanZone $zone,
        string $suffix,
        string $status,
        ?float $x,
        ?float $y,
    ): SensorNode {
        return SensorNode::query()->create([
            'area_id' => $area->id,
            'floor_plan_zone_id' => $zone?->id,
            'map_x' => $x,
            'map_y' => $y,
            'node_code' => 'NODE-'.$suffix,
            'location' => $area->name,
            'smoke_threshold' => 400,
            'temperature_threshold' => 40,
            'flame_threshold' => true,
            'node_status' => $status,
        ]);
    }
}
