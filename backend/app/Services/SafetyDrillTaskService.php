<?php

namespace App\Services;

use App\Models\SafetyDrill;
use App\Models\SafetyDrillTask;
use App\Models\SafetyDrillTaskEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class SafetyDrillTaskService
{
    private const TRANSITIONS = [
        SafetyDrillTask::STATUS_ASSIGNED => [
            SafetyDrillTask::STATUS_IN_PROGRESS,
            SafetyDrillTask::STATUS_SKIPPED,
            SafetyDrillTask::STATUS_UNABLE,
        ],
        SafetyDrillTask::STATUS_IN_PROGRESS => [
            SafetyDrillTask::STATUS_COMPLETED,
            SafetyDrillTask::STATUS_SKIPPED,
            SafetyDrillTask::STATUS_UNABLE,
        ],
    ];

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function transition(
        SafetyDrillTask $task,
        string $to,
        User $actor,
        ?string $note,
        int $expectedVersion,
    ): SafetyDrillTask {
        return DB::transaction(function () use ($task, $to, $actor, $note, $expectedVersion): SafetyDrillTask {
            $locked = SafetyDrillTask::query()
                ->with(['drill', 'assignee.role.permissions'])
                ->lockForUpdate()
                ->findOrFail($task->id);

            abort_unless(
                $actor->user_status === 'Active'
                && $actor->hasPermission('drill.respond')
                && (int) $locked->assigned_to === (int) $actor->id,
                403,
            );
            $this->ensureCurrentVersion($locked, $expectedVersion);
            if ($locked->drill->status !== SafetyDrill::STATUS_RUNNING) {
                throw ValidationException::withMessages(['status' => 'Tasks can only be updated while the drill is Running.']);
            }
            if (! in_array($to, self::TRANSITIONS[$locked->status] ?? [], true)) {
                throw ValidationException::withMessages(['status' => "The task cannot move from {$locked->status} to {$to}."]);
            }

            $trimmedNote = trim((string) $note);
            if (in_array($to, [SafetyDrillTask::STATUS_SKIPPED, SafetyDrillTask::STATUS_UNABLE], true) && $trimmedNote === '') {
                throw ValidationException::withMessages(['note' => "A note is required when a task is {$to}."]);
            }

            $now = now(config('app.operational_timezone'));
            $previousStatus = $locked->status;
            $attributes = [
                'status' => $to,
                'lock_version' => $locked->lock_version + 1,
            ];
            if ($to === SafetyDrillTask::STATUS_IN_PROGRESS && $locked->started_at === null) {
                $attributes['started_at'] = $now;
            }
            if ($this->isTerminal($to)) {
                $attributes['completed_at'] = $now;
                $attributes['outcome_note'] = $trimmedNote !== '' ? $trimmedNote : null;
            }
            $locked->update($attributes);

            SafetyDrillTaskEvent::query()->create([
                'safety_drill_id' => $locked->safety_drill_id,
                'safety_drill_task_id' => $locked->id,
                'previous_status' => $previousStatus,
                'new_status' => $to,
                'actor_id' => $actor->id,
                'occurred_at' => $now,
                'note_snapshot' => $trimmedNote !== '' ? $trimmedNote : null,
            ]);
            $this->activityLogger->record('safety_drill.task_transitioned', $locked, [
                'area_id' => $locked->drill->area_id,
                'drill_id' => $locked->safety_drill_id,
                'drill_reference' => $locked->drill->reference,
                'previous_status' => $previousStatus,
                'new_status' => $to,
                'note' => $trimmedNote !== '' ? $trimmedNote : null,
            ], $actor);

            return $locked->fresh(['assignee.role', 'drill']);
        });
    }

    public function assign(
        SafetyDrillTask $task,
        User $assignee,
        User $actor,
        int $expectedVersion,
    ): SafetyDrillTask {
        abort_unless($actor->user_status === 'Active' && $actor->hasPermission('drill.manage'), 403);
        if ($assignee->user_status !== 'Active' || ! $assignee->hasPermission('drill.respond')) {
            throw ValidationException::withMessages(['user_id' => 'Choose an active user with drill response permission.']);
        }

        return DB::transaction(function () use ($task, $assignee, $actor, $expectedVersion): SafetyDrillTask {
            $locked = SafetyDrillTask::query()->with('drill')->lockForUpdate()->findOrFail($task->id);
            $this->ensureCurrentVersion($locked, $expectedVersion);
            if (! in_array($locked->drill->status, [SafetyDrill::STATUS_DRAFT, SafetyDrill::STATUS_READY, SafetyDrill::STATUS_RUNNING], true)
                || ! in_array($locked->status, [SafetyDrillTask::STATUS_PENDING, SafetyDrillTask::STATUS_ASSIGNED], true)) {
                throw ValidationException::withMessages(['status' => 'Only a pending or unstarted assigned task in an open drill can be assigned.']);
            }

            $previousStatus = $locked->status;
            $previousAssignee = $locked->assigned_to;
            $now = now(config('app.operational_timezone'));
            $locked->update([
                'assigned_to' => $assignee->id,
                'assigned_at' => $now,
                'status' => SafetyDrillTask::STATUS_ASSIGNED,
                'lock_version' => $locked->lock_version + 1,
            ]);
            SafetyDrillTaskEvent::query()->create([
                'safety_drill_id' => $locked->safety_drill_id,
                'safety_drill_task_id' => $locked->id,
                'previous_status' => $previousStatus,
                'new_status' => SafetyDrillTask::STATUS_ASSIGNED,
                'actor_id' => $actor->id,
                'occurred_at' => $now,
                'note_snapshot' => $previousAssignee
                    ? "Reassigned from user {$previousAssignee} to user {$assignee->id}."
                    : "Assigned to user {$assignee->id}.",
            ]);
            $this->activityLogger->record('safety_drill.task_assigned', $locked, [
                'area_id' => $locked->drill->area_id,
                'drill_id' => $locked->safety_drill_id,
                'previous_assignee_id' => $previousAssignee,
                'assignee_id' => $assignee->id,
            ], $actor);

            return $locked->fresh(['assignee.role', 'drill']);
        });
    }

    private function ensureCurrentVersion(SafetyDrillTask $task, int $expectedVersion): void
    {
        if ($task->lock_version !== $expectedVersion) {
            throw new ConflictHttpException('This task changed after it was loaded. Refresh and try again.');
        }
    }

    private function isTerminal(string $status): bool
    {
        return in_array($status, [
            SafetyDrillTask::STATUS_COMPLETED,
            SafetyDrillTask::STATUS_SKIPPED,
            SafetyDrillTask::STATUS_UNABLE,
        ], true);
    }
}
