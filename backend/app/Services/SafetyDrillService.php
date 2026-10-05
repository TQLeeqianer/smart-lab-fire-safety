<?php

namespace App\Services;

use App\Models\Area;
use App\Models\FloorPlan;
use App\Models\SafetyDrill;
use App\Models\SafetyDrillTask;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SafetyDrillService
{
    public function __construct(
        private readonly SafetyDrillTemplateService $templates,
        private readonly TwinReadinessService $readiness,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor): SafetyDrill
    {
        $this->authorizeManager($actor);
        $templateKeys = array_keys($this->templates->templates());
        $validated = validator($data, [
            'area_id' => ['required', 'integer', 'exists:areas,id'],
            'floor_plan_id' => ['required', 'integer', 'exists:floor_plans,id'],
            'scenario' => ['required', Rule::in($templateKeys)],
            'assignments' => ['sometimes', 'array'],
            'assignments.*' => ['required', 'integer', 'exists:users,id'],
            'scenario_inputs' => ['sometimes', 'array'],
            'training_profile_snapshot' => ['sometimes', 'array'],
        ])->validate();

        $area = Area::query()->findOrFail($validated['area_id']);
        $plan = FloorPlan::query()->findOrFail($validated['floor_plan_id']);
        if ((int) $plan->area_id !== (int) $area->id) {
            throw ValidationException::withMessages(['floor_plan_id' => 'The selected floor plan belongs to another area.']);
        }

        $template = $this->templates->templates()[$validated['scenario']];
        $assignments = $validated['assignments'] ?? [];
        $validCodes = array_column($template['tasks'], 'code');
        if (array_diff(array_keys($assignments), $validCodes) !== []) {
            throw ValidationException::withMessages(['assignments' => 'An assignment references an unknown template task.']);
        }

        return DB::transaction(function () use ($validated, $actor, $area, $plan, $template, $assignments): SafetyDrill {
            $snapshot = $template;
            $snapshot['inputs'] = $validated['scenario_inputs'] ?? [];
            $drill = SafetyDrill::query()->create([
                'reference' => 'PENDING-'.Str::uuid(),
                'area_id' => $area->id,
                'floor_plan_id' => $plan->id,
                'scenario' => $validated['scenario'],
                'status' => SafetyDrill::STATUS_DRAFT,
                'source' => SafetyDrill::SOURCE_SIMULATION,
                'scenario_snapshot' => $snapshot,
                'training_profile_snapshot' => $validated['training_profile_snapshot'] ?? [
                    'version' => 1,
                    'acknowledgement_target_seconds' => 60,
                    'response_start_target_seconds' => 120,
                ],
                'created_by' => $actor->id,
            ]);
            $drill->update(['reference' => sprintf('DRL-%04d', $drill->id)]);

            $now = now(config('app.operational_timezone'));
            foreach ($template['tasks'] as $task) {
                $assigneeId = $assignments[$task['code']] ?? null;
                $drill->tasks()->create([
                    ...$task,
                    'assigned_to' => $assigneeId,
                    'status' => $assigneeId ? SafetyDrillTask::STATUS_ASSIGNED : SafetyDrillTask::STATUS_PENDING,
                    'assigned_at' => $assigneeId ? $now : null,
                ]);
            }

            $this->activityLogger->record('safety_drill.created', $drill, [
                'area_id' => $area->id,
                'scenario' => $drill->scenario,
                'reference' => $drill->reference,
            ], $actor);

            return $drill->fresh(['tasks']);
        });
    }

    public function markReady(SafetyDrill $drill, User $actor): SafetyDrill
    {
        $this->authorizeManager($actor);

        return DB::transaction(function () use ($drill, $actor): SafetyDrill {
            $locked = SafetyDrill::query()->lockForUpdate()->findOrFail($drill->id);
            if ($locked->status !== SafetyDrill::STATUS_DRAFT) {
                throw ValidationException::withMessages(['status' => 'Only a Draft drill can be marked Ready.']);
            }
            $plan = $locked->floorPlan;
            if (! $plan || (int) $plan->area_id !== (int) $locked->area_id || $plan->status !== 'Published') {
                throw ValidationException::withMessages(['readiness' => 'Publish a floor plan for this area before marking the drill Ready.']);
            }
            $readiness = $this->readiness->evaluate($locked->area, $plan);
            if (! $readiness['is_ready']) {
                throw ValidationException::withMessages([
                    'readiness' => collect($readiness['checks'])->pluck('message')->all(),
                ]);
            }

            $requiredTasks = $locked->tasks()->where('required', true)->with('assignee.role.permissions')->get();
            $invalidTasks = $requiredTasks->filter(fn (SafetyDrillTask $task): bool => ! $task->assignee
                || $task->assignee->user_status !== 'Active'
                || ! $task->assignee->hasPermission('drill.respond'));
            if ($invalidTasks->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'tasks' => 'Every required task needs an active responder with drill response permission.',
                ]);
            }

            $locked->update(['status' => SafetyDrill::STATUS_READY]);
            $this->activityLogger->record('safety_drill.ready', $locked, ['area_id' => $locked->area_id], $actor);

            return $locked->fresh(['tasks.assignee']);
        });
    }

    public function complete(SafetyDrill $drill, string $outcome, string $remarks, User $actor): SafetyDrill
    {
        $this->authorizeManager($actor);
        $evidence = validator([
            'resolution_outcome' => $outcome,
            'resolution_remarks' => $remarks,
        ], [
            'resolution_outcome' => ['required', 'string', 'max:1000'],
            'resolution_remarks' => ['required', 'string', 'max:4000'],
        ])->validate();

        return DB::transaction(function () use ($drill, $actor, $evidence): SafetyDrill {
            $locked = SafetyDrill::query()->lockForUpdate()->findOrFail($drill->id);
            if ($locked->status !== SafetyDrill::STATUS_RUNNING) {
                throw ValidationException::withMessages(['status' => 'Only a Running drill can be completed.']);
            }
            $terminal = [SafetyDrillTask::STATUS_COMPLETED, SafetyDrillTask::STATUS_SKIPPED, SafetyDrillTask::STATUS_UNABLE];
            if ($locked->tasks()->where('required', true)->whereNotIn('status', $terminal)->exists()) {
                throw ValidationException::withMessages(['tasks' => 'Every required task must reach a terminal status before completion.']);
            }

            $locked->update([
                ...$evidence,
                'status' => SafetyDrill::STATUS_COMPLETED,
                'completed_by' => $actor->id,
                'completed_at' => now(config('app.operational_timezone')),
            ]);
            $this->activityLogger->record('safety_drill.completed', $locked, [
                'area_id' => $locked->area_id,
                'resolution_outcome' => $locked->resolution_outcome,
            ], $actor);

            return $locked->fresh(['tasks']);
        });
    }

    public function cancel(SafetyDrill $drill, string $reason, User $actor): SafetyDrill
    {
        $this->authorizeManager($actor);
        $validated = validator(['cancellation_reason' => $reason], [
            'cancellation_reason' => ['required', 'string', 'max:4000'],
        ])->validate();

        return DB::transaction(function () use ($drill, $actor, $validated): SafetyDrill {
            $locked = SafetyDrill::query()->lockForUpdate()->findOrFail($drill->id);
            if (! in_array($locked->status, [SafetyDrill::STATUS_DRAFT, SafetyDrill::STATUS_READY, SafetyDrill::STATUS_RUNNING], true)) {
                throw ValidationException::withMessages(['status' => 'Only an open drill can be cancelled.']);
            }
            $locked->update([
                'status' => SafetyDrill::STATUS_CANCELLED,
                'resolution_outcome' => 'Cancelled',
                'resolution_remarks' => trim($validated['cancellation_reason']),
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(config('app.operational_timezone')),
            ]);
            $this->activityLogger->record('safety_drill.cancelled', $locked, [
                'area_id' => $locked->area_id,
                'reason' => $locked->resolution_remarks,
            ], $actor);

            return $locked->fresh(['tasks']);
        });
    }

    private function authorizeManager(User $actor): void
    {
        abort_unless($actor->hasPermission('drill.manage'), 403);
    }
}
