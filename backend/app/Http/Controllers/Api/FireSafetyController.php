<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Services\FirefightingAdvice;
use App\Services\FireSafetyCompliance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Fire safety checks for the phone: the readiness score, what to fix, and the monthly check of each extinguisher. */
class FireSafetyController extends Controller
{
    public function index(FireSafetyCompliance $compliance): JsonResponse
    {
        return response()->json($this->overview($compliance));
    }

    public function check(Request $request, Asset $asset, FireSafetyCompliance $compliance): JsonResponse
    {
        $asset->loadMissing('assetType');
        abort_unless($asset->assetType?->category === FirefightingAdvice::SAFETY_CATEGORY, 404);
        $data = $request->validate([
            'answers' => ['array'],
            'answers.*' => ['boolean'],
            'service_due_on' => [FireSafetyCompliance::isExtinguisher($asset) ? 'required' : 'nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], ['service_due_on.required' => 'Enter the next service date printed on the extinguisher tag.']);

        $check = $compliance->record($asset, $data['answers'] ?? [], $data['service_due_on'] ?? null, trim((string) ($data['notes'] ?? '')), $request->user());
        $problems = count($check->failed_items ?? []);

        return response()->json([
            'message' => $check->passed
                ? $asset->asset_name.' checked: everything is fine.'
                : $asset->asset_name.' checked: '.$problems.' problem'.($problems === 1 ? '' : 's').' recorded. Get it fixed or replaced.',
            ...$this->overview($compliance),
        ]);
    }

    /** @return array<string, mixed> */
    private function overview(FireSafetyCompliance $compliance): array
    {
        $equipment = $compliance->equipment();
        $summary = $compliance->summary($equipment);

        return [
            'score' => $summary['score'],
            'label' => $summary['label'],
            'rules' => collect($summary['rules'])->map(fn (array $rule) => ['label' => $rule['label'], 'passed' => $rule['passed'], 'total' => $rule['total']])->values()->all(),
            'todo' => collect($summary['todo'])->pluck('text')->values()->all(),
            'equipment' => $equipment->map(fn (array $item) => [
                'id' => $item['asset']->id,
                'name' => $item['name'],
                'room' => $item['room'],
                'extinguisher' => $item['extinguisher'],
                // ok, never, overdue or problem; due_soon is true when the next check is close.
                'monthly' => $item['monthly'],
                'due_soon' => $item['monthlySoon'] || $item['service'] === 'soon',
                'monthly_text' => $item['monthlyText'],
                // ok, soon, expired, missing or n/a.
                'service' => $item['service'],
                'service_text' => $item['serviceText'],
                'service_due_on' => $item['serviceDue']?->format('Y-m-d'),
                'problems' => $item['problems'],
                'checked_at' => $item['check']?->checked_at?->toIso8601String(),
                'checked_by' => $item['check']?->checker?->full_name,
                'items' => collect(FireSafetyCompliance::itemsFor($item['asset']))->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values()->all(),
            ])->values()->all(),
        ];
    }
}
