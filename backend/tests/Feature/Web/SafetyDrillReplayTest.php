<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SafetyDrill;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SafetyDrillReplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_replay_shows_linked_drill_and_stored_score_without_writes(): void
    {
        $building = Building::query()->create(['code' => 'BLD-REPLAY', 'name' => 'Replay Block']);
        $area = Area::query()->create(['building_id' => $building->id, 'code' => 'LAB-REPLAY', 'name' => 'Replay Lab', 'area_type' => 'Laboratory']);
        $plan = $building->floorPlans()->create(['name' => 'Replay Plan', 'floor_label' => 'Ground', 'location' => 'Replay Block', 'status' => 'Published', 'scan_source' => 'manual']);
        $zone = $plan->zones()->create(['area_id' => $area->id, 'name' => 'Zone A', 'polygon' => [[.1, .1], [.5, .1], [.5, .5]]]);
        $node = SensorNode::query()->create(['area_id' => $area->id, 'floor_plan_zone_id' => $zone->id, 'node_code' => 'NODE-REPLAY', 'location' => 'Replay Lab', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        $alert = AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'High Smoke Level', 'severity_level' => 'High', 'alert_status' => 'Resolved', 'source' => 'simulation', 'triggered_at' => now()->subMinute(), 'resolved_at' => now()]);
        $drill = SafetyDrill::factory()->create(['area_id' => $area->id, 'floor_plan_id' => $plan->id, 'alert_event_id' => $alert->id, 'reference' => 'DRL-WEB-01', 'status' => SafetyDrill::STATUS_COMPLETED, 'source' => 'simulation', 'resolution_outcome' => 'Contained', 'resolution_remarks' => 'Reviewed.', 'scorecard_snapshot' => ['total' => 88, 'label' => 'Training metric — not a safety certification'], 'demo_rating' => 88, 'started_at' => now()->subMinute(), 'completed_at' => now()]);
        $user = $this->userWithPermissions(['admin.access', 'dashboard.view', 'alert.view', 'drill.view']);
        $before = DB::table('activity_logs')->count();

        $this->actingAs($user)
            ->get(route('admin.areas.twin', $area).'?presentation=1&replay='.$alert->id)
            ->assertOk()
            ->assertSee('DRILL')
            ->assertSee('DRL-WEB-01')
            ->assertSee('88 / 100')
            ->assertSee('Contained')
            ->assertSee(route('admin.safety-drills.scorecard', $drill));

        $this->assertSame($before, DB::table('activity_logs')->count());
        $this->assertSame(88, $drill->fresh()->scorecard_snapshot['total']);
    }

    /** @param list<string> $permissions */
    private function userWithPermissions(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Replay '.uniqid()]);
        foreach ($permissions as $permission) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $permission]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
