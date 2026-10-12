<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SafetyDrill;
use App\Models\SensorHealthEvent;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IncidentReplayApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_user_receives_matching_read_only_replay_evidence(): void
    {
        [$area, $plan, $node, $alert] = $this->scenario('Published');
        $alert->notifications()->create(['message_status' => 'sent', 'sent_at' => now()]);
        SensorHealthEvent::query()->create([
            'node_id' => $node->id,
            'from_status' => 'Online',
            'to_status' => 'Delayed',
            'reason' => 'Late heartbeat',
            'observed_at' => now(),
        ]);
        $user = $this->userWithPermissions(['alert.view']);
        Sanctum::actingAs($user);
        $before = $this->operationalSnapshot();

        $response = $this->getJson("/api/alerts/{$alert->id}/replay");
        $response->assertOk()
            ->assertJsonPath('data.alert.id', $alert->id)
            ->assertJsonPath('data.alert.area_id', $area->id)
            ->assertJsonPath('data.alert.source', 'simulation')
            ->assertJsonPath('data.plan.id', $plan->id);
        $this->getJson("/api/alerts/{$alert->id}/replay")->assertOk();

        $this->assertSame($before, $this->operationalSnapshot());
    }

    public function test_user_without_alert_view_permission_is_forbidden(): void
    {
        [, , , $alert] = $this->scenario('Published');
        Sanctum::actingAs($this->userWithPermissions(['dashboard.view']));

        $this->getJson("/api/alerts/{$alert->id}/replay")->assertForbidden();
    }

    public function test_non_manager_requires_published_plan_but_manager_can_replay_without_one(): void
    {
        [, $plan, , $alert] = $this->scenario('Ready');
        $plan->delete();

        Sanctum::actingAs($this->userWithPermissions(['alert.view']));
        $this->getJson("/api/alerts/{$alert->id}/replay")->assertForbidden();

        Sanctum::actingAs($this->userWithPermissions(['alert.view', 'settings.manage']));
        $this->getJson("/api/alerts/{$alert->id}/replay")
            ->assertOk()
            ->assertJsonPath('data.plan', null)
            ->assertJsonFragment(['Floor plan unavailable']);
    }

    public function test_replay_for_alert_in_inactive_area_is_not_found(): void
    {
        [$area, , , $alert] = $this->scenario('Published');
        $area->update(['status' => 'Inactive']);
        Sanctum::actingAs($this->userWithPermissions(['alert.view', 'settings.manage']));

        $this->getJson("/api/alerts/{$alert->id}/replay")->assertNotFound();
    }

    public function test_linked_drill_replay_requires_drill_view_and_returns_same_identity_without_mutation(): void
    {
        [$area, $plan, , $alert] = $this->scenario('Published');
        $drill = SafetyDrill::factory()->create([
            'area_id' => $area->id,
            'floor_plan_id' => $plan->id,
            'alert_event_id' => $alert->id,
            'reference' => 'DRL-0099',
            'scorecard_snapshot' => ['total' => 73],
            'demo_rating' => 73,
        ]);
        Sanctum::actingAs($this->userWithPermissions(['alert.view']));
        $this->getJson("/api/alerts/{$alert->id}/replay")->assertForbidden();

        Sanctum::actingAs($this->userWithPermissions(['alert.view', 'drill.view']));
        $before = $this->operationalSnapshot();
        $this->getJson("/api/alerts/{$alert->id}/replay")
            ->assertOk()
            ->assertJsonPath('data.alert.id', $alert->id)
            ->assertJsonPath('data.drill.id', $drill->id)
            ->assertJsonPath('data.drill.reference', 'DRL-0099')
            ->assertJsonPath('data.drill.scorecard_snapshot.total', 73);
        $this->assertSame($before, $this->operationalSnapshot());
    }

    private function scenario(string $planStatus): array
    {
        $building = Building::query()->create([
            'code' => 'BLD-SCI-'.uniqid(),
            'name' => 'Science Block '.uniqid(),
        ]);
        $area = Area::query()->create([
            'building_id' => $building->id,
            'code' => 'LAB-01',
            'name' => 'Main Laboratory',
            'area_type' => 'Laboratory',
            'status' => 'Active',
        ]);
        $plan = $building->floorPlans()->create([
            'name' => 'Main Plan',
            'floor_label' => 'Ground',
            'location' => $area->name,
            'scan_source' => 'manual',
            'status' => $planStatus,
        ]);
        $zone = $plan->zones()->create([
            'area_id' => $area->id,
            'name' => 'Chemical Workbench',
            'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.6], [0.1, 0.6]],
        ]);
        $node = SensorNode::query()->create([
            'area_id' => $area->id,
            'floor_plan_zone_id' => $zone->id,
            'node_code' => 'NODE-001',
            'location' => $area->name,
            'smoke_threshold' => 400,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);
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

        return [$area, $plan, $node, $alert];
    }

    private function userWithPermissions(array $names): User
    {
        $role = Role::query()->create(['role_name' => 'Replay role '.uniqid()]);
        foreach ($names as $name) {
            $permission = Permission::query()->firstOrCreate(['name' => $name]);
            $role->permissions()->attach($permission);
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }

    private function operationalSnapshot(): array
    {
        return collect([
            'alert_events',
            'sensor_readings',
            'notification_logs',
            'alert_asset_snapshots',
            'sensor_health_events',
            'alert_acknowledgements',
            'activity_logs',
            'safety_drills',
            'safety_drill_tasks',
            'safety_drill_task_events',
        ])->mapWithKeys(fn (string $table) => [
            $table => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        ])->all();
    }
}
