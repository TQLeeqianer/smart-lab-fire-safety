<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Building;
use App\Models\LabClass;
use App\Models\MusterPoint;
use App\Models\RollCall;
use App\Models\RollCallCheckIn;
use App\Models\RollCallPosition;
use App\Models\RoomPresence;
use App\Models\User;
use App\Services\EmergencyResponseService;
use App\Services\RollCallService;
use App\Services\RoomSignInService;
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

    /** The assembly point is blocked: everyone is sent to the backup point, or back to the main one. */
    public function assemblyPoint(Request $request, RollCall $rollCall, RollCallService $rollCalls): JsonResponse
    {
        $data = $request->validate(['back' => ['sometimes', 'boolean']]);
        $rollCalls->moveToBackup($rollCall, $request->user(), (bool) ($data['back'] ?? false));

        return response()->json($this->board($request->user(), $rollCalls));
    }

    /** A lecturer saw this person at the assembly point. */
    public function confirm(Request $request, RollCall $rollCall, User $person, EmergencyResponseService $emergency, RollCallService $rollCalls): JsonResponse
    {
        $emergency->confirm($rollCall, $person, $request->user());

        return response()->json($this->board($request->user(), $rollCalls));
    }

    public function unconfirm(Request $request, RollCall $rollCall, User $person, EmergencyResponseService $emergency, RollCallService $rollCalls): JsonResponse
    {
        $emergency->unconfirm($rollCall, $person, $request->user());

        return response()->json($this->board($request->user(), $rollCalls));
    }

    /** "Whole class here". */
    public function confirmClass(Request $request, RollCall $rollCall, LabClass $labClass, EmergencyResponseService $emergency, RollCallService $rollCalls): JsonResponse
    {
        $emergency->confirmClass($rollCall, $labClass->load('students'), $request->user());

        return response()->json($this->board($request->user(), $rollCalls));
    }

    /** @return array<string, mixed> */
    private function board(User $user, RollCallService $rollCalls): array
    {
        $signIns = app(RoomSignInService::class);
        // A roll call that is running always shows, even in a removed building.
        $buildings = Building::query()->where(fn ($query) => $query->inUse()->orWhereHas('musterPoint.activeRollCall'))->with([
            'musterPoint.activeRollCall.alert.sensorNode.area',
            'musterPoint.activeRollCall.starter',
            'musterPoint.rollCalls' => fn ($query) => $query->whereNotNull('ended_at')->latest('started_at')->limit(3)->withCount([
                'checkIns as safe_count' => fn ($query) => $query->where('needs_help', false),
                'checkIns as help_count' => fn ($query) => $query->where('needs_help', true),
            ]),
        ])->orderBy('name')->get();

        return [
            'can_run' => $user->hasPermission('alert.acknowledge'),
            'buildings' => $buildings->map(function (Building $building) use ($rollCalls, $signIns, $user): array {
                $point = $building->musterPoint;
                $call = $point?->activeRollCall;
                $board = $call ? $rollCalls->board($call) : null;
                $person = fn (RollCallCheckIn $checkIn) => [
                    'user_id' => $checkIn->user_id, 'name' => $checkIn->name, 'room' => $checkIn->area?->name ?? $checkIn->room, 'floor' => $checkIn->area?->floor,
                    'at' => $checkIn->checked_in_at?->toIso8601String(), 'confirmed' => $checkIn->confirmed_at !== null,
                    'phone' => $checkIn->user?->phone_number, 'confirmed_by' => $checkIn->confirmer?->full_name, 'answers' => $checkIn->answers ?? [],
                ];

                return [
                    'id' => $building->id,
                    'name' => $building->name,
                    // "name" is where people are being sent now, the same place their own phones say.
                    'point' => $point ? [
                        'id' => $point->id, 'name' => $call?->assemblyName() ?? $point->name, 'check_in_url' => $point->checkInUrl(),
                        'main_name' => $point->name, 'backup_name' => $point->hasBackup() ? $point->backup_name : null, 'moved' => (bool) $call?->movedToBackup(),
                    ] : null,
                    // Each lab with who is in it, the same cards as the web page. "in" counts those not out yet.
                    'labs' => $rollCalls->labs($building, $board)->map(fn (array $lab) => [
                        'id' => $lab['room']->id, 'code' => $lab['room']->room_code, 'name' => $lab['room']->name, 'in' => $lab['in'],
                        'people' => $lab['people']->map(fn (array $person) => [...$person, 'since' => $person['since']->toIso8601String()])->all(),
                    ])->values()->all(),
                    // Who scanned in at a lab door, while no roll call runs.
                    'signed_in' => $call ? [] : $signIns->insideBuilding($building->id)->map(fn (RoomPresence $presence) => ['name' => $presence->name, 'room' => $presence->room?->name, 'at' => $presence->signed_in_at?->toIso8601String()])->values()->all(),
                    'running' => $call ? [
                        'id' => $call->id,
                        'started_at' => $call->started_at->toIso8601String(),
                        'practice' => (bool) $call->practice,
                        'started_by' => $call->alert ? 'the '.$call->alert->alert_type.' alert' : $call->starter?->full_name,
                        'alert' => $call->alert ? ['id' => $call->alert->id, 'type' => $call->alert->alert_type, 'room' => $call->alert->sensorNode?->area?->name] : null,
                        'safe' => $board['safe']->map($person)->values()->all(),
                        'help' => $board['help']->map($person)->values()->all(),
                        'inside' => $board['inside']->map(fn (RoomPresence $presence) => ['name' => $presence->name, 'room' => $presence->room?->name, 'at' => $presence->signed_in_at?->toIso8601String()])->values()->all(),
                        'missing' => $board['missing']->map(fn (User $person) => ['user_id' => $person->id, 'name' => $person->full_name, 'phone' => $person->phone_number])->values()->all(),
                        'unconfirmed' => $board['unconfirmed']->map($person)->values()->all(),
                        'mismatch' => $board['mismatch']->map($person)->values()->all(),
                        'maybe' => $board['maybe']->map(fn (RollCallPosition $position) => ['user_id' => $position->user_id, 'name' => $position->user?->full_name])->values()->all(),
                        // The lecturer's list: each class in session in this building, student by student.
                        'classes' => $board['classes']->map(fn (array $item) => [
                            'id' => $item['class']->id,
                            'name' => $item['class']->name,
                            'room' => $item['class']->room?->name,
                            'lecturer' => $item['class']->teacher?->full_name,
                            'covering' => $item['class']->today?->status === 'covered',
                            'mine' => (int) $item['class']->teacher?->id === (int) $user->id,
                            'students' => $item['students']->map(fn (array $student) => ['user_id' => $student['user']->id, 'name' => $student['user']->full_name, 'state' => $student['state'], 'scanned_in' => $student['scannedIn']])->values()->all(),
                        ])->values()->all(),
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
