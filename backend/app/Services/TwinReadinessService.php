<?php

namespace App\Services;

use App\Models\Area;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;

class TwinReadinessService
{
    public function evaluateThreeDRoom(Area $area, FloorPlan $plan): array
    {
        if (! $plan->coversArea($area)) {
            return $this->result([$this->failure('plan.area_mismatch', 'plan', 'The selected floor plan does not belong to this room.')]);
        }
        $boundary = $plan->zones()->where(function ($query) use ($area, $plan): void {
            $query->where('area_id', $area->id);
            if ((int) $plan->area_id === (int) $area->id) {
                $query->orWhereNull('area_id');
            }
        })
            ->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)->first();
        if (! $boundary) {
            return $this->result([$this->failure('room_boundary.missing', 'zones', 'Confirm one Room Boundary before generating the 3D room.', FloorPlan::class, $plan->id)]);
        }
        if (! $this->validPolygon($boundary->polygon)) {
            return $this->result([$this->failure('room_boundary.invalid', 'zones', 'The Room Boundary must be a valid closed polygon.', FloorPlanZone::class, $boundary->id)]);
        }

        return $this->result([]);
    }

    /**
     * @return array{
     *     is_ready: bool,
     *     checks: array<int, array{
     *         code: string,
     *         group: string,
     *         passed: bool,
     *         message: string,
     *         entity_type: ?string,
     *         entity_id: ?int
     *     }>
     * }
     */
    public function evaluate(Area $area, FloorPlan $plan): array
    {
        if (! $plan->coversArea($area)) {
            return $this->result([
                $this->failure(
                    'plan.area_mismatch',
                    'plan',
                    'The selected floor plan does not belong to this area.',
                ),
            ]);
        }

        $checks = [];
        if (! filled($plan->image_path)) {
            $checks[] = $this->failure(
                'plan.image_missing',
                'plan',
                'Upload a floor-plan image before publishing.',
                FloorPlan::class,
                $plan->id,
            );
        }

        $zonesQuery = $plan->zones()->orderBy('id');
        if ($plan->area_id === null) {
            $zonesQuery->where(fn ($query) => $query
                ->where('area_id', $area->id)
                ->orWhere('zone_type', FloorPlanZone::TYPE_EXIT));
        }
        $zones = $zonesQuery->get();
        if ($zones->isEmpty()) {
            $checks[] = $this->failure(
                'zone.none',
                'zones',
                'Create at least one floor-plan zone.',
                FloorPlan::class,
                $plan->id,
            );
        }
        if (! $zones->contains('zone_type', FloorPlanZone::TYPE_EXIT)) {
            $checks[] = $this->failure(
                'exit.missing',
                'zones',
                'Mark at least one zone as an Exit.',
                FloorPlan::class,
                $plan->id,
            );
        }

        foreach ($zones as $zone) {
            if (! $this->validPolygon($zone->polygon)) {
                $checks[] = $this->failure(
                    'zone.polygon_invalid',
                    'zones',
                    "Zone {$zone->name} must stay within the floor-plan boundary.",
                    FloorPlanZone::class,
                    $zone->id,
                );
            }
        }

        $zoneIds = $zones->modelKeys();
        $activeSensors = $area->sensorNodes()
            ->where('node_status', 'Active')
            ->orderBy('id')
            ->get();

        foreach ($activeSensors as $sensor) {
            if (! $sensor->floor_plan_zone_id || ! in_array($sensor->floor_plan_zone_id, $zoneIds, true)) {
                $checks[] = $this->failure(
                    'sensor.zone_missing',
                    'sensors',
                    "Sensor {$sensor->node_code} is not assigned to a zone on this plan.",
                    $sensor::class,
                    $sensor->id,
                );
            }
            if (! $this->validPosition($sensor->map_x, $sensor->map_y)) {
                $checks[] = $this->failure(
                    'sensor.position_invalid',
                    'sensors',
                    "Sensor {$sensor->node_code} needs a valid floor-plan position.",
                    $sensor::class,
                    $sensor->id,
                );
            }
        }

        $positionedBoundaryRoomIds = $zones
            ->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)
            ->filter(fn (FloorPlanZone $zone): bool => $activeSensors->contains(
                fn ($sensor): bool => (int) $sensor->floor_plan_zone_id === (int) $zone->id
                    && $this->validPosition($sensor->map_x, $sensor->map_y),
            ))
            ->map(fn (FloorPlanZone $zone): int => (int) ($zone->area_id ?? $plan->area_id))
            ->filter()
            ->unique();

        $monitoredZones = $zones->whereIn('zone_type', [
            FloorPlanZone::TYPE_OPERATIONAL,
            FloorPlanZone::TYPE_HAZARD,
        ])->reject(function (FloorPlanZone $zone) use ($plan, $positionedBoundaryRoomIds): bool {
            if ($zone->geometry_role !== FloorPlanZone::ROLE_INTERNAL_ZONE) {
                return false;
            }

            $roomId = (int) ($zone->area_id ?? $plan->area_id);

            return $roomId > 0 && $positionedBoundaryRoomIds->contains($roomId);
        });
        foreach ($monitoredZones as $zone) {
            $hasPositionedSensor = $activeSensors->contains(fn ($sensor): bool => (int) $sensor->floor_plan_zone_id === (int) $zone->id
                && $this->validPosition($sensor->map_x, $sensor->map_y)
            );
            if (! $hasPositionedSensor) {
                $checks[] = $this->failure(
                    'zone.sensor_missing',
                    'sensors',
                    "Monitored zone {$zone->name} requires a positioned active sensor.",
                    FloorPlanZone::class,
                    $zone->id,
                );
            }
        }

        $activeAssets = $area->assets()
            ->where('asset_status', 'Active')
            ->orderBy('id')
            ->get();
        foreach ($activeAssets as $asset) {
            if (! $asset->floor_plan_zone_id || ! in_array($asset->floor_plan_zone_id, $zoneIds, true)) {
                $checks[] = $this->failure(
                    'asset.zone_missing',
                    'assets',
                    "Asset {$asset->asset_name} is not assigned to a zone on this plan.",
                    $asset::class,
                    $asset->id,
                );
            }
            if (! $this->validPosition($asset->map_x, $asset->map_y)) {
                $checks[] = $this->failure(
                    'asset.position_invalid',
                    'assets',
                    "Asset {$asset->asset_name} needs a valid floor-plan position.",
                    $asset::class,
                    $asset->id,
                );
            }
        }

        return $this->result($checks);
    }

    /** @param array<int, array<string, mixed>> $checks */
    private function result(array $checks): array
    {
        return ['is_ready' => $checks === [], 'checks' => $checks];
    }

    private function failure(
        string $code,
        string $group,
        string $message,
        ?string $entityType = null,
        ?int $entityId = null,
    ): array {
        return [
            'code' => $code,
            'group' => $group,
            'passed' => false,
            'message' => $message,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
        ];
    }

    private function validPosition(mixed $x, mixed $y): bool
    {
        return is_numeric($x) && is_numeric($y)
            && (float) $x >= 0 && (float) $x <= 1
            && (float) $y >= 0 && (float) $y <= 1;
    }

    private function validPolygon(mixed $polygon): bool
    {
        if (! is_array($polygon) || count($polygon) < 3) {
            return false;
        }

        foreach ($polygon as $point) {
            if (! is_array($point) || count($point) < 2 || ! $this->validPosition($point[0], $point[1])) {
                return false;
            }
        }

        return true;
    }
}
