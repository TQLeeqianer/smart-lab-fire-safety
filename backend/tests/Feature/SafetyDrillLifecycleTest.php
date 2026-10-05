<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SafetyDrill;
use App\Models\SafetyDrillTask;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\SafetyDrillService;
use App\Services\SafetyDrillTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SafetyDrillLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_snapshots_template_tasks_and_moves_draft_to_ready(): void
    {
        [$area, $plan] = $this->readyTwin('READY');
        $actor = $this->userWithPermissions(['drill.manage']);
        $responder = $this->userWithPermissions(['drill.respond']);
        $assignments = $this->assignments(SafetyDrill::SCENARIO_HIGH_TEMPERATURE, $responder);

        $drill = app(SafetyDrillService::class)->create([
            'area_id' => $area->id,
            'floor_plan_id' => $plan->id,
            'scenario' => SafetyDrill::SCENARIO_HIGH_TEMPERATURE,
            'assignments' => $assignments,
        ], $actor);

        $this->assertSame('DRL-0001', $drill->reference);
        $this->assertSame(SafetyDrill::STATUS_DRAFT, $drill->status);
        $this->assertSame(SafetyDrill::SOURCE_SIMULATION, $drill->source);
        $this->assertSame('high_temperature', $drill->scenario_snapshot['scenario']);
        $this->assertSame(1, $drill->training_profile_snapshot['version']);
        $this->assertCount(5, $drill->tasks);
        $this->assertSame([1, 2, 3, 4, 5], $drill->tasks->pluck('sequence')->all());
        $this->assertTrue($drill->tasks->every(fn (SafetyDrillTask $task): bool => $task->assigned_to === $responder->id
            && $task->status === SafetyDrillTask::STATUS_ASSIGNED));

        $ready = app(SafetyDrillService::class)->markReady($drill, $actor);

        $this->assertSame(SafetyDrill::STATUS_READY, $ready->status);
        $this->assertDatabaseHas('activity_logs', ['action' => 'safety_drill.created', 'subject_id' => $drill->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'safety_drill.ready', 'subject_id' => $drill->id]);
    }

    public function test_mark_ready_rejects_missing_or_inactive_assignees(): void
    {
        [$area, $plan] = $this->readyTwin('ASSIGN');
        $actor = $this->userWithPermissions(['drill.manage']);
        $service = app(SafetyDrillService::class);
        $unassigned = $service->create([
            'area_id' => $area->id,
            'floor_plan_id' => $plan->id,
            'scenario' => SafetyDrill::SCENARIO_HIGH_SMOKE,
        ], $actor);

        $this->expectValidationError('tasks', fn () => $service->markReady($unassigned, $actor));

        $inactive = $this->userWithPermissions(['drill.respond'], 'Inactive');
        $inactiveDrill = $service->create([
            'area_id' => $area->id,
            'floor_plan_id' => $plan->id,
            'scenario' => SafetyDrill::SCENARIO_FLAME_DETECTED,
            'assignments' => $this->assignments(SafetyDrill::SCENARIO_FLAME_DETECTED, $inactive),
        ], $actor);

        $this->expectValidationError('tasks', fn () => $service->markReady($inactiveDrill, $actor));
    }

    public function test_create_rejects_a_floor_plan_from_another_area(): void
    {
        [$area] = $this->readyTwin('FIRST');
        [, $otherPlan] = $this->readyTwin('SECOND');
        $actor = $this->userWithPermissions(['drill.manage']);

        $this->expectValidationError('floor_plan_id', fn () => app(SafetyDrillService::class)->create([
            'area_id' => $area->id,
            'floor_plan_id' => $otherPlan->id,
            'scenario' => SafetyDrill::SCENARIO_SENSOR_OFFLINE,
        ], $actor));
    }

    public function test_completion_requires_running_state_terminal_required_tasks_and_resolution_evidence(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-05 09:30:00', config('app.operational_timezone')));
        [$area, $plan] = $this->readyTwin('COMPLETE');
        $actor = $this->userWithPermissions(['drill.manage']);
        $responder = $this->userWithPermissions(['drill.respond']);
        $service = app(SafetyDrillService::class);
        $drill = $service->create([
            'area_id' => $area->id,
            'floor_plan_id' => $plan->id,
            'scenario' => SafetyDrill::SCENARIO_SENSOR_OFFLINE,
            'assignments' => $this->assignments(SafetyDrill::SCENARIO_SENSOR_OFFLINE, $responder),
        ], $actor);

        $this->expectValidationError('status', fn () => $service->complete($drill, 'Restored', 'Training evidence recorded.', $actor));

        $drill->update(['status' => SafetyDrill::STATUS_RUNNING]);
        $drill->tasks()->first()->update(['status' => SafetyDrillTask::STATUS_IN_PROGRESS]);
        $drill->tasks()->get()->skip(1)->each->update(['status' => SafetyDrillTask::STATUS_COMPLETED]);
        $this->expectValidationError('tasks', fn () => $service->complete($drill->fresh(), 'Restored', 'Training evidence recorded.', $actor));

        $drill->tasks()->first()->update(['status' => SafetyDrillTask::STATUS_COMPLETED]);
        $this->expectValidationError('resolution_outcome', fn () => $service->complete($drill->fresh(), '', 'Training evidence recorded.', $actor));
        $this->expectValidationError('resolution_remarks', fn () => $service->complete($drill->fresh(), 'Restored', ' ', $actor));

        $completed = $service->complete($drill->fresh(), 'Monitoring restored', 'All simulated response evidence was reviewed.', $actor);

        $this->assertSame(SafetyDrill::STATUS_COMPLETED, $completed->status);
        $this->assertSame('Monitoring restored', $completed->resolution_outcome);
        $this->assertSame('2026-10-05 09:30:00', $completed->completed_at->format('Y-m-d H:i:s'));
        $this->assertSame($actor->id, $completed->completed_by);
        $this->assertDatabaseHas('activity_logs', ['action' => 'safety_drill.completed', 'subject_id' => $drill->id]);
    }

    public function test_cancellation_requires_a_reason_and_only_open_drills_can_be_cancelled(): void
    {
        [$area, $plan] = $this->readyTwin('CANCEL');
        $actor = $this->userWithPermissions(['drill.manage']);
        $service = app(SafetyDrillService::class);
        $drill = $service->create([
            'area_id' => $area->id,
            'floor_plan_id' => $plan->id,
            'scenario' => SafetyDrill::SCENARIO_HIGH_SMOKE,
        ], $actor);

        $this->expectValidationError('cancellation_reason', fn () => $service->cancel($drill, ' ', $actor));
        $cancelled = $service->cancel($drill, 'Scenario reset requested by the drill director.', $actor);

        $this->assertSame(SafetyDrill::STATUS_CANCELLED, $cancelled->status);
        $this->assertSame('Cancelled', $cancelled->resolution_outcome);
        $this->assertSame('Scenario reset requested by the drill director.', $cancelled->resolution_remarks);
        $this->assertSame($actor->id, $cancelled->cancelled_by);
        $this->assertNotNull($cancelled->cancelled_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'safety_drill.cancelled', 'subject_id' => $drill->id]);
        $this->expectValidationError('status', fn () => $service->cancel($cancelled, 'Try again.', $actor));
    }

    /** @return array{Area, FloorPlan} */
    private function readyTwin(string $suffix): array
    {
        $area = Area::query()->create([
            'code' => 'LAB-'.$suffix,
            'name' => 'Laboratory '.$suffix,
            'area_type' => 'Laboratory',
        ]);
        $plan = $area->floorPlans()->create([
            'name' => 'Plan '.$suffix,
            'location' => $area->name,
            'image_path' => 'floor-plans/'.$suffix.'.png',
            'scan_source' => 'manual',
            'status' => 'Published',
        ]);
        $zone = $plan->zones()->create([
            'name' => 'Operational Zone',
            'zone_type' => FloorPlanZone::TYPE_OPERATIONAL,
            'polygon' => [[0.1, 0.1], [0.45, 0.1], [0.45, 0.45]],
        ]);
        $plan->zones()->create([
            'name' => 'Exit',
            'zone_type' => FloorPlanZone::TYPE_EXIT,
            'polygon' => [[0.55, 0.55], [0.9, 0.55], [0.9, 0.9]],
        ]);
        SensorNode::query()->create([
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

        return [$area, $plan];
    }

    /** @return array<string, int> */
    private function assignments(string $scenario, User $user): array
    {
        return collect(app(SafetyDrillTemplateService::class)->templates()[$scenario]['tasks'])
            ->mapWithKeys(fn (array $task): array => [$task['code'] => $user->id])
            ->all();
    }

    /** @param list<string> $permissions */
    private function userWithPermissions(array $permissions, string $status = 'Active'): User
    {
        $role = Role::query()->create(['role_name' => 'Drill '.uniqid()]);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => $status]);
    }

    private function expectValidationError(string $key, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected validation error for {$key}.");
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($key, $exception->errors());
        }
    }
}
