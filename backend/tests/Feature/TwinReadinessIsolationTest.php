<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Asset;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\SensorNode;
use App\Services\TwinReadinessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TwinReadinessIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_plan_from_another_area_is_rejected_without_exposing_its_configuration(): void
    {
        $first = $this->area('FIRST');
        $second = $this->area('SECOND');
        $plan = $this->plan($second, 'SECOND');

        $result = app(TwinReadinessService::class)->evaluate($first, $plan);

        $this->assertFalse($result['is_ready']);
        $this->assertSame(['plan.area_mismatch'], array_column($result['checks'], 'code'));
        $this->assertNull($result['checks'][0]['entity_id']);
    }

    public function test_invalid_entities_in_another_area_do_not_block_a_ready_plan(): void
    {
        $first = $this->area('FIRST');
        $plan = $this->plan($first, 'FIRST');
        $zone = $plan->zones()->create([
            'name' => 'Operational Zone',
            'zone_type' => FloorPlanZone::TYPE_OPERATIONAL,
            'polygon' => [[0.1, 0.1], [0.4, 0.1], [0.4, 0.4]],
        ]);
        $plan->zones()->create([
            'name' => 'Exit',
            'zone_type' => FloorPlanZone::TYPE_EXIT,
            'polygon' => [[0.5, 0.5], [0.9, 0.5], [0.9, 0.9]],
        ]);
        $node = $this->node($first, $zone, 'FIRST', 'Active', 0.2, 0.2);
        $this->asset($first, $node, $zone, 'FIRST', 'Active', 0.3, 0.3);

        $second = $this->area('SECOND');
        $foreignNode = $this->node($second, null, 'SECOND', 'Active', null, null);
        $this->asset($second, $foreignNode, null, 'SECOND', 'Active', null, null);

        $result = app(TwinReadinessService::class)->evaluate($first, $plan);

        $this->assertTrue($result['is_ready']);
        $this->assertSame([], $result['checks']);
    }

    private function area(string $suffix): Area
    {
        return Area::query()->create([
            'code' => 'LAB-'.$suffix,
            'name' => 'Laboratory '.$suffix,
            'area_type' => 'Laboratory',
        ]);
    }

    private function plan(Area $area, string $suffix): FloorPlan
    {
        return FloorPlan::query()->create([
            'area_id' => $area->id,
            'name' => 'Plan '.$suffix,
            'location' => $area->name,
            'image_path' => 'floor-plans/'.$suffix.'.png',
            'scan_source' => 'manual',
        ]);
    }

    private function node(Area $area, ?FloorPlanZone $zone, string $suffix, string $status, ?float $x, ?float $y): SensorNode
    {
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

    private function asset(Area $area, SensorNode $node, ?FloorPlanZone $zone, string $suffix, string $status, ?float $x, ?float $y): Asset
    {
        return Asset::query()->create([
            'node_id' => $node->id,
            'area_id' => $area->id,
            'floor_plan_zone_id' => $zone?->id,
            'asset_name' => 'Asset '.$suffix,
            'asset_type' => 'Equipment',
            'location' => $area->name,
            'asset_status' => $status,
            'map_x' => $x,
            'map_y' => $y,
        ]);
    }
}
