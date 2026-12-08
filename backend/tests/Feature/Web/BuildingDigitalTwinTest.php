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

        $this->get(route('admin.buildings.twin', $science))->assertOk()->assertSee('Click a room on the plan');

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

    public function test_building_twin_uses_graphite_copper_toolbar_controls(): void
    {
        $manager = $this->manager();
        $this->actingAs($manager);
        [$building] = $this->buildingWithMappedRoom();

        Livewire::test('admin.building-digital-twin', ['building' => $building])
            ->assertSeeHtml('class="building-twin-area-picker"')
            ->assertSeeHtml('class="building-twin-modes"')
            ->assertSeeHtml('role="tablist"')
            ->assertSeeHtml('aria-selected="true"');
    }

    public function test_read_only_users_only_see_published_floor_plans_while_managers_can_preview_drafts(): void
    {
        $building = Building::query()->create(['code' => 'BLD-VISIBILITY', 'name' => 'Visibility Block']);
        FloorPlan::query()->create([
            'building_id' => $building->id,
            'name' => 'Published Ground Floor',
            'location' => $building->name,
            'scan_source' => 'manual',
            'status' => 'Published',
        ]);
        FloorPlan::query()->create([
            'building_id' => $building->id,
            'name' => 'Draft First Floor',
            'location' => $building->name,
            'scan_source' => 'manual',
            'status' => 'Draft',
        ]);

        Livewire::actingAs($this->viewer())
            ->test('admin.building-digital-twin', ['building' => $building])
            ->assertSee('Published Ground Floor')
            ->assertDontSee('Draft First Floor');

        Livewire::actingAs($this->manager())
            ->test('admin.building-digital-twin', ['building' => $building])
            ->assertSee('Published Ground Floor')
            ->assertSee('Draft First Floor');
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

    public function test_room_boundary_controls_3d_entry_and_edit_actions_are_manager_only(): void
    {
        [$building, $room, , $plan, $zone] = $this->buildingWithMappedRoom();
        $zone->update(['geometry_role' => FloorPlanZone::ROLE_INTERNAL_ZONE, 'zone_type' => FloorPlanZone::TYPE_HAZARD]);
        $manager = $this->manager();
        $viewer = $this->viewer();

        Livewire::actingAs($manager)
            ->test('admin.building-digital-twin', ['building' => $building])
            ->call('selectRoom', $room->id)
            ->assertSee('Needs 3D setup')
            ->assertSee('Import Floor Plan')
            ->assertDontSee('Open room');

        $zone->update(['geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY, 'zone_type' => FloorPlanZone::TYPE_OPERATIONAL]);
        $plan->update(['status' => 'Published']);

        Livewire::actingAs($viewer)
            ->test('admin.building-digital-twin', ['building' => $building])
            ->call('selectRoom', $room->id)
            ->assertSee('3D Ready')
            ->assertSee('Open room')
            ->assertDontSee('Import Floor Plan');
    }

    /** @return array{Building, Area, Asset, FloorPlan, FloorPlanZone} */
    public function test_each_map_view_changes_what_the_rooms_show_and_setup_steps_link_to_their_page(): void
    {
        $this->actingAs($this->manager());
        [$science, $chemicalRoom] = $this->buildingWithMappedRoom();

        Livewire::test('admin.building-digital-twin', ['building' => $science])
            ->assertSee('red rooms have an open alert')
            ->call('setMode', 'assets')
            ->assertSee(' · 1 item')
            ->assertSeeHtml('has-equipment')
            ->call('setMode', 'risk')
            ->assertSee('/100')
            ->assertSeeHtml('is-risk-')
            ->assertSeeHtml('href="'.route('admin.buildings.twin', $science).'#assembly"');
    }

    private function buildingWithMappedRoom(): array
    {
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-C01', 'name' => 'Chemical Room', 'area_type' => 'Laboratory', 'room_code' => 'C01']);
        $type = AssetType::query()->create(['name' => 'Flammable Liquid', 'category' => 'Chemical', 'default_risk_level' => 'High']);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ground Floor', 'floor_label' => 'Ground', 'location' => $building->name, 'scan_source' => 'manual', 'status' => 'Ready']);
        $zone = $plan->zones()->create(['area_id' => $room->id, 'name' => 'Chemical Room', 'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY, 'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.5]]]);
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

    private function viewer(): User
    {
        $role = Role::query()->create(['role_name' => 'Twin Viewer']);
        foreach (['admin.access', 'dashboard.view'] as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
