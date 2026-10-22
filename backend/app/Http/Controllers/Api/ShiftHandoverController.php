<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ShiftHandover;
use App\Services\ShiftHandoverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The latest handover sheet on the phone, and the notes the outgoing shift leaves on it. */
class ShiftHandoverController extends Controller
{
    public function latest(): JsonResponse
    {
        $handover = ShiftHandover::query()->with('notesAuthor')->latest('ends_at')->first();

        return response()->json(['data' => $handover ? self::present($handover) : null]);
    }

    public function updateNotes(Request $request, ShiftHandover $handover, ShiftHandoverService $handovers): JsonResponse
    {
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:2000']]);
        $handovers->addNotes($handover, (string) ($data['notes'] ?? ''), $request->user());

        return response()->json(['data' => self::present($handover->fresh('notesAuthor'))]);
    }

    /** @return array<string, mixed> */
    private static function present(ShiftHandover $handover): array
    {
        return [
            'id' => $handover->id,
            'label' => $handover->label(),
            'starts_at' => $handover->starts_at->toIso8601String(),
            'ends_at' => $handover->ends_at->toIso8601String(),
            'complete' => $handover->complete,
            'summary' => $handover->summary,
            'notes' => $handover->notes,
            'notes_by' => $handover->notesAuthor?->full_name,
            'notes_at' => $handover->notes_at?->toIso8601String(),
        ];
    }
}
