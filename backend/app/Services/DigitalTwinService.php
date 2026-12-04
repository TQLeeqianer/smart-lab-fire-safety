<?php

namespace App\Services;

use App\Http\Controllers\Web\MobileRoomThreeDController;
use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\FloorPlan;
use Illuminate\Support\Facades\Storage;

class DigitalTwinService
{
    public function __construct(
        private readonly AssetStatusService $assetStatus,
        private readonly SensorHealthService $sensorHealth,
        private readonly DigitalTwinPresentationService $presentation,
    ) {}

    /** @return array<string, mixed> */
    public function data(Area $area, FloorPlan $plan): array
    {
        $plan->load('zones');
        $nodes = $area->sensorNodes()->with('latestReading')->orderBy('node_code')->get();
        $assets = $area->assets()->with(['assetType', 'sensorNode.alerts' => fn ($query) => $query->whereIn('alert_status', ['New', 'Acknowledged'])])->orderBy('asset_name')->get();
        $alert = AlertEvent::query()->with(['sensorNode', 'triggerReading', 'assetSnapshots', 'acknowledgements.user', 'resolver'])->whereIn('node_id', $nodes->pluck('id'))->whereIn('alert_status', ['New', 'Acknowledged'])->mostUrgentFirst()->first();

        return [
            'area' => $area->only(['id', 'code', 'name', 'area_type', 'building', 'floor', 'room_code', 'status']),
            // A short-lived link to the read-only 3D room, when the room is outlined on a published floor plan.
            'three_d_url' => MobileRoomThreeDController::link($area),
            'plan' => [
                'id' => $plan->id,
                'name' => $plan->name,
                'status' => $plan->status,
                'image_url' => $plan->image_path ? url(Storage::url($plan->image_path)) : null,
                // The app sizes the map to the image so markers placed as fractions of the plan land in the right spot.
                ...$this->imageSize($plan),
                // The part of a shared floor plan that is this room, so the app opens on the room and not the whole floor.
                'viewport' => $plan->viewportForArea($area),
                'zones' => $plan->zones->map(fn ($zone) => [
                    'id' => $zone->id,
                    'name' => $zone->name,
                    'area_id' => $zone->area_id,
                    'geometry_role' => $zone->geometry_role,
                    'baseline_risk_level' => $zone->baseline_risk_level,
                    'polygon' => $zone->polygon,
                ])->values(),
            ],
            'sensors' => $nodes->map(fn ($node) => [
                'id' => $node->id,
                'node_code' => $node->node_code,
                'area_id' => $node->area_id,
                'floor_plan_zone_id' => $node->floor_plan_zone_id,
                'map_x' => $node->map_x,
                'map_y' => $node->map_y,
                'node_status' => $node->node_status,
                'health_status' => $this->sensorHealth->status($node),
                'latest_reading' => $node->latestReading,
            ])->values(),
            'assets' => $assets->map(fn (Asset $asset) => [
                'id' => $asset->id,
                'asset_name' => $asset->asset_name,
                'area_id' => $asset->area_id,
                'floor_plan_zone_id' => $asset->floor_plan_zone_id,
                'map_x' => $asset->map_x,
                'map_y' => $asset->map_y,
                'estimated_value' => $asset->estimated_value,
                'status' => $this->assetStatus->displayStatus($asset),
                'asset_type' => $asset->assetType ? [
                    'id' => $asset->assetType->id,
                    'name' => $asset->assetType->name,
                    'category' => $asset->assetType->category,
                    'default_risk_level' => $asset->assetType->default_risk_level,
                ] : ['id' => null, 'name' => $asset->asset_type, 'category' => $asset->asset_type, 'default_risk_level' => 'Low'],
            ])->values(),
            'incident' => $this->incident($alert, $assets),
            'presentation' => $this->presentation->forArea($area, $plan),
        ];
    }

    /** @return array{image_width: ?int, image_height: ?int} */
    private function imageSize(FloorPlan $plan): array
    {
        $path = $plan->image_path ? Storage::disk('public')->path($plan->image_path) : null;
        $size = $path && is_file($path) ? @getimagesize($path) : false;

        return ['image_width' => $size ? $size[0] : null, 'image_height' => $size ? $size[1] : null];
    }

    /** @return array<string, mixed>|null */
    private function incident(?AlertEvent $alert, $assets): ?array
    {
        if (! $alert) {
            return null;
        }

        $zoneId = $alert->sensorNode?->floor_plan_zone_id;
        $acknowledgement = $alert->acknowledgements->sortByDesc('acknowledged_at')->first();
        $usesSnapshot = $alert->assetSnapshots->isNotEmpty();
        $affected = $usesSnapshot
            ? $alert->assetSnapshots->map(fn ($asset) => $asset->only(['asset_id', 'asset_name', 'asset_type', 'location', 'estimated_value', 'asset_status']))
            : $assets->where('floor_plan_zone_id', $zoneId)->map(fn (Asset $asset) => [
                'asset_id' => $asset->id,
                'asset_name' => $asset->asset_name,
                'asset_type' => $asset->assetType?->name ?? $asset->asset_type,
                'location' => $asset->location,
                'estimated_value' => $asset->estimated_value,
                'asset_status' => $this->assetStatus->displayStatus($asset),
            ])->values();

        return [
            'id' => $alert->id,
            'alert_type' => $alert->alert_type,
            'severity_level' => $alert->severity_level,
            'status' => $alert->alert_status,
            'source' => $alert->source ?: $alert->triggerReading?->source ?: 'physical',
            'zone_id' => $zoneId,
            'sensor_node_id' => $alert->node_id,
            'triggered_at' => $alert->triggered_at?->toIso8601String(),
            'acknowledged_at' => $acknowledgement?->acknowledged_at?->toIso8601String(),
            'acknowledged_by' => $acknowledgement?->user?->full_name,
            'resolved_at' => $alert->resolved_at?->toIso8601String(),
            'resolved_by' => $alert->resolver?->full_name,
            'trigger_reading' => $alert->triggerReading,
            'threshold_snapshot' => $alert->threshold_snapshot,
            'affected_assets_source' => $usesSnapshot ? 'alert_snapshot' : 'current_placement',
            'affected_assets' => $affected,
        ];
    }
}
