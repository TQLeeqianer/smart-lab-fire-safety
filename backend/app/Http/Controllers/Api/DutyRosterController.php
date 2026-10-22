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
        $roster = DutyRoster::query()
            ->with(['user.role'])
            ->onDutyAt()
            ->orderBy('start_time')
            ->first();

        return response()->json([
            'data' => $roster ? (new DutyRosterResource($roster))->resolve() : null,
        ]);
    }

    public function store(Request $request, ActivityLogger $activityLogger): JsonResponse
    {
        $data = $this->validatedData($request);
        $this->ensureNotInPast($data);
        $this->ensureNoOverlap($data);
        $roster = DutyRoster::query()->create($data);
        $activityLogger->record('roster.created', $roster);

        return response()->json((new DutyRosterResource($roster->load('user.role')))->resolve(), 201);
    }

    public function update(Request $request, DutyRoster $dutyRoster, ActivityLogger $activityLogger): JsonResponse
    {
        $data = $this->validatedData($request);
        if ($dutyRoster->shift_date->toDateString() !== $data['shift_date'] || DutyRoster::normalizeTime($dutyRoster->end_time) !== DutyRoster::normalizeTime($data['end_time'])) {
            $this->ensureNotInPast($data);
        }
        $this->ensureNoOverlap($data, $dutyRoster->id);
        $dutyRoster->update($data);
        $activityLogger->record('roster.updated', $dutyRoster);

        return response()->json((new DutyRosterResource($dutyRoster->load('user.role')))->resolve());
    }

    // Cancels rather than deletes, matching the web roster, so attendance history is kept.
    public function destroy(DutyRoster $dutyRoster, ActivityLogger $activityLogger): JsonResponse
    {
        $dutyRoster->update(['roster_status' => 'Inactive']);
        $activityLogger->record('roster.cancelled', $dutyRoster);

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
                'end_time' => 'A shift must end on the same day. For overnight cover, add one shift until 23:59 and another from 00:00.',
            ]);
        }
        if (! $this->isActiveDutyPersonnel($data['user_id'])) {
            throw ValidationException::withMessages(['user_id' => 'Only active duty personnel can be assigned to a shift.']);
        }

        return $data;
    }

    private function isActiveDutyPersonnel(int $userId): bool
    {
        return User::query()->whereKey($userId)->dutyEligible()->exists();
    }

    /** @param array<string, mixed> $data */
    private function ensureNotInPast(array $data): void
    {
        if ($data['roster_status'] === 'Scheduled' && DutyRoster::hasEnded($data['shift_date'], $data['end_time'])) {
            throw ValidationException::withMessages(['shift_date' => 'This shift would already be over. Choose a date and end time in the future.']);
        }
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
            ->overlapping($data['start_time'], $data['end_time'])
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages(['start_time' => 'This personnel already has an overlapping scheduled or active shift.']);
        }
    }
}
