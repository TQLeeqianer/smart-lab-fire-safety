<?php

namespace App\Http\Resources;

use App\Models\SafetyDrill;
use App\Models\SafetyDrillTask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SafetyDrillTaskResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $canRespond = $user?->user_status === 'Active'
            && $user->hasPermission('drill.respond')
            && (int) $this->assigned_to === (int) $user->id
            && (! $this->relationLoaded('drill') || $this->drill?->status === SafetyDrill::STATUS_RUNNING);

        return [
            'id' => $this->id,
            'safety_drill_id' => $this->safety_drill_id,
            'sequence' => $this->sequence,
            'code' => $this->code,
            'title' => $this->title,
            'safety_note' => $this->safety_note,
            'required' => $this->required,
            'status' => $this->status,
            'lock_version' => $this->lock_version,
            'assigned_at' => $this->assigned_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'outcome_note' => $this->outcome_note,
            'assigned_to' => $this->whenLoaded('assignee', fn () => $this->assignee
                ? (new OperationalUserResource($this->assignee))->resolve($request)
                : null),
            'can_update' => $canRespond,
            'permitted_transitions' => $canRespond ? $this->permittedTransitions() : [],
        ];
    }

    /** @return list<string> */
    private function permittedTransitions(): array
    {
        return match ($this->status) {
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
            default => [],
        };
    }
}
