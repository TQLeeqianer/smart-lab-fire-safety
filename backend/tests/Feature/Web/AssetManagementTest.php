<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\AssetType;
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
        $node = SensorNode::query()->create(['node_code' => 'NODE-100', 'location' => 'Lab', 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active']);
        $area = Area::query()->create(['code' => 'LAB-01', 'name' => 'Main Laboratory', 'area_type' => 'Laboratory', 'status' => 'Active']);
        $type = AssetType::query()->create(['name' => 'Microscope', 'category' => 'Laboratory Equipment', 'default_risk_level' => 'Low', 'is_active' => true]);
        $node->update(['area_id' => $area->id]);

        Livewire::test('admin.assets')->set('nodeId', $node->id)->set('assetName', 'Microscope')->set('areaId', $area->id)->set('assetTypeId', $type->id)->set('estimatedValue', 8000)->set('assetStatus', 'Active')->call('save')->assertHasNoErrors()->assertSee('Microscope');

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
            ->assertDontSee('Expired Reagent');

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
            ->assertSee('Chemistry Lab inventory');
    }
}
