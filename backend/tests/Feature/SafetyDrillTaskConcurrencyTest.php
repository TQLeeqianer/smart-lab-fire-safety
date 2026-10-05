<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\SafetyDrill;
use App\Models\SafetyDrillTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SafetyDrillTaskConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_stale_transition_returns_current_task_without_creating_a_second_event(): void
    {
        $role = Role::query()->create(['role_name' => 'Responder']);
        $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'drill.respond']));
        $responder = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
        $drill = SafetyDrill::factory()->create(['status' => SafetyDrill::STATUS_RUNNING]);
        $task = SafetyDrillTask::factory()->for($drill, 'drill')->create([
            'assigned_to' => $responder->id,
            'assigned_at' => now()->subMinute(),
            'status' => SafetyDrillTask::STATUS_ASSIGNED,
            'lock_version' => 0,
        ]);
        Sanctum::actingAs($responder);

        $payload = [
            'status' => SafetyDrillTask::STATUS_IN_PROGRESS,
            'expected_version' => 0,
        ];
        $this->patchJson("/api/safety-drill-tasks/{$task->id}", $payload)
            ->assertOk()
            ->assertJsonPath('lock_version', 1);

        $this->patchJson("/api/safety-drill-tasks/{$task->id}", $payload)
            ->assertConflict()
            ->assertJsonPath('message', 'This task changed after it was loaded. Refresh and try again.')
            ->assertJsonPath('task.id', $task->id)
            ->assertJsonPath('task.status', SafetyDrillTask::STATUS_IN_PROGRESS)
            ->assertJsonPath('task.lock_version', 1);

        $this->assertDatabaseCount('safety_drill_task_events', 1);
        $this->assertDatabaseCount('activity_logs', 1);
    }
}
