<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OperationalUserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'phone_number' => $this->phone_number,
            'staff_id' => $this->staff_id,
            'department' => $this->department,
            'job_title' => $this->job_title,
            'role' => $this->whenLoaded('role', fn () => [
                'id' => $this->role?->id,
                'role_name' => $this->role?->role_name,
            ]),
        ];
    }
}
