<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SafetyDrillResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'area_id' => $this->area_id,
            'floor_plan_id' => $this->floor_plan_id,
            'alert_event_id' => $this->alert_event_id,
            'scenario' => $this->scenario,
            'status' => $this->status,
            'source' => $this->source,
            'is_simulation' => $this->source === 'simulation',
            'scenario_snapshot' => $this->scenario_snapshot,
            'training_profile_snapshot' => $this->training_profile_snapshot,
            'resolution_outcome' => $this->resolution_outcome,
            'resolution_remarks' => $this->resolution_remarks,
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'area' => $this->whenLoaded('area', fn () => [
                'id' => $this->area?->id,
                'code' => $this->area?->code,
                'name' => $this->area?->name,
            ]),
            'tasks' => SafetyDrillTaskResource::collection($this->whenLoaded('tasks')),
        ];
    }
}
