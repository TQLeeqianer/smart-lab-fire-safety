<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\FloorPlanFeature;
use App\Models\FloorPlanZone;
use App\Services\RoomThreeDSceneService;
use Database\Seeders\SmartFloorPlanThreeDDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SmartFloorPlanThreeDDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_builds_two_idempotent_3d_rooms_with_assets_sensors_and_features(): void
    {
        $this->seed();
        $this->seed(SmartFloorPlanThreeDDemoSeeder::class);
        $counts = [
            'zones' => DB::table('floor_plan_zones')->count(),
            'features' => DB::table('floor_plan_features')->count(),
            'assets' => DB::table('assets')->count(),
            'sensors' => DB::table('sensor_nodes')->count(),
        ];
        $this->seed(SmartFloorPlanThreeDDemoSeeder::class);
        $this->assertSame($counts, [
            'zones' => DB::table('floor_plan_zones')->count(),
            'features' => DB::table('floor_plan_features')->count(),
            'assets' => DB::table('assets')->count(),
            'sensors' => DB::table('sensor_nodes')->count(),
        ]);

        $building = Building::query()->where('code', 'BLD-SCI')->firstOrFail();
        $plan = $building->floorPlans()->where('floor_label', 'Ground')->where('status', 'Published')->firstOrFail();
        $rooms = $building->rooms()->whereIn('room_code', ['R01', 'R02'])->orderBy('room_code')->get();
        $this->assertCount(2, $rooms);
        $this->assertSame(2, $plan->zones()->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)->whereIn('area_id', $rooms->modelKeys())->count());
        $this->assertSame(2, $plan->features()->where('feature_type', FloorPlanFeature::TYPE_DOOR)->count());
        $this->assertSame(1, $plan->features()->where('feature_type', FloorPlanFeature::TYPE_EMERGENCY_EXIT)->count());

        foreach ($rooms as $room) {
            $scene = app(RoomThreeDSceneService::class)->build($room, $plan);
            $this->assertNotEmpty($scene['boundary']['polygon']);
            $this->assertNotEmpty($scene['assets']);
            $this->assertNotEmpty($scene['sensors']);
            $this->assertNotEmpty($scene['features']);
        }
    }
}
