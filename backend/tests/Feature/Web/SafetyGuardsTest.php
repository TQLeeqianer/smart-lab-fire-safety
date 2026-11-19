<?php

namespace Tests\Feature\Web;

use App\Livewire\Admin\AreaDigitalTwin;
use App\Livewire\Admin\AreaTwinBuilder;
use App\Livewire\Admin\BuildingFloorPlanImporter;
use App\Livewire\Admin\UsersRoles;
use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\AlertEscalationService;
use App\Services\TelegramNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SafetyGuardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_closing_an_alert_on_the_web_needs_a_closing_note_like_the_app(): void
    {
        $alert = $this->alert('Acknowledged');
        $responder = $this->userWithPermissions(['admin.access', 'alert.view', 'alert.acknowledge', 'alert.resolve']);
        $page = Livewire::actingAs($responder)->test('admin.alerts')->call('selectAlert', $alert->id);

        foreach (['', '   ', 'ok'] as $note) {
            foreach (['Resolved', 'False Alarm'] as $type) {
                $page->set('resolutionRemarks', $note)->call('resolve', $alert->id, $type)->assertHasErrors('resolutionRemarks');
            }
        }
        $page->set('resolutionRemarks', '')->call('resolve', $alert->id, 'Resolved')->assertSee('Write a closing note: what you found and how it was closed.');
        $this->assertSame('Acknowledged', $alert->fresh()->alert_status);

        $page->set('resolutionRemarks', '  Smoke from a burnt resistor; unplugged the board.  ')->call('resolve', $alert->id, 'Resolved')->assertHasNoErrors();
        $this->assertSame('Resolved', $alert->fresh()->alert_status);
        $this->assertSame('Smoke from a burnt resistor; unplugged the board.', $alert->fresh()->resolution_remarks);
    }

    public function test_alert_actions_require_their_own_permissions_and_a_known_resolution(): void
    {
        $alert = $this->alert('New');
        $viewer = $this->userWithPermissions(['admin.access', 'alert.view']);

        Livewire::actingAs($viewer)->test('admin.alerts')
            ->call('acknowledge', $alert->id)->assertForbidden();
        $this->assertSame('New', $alert->fresh()->alert_status);

        $responder = $this->userWithPermissions(['admin.access', 'alert.view', 'alert.acknowledge', 'alert.resolve']);
        $component = Livewire::actingAs($responder)->test('admin.alerts')->call('acknowledge', $alert->id);
        $component->call('resolve', $alert->id, 'Totally Made Up')->assertStatus(422);
        $this->assertSame('Acknowledged', $alert->fresh()->alert_status);

        Livewire::actingAs($responder)->test('admin.alerts')
            ->set('resolutionRemarks', 'Smoke came from a heat gun test.')
            ->call('resolve', $alert->id, 'False Alarm')
            ->assertHasNoErrors();
        $this->assertSame('False Alarm', $alert->fresh()->resolution_type);
        $this->assertSame('Smoke came from a heat gun test.', $alert->fresh()->resolution_remarks);
    }

    public function test_viewer_without_resolve_permission_does_not_see_resolution_buttons(): void
    {
        $alert = $this->alert('Acknowledged');
        $viewer = $this->userWithPermissions(['admin.access', 'alert.view']);

        Livewire::actingAs($viewer)->test('admin.alerts')
            ->call('selectAlert', $alert->id)
            ->assertDontSee('False Alarm')
            ->assertDontSee('Resolution remarks');
    }

    public function test_escalation_is_recorded_so_it_only_runs_once(): void
    {
        $alert = $this->alert('New', now()->subMinutes(10));
        $this->mock(TelegramNotificationService::class)->shouldReceive('send')->once();

        $service = app(AlertEscalationService::class);
        $this->assertSame(1, $service->escalateOutstandingAlerts());
        $this->assertSame(0, $service->escalateOutstandingAlerts());
        $this->assertNotNull($alert->fresh()->escalated_at);
    }

    public function test_livewire_actions_recheck_account_status_after_the_page_loaded(): void
    {
        $alert = $this->alert('New');
        $responder = $this->userWithPermissions(['admin.access', 'alert.view', 'alert.acknowledge']);
        $html = $this->actingAs($responder)->get(route('admin.alerts'))->assertOk()->getContent();
        preg_match('/wire:snapshot="([^"]+)"[^>]*wire:effects="[^"]*"[^>]*wire:id="[^"]+"[^>]*wire:name="admin\.alerts"/', $html, $matches);
        $this->assertNotEmpty($matches, 'Alerts component snapshot was not rendered.');

        $responder->update(['user_status' => 'Inactive']);
        $this->withHeaders(['X-Livewire' => 'true'])->postJson(app('livewire')->getUpdateUri(), [
            'components' => [[
                'snapshot' => html_entity_decode($matches[1]),
                'updates' => [],
                'calls' => [['path' => '', 'method' => 'acknowledge', 'params' => [$alert->id]]],
            ]],
        ])->assertForbidden();

        $this->assertSame('New', $alert->fresh()->alert_status);
    }

    public function test_only_super_admins_change_super_admin_access_and_one_must_remain(): void
    {
        $superRole = Role::query()->create(['role_name' => 'Super Admin', 'is_super_admin' => true]);
        $admin = $this->userWithPermissions(['admin.access', 'user.manage']);
        $staffRole = Role::query()->create(['role_name' => 'Duty Personnel']);
        $staff = User::factory()->create(['role_id' => $staffRole->id, 'user_status' => 'Active']);
        $super = User::factory()->create(['role_id' => $superRole->id, 'user_status' => 'Active']);

        Livewire::actingAs($admin)->test(UsersRoles::class)
            ->call('edit', $staff->id)->set('roleId', $superRole->id)->call('save')
            ->assertHasErrors('roleId');
        Livewire::actingAs($admin)->test(UsersRoles::class)
            ->call('edit', $super->id)->set('userStatus', 'Inactive')->call('save')
            ->assertHasErrors('roleId');
        Livewire::actingAs($admin)->test(UsersRoles::class)
            ->set('invitationName', 'New Super')->set('invitationEmail', 'super@example.test')->set('invitationRoleId', $superRole->id)
            ->call('invite')->assertHasErrors('invitationRoleId');

        Livewire::actingAs($super)->test(UsersRoles::class)
            ->call('edit', $super->id)->set('roleId', $staffRole->id)->call('save')
            ->assertHasErrors('roleId');
        Livewire::actingAs($super)->test(UsersRoles::class)
            ->call('edit', $staff->id)->set('roleId', $superRole->id)->call('save')
            ->assertHasNoErrors();
        $this->assertTrue($staff->fresh()->isSuperAdmin());

        // With a second Super Admin in place, one of them can be moved out of the role.
        Livewire::actingAs($super)->test(UsersRoles::class)
            ->call('edit', $staff->id)->set('roleId', $staffRole->id)->call('save')
            ->assertHasNoErrors();
        $this->assertFalse($staff->fresh()->isSuperAdmin());
        $this->assertSame('Active', $super->fresh()->user_status);
    }

    public function test_reimport_keeps_room_settings_and_asks_before_removing_boundaries(): void
    {
        [$building, $roomA, $roomB, $plan] = $this->importedBuilding();
        $manager = $this->userWithPermissions(['admin.access', 'settings.manage']);

        $component = Livewire::actingAs($manager)->test(BuildingFloorPlanImporter::class, ['building' => $building])
            ->assertCount('proposals', 2)
            ->assertSet('stage', 'review');
        $savedA = collect($component->get('proposals'))->firstWhere('id', 'saved-'.$plan->zones()->where('area_id', $roomA->id)->value('id'));
        $this->assertNotNull($savedA);

        $component->call('deleteProposal', 'saved-'.$plan->zones()->where('area_id', $roomB->id)->value('id'))
            ->call('confirmRoomBoundaries')
            ->assertHasErrors('assignments')
            ->assertSet('pendingRemovals', [$roomB->name]);
        $this->assertSame(2, $plan->zones()->count());

        $component->call('confirmRoomBoundaries', [], true)->assertHasNoErrors()->assertSet('stage', 'complete');
        $zoneA = $plan->zones()->where('area_id', $roomA->id)->sole();
        $this->assertSame(FloorPlanZone::TYPE_HAZARD, $zoneA->zone_type);
        $this->assertSame('High', $zoneA->baseline_risk_level);
        $this->assertSame(1, $plan->zones()->count());

        $component->assertSee('Open 3D')->call('publishPlan')->assertHasNoErrors();
        $this->assertSame('Published', $plan->fresh()->status);
    }

    public function test_area_twin_and_builder_edit_the_same_building_plan(): void
    {
        [$building, $roomA, $roomB, $plan] = $this->importedBuilding();
        $manager = $this->userWithPermissions(['admin.access', 'settings.manage']);
        $neighbourZone = $plan->zones()->where('area_id', $roomB->id)->sole();

        Livewire::actingAs($manager)->test(AreaDigitalTwin::class, ['area' => $roomA])
            ->call('toggleEditMode')
            ->call('saveZone', 'Fume hood', [[0.1, 0.1], [0.2, 0.1], [0.2, 0.2]])
            ->assertHasNoErrors()
            ->assertSet('zoneNames', fn (array $names) => in_array('Fume hood', $names, true) && ! array_key_exists($neighbourZone->id, $names))
            ->call('saveZoneDetails', $neighbourZone->id)
            ->assertNotFound();

        $this->assertSame(1, $plan->zones()->where('name', 'Fume hood')->where('area_id', $roomA->id)->count());
        Livewire::actingAs($manager)->test(AreaTwinBuilder::class, ['area' => $roomA])
            ->assertSee('Fume hood')
            ->assertDontSee($neighbourZone->name);
    }

    /** @return array{Building, Area, Area, FloorPlan} */
    private function importedBuilding(): array
    {
        $building = Building::query()->create(['code' => 'BLD-GUARD', 'name' => 'Guard Block']);
        $roomA = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-GA', 'room_code' => 'GA', 'name' => 'Solvent Store', 'area_type' => 'Laboratory', 'floor' => 'Level 1']);
        $roomB = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-GB', 'room_code' => 'GB', 'name' => 'Balance Room', 'area_type' => 'Laboratory', 'floor' => 'Level 1']);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Guard Block Level 1', 'floor_label' => 'Level 1', 'location' => $building->name, 'image_path' => 'floor-plans/missing.png', 'scan_source' => 'contour-import', 'status' => 'Draft']);
        $plan->zones()->create(['area_id' => $roomA->id, 'name' => $roomA->name, 'zone_type' => FloorPlanZone::TYPE_HAZARD, 'baseline_risk_level' => 'High', 'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY, 'polygon' => [[0.05, 0.05], [0.45, 0.05], [0.45, 0.9], [0.05, 0.9]]]);
        $plan->zones()->create(['area_id' => $roomB->id, 'name' => $roomB->name, 'zone_type' => FloorPlanZone::TYPE_OPERATIONAL, 'baseline_risk_level' => 'Low', 'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY, 'polygon' => [[0.55, 0.05], [0.95, 0.05], [0.95, 0.9], [0.55, 0.9]]]);

        return [$building, $roomA, $roomB, $plan];
    }

    private function alert(string $status, $triggeredAt = null): AlertEvent
    {
        $node = SensorNode::query()->create(['node_code' => 'NODE-GUARD-'.uniqid(), 'location' => 'Main Laboratory', 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active']);

        return AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'High Temperature', 'severity_level' => 'High', 'alert_status' => $status, 'triggered_at' => $triggeredAt ?? now()]);
    }

    /** @param list<string> $permissions */
    private function userWithPermissions(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Guard '.uniqid()]);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
