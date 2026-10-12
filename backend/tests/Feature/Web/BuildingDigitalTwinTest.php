<?php

namespace Tests\Feature\Web;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class BuildingDigitalTwinTest extends TestCase
{
    use RefreshDatabase;

    public function test_building_twin_focuses_one_room_and_excludes_other_buildings(): void
    {
        $manager = $this->manager();
        $this->actingAs($manager);
        [$science, $chemicalRoom, $asset] = $this->buildingWithMappedRoom();
        $other = Building::query()->create(['code' => 'BLD-OTHER', 'name' => 'Other Block']);
        $otherRoom = Area::query()->create(['building_id' => $other->id, 'code' => 'ROOM-O01', 'name' => 'Other Room', 'area_type' => 'Laboratory', 'room_code' => 'O01']);
        $otherNode = $this->node('NODE-OTHER', $otherRoom);
        Asset::query()->create(['node_id' => $otherNode->id, 'area_id' => $otherRoom->id, 'asset_name' => 'Other Building Asset', 'asset_type' => 'Equipment', 'location' => $otherRoom->name, 'asset_status' => 'Active']);

        $this->get(route('admin.buildings.twin', $science))->assertOk()->assertSee('Building Digital Twin');

        Livewire::test('admin.building-digital-twin', ['building' => $science])
            ->call('selectRoom', $chemicalRoom->id)
            ->assertSet('selectedRoomId', $chemicalRoom->id)
            ->assertSeeHtml('data-asset-marker="'.$asset->id.'"')
            ->assertSeeHtml('data-sensor-marker="'.$asset->node_id.'"')
            ->call('selectAsset', $asset->id)
            ->assertSet('selectedAssetId', $asset->id)
            ->assertSeeHtml('data-selected-asset-marker="'.$asset->id.'"')
            ->assertSeeHtml('data-linked-sensor-marker="'.$asset->node_id.'"')
            ->assertSee($asset->asset_name)
            ->assertDontSee('Other Building Asset');
    }

    public function test_unmapped_rooms_are_listed_and_zone_deletion_keeps_room_and_asset(): void
    {
        $manager = $this->manager();
        $this->actingAs($manager);
        Sanctum::actingAs($manager);
        [$building, $room, $asset, $plan, $zone] = $this->buildingWithMappedRoom();
        $unmapped = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-U01', 'name' => 'Unmapped Store', 'area_type' => 'Storage', 'room_code' => 'U01']);

        Livewire::test('admin.building-digital-twin', ['building' => $building])
            ->assertSee('Not mapped')
            ->assertSee($unmapped->name);

        $this->deleteJson("/api/floor-plan-zones/{$zone->id}")->assertNoContent();
        $this->assertDatabaseHas('areas', ['id' => $room->id]);
        $this->assertDatabaseHas('assets', ['id' => $asset->id, 'area_id' => $room->id]);
        $this->assertNull($asset->fresh()->floor_plan_zone_id);
        $this->assertSame($building->id, $plan->building_id);
    }

    /** @return array{Building, Area, Asset, FloorPlan, FloorPlanZone} */
    private function buildingWithMappedRoom(): array
    {
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-C01', 'name' => 'Chemical Room', 'area_type' => 'Laboratory', 'room_code' => 'C01']);
        $type = AssetType::query()->create(['name' => 'Flammable Liquid', 'category' => 'Chemical', 'default_risk_level' => 'High']);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ground Floor', 'floor_label' => 'Ground', 'location' => $building->name, 'scan_source' => 'manual', 'status' => 'Ready']);
        $zone = $plan->zones()->create(['area_id' => $room->id, 'name' => 'Chemical Room', 'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.5]]]);
        $node = $this->node('NODE-CHEM', $room, $zone);
        $asset = Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_type_id' => $type->id, 'floor_plan_zone_id' => $zone->id, 'map_x' => .2, 'map_y' => .3, 'asset_name' => 'Acetone Stock', 'asset_type' => $type->name, 'location' => $room->name, 'estimated_value' => 120, 'asset_status' => 'Active']);

        return [$building, $room, $asset, $plan, $zone];
    }

    private function node(string $code, Area $room, ?FloorPlanZone $zone = null): SensorNode
    {
        return SensorNode::query()->create(['area_id' => $room->id, 'floor_plan_zone_id' => $zone?->id, 'map_x' => $zone ? .28 : null, 'map_y' => $zone ? .35 : null, 'node_code' => $code, 'location' => $room->name, 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active']);
    }

    private function manager(): User
    {
        $role = Role::query()->create(['role_name' => 'Twin Manager']);
        foreach (['admin.access', 'dashboard.view', 'settings.manage'] as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
