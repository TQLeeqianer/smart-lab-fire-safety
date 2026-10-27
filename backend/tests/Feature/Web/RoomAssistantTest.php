<?php

namespace Tests\Feature\Web;

use App\Models\ActivityLog;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanFeature;
use App\Models\FloorPlanZone;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\SystemSetting;
use App\Models\TelegramBotSetting;
use App\Models\User;
use App\Services\AssetAppearanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class RoomAssistantTest extends TestCase
{
    use RefreshDatabase;

    public function test_spoken_chinese_puts_an_extinguisher_beside_the_main_door_after_confirming(): void
    {
        [$building, $room] = $this->roomScene();
        $type = AssetType::query()->create(['name' => 'Fire Safety Equipment', 'category' => 'Safety Equipment', 'default_risk_level' => 'Low', 'is_active' => true]);
        $this->actingAs($this->manager());

        $component = Livewire::test('admin.room-three-d-twin', ['building' => $building, 'room' => $room])
            ->set('command', '在主门旁边加一个灭火器')
            ->call('askAssistant')
            ->assertSee('把 Fire Extinguisher 放在 R01 Main Door 旁边？')
            ->assertSee('Add to room')
            ->assertDispatched('room-assistant-preview');
        $proposal = $component->get('proposal');
        $this->assertSame('add', $proposal['kind']);
        $this->assertSame($type->id, $proposal['typeId']);
        $this->assertSame(0, Asset::query()->count(), 'Nothing is saved before the person confirms.');

        $component->set('proposalValue', '180')->call('confirmAssistant')
            ->assertRedirect(route('admin.buildings.rooms.twin-3d', [$building, $room]));

        $asset = Asset::query()->sole();
        $this->assertSame(['Fire Extinguisher', $type->id, $room->id, '180.00'], [$asset->asset_name, $asset->asset_type_id, $asset->area_id, $asset->estimated_value]);
        $metres = $this->metresFrom([$asset->map_x, $asset->map_y], [0.9, 0.5]);
        $this->assertGreaterThanOrEqual(1.2, $metres, 'The doorway stays clear.');
        $this->assertLessThan(2.5, $metres, 'It still lands beside the door.');
        $this->assertTrue(ActivityLog::query()->where('action', 'asset.created')->get()->contains(fn (ActivityLog $log): bool => ($log->metadata['source'] ?? null) === '3d_assistant'));
    }

    public function test_an_extinguisher_with_no_place_named_goes_beside_the_emergency_exit(): void
    {
        [$building, $room] = $this->roomScene();
        AssetType::query()->create(['name' => 'Fire Extinguisher', 'category' => 'Safety Equipment', 'default_risk_level' => 'Low', 'is_active' => true]);
        $this->actingAs($this->manager());

        Livewire::test('admin.room-three-d-twin', ['building' => $building, 'room' => $room])
            ->set('command', 'add a fire extinguisher')
            ->call('askAssistant')
            ->assertSee('Add Fire Extinguisher next to Emergency Exit A?')
            ->assertSee('Extinguishers go beside a way out')
            ->call('confirmAssistant');

        $asset = Asset::query()->sole();
        $this->assertLessThan(2.5, $this->metresFrom([$asset->map_x, $asset->map_y], [0.2, 0.9]));
    }

    public function test_two_new_bins_get_a_new_type_numbered_names_a_value_and_room_between_them(): void
    {
        [$building, $room] = $this->roomScene();
        $this->actingAs($this->manager());

        Livewire::test('admin.room-three-d-twin', ['building' => $building, 'room' => $room])
            ->set('command', 'add two waste bins in the back right corner worth RM 50')
            ->call('askAssistant')
            ->assertSee('Add Waste Bin and 1 more in the back right corner?')
            ->assertSee('Add 2 items')
            ->assertSet('proposalValue', '50')
            ->call('confirmAssistant');

        $type = AssetType::query()->where('name', 'Waste Bin')->sole();
        $this->assertSame('bin', SystemSetting::settingValue(AssetAppearanceService::SETTING_KEY)[(string) $type->id]['shape']);
        $bins = Asset::query()->orderBy('id')->get();
        $this->assertSame(['Waste Bin', 'Waste Bin 2'], $bins->pluck('asset_name')->all());
        $this->assertSame(['50.00', '50.00'], $bins->pluck('estimated_value')->all());
        $this->assertGreaterThanOrEqual(0.9, $this->metresFrom([$bins[0]->map_x, $bins[0]->map_y], [$bins[1]->map_x, $bins[1]->map_y]));
        $this->assertTrue($bins->every(fn (Asset $bin): bool => $bin->map_x > 0.5 && $bin->map_y < 0.5), 'Both sit in the back right of the plan.');
    }

    public function test_an_item_is_moved_to_a_corner_in_chinese(): void
    {
        [$building, $room, , $sensor] = $this->roomScene();
        $drums = AssetType::query()->create(['name' => 'Flammable Chemical', 'category' => 'Chemical', 'default_risk_level' => 'High', 'is_active' => true]);
        $asset = Asset::query()->create(['node_id' => $sensor->id, 'area_id' => $room->id, 'asset_type_id' => $drums->id, 'asset_name' => 'Acetone Stock', 'asset_type' => 'Flammable Chemical', 'location' => $room->name, 'asset_status' => 'Active', 'map_x' => 0.5, 'map_y' => 0.5]);
        $this->actingAs($this->manager());

        Livewire::test('admin.room-three-d-twin', ['building' => $building, 'room' => $room])
            ->set('command', '把化学桶搬到左上角')
            ->call('askAssistant')
            ->assertSee('把 Acetone Stock 搬到左上角？')
            ->assertSee('Move it')
            ->call('confirmAssistant');

        $asset->refresh();
        $this->assertTrue($asset->map_x < 0.35 && $asset->map_y < 0.35, "Moved to {$asset->map_x}, {$asset->map_y}");
        $this->assertSame(1, Asset::query()->count());
    }

    public function test_asking_where_the_exits_are_marks_them_without_changing_anything(): void
    {
        [$building, $room] = $this->roomScene();
        $viewer = $this->userWithPermissions(['admin.access', 'dashboard.view']);
        $this->actingAs($viewer);

        $component = Livewire::test('admin.room-three-d-twin', ['building' => $building, 'room' => $room])
            ->set('command', 'where are the exits?')
            ->call('askAssistant')
            ->assertSee('Found 1: Emergency Exit A. They are marked in the room.')
            ->assertDontSee('Add to room');
        $this->assertSame('find', $component->get('proposal')['kind']);

        $component->set('command', '加一个灭火器')->call('askAssistant')
            ->assertSee('你可以查看这个房间，但加东西或搬东西需要资产管理权限。')
            ->call('confirmAssistant')
            ->assertForbidden();
        $this->assertSame(0, Asset::query()->count());
    }

    public function test_a_sentence_it_cannot_read_gets_examples(): void
    {
        [$building, $room] = $this->roomScene();
        $this->actingAs($this->manager());

        Livewire::test('admin.room-three-d-twin', ['building' => $building, 'room' => $room])
            ->set('command', 'hello there')
            ->call('askAssistant')
            ->assertSee('Try "add a fire extinguisher next to the main door"');
    }

    public function test_gemini_reads_the_sentence_when_it_is_set_up_and_the_spot_is_still_worked_out_here(): void
    {
        [$building, $room] = $this->roomScene();
        $this->actingAs($this->manager());
        TelegramBotSetting::query()->create(['name' => 'SafeLab', 'bot_token' => 'test-token', 'gemini_api_key' => 'test-key', 'gemini_model' => 'gemini-test', 'is_active' => true]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode([
            'action' => 'add', 'item' => 'storage cabinet', 'shape' => 'cabinet', 'type' => null, 'target' => null,
            'anchor' => 'wall:l', 'count' => 1, 'value' => 300, 'name' => 'Solvent Cabinet',
        ])]]]]]])]);

        Livewire::test('admin.room-three-d-twin', ['building' => $building, 'room' => $room])
            ->set('command', 'could you pop a cabinet for solvents on the left side please')
            ->call('askAssistant')
            ->assertSee('Add Solvent Cabinet by the left wall?')
            ->call('confirmAssistant');

        $asset = Asset::query()->sole();
        $this->assertSame(['Solvent Cabinet', '300.00'], [$asset->asset_name, $asset->estimated_value]);
        $this->assertLessThan(0.3, $asset->map_x);
        Http::assertSentCount(1);
    }

    public function test_the_built_in_reading_takes_over_when_gemini_fails(): void
    {
        [$building, $room] = $this->roomScene();
        $this->actingAs($this->manager());
        TelegramBotSetting::query()->create(['name' => 'SafeLab', 'bot_token' => 'test-token', 'gemini_api_key' => 'test-key', 'gemini_model' => 'gemini-test', 'is_active' => true]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response('down', 503)]);

        Livewire::test('admin.room-three-d-twin', ['building' => $building, 'room' => $room])
            ->set('command', 'tambah satu meja di tengah')
            ->call('askAssistant')
            ->assertSee('Add Lab Bench in the middle of the room?');
    }

    /** Metres between two plan points, for the 0.8-wide test room drawn 10 m across. */
    private function metresFrom(array $a, array $b): float
    {
        return hypot((float) $a[0] - $b[0], (float) $a[1] - $b[1]) / 0.8 * 10;
    }

    private function roomScene(): array
    {
        $building = Building::query()->create(['code' => 'BLD-ASK', 'name' => 'Ask Block']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-ASK', 'name' => 'Ask Room', 'area_type' => 'Laboratory']);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ask Plan', 'location' => $building->name, 'status' => 'Published']);
        $plan->zones()->create([
            'area_id' => $room->id,
            'name' => $room->name,
            'zone_type' => FloorPlanZone::TYPE_OPERATIONAL,
            'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY,
            'polygon' => [[0.1, 0.1], [0.9, 0.1], [0.9, 0.9], [0.1, 0.9]],
        ]);
        $plan->features()->create(['area_id' => $room->id, 'feature_type' => FloorPlanFeature::TYPE_DOOR, 'label' => 'R01 Main Door', 'map_x' => 0.9, 'map_y' => 0.5, 'rotation_deg' => 90]);
        $plan->features()->create(['area_id' => $room->id, 'feature_type' => FloorPlanFeature::TYPE_EMERGENCY_EXIT, 'label' => 'Emergency Exit A', 'map_x' => 0.2, 'map_y' => 0.9, 'rotation_deg' => 180]);
        $sensor = SensorNode::query()->create([
            'area_id' => $room->id, 'node_code' => 'NODE-ASK', 'location' => $room->name, 'map_x' => 0.6, 'map_y' => 0.4,
            'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active',
        ]);

        return [$building, $room, $plan, $sensor];
    }

    private function manager(): User
    {
        return $this->userWithPermissions(['admin.access', 'dashboard.view', 'asset.manage']);
    }

    private function userWithPermissions(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Ask '.uniqid()]);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
