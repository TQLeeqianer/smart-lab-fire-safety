<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\MusterPoint;
use App\Models\User;

/**
 * How far a building is through setup (floor plan, rooms, sensors,
 * equipment, publish) and what the user should do next. Read-only: it is
 * worked out from existing records, so nothing new is stored.
 */
class BuildingSetupProgress
{
    public const STEPS = ['plan', 'rooms', 'sensors', 'equipment', 'assembly', 'publish'];

    /**
     * @return array{steps: array<string, array{label: string, done: bool, detail: string}>, done: int, total: int, complete: bool, next: ?array{step: string, title: string, detail: string, url: ?string, label: ?string}, rooms: int, sensors: int, unwatched: list<string>, equipment: int, floors: int, alertRoomIds: list<int>}
     */
    public function for(Building $building, ?User $user = null): array
    {
        $rooms = $building->rooms()->withCount([
            'sensorNodes',
            'sensorNodes as placed_sensors_count' => fn ($query) => $query->whereNotNull('map_x')->whereNotNull('map_y'),
            'assets',
        ])->orderBy('room_code')->get();
        $plans = $building->floorPlans()->get();
        $mappedRoomIds = FloorPlanZone::query()
            ->whereIn('floor_plan_id', $plans->pluck('id'))
            ->where('geometry_role', 'RoomBoundary')
            ->whereNotNull('area_id')
            ->distinct()
            ->pluck('area_id');

        $unmapped = $rooms->whereNotIn('id', $mappedRoomIds)->values();
        // A corridor or other open area needs no sensor of its own; the pages name every other room that has none.
        $unwatched = $rooms->where('placed_sensors_count', 0)->where('area_type', '!=', 'Other')->values();
        $watched = $rooms->where('placed_sensors_count', '>', 0)->count();
        $equipment = (int) $rooms->sum('assets_count');
        $published = $plans->contains(fn (FloorPlan $plan) => $plan->isPublished());
        // A fire alert starts a roll call at the building's assembly point, so the building is not ready without one.
        $assemblyPoint = MusterPoint::query()->where('building_id', $building->id)->value('name');
        $canManage = $user?->hasPermission('settings.manage') ?? false;

        $steps = [
            'plan' => ['label' => 'Floor plan', 'done' => $plans->isNotEmpty(), 'detail' => $plans->isEmpty() ? 'No floor plan yet' : $plans->count().' '.str('floor plan')->plural($plans->count()).' uploaded'],
            'rooms' => ['label' => 'Mark rooms', 'done' => $rooms->isNotEmpty() && $unmapped->isEmpty(), 'detail' => $rooms->isEmpty() ? 'No rooms yet' : ($rooms->count() - $unmapped->count()).' of '.$rooms->count().' rooms on the plan'],
            'sensors' => ['label' => 'Sensors', 'done' => $watched > 0, 'detail' => $rooms->isEmpty() ? 'Add rooms first' : $watched.' of '.$rooms->count().' rooms have a placed sensor'],
            'equipment' => ['label' => 'Equipment', 'done' => $equipment > 0, 'detail' => $equipment.' '.str('item')->plural($equipment).' (optional)'],
            'assembly' => ['label' => 'Assembly point', 'done' => $assemblyPoint !== null, 'detail' => $assemblyPoint ?? 'Not set: roll call has nowhere to gather'],
            'publish' => ['label' => 'Visible to staff', 'done' => $published, 'detail' => $published ? 'Published' : 'Still a draft'],
        ];
        // Every step, done or not, opens the place where it is changed.
        if ($canManage) {
            $import = route('admin.buildings.floor-plans.import', $building);
            $twin = route('admin.buildings.twin', $building);
            $urls = ['plan' => $import, 'rooms' => $import, 'sensors' => $twin.'#building-map', 'equipment' => $twin.'#building-map', 'assembly' => $twin.'#assembly', 'publish' => $import];
            foreach ($urls as $key => $url) {
                $steps[$key]['url'] = $url;
            }
        }
        $done = collect($steps)->where('done', true)->count();

        return [
            'steps' => $steps,
            'done' => $done,
            'total' => count($steps),
            'complete' => $done === count($steps),
            'next' => $this->nextStep($building, $steps, $unmapped->first(), $unwatched->first() ?? $rooms->first(), $rooms->whereIn('id', $mappedRoomIds)->first(), $canManage, $user?->hasPermission('asset.manage') ?? false),
            'rooms' => $rooms->count(),
            'sensors' => (int) $rooms->sum('sensor_nodes_count'),
            // Named only once the building has a sensor; before that the setup step asks for one.
            'unwatched' => $watched > 0 ? $unwatched->map(fn (Area $room) => trim(($room->room_code ?: $room->code).' '.$room->name))->all() : [],
            'equipment' => $equipment,
            'floors' => $plans->pluck('floor_label')->filter()->unique()->count() ?: $plans->count(),
            'plans' => $plans->sortBy('floor_label')->values(),
            'roomList' => $rooms->map(fn (Area $room) => [
                'room' => $room,
                'mapped' => $mappedRoomIds->contains($room->id),
                'sensors' => (int) $room->sensor_nodes_count,
                'placedSensors' => (int) $room->placed_sensors_count,
                'equipment' => (int) $room->assets_count,
            ])->all(),
            'assemblyPoint' => $assemblyPoint,
            'alertRoomIds' => AlertEvent::query()
                ->fromDevices()
                ->whereIn('alert_status', ['New', 'Acknowledged'])
                ->whereHas('sensorNode', fn ($query) => $query->whereIn('area_id', $rooms->pluck('id')))
                ->with('sensorNode:id,area_id')
                ->get()->pluck('sensorNode.area_id')->filter()->unique()->values()->all(),
        ];
    }

    private function nextStep(Building $building, array $steps, ?Area $unmappedRoom, ?Area $roomWithoutSensor, ?Area $mappedRoom, bool $canManage, bool $canAddEquipment): ?array
    {
        $import = $canManage ? route('admin.buildings.floor-plans.import', $building) : null;

        foreach (self::STEPS as $step) {
            if ($steps[$step]['done']) {
                continue;
            }

            return match ($step) {
                'plan' => ['step' => $step, 'title' => 'Upload a floor plan', 'detail' => 'Start with a photo or drawing of each floor.', 'url' => $import, 'label' => 'Upload floor plan'],
                'rooms' => ['step' => $step, 'title' => $unmappedRoom ? 'Mark '.$unmappedRoom->name.' on the plan' : 'Add rooms to this building', 'detail' => 'Rooms must be drawn on the floor plan before they appear in 3D.', 'url' => $import, 'label' => 'Mark rooms'],
                'sensors' => ['step' => $step, 'title' => 'Place a sensor in '.$roomWithoutSensor?->name, 'detail' => 'A room without a placed sensor is not being watched. Add the sensor in the room panel, then click where it is installed.', 'url' => $canManage && $roomWithoutSensor ? route('admin.buildings.twin', ['building' => $building, 'room' => $roomWithoutSensor->id]) : null, 'label' => 'Place sensor'],
                'equipment' => ['step' => $step, 'title' => 'Add equipment (optional)', 'detail' => 'Alerts can then say which items are at risk.', 'url' => $canAddEquipment && $mappedRoom ? route('admin.buildings.rooms.twin-3d', [$building, $mappedRoom]) : null, 'label' => 'Add equipment'],
                'assembly' => ['step' => $step, 'title' => 'Name the assembly point', 'detail' => 'Where people gather after leaving the building. A fire alert starts a roll call there.', 'url' => $canManage ? route('admin.buildings.twin', $building).'#assembly' : null, 'label' => 'Set assembly point'],
                'publish' => ['step' => $step, 'title' => 'Publish the floor plan', 'detail' => 'Until it is published, the staff app cannot show these rooms, sensors or alerts.', 'url' => $import, 'label' => 'Review and publish'],
            };
        }

        return null;
    }
}
