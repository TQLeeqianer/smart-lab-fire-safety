<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Services\RoomThreeDSceneService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * The 3D room for the staff app: the same scene as the web 3D room, read-only and without the admin menu.
 * The app gets a short-lived signed link from the API, so staff do not sign in a second time.
 */
class MobileRoomThreeDController extends Controller
{
    public const LINK_MINUTES = 30;

    public function show(Request $request, Area $room, RoomThreeDSceneService $scenes): View
    {
        $plan = self::planFor($room);
        abort_unless($plan, 404);

        return view('mobile.room-three-d', [
            'room' => $room,
            'scene' => $scenes->build($room, $plan),
            // Shown inside the web dashboard, which names the room itself.
            'embedded' => $request->boolean('embed'),
        ]);
    }

    /** The published building floor plan the room is outlined on; staff only ever see published plans. */
    public static function planFor(Area $room): ?FloorPlan
    {
        return FloorPlan::query()
            ->where('building_id', $room->building_id)
            ->whereNull('area_id')
            ->where('status', FloorPlan::STATUS_PUBLISHED)
            ->whereHas('zones', fn ($query) => $query->where('area_id', $room->id)->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY))
            ->latest()
            ->first();
    }

    /** A relative signed link, so it works whichever address the app uses to reach the server. */
    public static function link(Area $room, bool $embed = false): ?string
    {
        if (! $room->building_id || ! self::planFor($room)) {
            return null;
        }

        return url(URL::temporarySignedRoute('mobile.room-3d', now()->addMinutes(self::LINK_MINUTES), ['room' => $room, ...($embed ? ['embed' => 1] : [])], absolute: false));
    }
}
