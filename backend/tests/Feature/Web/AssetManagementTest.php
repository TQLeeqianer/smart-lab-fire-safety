<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AssetManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_administrator_can_create_an_asset_from_the_web_portal(): void
    {
        $role = Role::query()->create(['role_name' => 'System Administrator', 'description' => 'Admin']);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']));
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $node = SensorNode::query()->create(['node_code' => 'NODE-100', 'location' => 'Lab', 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active']);
        $area = Area::query()->create(['building_id' => $building->id, 'code' => 'LAB-01', 'name' => 'Main Laboratory', 'area_type' => 'Laboratory', 'status' => 'Active']);
        $type = AssetType::query()->create(['name' => 'Microscope', 'category' => 'Laboratory Equipment', 'default_risk_level' => 'Low', 'is_active' => true]);
        $node->update(['area_id' => $area->id]);

        Livewire::test('admin.assets')->set('buildingId', $building->id)->set('areaId', $area->id)->set('nodeId', $node->id)->set('assetName', 'Microscope')->set('assetCategory', 'Laboratory Equipment')->set('assetTypeId', $type->id)->set('estimatedValue', 8000)->set('assetStatus', 'Active')->call('save')->assertHasNoErrors()->assertSee('Microscope');

        $this->assertDatabaseHas('assets', ['asset_name' => 'Microscope', 'node_id' => $node->id, 'area_id' => $area->id, 'asset_type_id' => $type->id, 'asset_type' => 'Microscope', 'location' => 'Main Laboratory']);
    }

    public function test_the_asset_status_filter_limits_the_visible_inventory(): void
    {
        $role = Role::query()->create(['role_name' => 'System Administrator']);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']));
        $node = SensorNode::query()->create(['node_code' => 'NODE-101', 'location' => 'Lab', 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active']);
        $node->assets()->create(['asset_name' => 'Critical Cabinet', 'asset_type' => 'Storage', 'location' => 'Lab', 'estimated_value' => 5000, 'asset_status' => 'Active']);
        $safeNode = SensorNode::query()->create(['node_code' => 'NODE-102-SAFE', 'location' => 'Lab', 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active']);
        $safeNode->assets()->create(['asset_name' => 'Operational Microscope', 'asset_type' => 'Equipment', 'location' => 'Lab', 'estimated_value' => 3000, 'asset_status' => 'Active']);
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);

        Livewire::test('admin.assets')
            ->set('status', 'Critical')
            ->assertSee('Critical Cabinet')
            ->assertDontSee('Operational Microscope');
    }

    public function test_an_administrator_can_delete_an_asset_from_the_web_portal(): void
    {
        $role = Role::query()->create(['role_name' => 'System Administrator']);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']));
        $node = SensorNode::query()->create(['node_code' => 'NODE-102', 'location' => 'Lab', 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active']);
        $asset = $node->assets()->create(['asset_name' => 'Expired Reagent', 'asset_type' => 'Chemical', 'location' => 'Lab', 'estimated_value' => 100, 'asset_status' => 'Inactive']);

        Livewire::test('admin.assets')
            ->call('delete', $asset->id)
            ->assertHasNoErrors()
            ->assertDontSee('Expired Reagent')
            ->assertSee('Show removed (1)')
            ->set('showDeleted', true)
            ->assertSee('Restore Expired Reagent')
            ->call('restore', $asset->id)
            ->set('showDeleted', false)
            ->assertSee('Expired Reagent');

        $this->assertNotSoftDeleted('assets', ['id' => $asset->id]);
        $asset->delete();
        $this->assertSoftDeleted('assets', ['id' => $asset->id]);
    }

    public function test_assets_can_be_filtered_by_lab_and_category(): void
    {
        $role = Role::query()->create(['role_name' => 'System Administrator']);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']));
        $nodeA = SensorNode::query()->create(['node_code' => 'NODE-LAB-A', 'location' => 'Biology Lab', 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active']);
        $nodeB = SensorNode::query()->create(['node_code' => 'NODE-LAB-B', 'location' => 'Chemistry Lab', 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active']);
        $nodeA->assets()->create(['asset_name' => 'Biology Microscope', 'asset_type' => 'Equipment', 'location' => 'Biology Lab', 'estimated_value' => 4000, 'asset_status' => 'Active']);
        $nodeB->assets()->create(['asset_name' => 'Acetone Bottle', 'asset_type' => 'Chemical', 'location' => 'Chemistry Lab', 'estimated_value' => 100, 'asset_status' => 'Active']);

        Livewire::test('admin.assets')
            ->set('lab', 'Chemistry Lab')
            ->set('category', 'Chemical')
            ->assertSee('Acetone Bottle')
            ->assertDontSee('Biology Microscope')
            ->assertSee('Equipment list');
    }

    public function test_assets_are_filtered_by_building_room_and_related_type_category(): void
    {
        $role = Role::query()->create(['role_name' => 'System Administrator']);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']));
        $science = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $chemicalRoom = Area::query()->create(['building_id' => $science->id, 'code' => 'ROOM-CHEM', 'name' => 'Chemical Room', 'area_type' => 'Laboratory', 'room_code' => 'C01']);
        $equipmentRoom = Area::query()->create(['building_id' => $science->id, 'code' => 'ROOM-EQUIP', 'name' => 'Equipment Room', 'area_type' => 'Laboratory', 'room_code' => 'E01']);
        $chemicalType = AssetType::query()->create(['name' => 'Flammable Liquid', 'category' => 'Chemical', 'default_risk_level' => 'High']);
        $equipmentType = AssetType::query()->create(['name' => 'Centrifuge', 'category' => 'Laboratory Equipment', 'default_risk_level' => 'Medium']);
        $chemicalNode = $this->node('NODE-CHEM', $chemicalRoom);
        $equipmentNode = $this->node('NODE-EQUIP', $equipmentRoom);
        Asset::query()->create(['node_id' => $chemicalNode->id, 'area_id' => $chemicalRoom->id, 'asset_type_id' => $chemicalType->id, 'asset_name' => 'Acetone Stock', 'asset_type' => 'Equipment', 'location' => 'Legacy Location', 'estimated_value' => 120, 'asset_status' => 'Active']);
        Asset::query()->create(['node_id' => $equipmentNode->id, 'area_id' => $equipmentRoom->id, 'asset_type_id' => $equipmentType->id, 'asset_name' => 'Centrifuge 5810', 'asset_type' => 'Chemical', 'location' => 'Legacy Location', 'estimated_value' => 8500, 'asset_status' => 'Active']);

        Livewire::test('admin.assets')
            ->set('buildingId', $science->id)
            ->set('roomId', $chemicalRoom->id)
            ->set('category', 'Chemical')
            ->assertSee('Acetone Stock')
            ->assertDontSee('Centrifuge 5810')
            ->assertSee('Flammable Liquid');
    }

    public function test_asset_form_rejects_a_room_and_sensor_from_another_building(): void
    {
        $role = Role::query()->create(['role_name' => 'System Administrator']);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']));
        $science = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $engineering = Building::query()->create(['code' => 'BLD-ENG', 'name' => 'Engineering Block']);
        $scienceRoom = Area::query()->create(['building_id' => $science->id, 'code' => 'ROOM-SCI', 'name' => 'Science Room', 'area_type' => 'Laboratory', 'room_code' => 'S01']);
        $engineeringRoom = Area::query()->create(['building_id' => $engineering->id, 'code' => 'ROOM-ENG', 'name' => 'Engineering Room', 'area_type' => 'Laboratory', 'room_code' => 'E01']);
        $otherNode = $this->node('NODE-OTHER', $engineeringRoom);
        $type = AssetType::query()->create(['name' => 'Microscope', 'category' => 'Laboratory Equipment', 'default_risk_level' => 'Low']);

        Livewire::test('admin.assets')
            ->set('buildingId', $science->id)
            ->set('areaId', $engineeringRoom->id)
            ->set('nodeId', $otherNode->id)
            ->set('assetTypeId', $type->id)
            ->set('assetName', 'Tampered Asset')
            ->set('estimatedValue', 100)
            ->call('save')
            ->assertHasErrors(['areaId']);

        $this->assertDatabaseMissing('assets', ['asset_name' => 'Tampered Asset']);
        $this->assertNotSame($scienceRoom->building_id, $engineeringRoom->building_id);
    }

    public function test_asset_items_receive_a_three_level_taxonomy_code(): void
    {
        $role = Role::query()->create(['role_name' => 'System Administrator']);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']));
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-CHEM', 'name' => 'Chemical Room', 'area_type' => 'Laboratory', 'room_code' => 'C01']);
        $node = $this->node('NODE-CHEM-TREE', $room);
        $type = AssetType::query()->create([
            'name' => 'Flammable Chemical',
            'category' => 'Chemical',
            'category_code' => 'CHEM',
            'type_code' => 'CHEM-FLAM',
            'default_risk_level' => 'High',
        ]);

        Livewire::test('admin.assets')
            ->set('buildingId', $building->id)
            ->set('areaId', $room->id)
            ->set('nodeId', $node->id)
            ->set('assetCategory', 'Chemical')
            ->set('assetTypeId', $type->id)
            ->set('assetName', 'Acetone Stock')
            ->set('estimatedValue', 120)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('assets', [
            'asset_name' => 'Acetone Stock',
            'asset_code' => 'CHEM-FLAM-001',
            'area_id' => $room->id,
            'node_id' => $node->id,
        ]);
    }

    public function test_asset_inventory_switches_between_table_and_taxonomy_tree_views(): void
    {
        $role = Role::query()->create(['role_name' => 'System Administrator']);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']));
        $building = Building::query()->create(['code' => 'BLD-TREE', 'name' => 'Tree Block']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-TREE', 'name' => 'Chemical Room', 'area_type' => 'Laboratory', 'room_code' => 'T01']);
        $node = $this->node('NODE-TREE', $room);
        $type = AssetType::query()->create([
            'name' => 'Flammable Chemical',
            'category' => 'Chemical',
            'category_code' => 'CHEM',
            'type_code' => 'CHEM-FLAM',
            'default_risk_level' => 'High',
        ]);
        Asset::query()->create([
            'node_id' => $node->id,
            'area_id' => $room->id,
            'asset_type_id' => $type->id,
            'asset_code' => 'CHEM-FLAM-001',
            'asset_name' => 'Acetone Stock',
            'asset_type' => $type->name,
            'location' => 'Chemical Room',
            'estimated_value' => 120,
            'asset_status' => 'Active',
        ]);

        Livewire::test('admin.assets')
            ->assertSee('Table')
            ->assertSee('Tree')
            ->set('viewMode', 'tree')
            ->assertSeeInOrder(['CHEM', 'Chemical', 'CHEM-FLAM', 'Flammable Chemical', 'CHEM-FLAM-001', 'Acetone Stock']);
    }

    private function node(string $code, Area $room): SensorNode
    {
        return SensorNode::query()->create([
            'area_id' => $room->id,
            'node_code' => $code,
            'location' => $room->name,
            'smoke_threshold' => 400,
            'temperature_threshold' => 40,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);
    }
}
