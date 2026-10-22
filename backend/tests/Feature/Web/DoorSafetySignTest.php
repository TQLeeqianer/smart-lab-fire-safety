<?php

namespace Tests\Feature\Web;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanFeature;
use App\Models\FloorPlanZone;
use App\Models\MusterPoint;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\DoorSafetySign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DoorSafetySignTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_room_gets_its_nearest_exit_first(): void
    {
        [$building, $chemistry, $physics] = $this->building();

        $signs = app(DoorSafetySign::class)->for($building, 'http://192.168.1.20:8000')['signs']->keyBy(fn (array $sign) => $sign['room']->name);

        $this->assertSame(['Emergency Exit A', 'Emergency Exit B'], $signs['Chemistry Lab']['exits']->pluck('label')->all());
        $this->assertTrue($signs['Chemistry Lab']['exits']->first()['here']);
        $this->assertSame(['Emergency Exit B', 'Emergency Exit A'], $signs['Physics Lab']['exits']->pluck('label')->all());
        $this->assertSame([1, 2], $signs['Physics Lab']['exits']->pluck('rank')->all());
        $this->assertStringStartsWith('http://192.168.1.20:8000/', $signs['Physics Lab']['url']);
        // A room missing from the floor plan still gets a sign, without a map.
        $this->assertNull($signs['Store Room']['zone']);
        $this->assertTrue($signs['Store Room']['exits']->isEmpty());
    }

    public function test_the_sign_shows_the_exit_assembly_point_fire_advice_and_chemicals_to_keep_apart(): void
    {
        [$building, $chemistry] = $this->building();
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);

        $this->actingAs($admin)->get(route('admin.roll-call.safety-signs', [$building, 'room' => $chemistry->id]))
            ->assertOk()
            ->assertSeeInOrder(['IN CASE OF FIRE', 'Chemistry Lab', 'Leave by the nearest exit', 'Emergency Exit A', 'Go to the assembly point: Car park A'])
            ->assertSee('YOU ARE HERE')
            ->assertSee('Do not use water')
            ->assertSeeInOrder(['Keep these chemicals apart', 'Acetone', 'Potassium Permanganate'])
            ->assertSee('Scan when you go in and when you leave.')
            ->assertDontSee('Physics Lab');

        $this->actingAs($admin)->get(route('admin.roll-call.safety-signs', $building))
            ->assertOk()
            ->assertSeeInOrder(['Chemistry Lab', 'Physics Lab', 'Store Room'])
            ->assertSee('Nothing is recorded in this room yet');

        $this->actingAs($admin)->get(route('admin.roll-call'))->assertSee('Door safety signs');
    }

    public function test_guests_cannot_open_the_signs(): void
    {
        [$building] = $this->building();

        $this->get(route('admin.roll-call.safety-signs', $building))->assertRedirect();
    }

    /** @return array{0: Building, 1: Area, 2: Area} */
    private function building(): array
    {
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);
        $chemistry = Area::query()->create(['building_id' => $building->id, 'code' => 'CHEM', 'room_code' => 'R01', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        $physics = Area::query()->create(['building_id' => $building->id, 'code' => 'PHY', 'room_code' => 'R02', 'name' => 'Physics Lab', 'area_type' => 'Laboratory']);
        Area::query()->create(['building_id' => $building->id, 'code' => 'STO', 'room_code' => 'R03', 'name' => 'Store Room', 'area_type' => 'Storage']);
        MusterPoint::query()->create(['building_id' => $building->id, 'name' => 'Car park A']);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ground floor', 'floor_label' => 'Ground', 'location' => 'Science Block', 'status' => 'Published']);
        foreach ([[$chemistry, [[0.05, 0.1], [0.48, 0.1], [0.48, 0.7], [0.05, 0.7]]], [$physics, [[0.52, 0.1], [0.95, 0.1], [0.95, 0.7], [0.52, 0.7]]]] as [$room, $polygon]) {
            FloorPlanZone::query()->create(['floor_plan_id' => $plan->id, 'area_id' => $room->id, 'name' => $room->name, 'zone_type' => 'Operational', 'geometry_role' => 'RoomBoundary', 'baseline_risk_level' => 'Medium', 'polygon' => $polygon]);
        }
        FloorPlanFeature::query()->create(['floor_plan_id' => $plan->id, 'area_id' => $chemistry->id, 'feature_type' => 'emergency_exit', 'label' => 'Emergency Exit A', 'map_x' => 0.1, 'map_y' => 0.7]);
        FloorPlanFeature::query()->create(['floor_plan_id' => $plan->id, 'area_id' => $physics->id, 'feature_type' => 'emergency_exit', 'label' => 'Emergency Exit B', 'map_x' => 0.9, 'map_y' => 0.7]);

        $node = SensorNode::query()->create(['area_id' => $chemistry->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        $type = AssetType::query()->create(['name' => 'Lab Chemical', 'category' => 'Chemical', 'default_risk_level' => 'High']);
        foreach (['Acetone', 'Potassium Permanganate'] as $name) {
            Asset::query()->create(['node_id' => $node->id, 'area_id' => $chemistry->id, 'asset_type_id' => $type->id, 'asset_name' => $name, 'asset_type' => $type->name, 'location' => 'Bench', 'asset_status' => 'Active']);
        }

        return [$building, $chemistry, $physics];
    }
}
