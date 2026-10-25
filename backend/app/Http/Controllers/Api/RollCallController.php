<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Building;
use App\Models\MusterPoint;
use App\Models\RollCall;
use App\Models\RollCallCheckIn;
use App\Models\RoomPresence;
use App\Models\User;
use App\Services\RollCallService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The roll call page for the phone: each building's assembly point and, while a roll call runs, who is safe and who is missing. */
class RollCallController extends Controller
{
    public function index(Request $request, RollCallService $rollCalls): JsonResponse
    {
        return response()->json($this->board($request->user(), $rollCalls));
    }

    public function start(Request $request, MusterPoint $point, RollCallService $rollCalls): JsonResponse
    {
        $rollCalls->start($point, $request->user());

        return response()->json($this->board($request->user(), $rollCalls));
    }

    public function end(Request $request, RollCall $rollCall, RollCallService $rollCalls): JsonResponse
    {
        $rollCalls->end($rollCall, $request->user());

        return response()->json($this->board($request->user(), $rollCalls));
    }

    /** @return array<string, mixed> */
    private function board(User $user, RollCallService $rollCalls): array
    {
        $buildings = Building::query()->with([
            'musterPoint.activeRollCall.alert.sensorNode.area',
            'musterPoint.activeRollCall.starter',
            'musterPoint.rollCalls' => fn ($query) => $query->whereNotNull('ended_at')->latest('started_at')->limit(3)->withCount([
                'checkIns as safe_count' => fn ($query) => $query->where('needs_help', false),
                'checkIns as help_count' => fn ($query) => $query->where('needs_help', true),
            ]),
        ])->orderBy('name')->get();

        return [
            'can_run' => $user->hasPermission('alert.acknowledge'),
            'buildings' => $buildings->map(function (Building $building) use ($rollCalls): array {
                $point = $building->musterPoint;
                $call = $point?->activeRollCall;
                $board = $call ? $rollCalls->board($call) : null;
                $person = fn (RollCallCheckIn $checkIn) => ['name' => $checkIn->name, 'room' => $checkIn->room, 'at' => $checkIn->checked_in_at?->toIso8601String()];

                return [
                    'id' => $building->id,
                    'name' => $building->name,
                    'point' => $point ? ['id' => $point->id, 'name' => $point->name, 'check_in_url' => $point->checkInUrl()] : null,
                    'running' => $call ? [
                        'id' => $call->id,
                        'started_at' => $call->started_at->toIso8601String(),
                        'practice' => (bool) $call->practice,
                        'started_by' => $call->alert ? 'the '.$call->alert->alert_type.' alert' : $call->starter?->full_name,
                        'alert' => $call->alert ? ['id' => $call->alert->id, 'type' => $call->alert->alert_type, 'room' => $call->alert->sensorNode?->area?->name] : null,
                        'safe' => $board['safe']->map($person)->values()->all(),
                        'help' => $board['help']->map($person)->values()->all(),
                        'inside' => $board['inside']->map(fn (RoomPresence $presence) => ['name' => $presence->name, 'room' => $presence->room?->name, 'at' => $presence->signed_in_at?->toIso8601String()])->values()->all(),
                        'missing' => $board['missing']->map(fn (User $person) => ['name' => $person->full_name, 'phone' => $person->phone_number])->values()->all(),
                    ] : null,
                    'recent' => $point ? $point->rollCalls->map(fn (RollCall $past) => [
                        'started_at' => $past->started_at->toIso8601String(),
                        'ended_at' => $past->ended_at?->toIso8601String(),
                        'practice' => (bool) $past->practice,
                        'safe' => (int) $past->safe_count,
                        'help' => (int) $past->help_count,
                    ])->values()->all() : [],
                ];
            })->values()->all(),
        ];
    }
}
