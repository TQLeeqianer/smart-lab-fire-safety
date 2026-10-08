<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DutyRosterResource;
use App\Models\DutyRoster;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\DutyAttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DutyRosterController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => DutyRosterResource::collection(
                DutyRoster::query()->with('user.role')->orderBy('shift_date')->orderBy('start_time')->get()
            )->resolve(),
        ]);
    }

    public function onDuty(): JsonResponse
    {
        $now = now(config('app.operational_timezone'));
        $roster = DutyRoster::query()
            ->with(['user.role'])
            ->whereDate('shift_date', $now->toDateString())
            ->where('roster_status', 'Scheduled')
            ->whereTime('start_time', '<=', $now->format('H:i:s'))
            ->whereTime('end_time', '>=', $now->format('H:i:s'))
            ->orderBy('start_time')
            ->first();

        return response()->json([
            'data' => $roster ? (new DutyRosterResource($roster))->resolve() : null,
        ]);
    }

    public function store(Request $request, ActivityLogger $activityLogger): JsonResponse
    {
        $data = $this->validatedData($request);
        $this->ensureNoOverlap($data);
        $roster = DutyRoster::query()->create($data);
        $activityLogger->record('roster.created', $roster);

        return response()->json((new DutyRosterResource($roster->load('user.role')))->resolve(), 201);
    }

    public function update(Request $request, DutyRoster $dutyRoster, ActivityLogger $activityLogger): JsonResponse
    {
        $data = $this->validatedData($request);
        $this->ensureNoOverlap($data, $dutyRoster->id);
        $dutyRoster->update($data);
        $activityLogger->record('roster.updated', $dutyRoster);

        return response()->json((new DutyRosterResource($dutyRoster->load('user.role')))->resolve());
    }

    public function destroy(DutyRoster $dutyRoster, ActivityLogger $activityLogger): JsonResponse
    {
        $activityLogger->record('roster.deleted', $dutyRoster, ['shift_date' => $dutyRoster->shift_date?->toDateString()]);
        $dutyRoster->delete();

        return response()->json(null, 204);
    }

    public function clockIn(Request $request, DutyRoster $dutyRoster, DutyAttendanceService $attendance): JsonResponse
    {
        return response()->json((new DutyRosterResource($attendance->clockIn($dutyRoster, $request->user())))->resolve());
    }

    public function clockOut(Request $request, DutyRoster $dutyRoster, DutyAttendanceService $attendance): JsonResponse
    {
        $data = $request->validate(['handover_notes' => ['nullable', 'string', 'max:2000']]);

        return response()->json((new DutyRosterResource($attendance->clockOut($dutyRoster, $request->user(), $data['handover_notes'] ?? null)))->resolve());
    }

    public function substitute(Request $request, DutyRoster $dutyRoster, DutyAttendanceService $attendance): JsonResponse
    {
        abort_unless($request->user()->hasPermission('roster.manage'), 403);
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);

        return response()->json((new DutyRosterResource($attendance->assignSubstitute($dutyRoster, User::query()->with('role')->findOrFail($data['user_id']), $request->user())))->resolve());
    }

    /** @return array<string, mixed> */
    private function validatedData(Request $request): array
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('user_status', 'Active')],
            'shift_date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'roster_status' => ['required', 'in:Scheduled,Inactive'],
        ]);

        if ($data['end_time'] <= $data['start_time']) {
            throw ValidationException::withMessages([
                'end_time' => 'End time must be later than start time.',
            ]);
        }
        if (! $this->isActiveDutyPersonnel($data['user_id'])) {
            throw ValidationException::withMessages(['user_id' => 'Only active duty personnel can be assigned to a shift.']);
        }

        return $data;
    }

    private function isActiveDutyPersonnel(int $userId): bool
    {
        return User::query()
            ->whereKey($userId)
            ->where('user_status', 'Active')
            ->whereHas('role', fn ($query) => $query->where('role_name', 'Duty Personnel'))
            ->exists();
    }

    /** @param array<string, mixed> $data */
    private function ensureNoOverlap(array $data, ?int $ignoreRosterId = null): void
    {
        if ($data['roster_status'] !== 'Scheduled') {
            return;
        }

        $overlap = DutyRoster::query()
            ->where('user_id', $data['user_id'])
            ->whereDate('shift_date', $data['shift_date'])
            ->where('roster_status', 'Scheduled')
            ->when($ignoreRosterId, fn ($query) => $query->whereKeyNot($ignoreRosterId))
            ->where('start_time', '<', $data['end_time'])
            ->where('end_time', '>', $data['start_time'])
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages(['start_time' => 'This personnel already has an overlapping scheduled or active shift.']);
        }
    }
}
