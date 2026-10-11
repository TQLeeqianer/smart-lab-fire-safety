<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AssetApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_authenticated_user_can_manage_assets(): void
    {
        Sanctum::actingAs(User::factory()->create(['user_status' => 'Active', 'role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id]));
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $node = SensorNode::query()->create([
            'area_id' => $area = Area::query()->create(['building_id' => $building->id, 'code' => 'LAB-01', 'name' => 'Main Laboratory', 'area_type' => 'Laboratory', 'room_code' => 'R01'])->id,
            'node_code' => 'NODE-001',
            'location' => 'Main Laboratory',
            'smoke_threshold' => 450,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);
        $type = AssetType::query()->create(['name' => 'Laboratory Equipment', 'category' => 'Laboratory Equipment', 'default_risk_level' => 'Low', 'is_active' => true]);

        Asset::query()->create([
            'node_id' => $node->id,
            'area_id' => $area,
            'asset_type_id' => $type->id,
            'asset_name' => 'Centrifuge 5810',
            'asset_type' => 'Laboratory Equipment',
            'location' => 'Main Laboratory',
            'estimated_value' => 8500,
            'asset_status' => 'OK',
        ]);

        $this->getJson('/api/assets')
            ->assertOk()
            ->assertJsonPath('data.0.asset_name', 'Centrifuge 5810')
            ->assertJsonPath('data.0.building.code', 'BLD-SCI')
            ->assertJsonPath('data.0.room.code', 'R01')
            ->assertJsonPath('data.0.asset_type_details.category', 'Laboratory Equipment')
            ->assertJsonPath('data.0.area_id', $area)
            ->assertJsonPath('data.0.asset_type', 'Laboratory Equipment');

        $assetId = $this->postJson('/api/assets', [
            'node_id' => $node->id,
            'area_id' => $area,
            'asset_type_id' => $type->id,
            'asset_name' => 'Acetone Stock',
            'asset_type' => 'Chemical',
            'location' => 'Chemical Storage',
            'estimated_value' => 120,
            'asset_status' => 'Active',
        ])
            ->assertCreated()
            ->assertJsonPath('asset_name', 'Acetone Stock')
            ->json('id');

        $this->putJson("/api/assets/{$assetId}", [
            'node_id' => $node->id,
            'area_id' => $area,
            'asset_type_id' => $type->id,
            'asset_name' => 'Acetone Stock',
            'asset_type' => 'Chemical',
            'location' => 'Chemical Storage',
            'estimated_value' => 150,
            'asset_status' => 'Maintenance',
        ])
            ->assertOk()
            ->assertJsonPath('asset_status', 'Maintenance');

        $this->deleteJson("/api/assets/{$assetId}")
            ->assertNoContent();

        $this->assertSoftDeleted('assets', ['id' => $assetId]);
    }

    public function test_asset_api_rejects_cross_area_sensor_and_clears_map_when_area_changes(): void
    {
        Sanctum::actingAs(User::factory()->create(['user_status' => 'Active', 'role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id]));
        $first = Area::query()->create(['code' => 'LAB-01', 'name' => 'First Lab', 'area_type' => 'Laboratory']);
        $second = Area::query()->create(['code' => 'LAB-02', 'name' => 'Second Lab', 'area_type' => 'Laboratory']);
        $firstNode = SensorNode::query()->create(['area_id' => $first->id, 'node_code' => 'NODE-1', 'location' => $first->name, 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active']);
        $secondNode = SensorNode::query()->create(['area_id' => $second->id, 'node_code' => 'NODE-2', 'location' => $second->name, 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active']);
        $type = AssetType::query()->create(['name' => 'Equipment', 'category' => 'Laboratory Equipment', 'default_risk_level' => 'Low', 'is_active' => true]);
        $asset = Asset::query()->create(['node_id' => $firstNode->id, 'area_id' => $first->id, 'asset_type_id' => $type->id, 'asset_name' => 'Scope', 'asset_type' => $type->name, 'location' => $first->name, 'estimated_value' => 100, 'asset_status' => 'Active', 'map_x' => .2, 'map_y' => .3]);

        $payload = ['node_id' => $firstNode->id, 'area_id' => $second->id, 'asset_type_id' => $type->id, 'asset_name' => 'Scope', 'estimated_value' => 100, 'asset_status' => 'Active'];
        $this->putJson("/api/assets/{$asset->id}", $payload)->assertUnprocessable()->assertJsonValidationErrors('node_id');

        $payload['node_id'] = $secondNode->id;
        $this->putJson("/api/assets/{$asset->id}", $payload)->assertOk();
        $asset->refresh();
        $this->assertSame($second->id, $asset->area_id);
        $this->assertNull($asset->floor_plan_zone_id);
        $this->assertNull($asset->map_x);
        $this->assertNull($asset->map_y);
    }

    public function test_assets_reject_unknown_status_values(): void
    {
        $role = Role::query()->create(['role_name' => 'System Administrator']);
        Sanctum::actingAs(User::factory()->create(['user_status' => 'Active', 'role_id' => $role->id]));
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-STATUS', 'location' => 'Lab', 'smoke_threshold' => 400,
            'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active',
        ]);

        $this->postJson('/api/assets', [
            'node_id' => $node->id, 'asset_name' => 'Unknown Status Asset', 'asset_type' => 'Chemical',
            'location' => 'Lab', 'estimated_value' => 10, 'asset_status' => 'Something Else',
        ])->assertUnprocessable()->assertJsonValidationErrors('asset_status');
    }
}
