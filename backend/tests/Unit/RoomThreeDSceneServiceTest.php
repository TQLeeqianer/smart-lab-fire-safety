<?php

namespace Tests\Unit;

use App\Models\AlertAssetSnapshot;
use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanFeature;
use App\Models\FloorPlanZone;
use App\Models\SensorNode;
use App\Services\RoomThreeDSceneService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoomThreeDSceneServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_scene_uses_only_room_boundary_for_walls_and_normalizes_room_entities(): void
    {
        [$room, $plan, $boundary, $node, $asset] = $this->sceneRecords();
        $hazard = $plan->zones()->create([
            'area_id' => $room->id,
            'name' => 'Chemical Bench',
            'zone_type' => FloorPlanZone::TYPE_HAZARD,
            'geometry_role' => FloorPlanZone::ROLE_INTERNAL_ZONE,
            'polygon' => [[0.2, 0.2], [0.3, 0.2], [0.3, 0.4], [0.2, 0.4]],
        ]);
        $feature = $plan->features()->create([
            'area_id' => $room->id,
            'feature_type' => FloorPlanFeature::TYPE_EMERGENCY_EXIT,
            'label' => 'Exit A',
            'map_x' => 0.5,
            'map_y' => 0.4,
            'rotation_deg' => 90,
        ]);

        $scene = app(RoomThreeDSceneService::class)->build($room, $plan);

        $this->assertSame($room->id, $scene['room']['id']);
        $this->assertSame(3.2, $scene['room']['ceilingHeight']);
        $this->assertSame($boundary->id, $scene['boundary']['id']);
        // A 0.4 x 0.6 room keeps its 2:3 proportions and is centred in the unit square.
        $this->assertSame([[0.1667, 0.0], [0.8333, 0.0], [0.8333, 1.0], [0.1667, 1.0]], $scene['boundary']['polygon']);
        $this->assertSame([0.6667, 1.0], $scene['boundary']['extent']);
        $this->assertSame($hazard->id, $scene['internalZones'][0]['id']);
        $this->assertSame([0.3333, 0.5], $scene['assets'][0]['position']);
        $this->assertSame([0.5, 0.5], $scene['sensors'][0]['position']);
        $this->assertSame($feature->id, $scene['features'][0]['id']);
        $this->assertSame([0.8333, 0.5], $scene['features'][0]['position']);
        $this->assertSame($asset->id, $scene['assets'][0]['id']);
        $this->assertSame('Chemical', $scene['assets'][0]['category']);
        $this->assertSame('High', $scene['assets'][0]['risk']);
        $this->assertSame(['shape' => 'drum', 'color' => '#2F6FD6', 'photoUrl' => null], $scene['assets'][0]['appearance']);
        $this->assertSame($node->id, $scene['sensors'][0]['id']);
        $this->assertTrue($scene['sensors'][0]['online']);

        $node->update(['health_status' => 'Offline']);
        $this->assertFalse(app(RoomThreeDSceneService::class)->build($room, $plan)['sensors'][0]['online']);
    }

    public function test_sensors_carry_how_fast_the_temperature_is_climbing(): void
    {
        [$room, $plan, , $node] = $this->sceneRecords();
        $this->assertNull(app(RoomThreeDSceneService::class)->build($room, $plan)['sensors'][0]['risePerMinute']);

        $reading = fn (int $secondsAgo, float $temperature) => $node->readings()->create([
            'temperature' => $temperature, 'humidity' => 60, 'smoke_level' => 100, 'flame_detected' => false,
            'recorded_at' => now()->subSeconds($secondsAgo), 'source' => 'device',
        ]);
        $reading(300, 20);
        $reading(40, 30);
        $reading(30, 31);
        $reading(0, 40);

        // Steepest climb in the last minute: 9 degrees over 30 seconds. The reading 5 minutes ago is too old to count.
        $this->assertSame(18.0, app(RoomThreeDSceneService::class)->build($room, $plan)['sensors'][0]['risePerMinute']);
    }

    public function test_scene_includes_active_alert_and_snapshot_affected_asset_ids(): void
    {
        [$room, $plan, , $node, $asset] = $this->sceneRecords();
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'Fire',
            'severity_level' => 'Critical',
            'alert_status' => 'New',
            'source' => 'simulator',
            'triggered_at' => now(),
        ]);
        $snapshot = new AlertAssetSnapshot([
            'asset_id' => $asset->id,
            'asset_name' => $asset->asset_name,
            'asset_type' => $asset->asset_type,
            'location' => $asset->location,
            'asset_status' => $asset->asset_status,
        ]);
        $alert->assetSnapshots()->save($snapshot);

        $scene = app(RoomThreeDSceneService::class)->build($room, $plan);

        $this->assertSame($alert->id, $scene['activeAlert']['id']);
        $this->assertSame(['headline', 'use', 'avoid'], array_keys($scene['fireAdvice']));
        $this->assertSame('Critical', $scene['activeAlert']['severity']);
        $this->assertSame([$asset->id], $scene['affectedAssetIds']);
    }

    private function sceneRecords(): array
    {
        $building = Building::query()->create(['code' => 'BLD-3D', 'name' => '3D Block']);
        $room = Area::query()->create([
            'building_id' => $building->id,
            'code' => 'ROOM-3D',
            'room_code' => 'R01',
            'name' => 'Chemical Room',
            'area_type' => 'Laboratory',
            'ceiling_height_m' => 3.2,
        ]);
        $plan = FloorPlan::query()->create([
            'building_id' => $building->id,
            'name' => 'Ground Floor',
            'location' => $building->name,
            'status' => 'Published',
        ]);
        $boundary = $plan->zones()->create([
            'area_id' => $room->id,
            'name' => $room->name,
            'zone_type' => FloorPlanZone::TYPE_OPERATIONAL,
            'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY,
            'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.7], [0.1, 0.7]],
        ]);
        $node = SensorNode::query()->create([
            'area_id' => $room->id,
            'floor_plan_zone_id' => $boundary->id,
            'map_x' => 0.3,
            'map_y' => 0.4,
            'node_code' => 'NODE-3D',
            'location' => $room->name,
            'smoke_threshold' => 400,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);
        $assetType = AssetType::query()->create(['name' => 'Flammable Chemical', 'category' => 'Chemical', 'default_risk_level' => 'High']);
        $asset = Asset::query()->create([
            'node_id' => $node->id,
            'area_id' => $room->id,
            'asset_type_id' => $assetType->id,
            'floor_plan_zone_id' => $boundary->id,
            'map_x' => 0.2,
            'map_y' => 0.4,
            'asset_name' => 'Acetone Stock',
            'asset_type' => 'Flammable Chemical',
            'location' => $room->name,
            'asset_status' => 'Active',
        ]);

        return [$room, $plan, $boundary, $node, $asset];
    }
}
