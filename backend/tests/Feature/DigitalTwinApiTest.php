<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DigitalTwinApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_viewer_receives_only_published_production_twin_data(): void
    {
        $viewer = $this->userWithPermission('dashboard.view');
        [$area, $plan, $zone, $node, $asset] = $this->scenario('Published');
        $reading = $node->readings()->create(['temperature' => 48, 'humidity' => 62, 'smoke_level' => 520, 'flame_detected' => false, 'recorded_at' => now()]);
        $alert = AlertEvent::query()->create(['node_id' => $node->id, 'sensor_reading_id' => $reading->id, 'threshold_snapshot' => ['temperature_threshold' => 45], 'alert_type' => 'High Temperature', 'severity_level' => 'High', 'alert_status' => 'New', 'source' => 'simulation', 'triggered_at' => now()]);
        $alert->assetSnapshots()->create($asset->only(['asset_name', 'asset_type', 'location', 'estimated_value', 'asset_status']) + ['asset_id' => $asset->id]);
        Sanctum::actingAs($viewer);

        $this->getJson('/api/areas')->assertOk()->assertJsonPath('data.0.id', $area->id);
        $this->getJson("/api/areas/{$area->id}/digital-twin")
            ->assertOk()
            ->assertJsonPath('data.plan.status', 'Published')
            ->assertJsonPath('data.plan.zones.0.name', 'Chemical Workbench')
            ->assertJsonPath('data.sensors.0.health_status', 'Online')
            ->assertJsonPath('data.assets.0.asset_type.category', 'Chemical')
            ->assertJsonPath('data.incident.zone_id', $zone->id)
            ->assertJsonPath('data.incident.source', 'simulation')
            ->assertJsonPath('data.incident.affected_assets_source', 'alert_snapshot')
            ->assertJsonPath('data.incident.affected_assets.0.asset_name', 'Acetone Stock')
            ->assertJsonPath('data.presentation.state', 'critical')
            ->assertJsonPath('data.presentation.incident_id', $alert->id)
            ->assertJsonPath('data.presentation.source', 'simulation');

        $this->getJson("/api/areas/{$area->id}/digital-twin")
            ->assertOk()
            ->assertJsonPath('data.presentation.incident_id', $alert->id);
    }

    public function test_viewer_cannot_open_draft_but_manager_can_preview_it(): void
    {
        [$area] = $this->scenario('Ready');
        Sanctum::actingAs($this->userWithPermission('dashboard.view'));
        $this->getJson("/api/areas/{$area->id}/digital-twin")->assertForbidden();

        Sanctum::actingAs($this->userWithPermission('settings.manage'));
        $this->getJson("/api/areas/{$area->id}/digital-twin")->assertOk()->assertJsonPath('data.plan.status', 'Draft');
    }

    public function test_legacy_alert_fallback_is_labelled_as_current_placement(): void
    {
        [$area, , $zone, $node] = $this->scenario('Published');
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);
        Sanctum::actingAs($this->userWithPermission('dashboard.view'));

        $this->getJson("/api/areas/{$area->id}/digital-twin")
            ->assertOk()
            ->assertJsonPath('data.incident.zone_id', $zone->id)
            ->assertJsonPath('data.incident.affected_assets_source', 'current_placement');
    }

    public function test_acknowledged_incident_exposes_actor_and_shared_lifecycle_state(): void
    {
        [$area, , , $node] = $this->scenario('Published');
        $actor = User::factory()->create(['full_name' => 'Duty Officer']);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'Acknowledged',
            'source' => 'physical',
            'triggered_at' => now()->subMinute(),
        ]);
        $acknowledgedAt = now()->subSeconds(30);
        $alert->acknowledgements()->create([
            'user_id' => $actor->id,
            'remarks' => 'Checking the lab',
            'acknowledged_at' => $acknowledgedAt,
        ]);
        Sanctum::actingAs($this->userWithPermission('dashboard.view'));

        $this->getJson("/api/areas/{$area->id}/digital-twin")
            ->assertOk()
            ->assertJsonPath('data.incident.status', 'Acknowledged')
            ->assertJsonPath('data.incident.source', 'physical')
            ->assertJsonPath('data.incident.acknowledged_by', 'Duty Officer')
            ->assertJsonPath('data.incident.acknowledged_at', $acknowledgedAt->toIso8601String())
            ->assertJsonPath('data.presentation.state', 'response');
    }

    public function test_recently_resolved_state_expires_after_two_minutes(): void
    {
        [$area, , , $node] = $this->scenario('Published');
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'Resolved',
            'source' => 'physical',
            'triggered_at' => now()->subMinutes(5),
            'resolved_at' => now()->subSeconds(119),
        ]);
        Sanctum::actingAs($this->userWithPermission('dashboard.view'));

        $this->getJson("/api/areas/{$area->id}/digital-twin")
            ->assertOk()
            ->assertJsonPath('data.presentation.state', 'resolved')
            ->assertJsonPath('data.presentation.incident_id', $alert->id);

        $alert->update(['resolved_at' => now()->subSeconds(121)]);

        $this->getJson("/api/areas/{$area->id}/digital-twin")
            ->assertOk()
            ->assertJsonPath('data.presentation.state', 'normal')
            ->assertJsonPath('data.presentation.incident_id', null);
    }

    public function test_a_room_drawn_on_the_building_floor_plan_uses_that_plan_like_the_web(): void
    {
        [$area] = $this->scenario('Published');
        $building = \App\Models\Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $area->update(['building_id' => $building->id]);
        $shared = $building->floorPlans()->create(['name' => 'Ground floor', 'location' => 'Science Block', 'scan_source' => 'manual', 'status' => 'Published']);
        $shared->zones()->create(['area_id' => $area->id, 'name' => 'Main Laboratory', 'geometry_role' => \App\Models\FloorPlanZone::ROLE_ROOM_BOUNDARY, 'baseline_risk_level' => 'High', 'polygon' => [[.1, .1], [.4, .1], [.4, .5], [.1, .5]]]);
        $other = Area::query()->create(['code' => 'LAB-02', 'name' => 'Instrument Room', 'area_type' => 'Laboratory', 'status' => 'Active', 'building_id' => $building->id]);
        $shared->zones()->create(['area_id' => $other->id, 'name' => 'Instrument Room', 'baseline_risk_level' => 'Low', 'polygon' => [[.5, .1], [.9, .1], [.9, .5], [.5, .5]]]);
        Sanctum::actingAs($this->userWithPermission('dashboard.view'));

        $this->getJson('/api/areas')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.1.name', 'Main Laboratory');
        $this->getJson("/api/areas/{$area->id}/digital-twin")->assertOk()
            ->assertJsonPath('data.plan.id', $shared->id)
            ->assertJsonPath('data.plan.zones.0.area_id', $area->id)
            ->assertJsonPath('data.plan.zones.0.geometry_role', 'RoomBoundary');
        $this->getJson("/api/areas/{$other->id}/digital-twin")->assertOk()->assertJsonPath('data.plan.id', $shared->id);
    }

    public function test_an_offline_sensor_is_shown_as_a_device_problem_without_an_exit_route(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-30 14:00', config('app.operational_timezone')));
        [$area, $plan, , $node] = $this->scenario('Published');
        $plan->zones()->create(['name' => 'Safety Exit', 'baseline_risk_level' => 'Low', 'polygon' => [[.6, .7], [.9, .7], [.9, .9], [.6, .9]]]);
        $node->forceFill(['last_seen_at' => now()->subMinutes(20), 'last_heartbeat_at' => now()->subMinutes(20)])->save();
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Sensor Offline', 'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now()->subMinutes(19)]);
        Sanctum::actingAs($this->userWithPermission('dashboard.view'));

        $this->getJson("/api/areas/{$area->id}/digital-twin")->assertOk()
            ->assertJsonPath('data.presentation.alert_kind', 'device')
            ->assertJsonPath('data.presentation.exit_guidance', null)
            ->assertJsonPath('data.presentation.exit_guidance_status', 'not_required')
            ->assertJsonPath('data.presentation.evidence.0.metric', 'connection')
            ->assertJsonPath('data.presentation.evidence.0.message', 'NODE-001 has not reported since 13:40.');

        // An outage from an earlier day carries its date.
        $node->forceFill(['last_seen_at' => now()->subDays(19)->subMinutes(62), 'last_heartbeat_at' => null])->save();
        $this->getJson("/api/areas/{$area->id}/digital-twin")->assertOk()
            ->assertJsonPath('data.presentation.evidence.0.message', 'NODE-001 has not reported since 11 Nov 12:58.');
    }

    private function scenario(string $status): array
    {
        $area = Area::query()->create(['code' => 'LAB-01', 'name' => 'Main Laboratory', 'area_type' => 'Laboratory', 'status' => 'Active']);
        $plan = $area->floorPlans()->create(['name' => 'Main Plan', 'location' => $area->name, 'scan_source' => 'manual', 'status' => $status]);
        $zone = $plan->zones()->create(['name' => 'Chemical Workbench', 'baseline_risk_level' => 'High', 'polygon' => [[.1, .1], [.5, .1], [.5, .6], [.1, .6]]]);
        $node = SensorNode::query()->create(['area_id' => $area->id, 'floor_plan_zone_id' => $zone->id, 'map_x' => .3, 'map_y' => .3, 'node_code' => 'NODE-001', 'location' => $area->name, 'smoke_threshold' => 450, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        $type = AssetType::query()->create(['name' => 'Flammable Chemical', 'category' => 'Chemical', 'default_risk_level' => 'High', 'is_active' => true]);
        $asset = Asset::query()->create(['node_id' => $node->id, 'area_id' => $area->id, 'asset_type_id' => $type->id, 'floor_plan_zone_id' => $zone->id, 'map_x' => .2, 'map_y' => .25, 'asset_name' => 'Acetone Stock', 'asset_type' => $type->name, 'location' => $area->name, 'estimated_value' => 120, 'asset_status' => 'Active']);

        return [$area, $plan, $zone, $node, $asset];
    }

    private function userWithPermission(string $name): User
    {
        $permission = Permission::query()->firstOrCreate(['name' => $name], ['description' => $name]);
        $role = Role::query()->create(['role_name' => 'Role '.$name]);
        $role->permissions()->attach($permission);

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
