<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\SensorNode;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class RoomThreeDSceneService
{
    public function __construct(
        private readonly AssetAppearanceService $appearances,
        private readonly SensorPolicyService $policy,
        private readonly FirefightingAdvice $advice,
    ) {}

    /** @return array<string, mixed> */
    public function build(Area $room, FloorPlan $plan): array
    {
        if ((int) $room->building_id !== (int) $plan->building_id) {
            throw ValidationException::withMessages(['scene' => 'Room and floor plan must belong to the same building.']);
        }

        $roomZones = $this->roomZones($room, $plan);
        $boundary = $this->boundary($room, $plan);
        $bounds = $this->bounds($boundary->polygon, $plan->imageAspectRatio() ?? 1.0);
        $internalZones = $plan->zones()
            ->where($roomZones)
            ->where('geometry_role', FloorPlanZone::ROLE_INTERNAL_ZONE)
            ->orderBy('id')->get();
        $assets = $room->assets()->with('assetType')->whereNotNull('map_x')->whereNotNull('map_y')->orderBy('id')->get();
        $sensors = $room->sensorNodes()->with('latestReading')->whereNotNull('map_x')->whereNotNull('map_y')->orderBy('id')->get();
        $features = $plan->features()->where('area_id', $room->id)->orderBy('id')->get();
        $activeAlert = AlertEvent::query()
            ->with(['sensorNode', 'triggerReading', 'assetSnapshots'])
            ->whereIn('node_id', $room->sensorNodes()->select('id'))
            ->whereIn('alert_status', ['New', 'Acknowledged'])
            ->latest('triggered_at')->first();
        $affectedAssetIds = $activeAlert?->assetSnapshots->pluck('asset_id')->filter()->map(fn ($id): int => (int) $id)->values()->all() ?? [];
        if ($activeAlert && $affectedAssetIds === []) {
            $affectedAssetIds = $assets->where('floor_plan_zone_id', $activeAlert->sensorNode?->floor_plan_zone_id)->pluck('id')->values()->all();
        }

        // Every item in the room counts here, also one that is not placed on the plan yet.
        $fire = $this->advice->for(FirefightingAdvice::itemsFrom($room->assets()->with('assetType')->orderBy('asset_name')->get()));

        return [
            'fireAdvice' => ['headline' => $fire['headline'], 'use' => $fire['extinguisher'], 'avoid' => $fire['avoid']],
            'room' => [
                'id' => $room->id,
                'code' => $room->room_code ?: $room->code,
                'name' => $room->name,
                'ceilingHeight' => (float) ($room->ceiling_height_m ?: 3.2),
            ],
            'floorPlan' => ['id' => $plan->id, 'name' => $plan->name, 'status' => $plan->status],
            'boundary' => [
                'id' => $boundary->id,
                'polygon' => $this->normalizePolygon($boundary->polygon, $bounds),
                'sourcePolygon' => $boundary->polygon,
                'extent' => [(float) round($bounds['extentX'], 4), (float) round($bounds['extentY'], 4)],
            ],
            'internalZones' => $internalZones->map(fn (FloorPlanZone $zone): array => [
                'id' => $zone->id,
                'name' => $zone->name,
                'type' => $zone->zone_type,
                'risk' => $zone->baseline_risk_level,
                'polygon' => $this->normalizePolygon($zone->polygon, $bounds),
            ])->values()->all(),
            'assets' => $assets->map(fn ($asset): array => [
                'appearance' => $this->appearance($asset),
                'id' => $asset->id,
                'name' => $asset->asset_name,
                'type' => $asset->assetType?->name ?? $asset->asset_type,
                'category' => $asset->assetType?->category ?? $asset->asset_type,
                'risk' => $asset->assetType?->default_risk_level ?? 'Not classified',
                'status' => $asset->asset_status,
                'estimatedValue' => $asset->estimated_value === null ? null : (float) $asset->estimated_value,
                'position' => $this->normalizePoint((float) $asset->map_x, (float) $asset->map_y, $bounds),
            ])->values()->all(),
            'sensors' => $sensors->map(fn ($sensor): array => [
                'id' => $sensor->id,
                'code' => $sensor->node_code,
                'status' => $sensor->node_status,
                // An offline or switched-off sensor watches nothing, so coverage leaves it out.
                'online' => $sensor->node_status !== 'Inactive' && $sensor->health_status !== 'Offline',
                'position' => $this->normalizePoint((float) $sensor->map_x, (float) $sensor->map_y, $bounds),
                'reading' => $sensor->latestReading ? [
                    'temperature' => (float) $sensor->latestReading->temperature,
                    'humidity' => (float) $sensor->latestReading->humidity,
                    'smoke' => (int) $sensor->latestReading->smoke_level,
                    'flame' => (bool) $sensor->latestReading->flame_detected,
                ] : null,
                'risePerMinute' => $this->risePerMinute($sensor),
            ])->values()->all(),
            'features' => $features->map(fn ($feature): array => [
                'id' => $feature->id,
                'type' => $feature->feature_type,
                'label' => $feature->label,
                'position' => $this->normalizePoint((float) $feature->map_x, (float) $feature->map_y, $bounds),
                'rotation' => (float) $feature->rotation_deg,
            ])->values()->all(),
            'activeAlert' => $activeAlert ? [
                'id' => $activeAlert->id,
                'type' => $activeAlert->alert_type,
                'severity' => $activeAlert->severity_level,
                'status' => $activeAlert->alert_status,
                'source' => $activeAlert->source,
                'triggeredAt' => $activeAlert->triggered_at?->toIso8601String(),
                'sensorId' => $activeAlert->node_id,
            ] : null,
            'affectedAssetIds' => $affectedAssetIds,
        ];
    }

    /**
     * How fast the temperature is climbing at the latest reading, in degrees per minute, measured the same way as the
     * "Rapid Temperature Rise" warning. Simulator readings count here, so the fire spread preview can be demonstrated.
     */
    private function risePerMinute(SensorNode $sensor): ?float
    {
        $latest = $sensor->latestReading;
        if (! $latest?->recorded_at) {
            return null;
        }
        $rules = $this->policy->rateOfRise();
        $earlier = $sensor->readings()
            ->where('recorded_at', '>=', $latest->recorded_at->copy()->subSeconds($rules['window_seconds']))
            ->where('recorded_at', '<=', $latest->recorded_at->copy()->subSeconds($rules['min_span_seconds']))
            ->get(['temperature', 'recorded_at'])
            ->map(fn ($past): float => ((float) $latest->temperature - (float) $past->temperature) / max(1, abs($past->recorded_at->diffInSeconds($latest->recorded_at))) * 60);

        return $earlier->isEmpty() ? null : round($earlier->max(), 1);
    }

    /**
     * Turns a point picked on the 3D floor (room-normalised, as in the scene payload) back into floor plan coordinates,
     * and finds the zone it lands in. Internal zones win over the room outline.
     *
     * @return array{x: float, y: float, zoneId: int}
     */
    public function planPoint(Area $room, FloorPlan $plan, float $x, float $y): array
    {
        $boundary = $this->boundary($room, $plan);
        $bounds = $this->bounds($boundary->polygon, $plan->imageAspectRatio() ?? 1.0);
        $planX = round($bounds['minX'] + ($x - $bounds['offsetX']) / $bounds['scaleX'], 4);
        $planY = round($bounds['minY'] + ($y - $bounds['offsetY']) / $bounds['scaleY'], 4);
        if (! $this->contains($boundary->polygon, $planX, $planY)) {
            throw ValidationException::withMessages(['placement' => 'Click inside the room to place the item.']);
        }
        $zone = $plan->zones()->where($this->roomZones($room, $plan))
            ->where('geometry_role', FloorPlanZone::ROLE_INTERNAL_ZONE)
            ->orderBy('id')->get()
            ->first(fn (FloorPlanZone $zone): bool => $this->contains($zone->polygon ?? [], $planX, $planY));

        return ['x' => $planX, 'y' => $planY, 'zoneId' => $zone?->id ?? $boundary->id];
    }

    private function boundary(Area $room, FloorPlan $plan): FloorPlanZone
    {
        $boundary = $plan->zones()
            ->where($this->roomZones($room, $plan))
            ->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)
            ->first();
        if (! $boundary || count($boundary->polygon ?? []) < 3) {
            throw ValidationException::withMessages(['scene' => 'A confirmed room boundary is required for 3D generation.']);
        }

        return $boundary;
    }

    private function roomZones(Area $room, FloorPlan $plan): \Closure
    {
        return fn ($query) => $query->where(function ($roomQuery) use ($room, $plan): void {
            $roomQuery->where('area_id', $room->id);
            if ((int) $plan->area_id === (int) $room->id) {
                $roomQuery->orWhereNull('area_id');
            }
        });
    }

    /** @param list<list<float|int>> $polygon */
    private function contains(array $polygon, float $x, float $y): bool
    {
        $inside = false;
        for ($i = 0, $j = count($polygon) - 1; $i < count($polygon); $j = $i++) {
            [$xi, $yi] = $polygon[$i];
            [$xj, $yj] = $polygon[$j];
            if (($yi > $y) !== ($yj > $y) && $x < ($xj - $xi) * ($y - $yi) / (($yj - $yi) ?: 0.000001) + $xi) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    /** @return array{shape: string, color: string, photoUrl: string|null} */
    private function appearance($asset): array
    {
        $appearance = $this->appearances->forType($asset->assetType, $asset->asset_type);

        return [
            'shape' => $appearance['shape'],
            'color' => $appearance['color'],
            'photoUrl' => $appearance['photoPath'] ? Storage::url($appearance['photoPath']) : null,
        ];
    }

    /**
     * Plan coordinates are fractions of the image width and height, so x is stretched by the image aspect ratio
     * before one shared scale fits the room into the unit square. The room keeps its real proportions and is centred.
     *
     * @param  list<list<float|int>>  $polygon
     * @return array{minX: float, minY: float, scaleX: float, scaleY: float, offsetX: float, offsetY: float, extentX: float, extentY: float}
     */
    private function bounds(array $polygon, float $aspectRatio): array
    {
        $xs = array_column($polygon, 0);
        $ys = array_column($polygon, 1);
        $minX = (float) min($xs);
        $minY = (float) min($ys);
        $width = max(0.000001, ((float) max($xs) - $minX) * $aspectRatio);
        $height = max(0.000001, (float) max($ys) - $minY);
        $span = max($width, $height);

        return [
            'minX' => $minX,
            'minY' => $minY,
            'scaleX' => $aspectRatio / $span,
            'scaleY' => 1 / $span,
            'offsetX' => (1 - $width / $span) / 2,
            'offsetY' => (1 - $height / $span) / 2,
            'extentX' => $width / $span,
            'extentY' => $height / $span,
        ];
    }

    /** @param array{minX: float, minY: float, scaleX: float, scaleY: float, offsetX: float, offsetY: float} $bounds @return list<float> */
    private function normalizePoint(float $x, float $y, array $bounds): array
    {
        return [
            (float) round($bounds['offsetX'] + ($x - $bounds['minX']) * $bounds['scaleX'], 4),
            (float) round($bounds['offsetY'] + ($y - $bounds['minY']) * $bounds['scaleY'], 4),
        ];
    }

    /** @param list<list<float|int>> $polygon @param array{minX: float, minY: float, scaleX: float, scaleY: float, offsetX: float, offsetY: float} $bounds */
    private function normalizePolygon(array $polygon, array $bounds): array
    {
        return array_map(fn (array $point): array => $this->normalizePoint((float) $point[0], (float) $point[1], $bounds), $polygon);
    }
}
