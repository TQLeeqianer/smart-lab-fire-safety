<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Building;
use App\Models\DoorCode;
use App\Models\LabClass;
use App\Models\User;
use App\Services\ClassCoverService;
use App\Services\DoorSafetySign;
use App\Services\RoomSignInService;
use App\Support\PublicAddress;
use App\Support\QrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** The page a lab door's QR code opens: sign in when you go in, sign out when you leave. No login needed. */
class DoorController extends Controller
{
    /** Shared with the assembly point page, so the same phone is recognised at both. */
    private const DEVICE_COOKIE = 'muster_device';

    private const NAME_COOKIE = 'muster_name';

    public function show(Request $request, string $token, RoomSignInService $signIns, ClassCoverService $cover): View
    {
        $code = DoorCode::query()->with('room')->where('token', $token)->firstOrFail();
        // Area also has a plain "building" text column, so load the building by its id.
        $building = Building::query()->with('musterPoint.activeRollCall')->find($code->room->building_id);
        $point = $building?->musterPoint;

        $signIns->endFinishedClasses();
        $current = $signIns->current($request->cookie(self::DEVICE_COOKIE), $request->user());

        return view('door.sign-in', [
            'code' => $code,
            'room' => $code->room,
            'buildingName' => $building?->name,
            'current' => $current?->loadMissing('labClass.lecturer'),
            'currentTeacher' => $current?->labClass ? $cover->teacherFor($current->labClass) : null,
            'user' => $request->user(),
            'nextClass' => $nextClass = $request->user() ? $signIns->classFor($code->room, $request->user()) : null,
            'teacher' => $nextClass ? $cover->teacherFor($nextClass) : null,
            // A lecturer scanning a lab whose class has nobody teaching yet can take it over for today.
            'coverable' => $request->user() && ! $nextClass ? $this->coverable($code->room, $request->user(), $cover) : null,
            'loginUrl' => route('door.login', $token),
            'name' => $request->user()?->full_name ?? $request->cookie(self::NAME_COOKIE, ''),
            'point' => $point,
            'evacuating' => $point?->activeRollCall !== null,
        ]);
    }

    public function signIn(Request $request, string $token, RoomSignInService $signIns, ClassCoverService $cover): RedirectResponse
    {
        $code = DoorCode::query()->with('room')->where('token', $token)->firstOrFail();
        if ($request->filled('cover') && $request->user()) {
            $class = $this->coverable($code->room, $request->user(), $cover);
            abort_unless($class && (int) $class->id === $request->integer('cover'), 422);
            $cover->cover($class, $request->user());
        }
        $data = $request->validate([
            'name' => [$request->user() ? 'nullable' : 'required', 'string', 'max:80'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'accuracy_m' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ], ['name.required' => 'Please enter your name.']);
        $device = $request->cookie(self::DEVICE_COOKIE) ?: Str::random(40);
        $name = $request->user()?->full_name ?: ($data['name'] ?? $request->user()?->name ?? '');
        $where = isset($data['latitude'], $data['longitude'])
            ? ['latitude' => (float) $data['latitude'], 'longitude' => (float) $data['longitude'], 'accuracy_m' => isset($data['accuracy_m']) ? (int) $data['accuracy_m'] : null]
            : [];
        $signIns->signIn($code->room, $device, $name, $request->user(), $where);

        return redirect()->route('door.show', $token)
            ->withCookie(cookie()->forever(self::DEVICE_COOKIE, $device))
            ->withCookie(cookie()->forever(self::NAME_COOKIE, trim($name)));
    }

    /** Log in once on this phone, then come straight back to the door to check in to class. */
    public function login(Request $request, string $token): RedirectResponse
    {
        DoorCode::query()->where('token', $token)->firstOrFail();
        $request->session()->put('url.intended', route('door.show', $token));

        return redirect()->route('admin.login');
    }

    /** Hand the phone to someone else: the last person is signed out of the room and logged out, then the next one logs in. */
    public function switchUser(Request $request, string $token, RoomSignInService $signIns): RedirectResponse
    {
        DoorCode::query()->where('token', $token)->firstOrFail();
        $signIns->signOut($request->cookie(self::DEVICE_COOKIE), $request->user(), 'door');
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->login($request, $token);
    }

    private function coverable(Area $room, User $user, ClassCoverService $cover): ?LabClass
    {
        return LabClass::query()->with('lecturer')->where('area_id', $room->id)
            ->where(fn ($query) => $query->inSession()->orWhere(fn ($soon) => $soon->inSession(now()->addMinutes(RoomSignInService::EARLY_CHECK_IN_MINUTES))))
            ->orderBy('starts_at')->get()->first(fn (LabClass $class) => $cover->coverable($class, $user));
    }

    public function signOut(Request $request, string $token, RoomSignInService $signIns): RedirectResponse
    {
        DoorCode::query()->where('token', $token)->firstOrFail();
        $signIns->signOut($request->cookie(self::DEVICE_COOKIE), $request->user(), 'door');

        return redirect()->route('door.show', $token)->with('signedOut', true);
    }

    /** One small QR sign per room, to print, cut out and stick next to each door. */
    /** A printable fire safety sign for each lab door in the building, or for one room with ?room=. */
    public function safetySigns(Request $request, Building $building, DoorSafetySign $signs): View
    {
        return view('door.safety-signs', [
            ...$signs->for($building, PublicAddress::for($request), $request->integer('room') ?: null),
        ]);
    }

    public function posters(Request $request, Building $building, RoomSignInService $signIns): View
    {
        $base = PublicAddress::for($request);

        return view('door.posters', [
            'building' => $building,
            'codes' => $signIns->codesFor($building)->map(fn (DoorCode $code) => ['room' => $code->room, 'url' => $code->signInUrl($base), 'qr' => QrCode::svg($code->signInUrl($base))]),
        ]);
    }
}
