<?php

namespace App\Livewire\Admin;

use App\Models\Building;
use App\Services\RoomRisk;
use Illuminate\View\View;
use Livewire\Component;

/** Every room ranked by fire risk, with why and what would bring it down. */
class RoomRiskRanking extends Component
{
    public const LABELS = [
        'contents' => 'What is in the room',
        'alerts' => 'Recent alerts',
        'sensors' => 'Sensors',
        'equipment' => 'Fire equipment',
        'value' => 'Equipment value',
        'falseAlarms' => 'False alarms',
        'hotWork' => 'Hot work',
    ];

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasPermission('asset.manage'), 403);
    }

    public function render(RoomRisk $risk): View
    {
        $rooms = $risk->rooms();

        return view('livewire.admin.room-risk-ranking', [
            'rooms' => $rooms,
            'buildings' => Building::query()->pluck('name', 'id'),
            // The biggest parts of the scores that someone can act on; equipment value is not one of them.
            'firstFixes' => $rooms->flatMap(fn (array $item) => collect($item['parts'])->filter(fn (array $part) => $part['fix'] && $part['points'] >= 5 && $part['key'] !== 'value')
                ->map(fn (array $part) => $part + ['room' => $item['room']]))
                ->sortByDesc('points')->take(5)->values(),
        ]);
    }
}
