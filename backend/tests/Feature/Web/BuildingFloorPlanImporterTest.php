<?php

namespace Tests\Feature\Web;

use App\Livewire\Admin\BuildingFloorPlanImporter;
use App\Models\Area;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanFeature;
use App\Models\FloorPlanZone;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class BuildingFloorPlanImporterTest extends TestCase
{
    use RefreshDatabase;

    public function test_importer_route_requires_settings_manage_permission(): void
    {
        $building = $this->buildingWithRooms();
        $viewer = $this->userWithPermissions(['admin.access', 'dashboard.view']);
        $manager = $this->userWithPermissions(['admin.access', 'settings.manage']);

        $this->actingAs($viewer)
            ->get(route('admin.buildings.floor-plans.import', $building))
            ->assertForbidden();

        $this->actingAs($manager)
            ->get(route('admin.buildings.floor-plans.import', $building))
            ->assertOk()
            ->assertSee('Import Floor Plan')
            ->assertSee('Upload the building floor plan');
    }

    public function test_manager_uploads_a_supported_floor_plan_image(): void
    {
        Storage::fake('public');
        $building = $this->buildingWithRooms();
        $manager = $this->userWithPermissions(['settings.manage']);

        Livewire::actingAs($manager)
            ->test(BuildingFloorPlanImporter::class, ['building' => $building])
            ->set('planName', 'Science Block Ground Floor')
            ->set('floorLabel', 'Ground')
            ->set('planImage', UploadedFile::fake()->createWithContent(
                'science-block.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='),
            ))
            ->call('saveUpload')
            ->assertHasNoErrors()
            ->assertSet('stage', 'review');

        $plan = FloorPlan::query()->sole();
        $this->assertSame($building->id, $plan->building_id);
        $this->assertNull($plan->area_id);
        $this->assertSame('Draft', $plan->status);
        $this->assertSame('contour-import', $plan->scan_source);
        Storage::disk('public')->assertExists($plan->image_path);
    }

    public function test_confirming_two_proposals_creates_room_boundaries_and_audit_log(): void
    {
        $building = $this->buildingWithRooms();
        [$roomA, $roomB] = $building->rooms()->orderBy('id')->get()->all();
        $manager = $this->userWithPermissions(['settings.manage']);
        $plan = $this->draftPlan($building);
        $existingBoundary = $plan->zones()->create([
            'area_id' => $roomA->id,
            'name' => $roomA->name,
            'zone_type' => FloorPlanZone::TYPE_OPERATIONAL,
            'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY,
            'polygon' => [[0.05, 0.05], [0.4, 0.05], [0.4, 0.4], [0.05, 0.4]],
        ]);

        Livewire::actingAs($manager)
            ->test(BuildingFloorPlanImporter::class, ['building' => $building])
            ->call('setProposals', $this->proposals())
            ->call('confirmRoomBoundaries', [
                'room-1' => $roomA->id,
                'room-2' => $roomB->id,
            ])
            ->assertHasNoErrors()
            ->assertSet('stage', 'complete');

        $this->assertDatabaseHas('floor_plan_zones', [
            'floor_plan_id' => $plan->id,
            'area_id' => $roomA->id,
            'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY,
        ]);
        $this->assertDatabaseHas('floor_plan_zones', [
            'floor_plan_id' => $plan->id,
            'area_id' => $roomB->id,
            'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY,
        ]);
        $this->assertDatabaseCount('floor_plan_zones', 2);
        $this->assertSame($existingBoundary->id, $plan->zones()->where('area_id', $roomA->id)->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)->sole()->id);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'digital_twin.room_boundaries_confirmed',
            'subject_id' => $plan->id,
        ]);
    }

    public function test_a_room_the_detector_cannot_find_is_named_until_it_is_drawn_and_saved(): void
    {
        $building = $this->buildingWithRooms();
        [$roomA, $roomB] = $building->rooms()->orderBy('id')->get()->all();
        $plan = $this->draftPlan($building);
        [$first, $second] = $this->proposals();
        $page = Livewire::actingAs($this->userWithPermissions(['settings.manage']))
            ->test(BuildingFloorPlanImporter::class, ['building' => $building])
            ->call('setProposals', [$first])
            ->set('assignments.'.$first['id'], $roomA->id)
            ->assertSeeHtml('data-draw-room="'.$roomB->id.'"')
            ->assertDontSeeHtml('data-draw-room="'.$roomA->id.'"')
            ->call('confirmRoomBoundaries')
            ->assertSet('stage', 'complete')
            ->assertSee('Still not on the plan')
            ->assertSee($roomB->name)
            ->call('editBoundaries');

        // Drawn from the room's own button: the outline already belongs to that room, so only saving is left.
        $saved = $page->get('proposals');
        $page->call('setProposals', [...$saved, ['id' => 'manual-1', 'polygon' => $second['polygon']]], 'manual-1', $roomB->id)
            ->assertSet('assignments.manual-1', $roomB->id)
            ->assertSee('New outlines are not saved yet')
            ->assertDontSeeHtml('data-draw-room=')
            ->call('confirmRoomBoundaries')
            ->assertHasNoErrors()
            ->assertDontSee('Still not on the plan');
        $this->assertEqualsCanonicalizing([$roomA->id, $roomB->id], $plan->zones()->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)->pluck('area_id')->all());
    }

    public function test_a_drawn_outline_goes_to_the_only_missing_room_but_is_never_guessed(): void
    {
        $building = $this->buildingWithRooms();
        [$roomA, $roomB] = $building->rooms()->orderBy('id')->get()->all();
        $this->draftPlan($building);
        [$first, $second] = $this->proposals();
        $page = Livewire::actingAs($this->userWithPermissions(['settings.manage']))
            ->test(BuildingFloorPlanImporter::class, ['building' => $building])
            ->call('setProposals', [$first], $first['id'])
            ->assertSet('assignments', []);
        $page->call('setProposals', [$first], $first['id'], $roomA->id)
            ->call('setProposals', [$first, $second], $second['id'])
            ->assertSet('assignments.'.$second['id'], $roomB->id);
    }

    public function test_importer_rejects_duplicate_and_cross_building_room_assignments(): void
    {
        $building = $this->buildingWithRooms();
        [$roomA] = $building->rooms()->orderBy('id')->get()->all();
        $otherBuilding = Building::query()->create(['code' => 'BLD-OTHER', 'name' => 'Other Block']);
        $otherRoom = Area::query()->create([
            'building_id' => $otherBuilding->id,
            'code' => 'OTHER-01',
            'room_code' => 'O01',
            'name' => 'Other Room',
            'area_type' => 'Laboratory',
        ]);
        $manager = $this->userWithPermissions(['settings.manage']);
        $this->draftPlan($building);

        Livewire::actingAs($manager)
            ->test(BuildingFloorPlanImporter::class, ['building' => $building])
            ->call('setProposals', $this->proposals())
            ->call('confirmRoomBoundaries', ['room-1' => $roomA->id, 'room-2' => $roomA->id])
            ->assertHasErrors(['assignments']);

        Livewire::actingAs($manager)
            ->test(BuildingFloorPlanImporter::class, ['building' => $building])
            ->call('setProposals', $this->proposals())
            ->call('confirmRoomBoundaries', ['room-1' => $roomA->id, 'room-2' => $otherRoom->id])
            ->assertHasErrors(['assignments']);

        $this->assertDatabaseCount('floor_plan_zones', 0);
    }

    public function test_importer_rejects_empty_or_out_of_range_polygons(): void
    {
        $building = $this->buildingWithRooms();
        $manager = $this->userWithPermissions(['settings.manage']);
        $this->draftPlan($building);

        Livewire::actingAs($manager)
            ->test(BuildingFloorPlanImporter::class, ['building' => $building])
            ->call('setProposals', [['id' => 'room-1', 'polygon' => []]])
            ->assertHasErrors(['proposals']);

        Livewire::actingAs($manager)
            ->test(BuildingFloorPlanImporter::class, ['building' => $building])
            ->call('setProposals', [[
                'id' => 'room-1',
                'polygon' => [[0.1, 0.1], [1.2, 0.1], [0.2, 0.8]],
            ]])
            ->assertHasErrors(['proposals']);
    }

    public function test_manager_places_a_directional_door_and_emergency_exit_with_audit_logs(): void
    {
        $building = $this->buildingWithRooms();
        [$roomA, $roomB] = $building->rooms()->orderBy('id')->get()->all();
        $manager = $this->userWithPermissions(['settings.manage']);
        $plan = $this->draftPlan($building);

        Livewire::actingAs($manager)
            ->test(BuildingFloorPlanImporter::class, ['building' => $building])
            ->call('saveFeature', FloorPlanFeature::TYPE_DOOR, $roomA->id, 0.46, 0.52, 90)
            ->assertHasNoErrors()
            ->call('saveFeature', FloorPlanFeature::TYPE_EMERGENCY_EXIT, $roomB->id, 0.92, 0.50, 180)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('floor_plan_features', [
            'floor_plan_id' => $plan->id,
            'area_id' => $roomA->id,
            'feature_type' => FloorPlanFeature::TYPE_DOOR,
            'rotation_deg' => 90,
        ]);
        $this->assertDatabaseHas('floor_plan_features', [
            'floor_plan_id' => $plan->id,
            'area_id' => $roomB->id,
            'feature_type' => FloorPlanFeature::TYPE_EMERGENCY_EXIT,
            'rotation_deg' => 180,
        ]);
        $this->assertDatabaseCount('activity_logs', 2);
    }

    public function test_feature_marker_rejects_unknown_type_bad_coordinates_and_cross_building_room(): void
    {
        $building = $this->buildingWithRooms();
        $room = $building->rooms()->firstOrFail();
        $otherBuilding = Building::query()->create(['code' => 'BLD-X', 'name' => 'Other']);
        $otherRoom = Area::query()->create([
            'building_id' => $otherBuilding->id,
            'code' => 'ROOM-X',
            'name' => 'Other Room',
            'area_type' => 'Laboratory',
        ]);
        $manager = $this->userWithPermissions(['settings.manage']);
        $this->draftPlan($building);

        Livewire::actingAs($manager)
            ->test(BuildingFloorPlanImporter::class, ['building' => $building])
            ->call('saveFeature', 'window', $room->id, 0.3, 0.3, 0)
            ->assertHasErrors(['feature'])
            ->call('saveFeature', FloorPlanFeature::TYPE_DOOR, $room->id, 1.2, 0.3, 0)
            ->assertHasErrors(['feature'])
            ->call('saveFeature', FloorPlanFeature::TYPE_DOOR, $otherRoom->id, 0.3, 0.3, 0)
            ->assertHasErrors(['feature']);

        $this->assertDatabaseCount('floor_plan_features', 0);
    }

    private function buildingWithRooms(): Building
    {
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        foreach ([['CPR', 'Chemical Preparation Room'], ['INS', 'Instrument Room']] as [$code, $name]) {
            Area::query()->create([
                'building_id' => $building->id,
                'code' => 'ROOM-'.$code,
                'room_code' => $code,
                'name' => $name,
                'area_type' => 'Laboratory',
                'floor' => 'Ground',
            ]);
        }

        return $building;
    }

    private function draftPlan(Building $building): FloorPlan
    {
        return FloorPlan::query()->create([
            'building_id' => $building->id,
            'area_id' => null,
            'name' => 'Science Block Ground Floor',
            'floor_label' => 'Ground',
            'location' => $building->name,
            'image_path' => 'floor-plans/science-block.png',
            'scan_source' => 'contour-import',
            'status' => 'Draft',
        ]);
    }

    /** @return list<array{id: string, confidence: float, polygon: list<list<float>>}> */
    private function proposals(): array
    {
        return [
            ['id' => 'room-1', 'confidence' => 0.94, 'polygon' => [[0.08, 0.12], [0.46, 0.12], [0.46, 0.82], [0.08, 0.82]]],
            ['id' => 'room-2', 'confidence' => 0.92, 'polygon' => [[0.54, 0.12], [0.92, 0.12], [0.92, 0.82], [0.54, 0.82]]],
        ];
    }

    /** @param list<string> $permissions */
    private function userWithPermissions(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Importer '.uniqid()]);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
