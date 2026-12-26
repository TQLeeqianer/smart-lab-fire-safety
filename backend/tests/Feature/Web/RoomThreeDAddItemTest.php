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
use App\Models\SystemSetting;
use App\Models\TelegramBotSetting;
use App\Models\User;
use App\Services\AssetAppearanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class RoomThreeDAddItemTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_adds_an_item_with_an_existing_type_by_clicking_the_floor(): void
    {
        [$building, $room, , $near, $far] = $this->roomScene();
        $type = AssetType::query()->create(['name' => 'Laboratory Equipment', 'category' => 'Laboratory Equipment', 'default_risk_level' => 'Medium', 'is_active' => true]);
        $this->actingAs($this->manager());

        Livewire::test('admin.room-three-d-twin', ['building' => $building, 'room' => $room])
            ->assertSee('Add item')
            ->call('openAddItem')
            ->set('itemName', 'Centrifuge B')->set('itemValue', '4200')->set('itemTypeChoice', (string) $type->id)
            ->call('choosePosition')->assertHasNoErrors()
            ->assertSet('placing', true)
            ->assertSee('Click the floor where Centrifuge B goes')
            ->call('placeAt', 0.75, 0.25)
            ->assertRedirect(route('admin.buildings.rooms.twin-3d', [$building, $room]));

        $asset = Asset::query()->where('asset_name', 'Centrifuge B')->firstOrFail();
        $this->assertSame([0.7, 0.3], [$asset->map_x, $asset->map_y]);
        $this->assertSame($room->id, $asset->area_id);
        $this->assertSame($near->id, $asset->node_id);
        $this->assertNotSame($far->id, $asset->node_id);
        $this->assertSame('4200.00', $asset->estimated_value);
        $this->assertNotNull($asset->floor_plan_zone_id);
        $this->assertStringStartsWith('LABO-LABO-', $asset->asset_code);
    }

    public function test_photo_creates_a_new_type_with_its_shape_and_places_the_item(): void
    {
        Storage::fake('public');
        [$building, $room] = $this->roomScene();
        $this->actingAs($this->manager());
        $this->fakeGemini(['object' => 'rubbish bin', 'shape' => 'bin', 'color' => '#2e7d32']);

        Livewire::test('admin.room-three-d-twin', ['building' => $building, 'room' => $room])
            ->call('openAddItem')
            ->set('itemPhoto', UploadedFile::fake()->image('bin.jpg', 200, 200))
            ->assertHasNoErrors()
            ->assertSet('itemTypeChoice', 'new')
            ->assertSet('newTypeName', 'Rubbish Bin')
            ->assertSet('itemName', 'Rubbish Bin')
            ->assertSet('newTypeShape', 'bin')
            ->assertSee('A new kind will be created: General, Low risk, shown as round bin / container.')
            ->set('itemValue', '80')
            ->call('choosePosition')->assertHasNoErrors()
            ->call('placeAt', 0.5, 0.5);

        $type = AssetType::query()->where('name', 'Rubbish Bin')->firstOrFail();
        $this->assertSame('General', $type->category);
        $appearance = SystemSetting::settingValue(AssetAppearanceService::SETTING_KEY)[(string) $type->id];
        $this->assertSame(['bin', '#2E7D32'], [$appearance['shape'], $appearance['color']]);
        Storage::disk('public')->assertExists($appearance['photo_path']);
        $this->assertTrue(Asset::query()->where('asset_type_id', $type->id)->where('area_id', $room->id)->whereNotNull('map_x')->exists());
    }

    public function test_photo_of_a_known_item_reuses_the_existing_type(): void
    {
        Storage::fake('public');
        [$building, $room] = $this->roomScene();
        $type = AssetType::query()->create(['name' => 'Fire Extinguisher', 'category' => 'Safety Equipment', 'default_risk_level' => 'Low', 'is_active' => true]);
        $this->actingAs($this->manager());
        $this->fakeGemini(['object' => 'fire extinguisher', 'shape' => 'extinguisher', 'color' => '#d70015']);

        Livewire::test('admin.room-three-d-twin', ['building' => $building, 'room' => $room])
            ->call('openAddItem')
            ->set('itemPhoto', UploadedFile::fake()->image('ext.jpg'))
            ->assertSet('itemTypeChoice', (string) $type->id)
            ->assertSee('It belongs to your Fire Extinguisher kind.');

        $this->assertSame(1, AssetType::query()->count());
    }

    public function test_click_outside_the_room_is_rejected(): void
    {
        [$building, $room] = $this->roomScene();
        $type = AssetType::query()->create(['name' => 'Waste Bin', 'category' => 'General', 'default_risk_level' => 'Low', 'is_active' => true]);
        $this->actingAs($this->manager());

        Livewire::test('admin.room-three-d-twin', ['building' => $building, 'room' => $room])
            ->call('openAddItem')
            ->set('itemName', 'Bin')->set('itemValue', '10')->set('itemTypeChoice', (string) $type->id)
            ->call('choosePosition')
            ->call('placeAt', -0.4, 0.5)
            ->assertHasErrors('placement')
            ->assertNoRedirect();

        $this->assertSame(0, Asset::query()->count());
    }

    public function test_unplaced_items_are_listed_and_can_be_placed(): void
    {
        [$building, $room, , $near] = $this->roomScene();
        $type = AssetType::query()->create(['name' => 'Waste Bin', 'category' => 'General', 'default_risk_level' => 'Low', 'is_active' => true]);
        $asset = Asset::query()->create(['node_id' => $near->id, 'area_id' => $room->id, 'asset_type_id' => $type->id, 'asset_name' => 'Forgotten Bin', 'asset_type' => 'Waste Bin', 'location' => $room->name, 'asset_status' => 'Active']);
        $this->actingAs($this->manager());

        Livewire::test('admin.room-three-d-twin', ['building' => $building, 'room' => $room])
            ->assertSee('1 item in this room not placed yet')
            ->call('openAddItem')
            ->assertSee('Forgotten Bin')
            ->call('startPlacing', $asset->id)
            ->assertSee('Click the floor where Forgotten Bin goes')
            ->call('placeAt', 0.5, 0.5)
            ->assertRedirect();

        $this->assertSame([0.5, 0.5], [$asset->fresh()->map_x, $asset->fresh()->map_y]);
    }

    public function test_items_in_the_room_list_can_be_moved_and_removed(): void
    {
        [$building, $room, , $near] = $this->roomScene();
        $type = AssetType::query()->create(['name' => 'Waste Bin', 'category' => 'General', 'default_risk_level' => 'Low', 'is_active' => true]);
        $asset = Asset::query()->create(['node_id' => $near->id, 'area_id' => $room->id, 'asset_type_id' => $type->id, 'asset_name' => 'Old Bin', 'asset_type' => 'Waste Bin', 'location' => $room->name, 'asset_status' => 'Active', 'map_x' => 0.3, 'map_y' => 0.3]);
        $this->actingAs($this->manager());

        Livewire::test('admin.room-three-d-twin', ['building' => $building, 'room' => $room])
            ->assertSee('Move Old Bin')
            ->assertSee('Remove Old Bin')
            ->call('startPlacing', $asset->id)
            ->assertSee('Click the floor where Old Bin goes')
            // Cancelling a move goes back to the room, not to an empty Add item form.
            ->call('cancelPlacing')
            ->assertSet('adding', false)
            ->assertSet('placingAssetId', null)
            ->call('removeItem', $asset->id)
            ->assertRedirect();

        $this->assertSoftDeleted($asset);

        $this->actingAs($this->userWithPermissions(['admin.access', 'dashboard.view']));
        Livewire::test('admin.room-three-d-twin', ['building' => $building, 'room' => $room])
            ->assertDontSee('Remove ')
            ->call('removeItem', $asset->id)
            ->assertForbidden();
    }

    public function test_room_without_sensor_asks_for_one_first(): void
    {
        [$building, $room] = $this->roomScene(withSensors: false);
        $type = AssetType::query()->create(['name' => 'Waste Bin', 'category' => 'General', 'default_risk_level' => 'Low', 'is_active' => true]);
        $this->actingAs($this->manager());

        Livewire::test('admin.room-three-d-twin', ['building' => $building, 'room' => $room])
            ->call('openAddItem')
            ->set('itemName', 'Bin')->set('itemValue', '10')->set('itemTypeChoice', (string) $type->id)
            ->call('choosePosition')
            ->assertHasErrors('placement')
            ->assertSet('placing', false);
    }

    public function test_viewer_without_asset_management_cannot_add_items(): void
    {
        [$building, $room] = $this->roomScene();
        $this->actingAs($this->userWithPermissions(['admin.access', 'dashboard.view']));

        Livewire::test('admin.room-three-d-twin', ['building' => $building, 'room' => $room])
            ->assertDontSee('Add item')
            ->call('openAddItem')
            ->assertForbidden();
    }

    private function fakeGemini(array $answer): void
    {
        TelegramBotSetting::query()->create(['name' => 'Ason', 'bot_token' => 'token', 'gemini_api_key' => 'gemini-secret-key', 'gemini_model' => 'gemini-test', 'is_active' => true]);
        Http::fake(['https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode($answer)]]]]],
        ])]);
    }

    private function roomScene(bool $withSensors = true): array
    {
        $building = Building::query()->create(['code' => 'BLD-ADD', 'name' => 'Add Block']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-ADD', 'name' => 'Add Room', 'area_type' => 'Laboratory']);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Add Plan', 'location' => $building->name, 'status' => 'Published']);
        $plan->zones()->create([
            'area_id' => $room->id,
            'name' => $room->name,
            'zone_type' => FloorPlanZone::TYPE_OPERATIONAL,
            'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY,
            'polygon' => [[0.1, 0.1], [0.9, 0.1], [0.9, 0.9], [0.1, 0.9]],
        ]);
        $sensor = fn (string $code, float $x, float $y) => SensorNode::query()->create([
            'area_id' => $room->id, 'node_code' => $code, 'location' => $room->name, 'map_x' => $x, 'map_y' => $y,
            'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active',
        ]);
        $near = $withSensors ? $sensor('NODE-NEAR', 0.7, 0.3) : null;
        $far = $withSensors ? $sensor('NODE-FAR', 0.2, 0.85) : null;

        return [$building, $room, $plan, $near, $far];
    }

    private function manager(): User
    {
        return $this->userWithPermissions(['admin.access', 'dashboard.view', 'asset.manage']);
    }

    private function userWithPermissions(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => '3D '.uniqid()]);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
