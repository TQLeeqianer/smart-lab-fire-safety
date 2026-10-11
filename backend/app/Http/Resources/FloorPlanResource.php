<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FloorPlanResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'building_id' => $this->building_id,
            'area_id' => $this->area_id,
            'name' => $this->name,
            'floor_label' => $this->floor_label,
            'location' => $this->location,
            'image_path' => $this->image_path,
            'scan_source' => $this->scan_source,
            'status' => $this->status,
            'building' => $this->whenLoaded('building', fn (): array => [
                'id' => $this->building->id,
                'code' => $this->building->code,
                'name' => $this->building->name,
            ]),
            'zones' => $this->whenLoaded('zones'),
        ];
    }
}
