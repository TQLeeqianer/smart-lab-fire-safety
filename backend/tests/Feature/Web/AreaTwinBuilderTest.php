<?php

namespace Tests\Feature\Web;

use App\Livewire\Admin\AreaTwinBuilder;
use App\Models\Area;
use App\Models\Asset;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AreaTwinBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_builder_route_requires_settings_manage_permission(): void
    {
        $area = $this->area('AUTH');
        $viewer = $this->userWithPermissions(['admin.access', 'dashboard.view']);
        $manager = $this->userWithPermissions(['admin.access', 'settings.manage']);

        $this->actingAs($viewer)->get(route('admin.areas.twin.builder', $area))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.areas.twin.builder', $area))
            ->assertOk()
            ->assertSee('Twin Builder')
            ->assertSee('Future Enhancement')
            ->assertSee('Not implemented');
    }

    public function test_builder_markup_has_stable_reveal_layers_and_an_inert_camera_boundary(): void
    {
        $area = $this->area('PRESENTATION');
        $manager = $this->userWithPermissions(['admin.access', 'settings.manage']);
        $response = $this->actingAs($manager)->get(route('admin.areas.twin.builder', $area))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $cameraScan = $xpath->query('//*[@data-camera-scan]');

        $this->assertCount(1, $cameraScan);
        $cameraButton = $cameraScan->item(0);
        $this->assertTrue($cameraButton->hasAttribute('disabled'));
        $this->assertSame('true', $cameraButton->getAttribute('aria-disabled'));
        foreach (['wire:click', 'formaction', 'href', 'data-action'] as $attribute) {
            $this->assertFalse($cameraButton->hasAttribute($attribute));
        }
        $this->assertCount(0, $xpath->query('//input[@capture]'));
        $response->assertSeeInOrder(['Floor Plan', 'Zones &amp; Exit', 'Sensors', 'Assets', 'Readiness'], false);

        [$readyArea] = $this->readyTwin('REVEAL');
        Livewire::actingAs($manager)
            ->test(AreaTwinBuilder::class, ['area' => $readyArea])
            ->assertSeeHtml('data-twin-reveal-root')
            ->assertSeeHtml('data-twin-reveal="plan"')
            ->assertSeeHtml('data-twin-reveal="zones"')
            ->assertSeeHtml('data-twin-reveal="sensors"')
            ->assertSeeHtml('data-twin-reveal="assets"');
    }

    public function test_builder_steps_cannot_skip_required_persisted_state(): void
    {
        Storage::fake('public');
        $area = $this->area('STEPS');
        $manager = $this->userWithPermissions(['settings.manage']);

        Livewire::actingAs($manager)
            ->test(AreaTwinBuilder::class, ['area' => $area])
            ->call('goToStep', 2)
            ->assertHasErrors(['step'])
            ->assertSet('currentStep', 1)
            ->set('planName', 'Main Laboratory Plan')
            ->set('planImage', UploadedFile::fake()->create('main.png', 20, 'image/png'))
            ->call('savePlan')
            ->assertHasNoErrors()
            ->assertSet('currentStep', 2)
            ->call('goToStep', 3)
            ->assertHasErrors(['step'])
            ->assertSet('currentStep', 2);
    }

    public function test_builder_saves_a_room_zone_on_a_building_level_floor_plan(): void
    {
        $building = Building::query()->create(['code' => 'BLD-BUILDER', 'name' => 'Builder Block']);
        $area = Area::query()->create([
            'building_id' => $building->id,
            'code' => 'ROOM-B01',
            'room_code' => 'B01',
            'name' => 'Builder Laboratory',
            'area_type' => 'Laboratory',
            'floor' => 'Ground',
        ]);
        $plan = FloorPlan::query()->create([
            'building_id' => $building->id,
            'area_id' => null,
            'name' => 'Builder Ground Floor',
            'floor_label' => 'Ground',
            'location' => $building->name,
            'image_path' => 'floor-plans/building.png',
            'scan_source' => 'manual',
            'status' => 'Draft',
        ]);
        $manager = $this->userWithPermissions(['settings.manage']);

        Livewire::actingAs($manager)
            ->test(AreaTwinBuilder::class, ['area' => $area])
            ->set('zoneName', 'Builder Laboratory')
            ->call('saveZone', [[0.1, 0.1], [0.8, 0.1], [0.8, 0.8], [0.1, 0.8]])
            ->assertHasNoErrors();

        $this->assertDatabaseHas('floor_plan_zones', [
            'floor_plan_id' => $plan->id,
            'area_id' => $area->id,
            'name' => 'Builder Laboratory',
        ]);
    }

    public function test_publish_returns_grouped_readiness_failures(): void
    {
        $area = $this->area('BLOCKED');
        $manager = $this->userWithPermissions(['settings.manage']);
        $area->floorPlans()->create([
            'name' => 'Blocked Plan',
            'location' => $area->name,
            'image_path' => 'floor-plans/blocked.png',
            'scan_source' => 'manual',
            'status' => 'Draft',
            'created_by' => $manager->id,
        ]);

        Livewire::actingAs($manager)
            ->test(AreaTwinBuilder::class, ['area' => $area])
            ->call('publish')
            ->assertHasErrors(['readiness'])
            ->assertSee('Zones & Exit')
            ->assertSee('Mark at least one zone as an Exit.');

        $this->assertDatabaseHas('floor_plans', ['area_id' => $area->id, 'status' => 'Draft']);
    }

    public function test_builder_rejects_cross_area_zone_and_entity_placement(): void
    {
        [$area, $plan, $zone, $node] = $this->readyTwin('FIRST');
        [$other, $otherPlan, $otherZone, $otherNode] = $this->readyTwin('SECOND');
        $manager = $this->userWithPermissions(['settings.manage']);

        Livewire::actingAs($manager)
            ->test(AreaTwinBuilder::class, ['area' => $area])
            ->set('editingZoneId', $otherZone->id)
            ->set('zoneName', 'Changed')
            ->call('updateZone', $otherZone->id)
            ->assertNotFound();

        Livewire::actingAs($manager)
            ->test(AreaTwinBuilder::class, ['area' => $area])
            ->call('positionEntity', 'sensor', $otherNode->id, 0.2, 0.2, $zone->id)
            ->assertHasErrors(['placement']);

        $this->assertSame($otherPlan->id, $otherZone->floor_plan_id);
        $this->assertSame($other->id, $otherNode->area_id);
        $this->assertSame($plan->id, $zone->floor_plan_id);
        $this->assertSame($area->id, $node->area_id);
    }

    public function test_a_ready_plan_can_be_published(): void
    {
        [$area, $plan] = $this->readyTwin('PUBLISH');
        $manager = $this->userWithPermissions(['settings.manage']);

        Livewire::actingAs($manager)
            ->test(AreaTwinBuilder::class, ['area' => $area])
            ->call('publish')
            ->assertHasNoErrors()
            ->assertSee('Twin published');

        $this->assertSame('Published', $plan->fresh()->status);
        $this->assertDatabaseHas('activity_logs', ['action' => 'digital_twin.plan_published']);
    }

    public function test_replacing_a_plan_requires_confirmation_and_clears_existing_positions(): void
    {
        Storage::fake('public');
        [$area, $plan, , $node, $asset] = $this->readyTwin('REPLACE');
        Storage::disk('public')->put($plan->image_path, 'old');
        $manager = $this->userWithPermissions(['settings.manage']);

        $component = Livewire::actingAs($manager)
            ->test(AreaTwinBuilder::class, ['area' => $area])
            ->set('planImage', UploadedFile::fake()->create('replacement.png', 20, 'image/png'))
            ->call('savePlan')
            ->assertHasErrors(['planReplacement'])
            ->assertSet('planReplacementPending', true)
            ->call('confirmPlanReplacement')
            ->call('savePlan')
            ->assertHasNoErrors();

        $this->assertNull($node->fresh()->floor_plan_zone_id);
        $this->assertNull($node->fresh()->map_x);
        $this->assertNull($asset->fresh()->floor_plan_zone_id);
        $this->assertNull($asset->fresh()->map_y);
        $this->assertSame('Draft', $plan->fresh()->status);
        $component->call('publish')->assertHasErrors(['readiness']);
    }

    private function area(string $suffix): Area
    {
        $building = Building::query()->create(['code' => 'BLD-'.$suffix, 'name' => 'Block '.$suffix]);

        return Area::query()->create([
            'building_id' => $building->id,
            'code' => 'LAB-'.$suffix,
            'name' => 'Laboratory '.$suffix,
            'area_type' => 'Laboratory',
            'floor' => 'Ground',
        ]);
    }

    /** @return array{Area, FloorPlan, FloorPlanZone, SensorNode, Asset} */
    private function readyTwin(string $suffix): array
    {
        $area = $this->area($suffix);
        $plan = FloorPlan::query()->create([
            'building_id' => $area->building_id,
            'floor_label' => 'Ground',
            'name' => 'Plan '.$suffix,
            'location' => $area->name,
            'image_path' => 'floor-plans/'.$suffix.'.png',
            'scan_source' => 'manual',
            'status' => 'Ready',
        ]);
        $zone = $plan->zones()->create([
            'area_id' => $area->id,
            'name' => 'Operational Zone',
            'zone_type' => FloorPlanZone::TYPE_OPERATIONAL,
            'polygon' => [[0.1, 0.1], [0.45, 0.1], [0.45, 0.45]],
        ]);
        $plan->zones()->create([
            'name' => 'Exit',
            'zone_type' => FloorPlanZone::TYPE_EXIT,
            'polygon' => [[0.55, 0.55], [0.9, 0.55], [0.9, 0.9]],
        ]);
        $node = SensorNode::query()->create([
            'area_id' => $area->id,
            'floor_plan_zone_id' => $zone->id,
            'map_x' => 0.2,
            'map_y' => 0.2,
            'node_code' => 'NODE-'.$suffix,
            'location' => $area->name,
            'smoke_threshold' => 400,
            'temperature_threshold' => 40,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);
        $asset = Asset::query()->create([
            'node_id' => $node->id,
            'area_id' => $area->id,
            'floor_plan_zone_id' => $zone->id,
            'map_x' => 0.3,
            'map_y' => 0.3,
            'asset_name' => 'Asset '.$suffix,
            'asset_type' => 'Equipment',
            'location' => $area->name,
            'asset_status' => 'Active',
        ]);

        return [$area, $plan, $zone, $node, $asset];
    }

    /** @param list<string> $permissions */
    private function userWithPermissions(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Builder '.uniqid()]);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
