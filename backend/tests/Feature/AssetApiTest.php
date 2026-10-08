<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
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
        $area = Area::query()->create(['code' => 'LAB-01', 'name' => 'Main Laboratory', 'area_type' => 'Laboratory']);
        $type = AssetType::query()->create(['name' => 'Laboratory Equipment', 'category' => 'Laboratory Equipment', 'default_risk_level' => 'Low', 'is_active' => true]);
        $node = SensorNode::query()->create([
            'area_id' => $area->id,
            'node_code' => 'NODE-001',
            'location' => 'Main Laboratory',
            'smoke_threshold' => 450,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);

        Asset::query()->create([
            'node_id' => $node->id,
            'area_id' => $area->id,
            'asset_type_id' => $type->id,
            'asset_name' => 'Centrifuge 5810',
            'asset_type' => 'Laboratory Equipment',
            'location' => 'Main Laboratory',
            'estimated_value' => 8500,
            'asset_status' => 'OK',
        ]);

        $this->getJson('/api/assets')
            ->assertOk()
            ->assertJsonPath('data.0.asset_name', 'Centrifuge 5810');

        $assetId = $this->postJson('/api/assets', [
            'node_id' => $node->id,
            'area_id' => $area->id,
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
            'area_id' => $area->id,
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
}
