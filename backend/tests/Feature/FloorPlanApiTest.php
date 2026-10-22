<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Asset;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FloorPlanApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_floor_plan_belongs_to_a_building_and_rejects_a_room_from_another_building(): void
    {
        Sanctum::actingAs($this->manager());
        $science = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $engineering = Building::query()->create(['code' => 'BLD-ENG', 'name' => 'Engineering Block']);
        $otherRoom = Area::query()->create([
            'building_id' => $engineering->id,
            'code' => 'ROOM-E01',
            'name' => 'Engineering Laboratory',
            'area_type' => 'Laboratory',
            'room_code' => 'E01',
        ]);

        $response = $this->postJson('/api/floor-plans', [
            'building_id' => $science->id,
            'name' => 'Science Block Ground Floor',
            'floor_label' => 'Ground',
            'scan_source' => 'manual',
        ])->assertCreated()
            ->assertJsonPath('building.id', $science->id)
            ->assertJsonPath('floor_label', 'Ground')
            ->assertJsonPath('area_id', null);

        $this->postJson('/api/floor-plans/'.$response->json('id').'/zones', [
            'area_id' => $otherRoom->id,
            'name' => 'Wrong Building Room',
            'polygon' => [[0.1, 0.1], [0.8, 0.1], [0.5, 0.8]],
        ])->assertUnprocessable()->assertJsonValidationErrors('area_id');
    }

    public function test_floor_plan_uses_controlled_area_manual_source_and_lifecycle(): void
    {
        Sanctum::actingAs($this->manager());
        $area = Area::query()->create(['code' => 'LAB-01', 'name' => 'Main Laboratory', 'area_type' => 'Laboratory']);

        $this->postJson('/api/floor-plans', [
            'area_id' => $area->id,
            'name' => 'Main Plan',
            'scan_source' => 'camera',
            'status' => 'Published',
        ])->assertUnprocessable()->assertJsonValidationErrors('scan_source');

        $this->postJson('/api/floor-plans', [
            'area_id' => $area->id,
            'name' => 'Main Plan',
            'scan_source' => 'manual',
            'status' => 'Ready',
            'image' => UploadedFile::fake()->create('main.png', 20, 'image/png'),
        ])->assertCreated()
            ->assertJsonPath('area_id', $area->id)
            ->assertJsonPath('location', 'Main Laboratory')
            ->assertJsonPath('status', 'Draft');
    }

    public function test_legacy_zone_creation_defaults_to_operational_when_type_is_omitted(): void
    {
        Sanctum::actingAs($this->manager());
        $area = Area::query()->create(['code' => 'LAB-LEGACY', 'name' => 'Legacy Laboratory', 'area_type' => 'Laboratory']);
        $plan = $area->floorPlans()->create(['name' => 'Legacy Plan', 'location' => $area->name, 'scan_source' => 'manual']);

        $this->postJson("/api/floor-plans/{$plan->id}/zones", [
            'name' => 'Legacy Zone',
            'polygon' => [[0, 0], [1, 0], [1, 1]],
        ])->assertCreated()
            ->assertJsonPath('zone_type', FloorPlanZone::TYPE_OPERATIONAL);
    }

    public function test_replacing_plan_image_requires_confirmation_deletes_old_file_and_is_audited(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->manager());
        $area = Area::query()->create(['code' => 'LAB-01', 'name' => 'Main Laboratory', 'area_type' => 'Laboratory']);
        Storage::disk('public')->put('floor-plans/old.png', 'old');
        $plan = $area->floorPlans()->create(['name' => 'Main Plan', 'location' => $area->name, 'image_path' => 'floor-plans/old.png', 'scan_source' => 'manual', 'status' => 'Ready']);
        $zone = $plan->zones()->create(['name' => 'Bench', 'zone_type' => FloorPlanZone::TYPE_OPERATIONAL, 'polygon' => [[.1, .1], [.8, .1], [.5, .8]]]);
        $node = SensorNode::query()->create([
            'area_id' => $area->id, 'floor_plan_zone_id' => $zone->id, 'map_x' => .3, 'map_y' => .3,
            'node_code' => 'NODE-REPLACE', 'location' => $area->name, 'smoke_threshold' => 450,
            'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active',
        ]);
        $asset = Asset::query()->create([
            'node_id' => $node->id, 'area_id' => $area->id, 'floor_plan_zone_id' => $zone->id,
            'map_x' => .4, 'map_y' => .4, 'asset_name' => 'Scope', 'asset_type' => 'Equipment',
            'location' => $area->name, 'asset_status' => 'Active',
        ]);

        $this->putJson("/api/floor-plans/{$plan->id}", [
            'image' => UploadedFile::fake()->create('new.png', 20, 'image/png'),
        ])->assertUnprocessable()->assertJsonValidationErrors('confirm_image_replacement');

        $response = $this->putJson("/api/floor-plans/{$plan->id}", [
            'image' => UploadedFile::fake()->create('new.png', 20, 'image/png'),
            'confirm_image_replacement' => true,
        ])->assertOk();

        Storage::disk('public')->assertMissing('floor-plans/old.png');
        Storage::disk('public')->assertExists($response->json('image_path'));
        $this->assertNull($node->fresh()->floor_plan_zone_id);
        $this->assertNull($node->fresh()->map_x);
        $this->assertNull($asset->fresh()->floor_plan_zone_id);
        $this->assertNull($asset->fresh()->map_y);
        $this->assertSame('Draft', $plan->fresh()->status);
        $this->assertDatabaseHas('activity_logs', ['action' => 'floor_plan.updated']);
    }

    public function test_replacing_a_building_plan_image_clears_positions_for_every_mapped_room(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->manager());
        $building = Building::query()->create(['code' => 'BLD-REPLACE', 'name' => 'Replacement Block']);
        $first = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-R01', 'name' => 'Room R01', 'area_type' => 'Laboratory']);
        $second = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-R02', 'name' => 'Room R02', 'area_type' => 'Laboratory']);
        Storage::disk('public')->put('floor-plans/building-old.png', 'old');
        $plan = FloorPlan::query()->create([
            'building_id' => $building->id,
            'area_id' => null,
            'name' => 'Building Ground Floor',
            'location' => $building->name,
            'image_path' => 'floor-plans/building-old.png',
            'scan_source' => 'manual',
            'status' => 'Ready',
        ]);
        $firstZone = $plan->zones()->create(['area_id' => $first->id, 'name' => 'R01', 'polygon' => [[.1, .1], [.4, .1], [.4, .4]]]);
        $secondZone = $plan->zones()->create(['area_id' => $second->id, 'name' => 'R02', 'polygon' => [[.6, .1], [.9, .1], [.9, .4]]]);
        $firstNode = SensorNode::query()->create([
            'area_id' => $first->id, 'floor_plan_zone_id' => $firstZone->id, 'map_x' => .2, 'map_y' => .2,
            'node_code' => 'NODE-R01', 'location' => $first->name, 'smoke_threshold' => 450,
            'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active',
        ]);
        $secondNode = SensorNode::query()->create([
            'area_id' => $second->id, 'floor_plan_zone_id' => $secondZone->id, 'map_x' => .7, 'map_y' => .2,
            'node_code' => 'NODE-R02', 'location' => $second->name, 'smoke_threshold' => 450,
            'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active',
        ]);
        $asset = Asset::query()->create([
            'node_id' => $firstNode->id, 'area_id' => $first->id, 'floor_plan_zone_id' => $firstZone->id,
            'map_x' => .25, 'map_y' => .25, 'asset_name' => 'R01 Asset', 'asset_type' => 'Equipment',
            'location' => $first->name, 'asset_status' => 'Active',
        ]);

        $this->putJson("/api/floor-plans/{$plan->id}", [
            'image' => UploadedFile::fake()->create('building-new.png', 20, 'image/png'),
            'confirm_image_replacement' => true,
        ])->assertOk();

        $this->assertNull($firstNode->fresh()->floor_plan_zone_id);
        $this->assertNull($secondNode->fresh()->map_x);
        $this->assertNull($asset->fresh()->map_y);
        $this->assertSame('Draft', $plan->fresh()->status);
    }

    public function test_zone_rejects_invalid_normalized_polygon_and_cross_area_sensor(): void
    {
        Sanctum::actingAs($this->manager());
        $first = Area::query()->create(['code' => 'LAB-01', 'name' => 'Main Laboratory', 'area_type' => 'Laboratory']);
        $second = Area::query()->create(['code' => 'LAB-02', 'name' => 'Chemistry Laboratory', 'area_type' => 'Laboratory']);
        $plan = $first->floorPlans()->create(['name' => 'Main Plan', 'location' => $first->name, 'scan_source' => 'manual']);
        $sensor = SensorNode::query()->create([
            'area_id' => $second->id, 'node_code' => 'NODE-02', 'location' => $second->name,
            'smoke_threshold' => 450, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active',
        ]);

        $this->postJson("/api/floor-plans/{$plan->id}/zones", [
            'name' => 'Invalid Zone',
            'zone_type' => 'Camera Generated',
            'polygon' => [[0.1, 0.1], [1.2, 0.1], [0.5, 0.5]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['zone_type', 'polygon.1.0']);

        $this->postJson("/api/floor-plans/{$plan->id}/zones", [
            'name' => 'Cross Area Zone',
            'sensor_node_id' => $sensor->id,
            'zone_type' => FloorPlanZone::TYPE_HAZARD,
            'baseline_risk_level' => 'High',
            'polygon' => [[0.1, 0.1], [0.8, 0.1], [0.5, 0.8]],
        ])->assertUnprocessable()->assertJsonValidationErrors('sensor_node_id');
    }

    public function test_plan_cannot_publish_without_image_and_zone_or_move_existing_zones_to_another_area(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->manager());
        $first = Area::query()->create(['code' => 'LAB-01', 'name' => 'Main Laboratory', 'area_type' => 'Laboratory']);
        $second = Area::query()->create(['code' => 'LAB-02', 'name' => 'Second Laboratory', 'area_type' => 'Laboratory']);
        $plan = $first->floorPlans()->create(['name' => 'Main Plan', 'location' => $first->name, 'scan_source' => 'manual', 'status' => 'Draft']);

        $this->putJson("/api/floor-plans/{$plan->id}", ['status' => 'Published'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');

        Storage::disk('public')->put('floor-plans/main.png', 'plan');
        $plan->update(['image_path' => 'floor-plans/main.png', 'status' => 'Ready']);
        $zone = $plan->zones()->create(['name' => 'Bench', 'zone_type' => FloorPlanZone::TYPE_OPERATIONAL, 'polygon' => [[.1, .1], [.8, .1], [.5, .8]]]);
        $plan->zones()->create(['name' => 'Exit', 'zone_type' => FloorPlanZone::TYPE_EXIT, 'polygon' => [[.1, .82], [.8, .82], [.5, .98]]]);
        SensorNode::query()->create([
            'area_id' => $first->id, 'floor_plan_zone_id' => $zone->id, 'map_x' => .4, 'map_y' => .4,
            'node_code' => 'NODE-PUBLISH', 'location' => $first->name, 'smoke_threshold' => 450,
            'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active',
        ]);

        $this->putJson("/api/floor-plans/{$plan->id}", ['area_id' => $second->id])
            ->assertUnprocessable()->assertJsonValidationErrors('area_id');
        $this->putJson("/api/floor-plans/{$plan->id}", ['status' => 'Published'])
            ->assertOk()->assertJsonPath('status', 'Published');
    }

    private function manager(): User
    {
        $permission = Permission::query()->firstOrCreate(['name' => 'settings.manage'], ['description' => 'Manage settings']);
        $role = Role::query()->create(['role_name' => 'Super Admin', 'is_super_admin' => true]);
        $role->permissions()->attach($permission);

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
