<?php

namespace Tests\Feature\Web;

use App\Models\Area;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AreaManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_an_area_asset_type_and_upload_a_real_plan(): void
    {
        Storage::fake('public');
        $this->actingAs($this->administrator());
        $building = Building::query()->create(['code' => 'BLD-A', 'name' => 'Block A']);

        Livewire::test('admin.operations-management')
            ->set('tab', 'floor-plans')
            ->set('buildingId', $building->id)
            ->set('areaCode', 'LAB-01')->set('areaName', 'Main Laboratory')->set('areaType', 'Laboratory')
            ->set('areaRoomCode', 'G-01')->set('areaFloor', 'Ground')->call('saveArea')->assertHasNoErrors()
            ->set('assetTypeName', 'Flammable Chemical')->set('assetTypeCategory', 'Chemical')->set('assetTypeRisk', 'High')
            ->call('saveAssetType')->assertHasNoErrors();

        Livewire::test('admin.operations-management')
            ->set('planBuildingId', $building->id)
            ->set('planFloorLabel', 'Ground')
            ->set('planImage', UploadedFile::fake()->createWithContent('laboratory.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Z9WQAAAAASUVORK5CYII=')))
            ->call('uploadAreaPlan')->assertHasNoErrors();

        $plan = $building->floorPlans()->firstOrFail();
        $this->assertNull($plan->area_id);
        Storage::disk('public')->assertExists($plan->image_path);
        $this->assertDatabaseHas('asset_types', ['name' => 'Flammable Chemical', 'category' => 'Chemical']);
        foreach (['room.created', 'asset_type.created', 'floor_plan.image_uploaded'] as $action) {
            $this->assertDatabaseHas('activity_logs', ['action' => $action]);
        }
    }

    public function test_admin_can_edit_and_delete_an_empty_area_and_asset_type(): void
    {
        $this->actingAs($this->administrator());
        $building = Building::query()->create(['code' => 'BLD-A', 'name' => 'Block A']);
        $area = Area::query()->create(['building_id' => $building->id, 'code' => 'LAB-OLD', 'name' => 'Old Lab', 'area_type' => 'Laboratory', 'room_code' => 'G-01', 'status' => 'Active']);
        $type = AssetType::query()->create(['name' => 'Old Type', 'category' => 'General', 'default_risk_level' => 'Low', 'is_active' => true]);

        Livewire::test('admin.operations-management')
            ->call('editArea', $area->id)
            ->set('areaCode', 'LAB-NEW')->set('areaName', 'New Lab')->set('areaFloor', 'Ground')->set('areaStatus', 'Restricted')
            ->call('saveArea')->assertHasNoErrors()
            ->call('editAssetType', $type->id)
            ->set('assetTypeName', 'New Type')->set('assetTypeRisk', 'High')
            ->call('saveAssetType')->assertHasNoErrors()
            ->call('deleteAssetType', $type->id)
            ->call('deleteArea', $area->id);

        $this->assertDatabaseMissing('areas', ['id' => $area->id]);
        $this->assertDatabaseMissing('asset_types', ['id' => $type->id]);
        foreach (['room.updated', 'asset_type.updated', 'asset_type.deleted', 'room.deleted'] as $action) {
            $this->assertDatabaseHas('activity_logs', ['action' => $action]);
        }
    }

    private function administrator(): User
    {
        return User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);
    }
}
