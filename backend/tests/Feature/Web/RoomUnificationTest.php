<?php

namespace Tests\Feature\Web;

use App\Livewire\Admin\AreaTwinBuilder;
use App\Models\Area;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class RoomUnificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_room_needs_a_building_and_a_floor(): void
    {
        $this->actingAs($this->manager());
        $building = Building::query()->create(['code' => 'BLD-U', 'name' => 'Unified Block']);

        Livewire::test('admin.operations-management')
            ->set('buildingId', $building->id)
            ->set('areaCode', 'ROOM-U01')
            ->set('areaName', 'Solvent Room')
            ->set('areaRoomCode', 'U01')
            ->call('saveArea')
            ->assertHasErrors(['areaFloor' => 'required'])
            ->set('areaFloor', ' Level 1 ')
            ->call('saveArea')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('areas', ['code' => 'ROOM-U01', 'building_id' => $building->id, 'floor' => 'Level 1', 'building' => 'Unified Block']);
    }

    public function test_a_room_on_a_shared_floor_plan_gets_a_twin_link_and_a_cropped_view(): void
    {
        $manager = $this->manager();
        [$building, $room, $plan] = $this->mappedRoom();

        Livewire::actingAs($manager)->test('admin.operations-management')
            ->assertSee(route('admin.areas.twin', $room), false);

        $viewport = $plan->viewportForArea($room);
        $this->assertEqualsWithDelta(['x' => 0.14, 'y' => 0.04, 'w' => 0.42, 'h' => 0.62], $viewport, 0.0001);

        $this->actingAs($manager)->get(route('admin.areas.twin', $room))
            ->assertOk()
            ->assertSee('twin-plan-frame is-cropped', false)
            ->assertSee('Unified Block / Ground');

        $other = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-U09', 'room_code' => 'U09', 'name' => 'Unmapped Room', 'area_type' => 'Laboratory', 'floor' => 'Ground']);
        $this->assertNull($plan->viewportForArea($other));
    }

    public function test_the_builder_only_creates_shared_floor_plans(): void
    {
        Storage::fake('public');
        $manager = $this->manager();
        $loose = Area::query()->create(['code' => 'ROOM-LOOSE', 'name' => 'Loose Room', 'area_type' => 'Laboratory']);

        Livewire::actingAs($manager)->test(AreaTwinBuilder::class, ['area' => $loose])
            ->set('planImage', UploadedFile::fake()->create('loose.png', 20, 'image/png'))
            ->call('savePlan')
            ->assertHasErrors(['planImage']);
        $this->assertSame(0, FloorPlan::query()->count());

        $building = Building::query()->create(['code' => 'BLD-OLD', 'name' => 'Old Block']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-OLD', 'name' => 'Old Room', 'area_type' => 'Laboratory', 'floor' => 'Ground']);
        $legacy = $room->floorPlans()->create(['name' => 'Old Room Plan', 'location' => 'Old Room', 'image_path' => 'floor-plans/old.png', 'scan_source' => 'manual', 'status' => 'Ready']);

        Livewire::actingAs($manager)->test(AreaTwinBuilder::class, ['area' => $room])
            ->assertSee('This room still uses a plan made only for itself')
            ->set('planImage', UploadedFile::fake()->create('ground.png', 20, 'image/png'))
            ->call('savePlan')
            ->assertHasNoErrors();

        $shared = FloorPlan::query()->whereNull('area_id')->sole();
        $this->assertSame($building->id, $shared->building_id);
        $this->assertSame('Ground', $shared->floor_label);
        $this->assertSame('floor-plans/old.png', $legacy->fresh()->image_path);
        $this->assertTrue(FloorPlan::resolveForArea($room)->is($shared));
    }

    /** @return array{Building, Area, FloorPlan} */
    private function mappedRoom(): array
    {
        $building = Building::query()->create(['code' => 'BLD-U', 'name' => 'Unified Block']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-U01', 'room_code' => 'U01', 'name' => 'Solvent Room', 'area_type' => 'Laboratory', 'floor' => 'Ground']);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Unified Ground', 'floor_label' => 'Ground', 'location' => $building->name, 'image_path' => 'floor-plans/missing.png', 'scan_source' => 'contour-import', 'status' => 'Published']);
        $plan->zones()->create(['area_id' => $room->id, 'name' => $room->name, 'zone_type' => FloorPlanZone::TYPE_OPERATIONAL, 'baseline_risk_level' => 'Low', 'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY, 'polygon' => [[0.2, 0.1], [0.5, 0.1], [0.5, 0.6], [0.2, 0.6]]]);

        return [$building, $room, $plan];
    }

    private function manager(): User
    {
        $role = Role::query()->create(['role_name' => 'Room Manager']);
        foreach (['admin.access', 'dashboard.view', 'settings.manage'] as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
