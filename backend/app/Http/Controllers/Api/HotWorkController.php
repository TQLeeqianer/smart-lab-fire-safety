<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HotWorkPermit;
use App\Services\HotWorkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Hot work permits for the phone: what is going on now and what is waiting for a sign-off. */
class HotWorkController extends Controller
{
    public function index(HotWorkService $hotWork): JsonResponse
    {
        // Work booked for later today shows too, so the duty officer knows it is coming.
        $later = HotWorkPermit::query()->with(['room', 'issuer'])
            ->whereNull('cancelled_at')->whereNull('signed_off_at')
            ->whereBetween('starts_at', [now(), now()->local()->endOfDay()])
            ->orderBy('starts_at')->get();
        $permits = $hotWork->needingAttention()->load('issuer')->concat($later);

        return response()->json(['data' => $permits->map(fn (HotWorkPermit $permit) => self::present($permit))->values()]);
    }

    public function signOff(Request $request, HotWorkPermit $permit, HotWorkService $hotWork): JsonResponse
    {
        if ($permit->status() !== 'sign off') {
            throw ValidationException::withMessages(['permit' => $permit->status() === 'fire watch'
                ? 'The fire watch is still running. Sign off once it has ended and the area has been checked.'
                : 'This permit is not waiting for a sign-off.']);
        }
        $hotWork->signOff($permit, $request->user());

        return response()->json(self::present($permit->fresh(['room', 'issuer', 'signer'])));
    }

    /** @return array<string, mixed> */
    public static function present(HotWorkPermit $permit): array
    {
        return [
            'id' => $permit->id,
            'room' => $permit->room?->name,
            'work' => $permit->work,
            'done_by' => $permit->done_by,
            'issued_by' => $permit->issuer?->full_name,
            'starts_at' => $permit->starts_at->toIso8601String(),
            'ends_at' => $permit->ends_at->toIso8601String(),
            'watch_ends_at' => $permit->watchEndsAt()->toIso8601String(),
            'fire_watch_minutes' => $permit->fire_watch_minutes,
            'status' => $permit->status(),
            'signed_off_at' => $permit->signed_off_at?->toIso8601String(),
            'signed_off_by' => $permit->relationLoaded('signer') ? $permit->signer?->full_name : null,
        ];
    }
}
