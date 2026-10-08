<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\SensorNode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AreaDigitalTwinDomainTest extends TestCase
{
    use RefreshDatabase;

    public function test_digital_twin_schema_and_relationships_are_available(): void
    {
        $this->assertTrue(Schema::hasColumns('areas', ['code', 'name', 'area_type', 'building', 'floor', 'room_code', 'status']));
        $this->assertTrue(Schema::hasColumns('asset_types', ['name', 'category', 'default_risk_level', 'is_active']));
        $this->assertTrue(Schema::hasColumns('floor_plans', ['area_id', 'status']));
        $this->assertTrue(Schema::hasColumns('floor_plan_zones', ['baseline_risk_level']));
        $this->assertTrue(Schema::hasColumns('assets', ['area_id', 'asset_type_id', 'floor_plan_zone_id', 'map_x', 'map_y']));
        $this->assertTrue(Schema::hasColumns('sensor_nodes', ['area_id', 'floor_plan_zone_id', 'map_x', 'map_y']));

        $area = Area::query()->create(['code' => 'LAB-01', 'name' => 'Main Laboratory', 'area_type' => 'Laboratory']);
        $type = AssetType::query()->create(['name' => 'Chemical', 'category' => 'Chemical', 'default_risk_level' => 'High']);
        $plan = $area->floorPlans()->create(['name' => 'Main Plan', 'location' => 'Block A', 'scan_source' => 'manual']);
        $zone = $plan->zones()->create(['name' => 'Chemical Workbench', 'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.5]]]);
        $node = SensorNode::query()->create($this->nodeAttributes($area->id, $zone->id));
        $asset = Asset::query()->create([
            'node_id' => $node->id,
            'area_id' => $area->id,
            'asset_type_id' => $type->id,
            'floor_plan_zone_id' => $zone->id,
            'asset_name' => 'Acetone Stock',
            'asset_type' => 'Chemical',
            'location' => 'Main Laboratory',
            'estimated_value' => 500,
            'asset_status' => 'Active',
            'map_x' => 0.3,
            'map_y' => 0.3,
        ]);

        $this->assertTrue($area->floorPlans->first()->is($plan));
        $this->assertTrue($asset->area->is($area));
        $this->assertTrue($asset->assetType->is($type));
        $this->assertTrue($asset->floorPlanZone->is($zone));
        $this->assertTrue($node->area->is($area));
    }

    /** @return array<string, mixed> */
    private function nodeAttributes(int $areaId, int $zoneId): array
    {
        return [
            'node_code' => 'NODE-TWIN', 'location' => 'Main Laboratory', 'smoke_threshold' => 400,
            'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active',
            'area_id' => $areaId, 'floor_plan_zone_id' => $zoneId, 'map_x' => 0.3, 'map_y' => 0.3,
        ];
    }
}
