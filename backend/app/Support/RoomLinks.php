<?php

namespace App\Support;

use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\User;

/**
 * Links to each room's page, for rooms that have one: a room page needs a
 * room outline on a floor plan the user may see.
 */
class RoomLinks
{
    /** @return array<int, string> area id => room page URL */
    public static function for(User $user): array
    {
        return FloorPlanZone::query()
            ->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)
            ->whereNotNull('area_id')
            ->whereIn('floor_plan_id', FloorPlan::query()->visibleTo($user)->whereNotNull('building_id')->select('id'))
            ->with('room:id,building_id')
            ->get()
            ->filter(fn (FloorPlanZone $zone) => $zone->room?->building_id)
            ->mapWithKeys(fn (FloorPlanZone $zone) => [$zone->area_id => route('admin.buildings.rooms.twin-3d', [$zone->room->building_id, $zone->area_id])])
            ->all();
    }
}
