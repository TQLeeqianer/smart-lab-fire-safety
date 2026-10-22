<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\MusterPoint;
use App\Services\RollCallService;
use App\Services\RoomSignInService;
use App\Support\QrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The page the assembly point's QR code opens. Anyone with the link can answer, without signing in, because people
 * running out of a fire will not stop to log in; answering again from the same phone updates the earlier answer.
 */
class MusterController extends Controller
{
    private const DEVICE_COOKIE = 'muster_device';

    private const NAME_COOKIE = 'muster_name';

    public function show(Request $request, string $token): View
    {
        $point = MusterPoint::query()->with(['building.rooms', 'activeRollCall'])->where('token', $token)->firstOrFail();
        $device = $request->cookie(self::DEVICE_COOKIE);
        $answer = $device && $point->activeRollCall ? $point->activeRollCall->checkIns()->where('device', $device)->first() : null;
        $presence = app(RoomSignInService::class)->current($device, $request->user());

        return view('muster.check-in', [
            'point' => $point,
            'call' => $point->activeRollCall,
            'answer' => $answer,
            'name' => $answer?->name ?? $request->user()?->full_name ?? $request->cookie(self::NAME_COOKIE, ''),
            'rooms' => $point->building->rooms->sortBy('name')->pluck('name')->values(),
            'signedInRoom' => $presence?->room?->building_id === $point->building_id ? $presence->room->name : null,
        ]);
    }

    public function store(Request $request, string $token, RollCallService $rollCalls): RedirectResponse
    {
        $point = MusterPoint::query()->with(['building.rooms', 'activeRollCall'])->where('token', $token)->firstOrFail();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'room' => ['nullable', 'string', Rule::in($point->building->rooms->pluck('name')->all())],
            'status' => ['required', 'in:safe,help'],
        ], ['name.required' => 'Please enter your name.']);
        if (! $point->activeRollCall) {
            return redirect()->route('muster.show', $token);
        }
        $device = $request->cookie(self::DEVICE_COOKIE) ?: Str::random(40);
        $rollCalls->checkIn($point->activeRollCall, $device, $data['name'], $data['room'] ?? null, $data['status'] === 'help', $request->user());

        return redirect()->route('muster.show', $token)
            ->withCookie(cookie()->forever(self::DEVICE_COOKIE, $device))
            ->withCookie(cookie()->forever(self::NAME_COOKIE, trim($data['name'])));
    }

    /** A printable poster for the assembly point, with the QR code people scan. */
    public function poster(Request $request, MusterPoint $point): View
    {
        $url = $point->checkInUrl($request->getSchemeAndHttpHost());

        return view('muster.poster', [
            'point' => $point->load('building'),
            'url' => $url,
            'qr' => QrCode::svg($url),
            'localOnly' => in_array($request->getHost(), ['127.0.0.1', 'localhost', '::1'], true),
        ]);
    }
}
