<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Asset;
use App\Models\FloorPlan;
use App\Models\SensorNode;
use App\Services\BuildingRoomBackfill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BuildingRoomMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_preserves_room_ids_assets_sensors_and_value(): void
    {
        $room = Area::query()->create([
            'code' => 'ROOM-01',
            'name' => 'Main Laboratory',
            'area_type' => 'Laboratory',
            'building' => 'Science Block',
            'room_code' => 'LAB-01',
            'status' => 'Active',
        ]);
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-001',
            'location' => 'Main Laboratory',
            'smoke_threshold' => 400,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
            'area_id' => $room->id,
        ]);
        Asset::query()->create([
            'node_id' => $node->id,
            'area_id' => $room->id,
            'asset_name' => 'Centrifuge 5810',
            'asset_type' => 'Lab Equipment',
            'location' => 'Main Laboratory',
            'estimated_value' => 8500,
            'asset_status' => 'Active',
        ]);
        $plan = FloorPlan::query()->create([
            'area_id' => $room->id,
            'name' => 'Science Block Plan',
            'location' => 'Science Block',
            'scan_source' => 'manual',
        ]);
        $zone = $plan->zones()->create([
            'name' => 'Main Laboratory',
            'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.5]],
        ]);

        $beforeRoomId = $room->id;
        $beforeAssetIds = Asset::query()->pluck('id')->all();
        $beforeSensorIds = SensorNode::query()->pluck('id')->all();
        $beforeValue = (float) Asset::query()->sum('estimated_value');

        Area::query()->update(['building_id' => null]);
        FloorPlan::query()->update(['building_id' => null]);
        app(BuildingRoomBackfill::class)->run();

        $this->assertTrue(Schema::hasColumns('areas', ['building_id']));
        $this->assertTrue(Schema::hasColumns('floor_plans', ['building_id', 'floor_label']));
        $this->assertTrue(Schema::hasColumns('floor_plan_zones', ['area_id']));
        $this->assertSame($beforeRoomId, $room->fresh()->id);
        $this->assertSame($beforeAssetIds, Asset::query()->pluck('id')->all());
        $this->assertSame($beforeSensorIds, SensorNode::query()->pluck('id')->all());
        $this->assertSame($beforeValue, (float) Asset::query()->sum('estimated_value'));
        $this->assertDatabaseHas('buildings', ['name' => 'Science Block']);
        $this->assertNotNull($room->fresh()->building_id);
        $this->assertSame($room->fresh()->building_id, $plan->fresh()->building_id);
        $this->assertSame($room->id, $zone->fresh()->area_id);
    }

    public function test_blank_legacy_building_uses_a_deterministic_fallback(): void
    {
        $room = Area::query()->create([
            'code' => 'ROOM-X',
            'name' => 'Legacy Room',
            'area_type' => 'Other',
            'building' => '',
            'building_id' => null,
            'status' => 'Active',
        ]);

        app(BuildingRoomBackfill::class)->run();

        $building = $room->fresh()->building()->firstOrFail();

        $this->assertSame('BLD-UNASSIGNED', $building->code);
        $this->assertSame('Unassigned Building', $building->name);
    }
}
