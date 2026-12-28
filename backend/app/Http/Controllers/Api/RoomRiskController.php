<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Livewire\Admin\RoomRiskRanking;
use App\Models\Building;
use App\Services\RoomRisk;
use Illuminate\Http\JsonResponse;

/** Every room ranked by fire risk, with the reasons and what would bring each score down, as on the web page. */
class RoomRiskController extends Controller
{
    public function index(RoomRisk $risk): JsonResponse
    {
        $rooms = $risk->rooms();
        $buildings = Building::query()->inUse()->pluck('name', 'id');
        $part = fn (array $part) => ['key' => $part['key'], 'label' => RoomRiskRanking::LABELS[$part['key']] ?? $part['key'], 'points' => $part['points'], 'max' => $part['max'], 'reason' => $part['reason'], 'fix' => $part['fix']];

        return response()->json([
            'rooms' => $rooms->map(fn (array $item) => [
                'id' => $item['room']->id,
                'name' => $item['room']->name,
                'room_code' => $item['room']->room_code,
                'building' => $buildings[$item['room']->building_id] ?? null,
                'score' => $item['score'],
                'level' => $item['level'],
                'parts' => collect($item['parts'])->map($part)->values()->all(),
            ])->values()->all(),
            // Same as the web page: the biggest parts someone can act on, leaving out equipment value.
            'first_fixes' => $rooms->flatMap(fn (array $item) => collect($item['parts'])
                ->filter(fn (array $part) => $part['fix'] && $part['points'] >= 5 && $part['key'] !== 'value')
                ->map(fn (array $part) => ['room' => $item['room']->name, 'fix' => $part['fix'], 'points' => $part['points']]))
                ->sortByDesc('points')->take(5)->values()->all(),
        ]);
    }
}
