<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\EmergencyResponseService;
use App\Support\SafetyLanguage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The alarm screen on everyone's phone: it rings until the person answers, and carries their call for help. */
class EmergencyController extends Controller
{
    /** Polled every few seconds while the app runs. It also takes where the phone is. */
    public function alarm(Request $request, EmergencyResponseService $emergency): JsonResponse
    {
        $where = $this->where($request);
        if ($where !== []) {
            $emergency->recordPosition($request->user(), $where);
        }

        return response()->json($emergency->alarmFor($request->user()));
    }

    public function safe(Request $request, EmergencyResponseService $emergency): JsonResponse
    {
        $emergency->markSafe($request->user(), $request->integer('roll_call_id') ?: null, $this->where($request), $request->boolean('demo_at_assembly'));

        return response()->json($emergency->alarmFor($request->user()));
    }

    public function help(Request $request, EmergencyResponseService $emergency): JsonResponse
    {
        $request->validate(['area_id' => ['nullable', 'integer', 'exists:areas,id']]);
        $emergency->askForHelp($request->user(), $request->integer('roll_call_id') ?: null, $request->integer('area_id') ?: null, $this->where($request));

        return response()->json($emergency->alarmFor($request->user()), 201);
    }

    public function cancelHelp(Request $request, EmergencyResponseService $emergency): JsonResponse
    {
        $emergency->cancelHelp($request->user(), $request->integer('roll_call_id') ?: null);

        return response()->json($emergency->alarmFor($request->user()));
    }

    public function answer(Request $request, EmergencyResponseService $emergency): JsonResponse
    {
        $data = $request->validate([
            'answers' => ['required', 'array'],
            'answers.injured' => ['sometimes', 'boolean'],
            'answers.trapped' => ['sometimes', 'boolean'],
            'answers.breathing' => ['sometimes', 'boolean'],
        ]);
        $emergency->answer($request->user(), $request->integer('roll_call_id') ?: null, $data['answers']);

        return response()->json($emergency->alarmFor($request->user()));
    }

    /** The language switch on the alarm screen. Empty goes back to following the phone's language. */
    public function language(Request $request, EmergencyResponseService $emergency): JsonResponse
    {
        $data = $request->validate(['language' => ['nullable', 'string', Rule::in(array_keys(SafetyLanguage::SUPPORTED))]]);
        $request->user()->update(['language' => $data['language'] ?? null]);

        return response()->json($emergency->alarmFor($request->user()->refresh()));
    }

    /** @return array{latitude?: float, longitude?: float, accuracy_m?: int, heard_area_id?: ?int} */
    private function where(Request $request): array
    {
        $data = $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'accuracy_m' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'heard_area_id' => ['nullable', 'integer', 'exists:areas,id'],
        ]);
        $where = array_filter([
            'latitude' => isset($data['latitude']) ? (float) $data['latitude'] : null,
            'longitude' => isset($data['longitude']) ? (float) $data['longitude'] : null,
            'accuracy_m' => isset($data['accuracy_m']) ? (int) $data['accuracy_m'] : null,
        ], fn ($value) => $value !== null);
        // "heard nothing" is news too: the phone has left every lab.
        if ($request->has('heard_area_id')) {
            $where['heard_area_id'] = isset($data['heard_area_id']) ? (int) $data['heard_area_id'] : null;
        }

        return $where;
    }
}
