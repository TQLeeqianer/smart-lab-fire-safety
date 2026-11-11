<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DutyRosterResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'shift_date' => $this->shift_date?->toDateString(),
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'ends_next_day' => $this->resource->isOvernight(),
            'building_id' => $this->building_id,
            'roster_status' => $this->resource->displayStatus(),
            'attendance_status' => $this->attendance_status,
            'substitute_user_id' => $this->substitute_user_id,
            'user' => $this->whenLoaded('user', fn () => new OperationalUserResource($this->user)),
            'substitute' => $this->whenLoaded('substitute', fn () => $this->substitute ? new OperationalUserResource($this->substitute) : null),
        ];
    }
}
