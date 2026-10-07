<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\FloorPlan;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SafetyDrill;
use App\Models\SafetyDrillTask;
use App\Models\User;
use App\Services\SafetyDrillService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class SafetyDrillApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_drill_endpoints_enforce_view_respond_and_manage_permissions(): void
    {
        $drill = SafetyDrill::factory()->create();

        Sanctum::actingAs($this->userWithPermissions(['admin.access']));
        $this->getJson('/api/safety-drills')->assertForbidden();
        $this->getJson('/api/safety-drills/assigned')->assertForbidden();
        $this->postJson('/api/safety-drills', [])->assertForbidden();

        Sanctum::actingAs($this->userWithPermissions(['drill.view']));
        $this->getJson('/api/safety-drills')->assertOk();
        $this->getJson("/api/safety-drills/{$drill->id}")->assertOk();
        $this->getJson('/api/safety-drills/assigned')->assertForbidden();

        Sanctum::actingAs($this->userWithPermissions(['drill.respond']));
        $this->getJson('/api/safety-drills/assigned')->assertOk();
        $this->getJson("/api/safety-drills/{$drill->id}")->assertForbidden();
    }

    public function test_manager_creation_rejects_a_floor_plan_from_another_area(): void
    {
        $manager = $this->userWithPermissions(['admin.access', 'drill.manage']);
        $firstArea = Area::query()->create(['code' => 'LAB-A', 'name' => 'Lab A', 'area_type' => 'Laboratory']);
        $secondArea = Area::query()->create(['code' => 'LAB-B', 'name' => 'Lab B', 'area_type' => 'Laboratory']);
        $otherPlan = FloorPlan::query()->create([
            'area_id' => $secondArea->id,
            'name' => 'Lab B Plan',
            'location' => 'Lab B',
            'scan_source' => 'manual',
        ]);

        Sanctum::actingAs($manager);
        $this->postJson('/api/safety-drills', [
            'area_id' => $firstArea->id,
            'floor_plan_id' => $otherPlan->id,
            'scenario' => SafetyDrill::SCENARIO_HIGH_TEMPERATURE,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('floor_plan_id');

        $this->assertDatabaseCount('safety_drills', 0);
    }

    public function test_only_a_manager_can_start_a_drill_through_the_api(): void
    {
        $drill = SafetyDrill::factory()->create(['status' => SafetyDrill::STATUS_READY]);

        Sanctum::actingAs($this->userWithPermissions(['admin.access']));
        $this->postJson("/api/safety-drills/{$drill->id}/start", ['send_telegram' => true])
            ->assertForbidden();

        $manager = $this->userWithPermissions(['admin.access', 'drill.manage']);
        $service = Mockery::mock(SafetyDrillService::class);
        $service->shouldReceive('start')
            ->once()
            ->withArgs(fn (SafetyDrill $received, User $actor, bool $sendTelegram): bool => $received->is($drill)
                && $actor->is($manager)
                && $sendTelegram)
            ->andReturnUsing(function (SafetyDrill $received): SafetyDrill {
                $received->update(['status' => SafetyDrill::STATUS_RUNNING, 'started_at' => now()]);

                return $received->fresh();
            });
        $this->app->instance(SafetyDrillService::class, $service);

        Sanctum::actingAs($manager);
        $this->postJson("/api/safety-drills/{$drill->id}/start", ['send_telegram' => true])
            ->assertOk()
            ->assertJsonPath('status', SafetyDrill::STATUS_RUNNING);
    }

    public function test_assigned_endpoint_returns_only_the_current_users_tasks_without_cross_area_leakage(): void
    {
        $responder = $this->userWithPermissions(['drill.respond']);
        $otherResponder = $this->userWithPermissions(['drill.respond']);
        $mine = SafetyDrill::factory()->create(['status' => SafetyDrill::STATUS_RUNNING]);
        $other = SafetyDrill::factory()->create(['status' => SafetyDrill::STATUS_RUNNING]);
        SafetyDrillTask::factory()->for($mine, 'drill')->create([
            'assigned_to' => $responder->id,
            'status' => SafetyDrillTask::STATUS_ASSIGNED,
        ]);
        SafetyDrillTask::factory()->for($mine, 'drill')->create([
            'sequence' => 2,
            'assigned_to' => $otherResponder->id,
            'status' => SafetyDrillTask::STATUS_ASSIGNED,
        ]);
        SafetyDrillTask::factory()->for($other, 'drill')->create([
            'assigned_to' => $otherResponder->id,
            'status' => SafetyDrillTask::STATUS_ASSIGNED,
        ]);

        Sanctum::actingAs($responder);
        $response = $this->getJson('/api/safety-drills/assigned')->assertOk();

        $response->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id)
            ->assertJsonPath('data.0.area_id', $mine->area_id)
            ->assertJsonCount(1, 'data.0.tasks')
            ->assertJsonPath('data.0.tasks.0.assigned_to.id', $responder->id);
    }

    public function test_responder_can_open_only_a_drill_assigned_to_them(): void
    {
        $responder = $this->userWithPermissions(['drill.respond']);
        $mine = SafetyDrill::factory()->create(['status' => SafetyDrill::STATUS_RUNNING]);
        $other = SafetyDrill::factory()->create(['status' => SafetyDrill::STATUS_RUNNING]);
        SafetyDrillTask::factory()->for($mine, 'drill')->create([
            'assigned_to' => $responder->id,
            'status' => SafetyDrillTask::STATUS_ASSIGNED,
        ]);

        Sanctum::actingAs($responder);
        $this->getJson("/api/safety-drills/{$mine->id}")
            ->assertOk()
            ->assertJsonPath('id', $mine->id);
        $this->getJson("/api/safety-drills/{$other->id}")->assertForbidden();
    }

    public function test_only_the_active_assignee_can_transition_a_running_drill_task(): void
    {
        $assignee = $this->userWithPermissions(['drill.respond']);
        $otherResponder = $this->userWithPermissions(['drill.respond']);
        $task = $this->assignedTask($assignee);

        Sanctum::actingAs($otherResponder);
        $this->patchJson("/api/safety-drill-tasks/{$task->id}", [
            'status' => SafetyDrillTask::STATUS_IN_PROGRESS,
            'expected_version' => 0,
        ])->assertForbidden();

        Sanctum::actingAs($assignee);
        $this->patchJson("/api/safety-drill-tasks/{$task->id}", [
            'status' => SafetyDrillTask::STATUS_IN_PROGRESS,
            'expected_version' => 0,
        ])->assertOk()
            ->assertJsonPath('status', SafetyDrillTask::STATUS_IN_PROGRESS)
            ->assertJsonPath('lock_version', 1);

        $this->assertDatabaseCount('safety_drill_task_events', 1);
        $this->assertDatabaseCount('activity_logs', 1);
    }

    public function test_manager_can_assign_a_pending_task_to_an_active_responder(): void
    {
        $manager = $this->userWithPermissions(['admin.access', 'drill.manage']);
        $responder = $this->userWithPermissions(['drill.respond']);
        $drill = SafetyDrill::factory()->create(['status' => SafetyDrill::STATUS_DRAFT]);
        $task = SafetyDrillTask::factory()->for($drill, 'drill')->create([
            'status' => SafetyDrillTask::STATUS_PENDING,
            'assigned_to' => null,
            'lock_version' => 0,
        ]);

        Sanctum::actingAs($manager);
        $this->postJson("/api/safety-drill-tasks/{$task->id}/assign", [
            'user_id' => $responder->id,
            'expected_version' => 0,
        ])->assertOk()
            ->assertJsonPath('status', SafetyDrillTask::STATUS_ASSIGNED)
            ->assertJsonPath('assigned_to.id', $responder->id)
            ->assertJsonPath('lock_version', 1);

        $this->assertDatabaseHas('safety_drill_task_events', [
            'safety_drill_task_id' => $task->id,
            'previous_status' => SafetyDrillTask::STATUS_PENDING,
            'new_status' => SafetyDrillTask::STATUS_ASSIGNED,
            'actor_id' => $manager->id,
        ]);
    }

    public function test_assigned_task_cannot_skip_in_progress_and_complete_directly(): void
    {
        $assignee = $this->userWithPermissions(['drill.respond']);
        $task = $this->assignedTask($assignee);
        Sanctum::actingAs($assignee);

        $this->patchJson("/api/safety-drill-tasks/{$task->id}", [
            'status' => SafetyDrillTask::STATUS_COMPLETED,
            'expected_version' => 0,
        ])->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->assertDatabaseCount('safety_drill_task_events', 0);
    }

    public function test_inactive_assignee_is_rejected_by_the_api_boundary(): void
    {
        $assignee = $this->userWithPermissions(['drill.respond'], 'Inactive');
        $task = $this->assignedTask($assignee);

        Sanctum::actingAs($assignee);
        $this->patchJson("/api/safety-drill-tasks/{$task->id}", [
            'status' => SafetyDrillTask::STATUS_IN_PROGRESS,
            'expected_version' => 0,
        ])->assertForbidden();

        $this->assertSame(SafetyDrillTask::STATUS_ASSIGNED, $task->fresh()->status);
        $this->assertDatabaseCount('safety_drill_task_events', 0);
    }

    public function test_transition_uses_server_timestamps_and_ignores_client_timestamp_fields(): void
    {
        Carbon::setTestNow('2026-10-05 09:15:30');
        $assignee = $this->userWithPermissions(['drill.respond']);
        $task = $this->assignedTask($assignee);

        Sanctum::actingAs($assignee);
        $this->patchJson("/api/safety-drill-tasks/{$task->id}", [
            'status' => SafetyDrillTask::STATUS_IN_PROGRESS,
            'expected_version' => 0,
            'started_at' => '1999-01-01T00:00:00Z',
            'completed_at' => '1999-01-01T00:00:00Z',
        ])->assertOk()
            ->assertJsonPath('started_at', '2026-10-05T17:15:30+00:00')
            ->assertJsonPath('completed_at', null);

        $this->assertDatabaseHas('safety_drill_task_events', [
            'safety_drill_task_id' => $task->id,
            'occurred_at' => '2026-10-05 17:15:30',
        ]);
    }

    public function test_skipped_and_unable_transitions_require_a_note(): void
    {
        $assignee = $this->userWithPermissions(['drill.respond']);
        $task = $this->assignedTask($assignee);
        Sanctum::actingAs($assignee);

        foreach ([SafetyDrillTask::STATUS_SKIPPED, SafetyDrillTask::STATUS_UNABLE] as $status) {
            $this->patchJson("/api/safety-drill-tasks/{$task->id}", [
                'status' => $status,
                'expected_version' => 0,
            ])->assertUnprocessable()->assertJsonValidationErrors('note');
        }

        $this->patchJson("/api/safety-drill-tasks/{$task->id}", [
            'status' => SafetyDrillTask::STATUS_UNABLE,
            'note' => 'Access route was unavailable during the drill.',
            'expected_version' => 0,
        ])->assertOk()->assertJsonPath('outcome_note', 'Access route was unavailable during the drill.');
    }

    public function test_task_is_immutable_after_the_drill_is_completed_or_cancelled(): void
    {
        $assignee = $this->userWithPermissions(['drill.respond']);
        Sanctum::actingAs($assignee);

        foreach ([SafetyDrill::STATUS_COMPLETED, SafetyDrill::STATUS_CANCELLED] as $drillStatus) {
            $task = $this->assignedTask($assignee, $drillStatus);
            $this->patchJson("/api/safety-drill-tasks/{$task->id}", [
                'status' => SafetyDrillTask::STATUS_IN_PROGRESS,
                'expected_version' => 0,
            ])->assertUnprocessable()->assertJsonValidationErrors('status');
        }

        $this->assertDatabaseCount('safety_drill_task_events', 0);
    }

    private function assignedTask(User $assignee, string $drillStatus = SafetyDrill::STATUS_RUNNING): SafetyDrillTask
    {
        $drill = SafetyDrill::factory()->create(['status' => $drillStatus]);

        return SafetyDrillTask::factory()->for($drill, 'drill')->create([
            'assigned_to' => $assignee->id,
            'assigned_at' => now()->subMinute(),
            'status' => SafetyDrillTask::STATUS_ASSIGNED,
            'lock_version' => 0,
        ]);
    }

    /** @param list<string> $permissions */
    private function userWithPermissions(array $permissions, string $status = 'Active'): User
    {
        $role = Role::query()->create(['role_name' => 'Role '.uniqid()]);
        foreach ($permissions as $permission) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $permission]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => $status]);
    }
}
