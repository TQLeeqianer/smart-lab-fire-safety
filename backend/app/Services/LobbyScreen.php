<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanFeature;
use App\Models\MusterPoint;
use App\Models\SensorNode;
use Illuminate\Support\Collection;

/**
 * What the big screen in a building's lobby shows. Normally every room and that all is clear; during a fire, where
 * it is, which exits to use and which to avoid, where to gather and how many people have checked in there.
 */
class LobbyScreen
{
    public function __construct(
        private readonly SensorHealthService $health,
        private readonly RollCallService $rollCalls,
        private readonly RoomSignInService $signIns,
    ) {}

    /**
     * @return array{building: Building, state: string, practice: bool, fires: Collection, warnings: Collection, rooms: Collection, plan: ?array, exits: Collection, point: ?MusterPoint, rollCall: ?array, inside: int}
     */
    public function for(Building $building): array
    {
        $rooms = Area::query()->where('building_id', $building->id)->orderBy('room_code')->orderBy('name')->get();
        $nodes = SensorNode::query()->with('latestReading')->whereIn('area_id', $rooms->pluck('id'))->where('node_status', '!=', 'Inactive')->get();
        $open = AlertEvent::query()->with('sensorNode')
            ->whereIn('alert_status', ['New', 'Acknowledged'])
            ->whereIn('node_id', $nodes->pluck('id'))
            ->latest('triggered_at')->get();
        $fires = $open->filter(fn (AlertEvent $alert) => in_array($alert->alert_type, RollCallService::EVACUATION_TYPES, true))->values();
        $warnings = $open->filter(fn (AlertEvent $alert) => in_array($alert->alert_type, HazardEvaluationService::PRE_ALARM_TYPES, true))->values();
        $fireRoomIds = $fires->map(fn (AlertEvent $alert) => $alert->sensorNode?->area_id)->filter()->unique()->values();
        $warningRoomIds = $warnings->map(fn (AlertEvent $alert) => $alert->sensorNode?->area_id)->filter()->unique()->values();

        $roomStates = $rooms->map(function (Area $room) use ($nodes, $fires, $fireRoomIds, $warningRoomIds): array {
            $roomNodes = $nodes->where('area_id', $room->id);
            $temperature = $roomNodes->map(fn (SensorNode $node) => $node->latestReading?->temperature)->filter(fn ($value) => $value !== null)->max();
            [$state, $label] = match (true) {
                $fireRoomIds->contains($room->id) => ['fire', $fires->first(fn (AlertEvent $alert) => $alert->sensorNode?->area_id === $room->id)->alert_type],
                $warningRoomIds->contains($room->id) => ['warning', 'Being checked'],
                $roomNodes->isEmpty() => ['muted', 'No sensor'],
                $roomNodes->contains(fn (SensorNode $node) => $this->health->status($node) !== 'Online') => ['muted', 'Sensor offline'],
                default => ['clear', 'All clear'],
            };

            return ['room' => $room, 'state' => $state, 'label' => $label, 'temperature' => $temperature === null ? null : (float) $temperature];
        });

        $point = $building->musterPoint()->with('activeRollCall')->first();
        $call = $point?->activeRollCall;
        $board = $call ? $this->rollCalls->board($call) : null;
        [$plan, $exits] = $this->plan($building, $rooms, $fireRoomIds);

        return [
            'building' => $building,
            'state' => $fires->isNotEmpty() ? 'fire' : ($warnings->isNotEmpty() ? 'warning' : 'clear'),
            // Every fire alert came from the simulator or a drill: still show it, but say it is practice.
            'practice' => $fires->isNotEmpty() && $fires->every(fn (AlertEvent $alert) => $alert->source === 'simulation'),
            'fires' => $fires,
            'warnings' => $warnings,
            'rooms' => $roomStates,
            'plan' => $plan,
            'exits' => $exits,
            'point' => $point,
            'rollCall' => $board ? [
                'safe' => $board['safe']->count(),
                'help' => $board['help']->count(),
                'inside' => $board['inside']->count(),
                'missing' => $board['missing']->count(),
                'startedAt' => $call->started_at,
                // Who pressed "I need help" and where, for the fire brigade page.
                'calls' => $board['help']->map(fn ($checkIn) => [
                    'name' => $checkIn->user?->full_name ?? $checkIn->name,
                    'room' => $checkIn->area?->name ?? $checkIn->room,
                    'floor' => $checkIn->area?->floor,
                    'answers' => $checkIn->answers ?? [],
                    'gps' => $checkIn->latitude !== null ? $checkIn->latitude.','.$checkIn->longitude : null,
                    'phone' => $checkIn->user?->phone_number,
                ])->values()->all(),
            ] : null,
            'inside' => $this->signIns->insideBuilding($building->id)->count(),
        ];
    }

    /**
     * The building's floor plan with its rooms, and its emergency exits: those inside a room on fire are marked to
     * avoid, the rest are listed farthest from the fire first.
     *
     * @return array{0: ?array, 1: Collection}
     */
    private function plan(Building $building, Collection $rooms, Collection $fireRoomIds): array
    {
        $plan = FloorPlan::query()->where('building_id', $building->id)->whereNull('area_id')->where('status', 'Published')
            ->with(['zones', 'features' => fn ($query) => $query->where('feature_type', FloorPlanFeature::TYPE_EMERGENCY_EXIT)])
            ->orderBy('id')->first();
        if (! $plan) {
            return [null, collect()];
        }
        // One shape per room: its outline when it has one, not the work areas drawn inside it.
        $zones = $plan->zones->filter(fn ($zone) => is_array($zone->polygon) && count($zone->polygon) >= 3)
            ->groupBy(fn ($zone) => $zone->area_id ? 'room:'.$zone->area_id : 'zone:'.$zone->id)
            ->map(fn (Collection $shapes) => $shapes->firstWhere('geometry_role', 'RoomBoundary') ?? $shapes->first())
            ->map(fn ($zone) => [
                'room' => $rooms->firstWhere('id', $zone->area_id),
                'name' => $zone->name,
                'points' => collect($zone->polygon)->map(fn ($point) => round($point[0] * 100, 2).','.round($point[1] * 100, 2))->implode(' '),
                'centre' => [collect($zone->polygon)->avg(fn ($point) => $point[0]), collect($zone->polygon)->avg(fn ($point) => $point[1])],
                'fire' => $zone->area_id !== null && $fireRoomIds->contains($zone->area_id),
            ])->values();
        $fireCentres = $zones->where('fire', true)->pluck('centre');
        $exits = $plan->features->map(function (FloorPlanFeature $exit) use ($fireRoomIds, $fireCentres, $rooms): array {
            $distance = $fireCentres->isEmpty() ? null : $fireCentres->min(fn (array $centre) => hypot($exit->map_x - $centre[0], $exit->map_y - $centre[1]));

            return [
                'label' => $exit->label ?: 'Emergency exit',
                'room' => $rooms->firstWhere('id', $exit->area_id)?->name,
                'x' => $exit->map_x * 100,
                'y' => $exit->map_y * 100,
                'blocked' => $exit->area_id !== null && $fireRoomIds->contains($exit->area_id),
                'distance' => $distance,
            ];
        })->sortBy([['blocked', 'asc'], fn (array $a, array $b) => ($b['distance'] ?? 0) <=> ($a['distance'] ?? 0)])->values();

        return [[
            'image' => $plan->image_path,
            'aspect' => $plan->imageAspectRatio() ?? 1.6,
            'floor' => $plan->floor_label,
            'zones' => $zones,
        ], $exits];
    }
}
