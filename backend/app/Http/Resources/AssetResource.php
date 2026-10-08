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

        return $data;
    }
}
