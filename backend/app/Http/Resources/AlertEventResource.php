<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AlertEventResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $data = $this->resource->attributesToArray();

        if ($this->resource->relationLoaded('sensorNode')) {
            $data['sensor_node'] = $this->sensorNode;
        }
        if ($this->resource->relationLoaded('triggerReading')) {
            $data['trigger_reading'] = $this->triggerReading;
        }
        if ($this->resource->relationLoaded('resolver')) {
            $data['resolver'] = $this->resolver ? new OperationalUserResource($this->resolver) : null;
        }
        if ($this->resource->relationLoaded('assetSnapshots')) {
            $data['asset_snapshots'] = $this->assetSnapshots;
        }
        if ($this->resource->relationLoaded('acknowledgements')) {
            $data['acknowledgements'] = AlertAcknowledgementResource::collection($this->acknowledgements);
        }
        if ($this->resource->relationLoaded('notifications')) {
            $data['notifications'] = $this->notifications;
        }

        return $data;
    }
}
