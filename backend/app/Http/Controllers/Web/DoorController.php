<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Building;
use App\Models\DoorCode;
use App\Services\DoorSafetySign;
use App\Services\RoomSignInService;
use App\Support\QrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** The page a lab door's QR code opens: sign in when you go in, sign out when you leave. No login needed. */
class DoorController extends Controller
{
    /** Shared with the assembly point page, so the same phone is recognised at both. */
    private const DEVICE_COOKIE = 'muster_device';

    private const NAME_COOKIE = 'muster_name';

    public function show(Request $request, string $token, RoomSignInService $signIns): View
    {
        $code = DoorCode::query()->with('room')->where('token', $token)->firstOrFail();
        // Area also has a plain "building" text column, so load the building by its id.
        $building = Building::query()->with('musterPoint.activeRollCall')->find($code->room->building_id);
        $point = $building?->musterPoint;

        return view('door.sign-in', [
            'code' => $code,
            'room' => $code->room,
            'buildingName' => $building?->name,
            'current' => $signIns->current($request->cookie(self::DEVICE_COOKIE), $request->user()),
            'name' => $request->user()?->full_name ?? $request->cookie(self::NAME_COOKIE, ''),
            'point' => $point,
            'evacuating' => $point?->activeRollCall !== null,
        ]);
    }

    public function signIn(Request $request, string $token, RoomSignInService $signIns): RedirectResponse
    {
        $code = DoorCode::query()->with('room')->where('token', $token)->firstOrFail();
        $data = $request->validate(['name' => ['required', 'string', 'max:80']], ['name.required' => 'Please enter your name.']);
        $device = $request->cookie(self::DEVICE_COOKIE) ?: Str::random(40);
        $signIns->signIn($code->room, $device, $data['name'], $request->user());

        return redirect()->route('door.show', $token)
            ->withCookie(cookie()->forever(self::DEVICE_COOKIE, $device))
            ->withCookie(cookie()->forever(self::NAME_COOKIE, trim($data['name'])));
    }

    public function signOut(Request $request, string $token, RoomSignInService $signIns): RedirectResponse
    {
        DoorCode::query()->where('token', $token)->firstOrFail();
        $signIns->signOut($request->cookie(self::DEVICE_COOKIE), $request->user());

        return redirect()->route('door.show', $token)->with('signedOut', true);
    }

    /** One small QR sign per room, to print, cut out and stick next to each door. */
    /** A printable fire safety sign for each lab door in the building, or for one room with ?room=. */
    public function safetySigns(Request $request, Building $building, DoorSafetySign $signs): View
    {
        return view('door.safety-signs', [
            ...$signs->for($building, $request->getSchemeAndHttpHost(), $request->integer('room') ?: null),
            'localOnly' => in_array($request->getHost(), ['127.0.0.1', 'localhost', '::1'], true),
        ]);
    }

    public function posters(Request $request, Building $building, RoomSignInService $signIns): View
    {
        $base = $request->getSchemeAndHttpHost();

        return view('door.posters', [
            'building' => $building,
            'codes' => $signIns->codesFor($building)->map(fn (DoorCode $code) => ['room' => $code->room, 'url' => $code->signInUrl($base), 'qr' => QrCode::svg($code->signInUrl($base))]),
            'localOnly' => in_array($request->getHost(), ['127.0.0.1', 'localhost', '::1'], true),
        ]);
    }
}
