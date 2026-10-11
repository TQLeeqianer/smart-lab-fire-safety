<?php

namespace App\Http\Resources;

use App\Services\AssetStatusService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssetResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $data = $this->resource->attributesToArray();
        $data['asset_status'] = app(AssetStatusService::class)->displayStatus($this->resource);
        $data['sensor_node'] = $this->whenLoaded('sensorNode');
        $building = $this->area?->building()->first();
        $data['building'] = $building?->only(['id', 'code', 'name']);
        $data['room'] = $this->area ? [
            'id' => $this->area->id,
            'code' => $this->area->room_code,
            'name' => $this->area->name,
            'type' => $this->area->area_type,
        ] : null;
        $data['asset_type_details'] = $this->assetType?->only(['id', 'category', 'name']);
        $data['floor_plan_zone'] = $this->floorPlanZone?->only(['id', 'name']);

        return $data;
    }
}
