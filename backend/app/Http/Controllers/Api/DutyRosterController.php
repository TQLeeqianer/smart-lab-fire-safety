<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DutyRoster;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DutyRosterController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => DutyRoster::query()->with('user')->orderBy('shift_date')->orderBy('start_time')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $roster = DutyRoster::query()->create($this->validatedData($request));

        return response()->json($roster->load('user'), 201);
    }

    public function update(Request $request, DutyRoster $dutyRoster): JsonResponse
    {
        $dutyRoster->update($this->validatedData($request));

        return response()->json($dutyRoster->load('user'));
    }

    public function destroy(DutyRoster $dutyRoster): JsonResponse
    {
        $dutyRoster->delete();

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private function validatedData(Request $request): array
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'shift_date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'roster_status' => ['required', 'string', 'max:100'],
        ]);

        if ($data['end_time'] <= $data['start_time']) {
            throw ValidationException::withMessages([
                'end_time' => 'End time must be later than start time.',
            ]);
        }

        return $data;
    }
}
