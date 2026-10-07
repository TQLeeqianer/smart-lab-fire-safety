<?php

namespace App\Services;

use App\Models\Area;
use App\Models\FloorPlan;
use App\Models\SafetyDrill;
use App\Models\SafetyDrillTask;
use App\Models\SensorNode;
use App\Models\SystemSetting;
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
        private readonly DemoSimulationService $simulator,
        private readonly SafetyDrillScoreService $score,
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

            $this->ensureRequiredRespondersAreActive($locked);

            $locked->update(['status' => SafetyDrill::STATUS_READY]);
            $this->activityLogger->record('safety_drill.ready', $locked, ['area_id' => $locked->area_id], $actor);

            return $locked->fresh(['tasks.assignee']);
        });
    }

    public function start(SafetyDrill $drill, User $actor, bool $sendTelegram): SafetyDrill
    {
        $this->authorizeManager($actor);

        return DB::transaction(function () use ($drill, $actor, $sendTelegram): SafetyDrill {
            $locked = SafetyDrill::query()->lockForUpdate()->findOrFail($drill->id);
            Area::query()->lockForUpdate()->findOrFail($locked->area_id);
            if ($locked->status !== SafetyDrill::STATUS_READY) {
                throw ValidationException::withMessages(['status' => 'Only a Ready drill can be started.']);
            }
            if (SafetyDrill::query()
                ->where('area_id', $locked->area_id)
                ->where('status', SafetyDrill::STATUS_RUNNING)
                ->whereKeyNot($locked->id)
                ->exists()) {
                throw ValidationException::withMessages(['area_id' => 'This area already has a Running drill.']);
            }

            $plan = $locked->floorPlan;
            if (! $plan || $plan->status !== 'Published') {
                throw ValidationException::withMessages(['readiness' => 'The selected floor plan must remain Published.']);
            }
            $readiness = $this->readiness->evaluate($locked->area, $plan);
            if (! $readiness['is_ready']) {
                throw ValidationException::withMessages([
                    'readiness' => collect($readiness['checks'])->pluck('message')->all(),
                ]);
            }
            $this->ensureRequiredRespondersAreActive($locked);

            $node = $this->targetSensor($locked);
            $assignments = $locked->tasks()
                ->with('assignee')
                ->orderBy('sequence')
                ->get()
                ->map(fn (SafetyDrillTask $task): array => [
                    'task_code' => $task->code,
                    'user_id' => $task->assigned_to,
                    'full_name' => $task->assignee?->full_name,
                    'staff_id' => $task->assignee?->staff_id,
                ])
                ->all();
            $snapshot = $locked->scenario_snapshot;
            $profile = SystemSetting::settingValue('safety_drill_training_profile', [
                'version' => 1,
                'acknowledgement_target_seconds' => 60,
                'response_start_target_seconds' => 120,
            ]);
            $snapshot['drill_reference'] = $locked->reference;
            $snapshot['floor_plan'] = [
                'id' => $plan->id,
                'name' => $plan->name,
                'status' => $plan->status,
            ];
            $snapshot['target_sensor'] = [
                'id' => $node->id,
                'node_code' => $node->node_code,
                'location' => $node->location,
                'floor_plan_zone_id' => $node->floor_plan_zone_id,
            ];
            $snapshot['assignments'] = $assignments;
            $locked->update(['scenario_snapshot' => $snapshot, 'training_profile_snapshot' => $profile]);

            $alert = $this->simulator->runDrillScenario($locked, $node, $sendTelegram);
            $snapshot['thresholds'] = collect($alert->threshold_snapshot)
                ->only(['temperature_threshold', 'smoke_threshold', 'flame_threshold'])
                ->all();
            $now = now(config('app.operational_timezone'));
            $locked->update([
                'scenario_snapshot' => $snapshot,
                'alert_event_id' => $alert->id,
                'status' => SafetyDrill::STATUS_RUNNING,
                'started_by' => $actor->id,
                'started_at' => $now,
            ]);
            $this->activityLogger->record('safety_drill.started', $locked, [
                'area_id' => $locked->area_id,
                'drill_reference' => $locked->reference,
                'alert_event_id' => $alert->id,
                'send_telegram' => $sendTelegram,
            ], $actor);

            return $locked->fresh(['area', 'floorPlan', 'alertEvent.triggerReading', 'alertEvent.notifications', 'tasks.assignee']);
        });
    }

    private function ensureRequiredRespondersAreActive(SafetyDrill $drill): void
    {
        $invalidTasks = $drill->tasks()
            ->where('required', true)
            ->with('assignee.role.permissions')
            ->get()
            ->filter(fn (SafetyDrillTask $task): bool => ! $task->assignee
                || $task->assignee->user_status !== 'Active'
                || ! $task->assignee->hasPermission('drill.respond'));

        if ($invalidTasks->isNotEmpty()) {
            throw ValidationException::withMessages([
                'tasks' => 'Every required task needs an active responder with drill response permission.',
            ]);
        }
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
            $scorecard = $this->score->calculate($locked->fresh());
            $locked->update([
                'scorecard_snapshot' => $scorecard,
                'demo_rating' => $scorecard['total'],
            ]);
            $this->activityLogger->record('safety_drill.completed', $locked, [
                'area_id' => $locked->area_id,
                'resolution_outcome' => $locked->resolution_outcome,
            ], $actor);

            return $locked->fresh(['tasks', 'taskEvents', 'alertEvent.acknowledgements', 'alertEvent.notifications']);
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

    private function targetSensor(SafetyDrill $drill): SensorNode
    {
        $sensorId = data_get($drill->scenario_snapshot, 'inputs.sensor_node_id');
        $query = SensorNode::query()
            ->where('area_id', $drill->area_id)
            ->where('node_status', 'Active')
            ->whereHas('floorPlanZone', fn ($zone) => $zone->where('floor_plan_id', $drill->floor_plan_id));
        $node = $sensorId ? $query->whereKey($sensorId)->first() : $query->orderBy('id')->first();
        if (! $node) {
            throw ValidationException::withMessages([
                'sensor_node_id' => 'Choose an active positioned sensor from the selected floor plan.',
            ]);
        }

        return $node;
    }
}
