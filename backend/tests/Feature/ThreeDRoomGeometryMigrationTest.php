<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanFeature;
use App\Models\FloorPlanZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ThreeDRoomGeometryMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_room_geometry_defaults_and_feature_relationships_are_available(): void
    {
        $this->assertTrue(Schema::hasColumn('areas', 'ceiling_height_m'));
        $this->assertTrue(Schema::hasColumn('floor_plan_zones', 'geometry_role'));
        $this->assertTrue(Schema::hasColumns('floor_plan_features', [
            'floor_plan_id', 'area_id', 'feature_type', 'label', 'map_x', 'map_y', 'rotation_deg',
        ]));

        $building = Building::query()->create(['code' => 'BLD-3D', 'name' => '3D Science Block']);
        $room = Area::query()->create([
            'building_id' => $building->id,
            'code' => 'ROOM-3D',
            'room_code' => '3D',
            'name' => '3D Laboratory',
            'area_type' => 'Laboratory',
        ]);
        $plan = FloorPlan::query()->create([
            'building_id' => $building->id,
            'name' => '3D Ground Floor',
            'location' => $building->name,
            'scan_source' => 'manual',
        ]);
        $zone = $plan->zones()->create([
            'area_id' => $room->id,
            'name' => 'Hazard Workbench',
            'zone_type' => FloorPlanZone::TYPE_HAZARD,
            'polygon' => [[0.1, 0.1], [0.4, 0.1], [0.4, 0.4]],
        ]);
        $feature = FloorPlanFeature::query()->create([
            'floor_plan_id' => $plan->id,
            'area_id' => $room->id,
            'feature_type' => FloorPlanFeature::TYPE_EMERGENCY_EXIT,
            'label' => 'East emergency exit',
            'map_x' => 0.85,
            'map_y' => 0.9,
            'rotation_deg' => 90,
        ]);

        $this->assertSame(3.2, (float) $room->fresh()->ceiling_height_m);
        $this->assertSame(FloorPlanZone::ROLE_INTERNAL_ZONE, $zone->fresh()->geometry_role);
        $this->assertTrue($feature->floorPlan->is($plan));
        $this->assertTrue($feature->room->is($room));
        $this->assertTrue($plan->features->first()->is($feature));
        $this->assertSame(0.85, (float) $feature->map_x);
        $this->assertSame(90.0, (float) $feature->rotation_deg);
    }
}
