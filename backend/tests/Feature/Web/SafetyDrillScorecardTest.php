<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SafetyDrill;
use App\Models\SafetyDrillTask;
use App\Models\SensorNode;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SafetyDrillService;
use App\Services\SafetyDrillTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SafetyDrillScorecardTest extends TestCase
{
    use RefreshDatabase;

    public function test_training_target_boundaries_are_accepted(): void
    {
        $this->actingAs($this->userWithPermissions(['settings.manage']));

        Livewire::test('admin.system-settings')
            ->set('acknowledgementTargetSeconds', 1)
            ->set('responseStartTargetSeconds', 1)
            ->call('saveTrainingTargets')
            ->assertHasNoErrors();

        Livewire::test('admin.system-settings')
            ->set('acknowledgementTargetSeconds', 3600)
            ->set('responseStartTargetSeconds', 7200)
            ->call('saveTrainingTargets')
            ->assertHasNoErrors();
    }

    public function test_training_targets_validate_and_started_drill_keeps_original_snapshot(): void
    {
        $actor = $this->userWithPermissions(['drill.manage', 'settings.manage']);
        $this->actingAs($actor);

        Livewire::test('admin.system-settings')
            ->set('acknowledgementTargetSeconds', 0)
            ->set('responseStartTargetSeconds', 7201)
            ->call('saveTrainingTargets')
            ->assertHasErrors(['acknowledgementTargetSeconds', 'responseStartTargetSeconds']);

        Livewire::test('admin.system-settings')
            ->set('acknowledgementTargetSeconds', 30)
            ->set('responseStartTargetSeconds', 90)
            ->call('saveTrainingTargets')
            ->assertHasNoErrors()
            ->assertDispatched('settings-saved');

        [$area, $plan, $responder] = $this->readyTwin($actor);
        $service = app(SafetyDrillService::class);
        $drill = $service->create([
            'area_id' => $area->id,
            'floor_plan_id' => $plan->id,
            'scenario' => SafetyDrill::SCENARIO_HIGH_TEMPERATURE,
            'assignments' => collect(app(SafetyDrillTemplateService::class)->templates()[SafetyDrill::SCENARIO_HIGH_TEMPERATURE]['tasks'])
                ->mapWithKeys(fn (array $task): array => [$task['code'] => $responder->id])->all(),
        ], $actor);
        $started = $service->start($service->markReady($drill, $actor), $actor, false);

        Livewire::test('admin.system-settings')
            ->set('acknowledgementTargetSeconds', 300)
            ->set('responseStartTargetSeconds', 600)
            ->call('saveTrainingTargets')
            ->assertHasNoErrors();

        $this->assertSame(30, $started->fresh()->training_profile_snapshot['acknowledgement_target_seconds']);
        $this->assertSame(90, $started->fresh()->training_profile_snapshot['response_start_target_seconds']);
        $this->assertSame(300, SystemSetting::settingValue('safety_drill_training_profile')['acknowledgement_target_seconds']);
    }

    public function test_completion_stores_immutable_score_and_route_renders_evidence_gaps(): void
    {
        $actor = $this->userWithPermissions(['admin.access', 'drill.manage', 'drill.view']);
        $drill = SafetyDrill::factory()->create([
            'status' => SafetyDrill::STATUS_RUNNING,
            'started_at' => now()->subMinutes(2),
            'training_profile_snapshot' => [
                'version' => 1,
                'acknowledgement_target_seconds' => 60,
                'response_start_target_seconds' => 120,
            ],
        ]);
        $node = SensorNode::query()->create([
            'area_id' => $drill->area_id,
            'node_code' => 'NODE-SCORECARD',
            'location' => 'Scorecard Laboratory',
            'smoke_threshold' => 400,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'High Smoke Level',
            'severity_level' => 'High',
            'alert_status' => 'Resolved',
            'source' => 'simulation',
            'triggered_at' => now()->subMinutes(2),
        ]);
        $drill->update(['alert_event_id' => $alert->id]);
        SafetyDrillTask::factory()->for($drill, 'drill')->create([
            'required' => true,
            'status' => SafetyDrillTask::STATUS_COMPLETED,
        ]);

        $completed = app(SafetyDrillService::class)->complete($drill, 'Scenario contained', 'Evidence reviewed by the drill director.', $actor);

        $this->assertSame(SafetyDrill::STATUS_COMPLETED, $completed->status);
        $this->assertSame(45, $completed->demo_rating);
        $this->assertSame(45, $completed->scorecard_snapshot['total']);
        $snapshot = $completed->scorecard_snapshot;
        SystemSetting::putValue('safety_drill_training_profile', ['version' => 99, 'acknowledgement_target_seconds' => 1, 'response_start_target_seconds' => 1]);
        $this->assertSame($snapshot, $completed->fresh()->scorecard_snapshot);

        $this->actingAs($actor)
            ->get(route('admin.safety-drills.scorecard', $completed))
            ->assertOk()
            ->assertSee('Demo Rating')
            ->assertSee($completed->reference)
            ->assertSee('ALT-'.str_pad((string) $alert->id, 4, '0', STR_PAD_LEFT))
            ->assertSee('SIMULATION')
            ->assertSee('45 / 100')
            ->assertSee('Training metric — not a safety certification')
            ->assertSee('Alert acknowledgement')
            ->assertSee('Response started')
            ->assertSee('Required tasks')
            ->assertSee('Notification delivery')
            ->assertSee('Resolution evidence')
            ->assertSee('No acknowledgement evidence was recorded.');
    }

    public function test_scorecard_requires_drill_view_permission(): void
    {
        $drill = SafetyDrill::factory()->create(['scorecard_snapshot' => ['total' => 0, 'dimensions' => []]]);
        $this->actingAs($this->userWithPermissions(['admin.access']))
            ->get(route('admin.safety-drills.scorecard', $drill))
            ->assertForbidden();
    }

    /** @return array{Area, FloorPlan, User} */
    private function readyTwin(User $actor): array
    {
        $area = Area::query()->create(['code' => 'LAB-SCORE', 'name' => 'Score Lab', 'area_type' => 'Laboratory']);
        $plan = $area->floorPlans()->create(['name' => 'Score Plan', 'location' => 'Score Lab', 'image_path' => 'floor-plans/score.png', 'scan_source' => 'manual', 'status' => 'Published', 'created_by' => $actor->id]);
        $zone = $plan->zones()->create(['name' => 'Operational', 'zone_type' => FloorPlanZone::TYPE_OPERATIONAL, 'polygon' => [[.1, .1], [.4, .1], [.4, .4]]]);
        $plan->zones()->create(['name' => 'Exit', 'zone_type' => FloorPlanZone::TYPE_EXIT, 'polygon' => [[.6, .6], [.9, .6], [.9, .9]]]);
        SensorNode::query()->create(['area_id' => $area->id, 'floor_plan_zone_id' => $zone->id, 'map_x' => .2, 'map_y' => .2, 'node_code' => 'NODE-SCORE', 'location' => 'Score Lab', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        $responder = $this->userWithPermissions(['drill.respond']);

        return [$area, $plan, $responder];
    }

    /** @param list<string> $permissions */
    private function userWithPermissions(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Score '.uniqid()]);
        foreach ($permissions as $permission) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $permission]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
