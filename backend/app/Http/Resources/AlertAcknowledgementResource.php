<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AlertAcknowledgementResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'alert_id' => $this->alert_id,
            'user_id' => $this->user_id,
            'remarks' => $this->remarks,
            'acknowledged_at' => $this->acknowledged_at,
            'user' => $this->whenLoaded('user', fn () => new OperationalUserResource($this->user)),
        ];
    }
}
