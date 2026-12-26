<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AreaDigitalTwinViewerTest extends TestCase
{
    use RefreshDatabase;

    public function test_viewer_renders_modes_zones_entities_and_active_alert_context(): void
    {
        [$admin, $area, $zone, $node, $asset] = $this->scenario();
        $reading = $node->readings()->create(['temperature' => 48, 'humidity' => 60, 'smoke_level' => 120, 'flame_detected' => false, 'recorded_at' => now()]);
        AlertEvent::query()->create(['node_id' => $node->id, 'sensor_reading_id' => $reading->id, 'threshold_snapshot' => ['temperature_threshold' => 45], 'alert_type' => 'High Temperature', 'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now()]);

        $this->actingAs($admin)->get("/admin/areas/{$area->id}/twin")
            ->assertOk()
            ->assertSee('Main Laboratory Digital Twin')
            ->assertSee('Live')->assertSee('Assets')->assertSee('Risk')
            ->assertSee('Chemical Workbench')->assertSee('Acetone Stock')
            ->assertSee('High Temperature')->assertSee('Equipment at risk: 1')
            ->assertSee('48.0 C exceeds the 45.0 C threshold')
            ->assertSee('digital-twin-stage', false);
    }

    public function test_dashboard_viewer_sees_published_twin_without_layout_controls(): void
    {
        [, $area] = $this->scenario('Published');
        $viewer = $this->userWithPermissions(['admin.access', 'dashboard.view']);

        $this->actingAs($viewer)->get("/admin/areas/{$area->id}/twin")
            ->assertOk()
            ->assertSee('Main Laboratory Digital Twin')
            ->assertDontSee('Edit Layout');
    }

    public function test_dashboard_viewer_cannot_open_ready_twin(): void
    {
        [, $area] = $this->scenario('Ready');
        $viewer = $this->userWithPermissions(['admin.access', 'dashboard.view']);

        $this->actingAs($viewer)->get("/admin/areas/{$area->id}/twin")->assertForbidden();
    }

    public function test_incident_uses_snapshot_and_labels_legacy_fallback(): void
    {
        [$admin, $area, , $node, $asset] = $this->scenario();
        $alert = AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);
        $alert->assetSnapshots()->create($asset->only(['asset_name', 'asset_type', 'location', 'estimated_value', 'asset_status']) + ['asset_id' => $asset->id]);

        $this->actingAs($admin)->get("/admin/areas/{$area->id}/twin")
            ->assertOk()->assertSee('Alert-time snapshot');

        $alert->assetSnapshots()->delete();
        $this->actingAs($admin)->get("/admin/areas/{$area->id}/twin")
            ->assertOk()->assertSee('Current placement fallback');
    }

    public function test_editor_validates_polygons_and_rejects_cross_area_placements(): void
    {
        [$admin, $area, $zone, $node, $asset] = $this->scenario();
        $other = Area::query()->create(['code' => 'LAB-02', 'name' => 'Other Lab', 'area_type' => 'Laboratory']);
        $otherAsset = Asset::query()->create([
            'node_id' => $node->id, 'area_id' => $other->id, 'asset_name' => 'Other Asset',
            'asset_type' => 'Equipment', 'location' => 'Other Lab', 'estimated_value' => 10, 'asset_status' => 'Active',
        ]);
        $this->actingAs($admin);

        Livewire::test('admin.area-digital-twin', ['area' => $area])
            ->call('saveZone', 'Invalid', [[-0.1, 0.2], [0.4, 0.2], [0.4, 0.5]])
            ->assertHasErrors('zonePoints')
            ->call('saveZone', 'Equipment Area', [[0.52, 0.12], [0.88, 0.12], [0.88, 0.72], [0.52, 0.72]])
            ->assertHasNoErrors()
            ->call('positionEntity', 'asset', $asset->id, 0.25, 0.35, $zone->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('assets', ['id' => $asset->id, 'map_x' => 0.25, 'map_y' => 0.35, 'floor_plan_zone_id' => $zone->id]);

        Livewire::test('admin.area-digital-twin', ['area' => $area])
            ->call('positionEntity', 'asset', $otherAsset->id, 0.2, 0.2, $zone->id)
            ->assertHasErrors('placement');
        $this->assertNull($otherAsset->fresh()->map_x);
        $this->assertDatabaseHas('activity_logs', ['action' => 'digital_twin.asset_positioned']);
    }

    public function test_live_assets_and_risk_modes_show_distinct_operational_summaries(): void
    {
        [$admin, $area] = $this->scenario();
        $this->actingAs($admin);

        Livewire::test('admin.area-digital-twin', ['area' => $area])
            ->assertSee('Sensor health')
            ->call('setMode', 'assets')
            ->assertSee('Protected inventory')
            ->assertDontSee('Sensor health')
            ->call('setMode', 'risk')
            ->assertSee('Zone risk profile')
            ->assertDontSee('Protected inventory');
    }

    public function test_admin_can_update_and_delete_a_zone(): void
    {
        [$admin, $area, $zone] = $this->scenario();
        $this->actingAs($admin);

        Livewire::test('admin.area-digital-twin', ['area' => $area])
            ->call('updateZone', $zone->id, 'Wet Laboratory', 'High')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('floor_plan_zones', ['id' => $zone->id, 'name' => 'Wet Laboratory', 'baseline_risk_level' => 'High']);

        Livewire::test('admin.area-digital-twin', ['area' => $area])
            ->call('deleteZone', $zone->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('floor_plan_zones', ['id' => $zone->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'digital_twin.zone_deleted']);
    }

    public function test_presentation_query_uses_full_viewport_layout_and_single_poll_root(): void
    {
        [$admin, $area] = $this->scenario('Published');

        $this->actingAs($admin)
            ->get(route('admin.areas.twin', $area).'?presentation=1')
            ->assertOk()
            ->assertSee('Live room map')
            ->assertSee('wire:poll.5s', false)
            ->assertDontSee('Admin navigation');
    }

    public function test_replay_links_open_the_matching_incident_without_live_polling(): void
    {
        [$admin, $area, , $node] = $this->scenario('Published');
        $reading = $node->readings()->create([
            'temperature' => 48,
            'humidity' => 55,
            'smoke_level' => 510,
            'flame_detected' => true,
            'recorded_at' => now(),
            'source' => 'simulation',
        ]);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'sensor_reading_id' => $reading->id,
            'threshold_snapshot' => ['temperature_threshold' => 45, 'smoke_threshold' => 400],
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'New',
            'source' => 'simulation',
            'triggered_at' => now(),
        ]);
        $replayUrl = route('admin.areas.twin', $area).'?presentation=1&replay='.$alert->id;

        // Hidden by default: the PDF alert report is the way to look back.
        Livewire::actingAs($admin)
            ->test('admin.alerts')
            ->call('selectAlert', $alert->id)
            ->assertDontSee('Replay alert')
            ->assertSee('Alert report (PDF)');
        $this->actingAs($admin)->get(route('admin.areas.twin', $area).'?presentation=1')->assertOk()->assertDontSee('Replay alert');

        config(['app.show_replay_links' => true]);
        Livewire::actingAs($admin)
            ->test('admin.alerts')
            ->call('selectAlert', $alert->id)
            ->assertSee('Replay alert')
            ->assertSee($replayUrl);

        $response = $this->actingAs($admin)->get($replayUrl)
            ->assertOk()
            ->assertSee('Alert replay')
            ->assertSee('REPLAY')
            ->assertSee('PRACTICE')
            ->assertSee('ALT-'.str_pad((string) $alert->id, 4, '0', STR_PAD_LEFT))
            ->assertSee('data-replay-root', false)
            ->assertSee('data-replay-payload', false)
            ->assertSee('data-replay-scrubber', false)
            ->assertSee('data-replay-offline', false)
            ->assertSee('OFFLINE COPY')
            ->assertSee('aria-label="Play incident replay"', false)
            ->assertSee('Why was this alert triggered?')
            ->assertSee('No retained delivery evidence')
            ->assertDontSee('wire:poll.5s', false);

        $this->assertSame(0, substr_count($response->getContent(), 'wire:poll.5s'));
    }

    public function test_replay_rejects_an_alert_from_another_area(): void
    {
        [$admin, $area] = $this->scenario('Published');
        $otherArea = Area::query()->create(['code' => 'LAB-02', 'name' => 'Other Laboratory', 'area_type' => 'Laboratory']);
        $otherNode = SensorNode::query()->create([
            'area_id' => $otherArea->id,
            'node_code' => 'NODE-OTHER',
            'location' => $otherArea->name,
            'smoke_threshold' => 400,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);
        $alert = AlertEvent::query()->create([
            'node_id' => $otherNode->id,
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        Livewire::actingAs($admin)
            ->test('admin.area-digital-twin', [
                'area' => $area,
                'presentationMode' => true,
                'replayAlertId' => $alert->id,
            ])
            ->assertNotFound();
    }

    public function test_replay_requires_alert_view_permission(): void
    {
        [, $area, , $node] = $this->scenario('Published');
        $viewer = $this->userWithPermissions(['admin.access', 'dashboard.view']);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        Livewire::actingAs($viewer)
            ->test('admin.area-digital-twin', [
                'area' => $area,
                'presentationMode' => true,
                'replayAlertId' => $alert->id,
            ])
            ->assertForbidden();
    }

    public function test_user_without_acknowledge_permission_cannot_call_command(): void
    {
        [, $area, , $node] = $this->scenario('Published');
        $viewer = $this->userWithPermissions(['admin.access', 'dashboard.view']);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        Livewire::actingAs($viewer)
            ->test('admin.area-digital-twin', ['area' => $area, 'presentationMode' => true])
            ->assertDontSee("I'm responding", false)
            ->call('acknowledgeIncident', $alert->id)
            ->assertForbidden();
    }

    public function test_permitted_user_can_acknowledge_only_a_new_alert_in_the_current_area(): void
    {
        [, $area, , $node] = $this->scenario('Published');
        $responder = $this->userWithPermissions(['admin.access', 'dashboard.view', 'alert.acknowledge']);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        Livewire::actingAs($responder)
            ->test('admin.area-digital-twin', ['area' => $area, 'presentationMode' => true])
            ->assertSee("I'm responding", false)
            ->call('acknowledgeIncident', $alert->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('alert_events', ['id' => $alert->id, 'alert_status' => 'Acknowledged']);
        $this->assertDatabaseHas('alert_acknowledgements', ['alert_id' => $alert->id, 'user_id' => $responder->id]);

        Livewire::actingAs($responder)
            ->test('admin.area-digital-twin', ['area' => $area, 'presentationMode' => true])
            ->call('acknowledgeIncident', $alert->id)
            ->assertHasErrors('alert');
    }

    public function test_alert_from_another_area_cannot_be_acknowledged_from_this_twin(): void
    {
        [, $area] = $this->scenario('Published');
        $otherArea = Area::query()->create(['code' => 'LAB-02', 'name' => 'Other Laboratory', 'area_type' => 'Laboratory']);
        $otherNode = SensorNode::query()->create([
            'area_id' => $otherArea->id,
            'node_code' => 'NODE-OTHER',
            'location' => 'Other Laboratory',
            'smoke_threshold' => 400,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);
        $responder = $this->userWithPermissions(['admin.access', 'dashboard.view', 'alert.acknowledge']);
        $alert = AlertEvent::query()->create([
            'node_id' => $otherNode->id,
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        Livewire::actingAs($responder)
            ->test('admin.area-digital-twin', ['area' => $area, 'presentationMode' => true])
            ->call('acknowledgeIncident', $alert->id)
            ->assertNotFound();
    }

    public function test_presentation_renders_normal_and_warning_semantics_from_live_readings(): void
    {
        [$admin, $area, , $node] = $this->scenario('Published');
        $this->actingAs($admin);

        Livewire::test('admin.area-digital-twin', ['area' => $area, 'presentationMode' => true])
            ->assertSee('Normal')
            ->assertSee('Physical Link Preview');

        $node->update(['last_seen_at' => now()]);
        $node->readings()->create([
            'temperature' => 36,
            'humidity' => 55,
            'smoke_level' => 120,
            'flame_detected' => false,
            'recorded_at' => now(),
            'source' => 'device',
        ]);

        Livewire::test('admin.area-digital-twin', ['area' => $area, 'presentationMode' => true])
            ->assertSee('Warning')
            ->assertSee('Close to the alarm level');
    }

    public function test_presentation_renders_critical_simulation_evidence_and_exit_guidance(): void
    {
        [$admin, $area, $zone, $node] = $this->scenario('Published');
        $zone->floorPlan->zones()->create([
            'name' => 'Safety / Exit Area',
            'baseline_risk_level' => 'Low',
            'polygon' => [[0.7, 0.72], [0.92, 0.72], [0.92, 0.92], [0.7, 0.92]],
        ]);
        $reading = $node->readings()->create([
            'temperature' => 60,
            'humidity' => 55,
            'smoke_level' => 700,
            'flame_detected' => true,
            'recorded_at' => now(),
            'source' => 'simulation',
        ]);
        AlertEvent::query()->create([
            'node_id' => $node->id,
            'sensor_reading_id' => $reading->id,
            'threshold_snapshot' => ['temperature_threshold' => 45, 'smoke_threshold' => 400, 'flame_threshold' => true],
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'New',
            'source' => 'simulation',
            'triggered_at' => now(),
        ]);

        Livewire::actingAs($admin)
            ->test('admin.area-digital-twin', ['area' => $area, 'presentationMode' => true])
            ->assertSee('Critical')
            ->assertSee('PRACTICE')
            ->assertSee('Danger in')
            ->assertSee('Way out:')
            ->assertSee('Current placement fallback');
    }

    public function test_presentation_renders_response_and_resolved_lifecycle_states(): void
    {
        [$admin, $area, , $node] = $this->scenario('Published');
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'Acknowledged',
            'source' => 'physical',
            'triggered_at' => now()->subMinute(),
        ]);

        Livewire::actingAs($admin)
            ->test('admin.area-digital-twin', ['area' => $area, 'presentationMode' => true])
            ->assertSee('Someone responding');

        $alert->update(['alert_status' => 'Resolved', 'resolved_at' => now()]);

        Livewire::actingAs($admin)
            ->test('admin.area-digital-twin', ['area' => $area, 'presentationMode' => true])
            ->assertSee('Resolved');
    }

    public function test_presentation_reports_missing_exit_instead_of_drawing_a_route(): void
    {
        [$admin, $area, , $node] = $this->scenario('Published');
        AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        Livewire::actingAs($admin)
            ->test('admin.area-digital-twin', ['area' => $area, 'presentationMode' => true])
            ->assertSee('No way out marked on the map')
            ->assertDontSee('cc-zone-tag is-exit', false);
    }

    public function test_clicking_a_sensor_or_equipment_shows_its_details_even_while_an_alert_is_open(): void
    {
        [$admin, $area, $zone, $node, $asset] = $this->scenario('Published');
        $reading = $node->readings()->create(['temperature' => 48, 'humidity' => 60, 'smoke_level' => 120, 'flame_detected' => false, 'recorded_at' => now()]);
        AlertEvent::query()->create(['node_id' => $node->id, 'sensor_reading_id' => $reading->id, 'threshold_snapshot' => ['temperature_threshold' => 45], 'alert_type' => 'High Temperature', 'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now()]);

        Livewire::actingAs($admin)
            ->test('admin.area-digital-twin', ['area' => $area])
            ->assertDontSee('data-twin-selected', false)
            ->call('selectEntity', 'asset', $asset->id)
            ->assertSee('OPEN ALERT')
            ->assertSee('data-twin-selected', false)
            ->assertSee('ASSET')
            ->call('selectEntity', 'sensor', $node->id)
            ->assertSee('SENSOR')
            ->assertSee('data-twin-selected', false);

        Livewire::actingAs($admin)
            ->test('admin.area-digital-twin', ['area' => $area, 'presentationMode' => true])
            ->assertDontSee('data-twin-selected', false)
            ->call('selectEntity', 'asset', $asset->id)
            ->assertSee('data-twin-selected', false)
            ->assertSee('Close details')
            ->call('selectEntity', '', 0)
            ->assertDontSee('data-twin-selected', false);
    }

    private function scenario(string $planStatus = 'Ready'): array
    {
        $role = Role::query()->create(['role_name' => 'System Administrator']);
        $admin = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
        $area = Area::query()->create(['code' => 'LAB-01', 'name' => 'Main Laboratory', 'area_type' => 'Laboratory']);
        $plan = $area->floorPlans()->create(['name' => 'Main Plan', 'location' => 'Main Laboratory', 'scan_source' => 'manual', 'status' => $planStatus, 'created_by' => $admin->id]);
        $zone = $plan->zones()->create(['name' => 'Chemical Workbench', 'baseline_risk_level' => 'High', 'polygon' => [[0.08, 0.12], [0.48, 0.12], [0.48, 0.72], [0.08, 0.72]]]);
        $node = SensorNode::query()->create(['area_id' => $area->id, 'floor_plan_zone_id' => $zone->id, 'map_x' => .28, 'map_y' => .36, 'node_code' => 'NODE-001', 'location' => 'Main Laboratory', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        $type = AssetType::query()->create(['name' => 'Flammable Chemical', 'category' => 'Chemical', 'default_risk_level' => 'High']);
        $asset = Asset::query()->create(['node_id' => $node->id, 'area_id' => $area->id, 'asset_type_id' => $type->id, 'floor_plan_zone_id' => $zone->id, 'map_x' => .22, 'map_y' => .42, 'asset_name' => 'Acetone Stock', 'asset_type' => 'Chemical', 'location' => 'Main Laboratory', 'estimated_value' => 500, 'asset_status' => 'Active']);

        return [$admin, $area, $zone, $node, $asset];
    }

    /** @param list<string> $permissions */
    private function userWithPermissions(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Twin Viewer']);
        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(['name' => $name], ['description' => $name]);
            $role->permissions()->attach($permission);
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
