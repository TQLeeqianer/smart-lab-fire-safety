<?php

namespace App\Livewire\Admin;

use App\Models\Building;
use App\Services\RoomRisk;
use App\Support\RoomLinks;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Url;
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

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $building = '';

    #[Url(except: '')]
    public string $level = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasPermission('asset.manage'), 403);
    }

    /** Clicking a count tile shows only those rooms; clicking it again shows all. */
    public function showLevel(string $level): void
    {
        $this->level = $this->level === $level ? '' : $level;
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'building', 'level');
    }

    public function render(RoomRisk $risk): View
    {
        $rooms = $risk->rooms();
        $search = Str::lower(trim($this->search));
        $shown = $rooms->filter(fn (array $item) => ($this->level === '' || $item['level'] === $this->level)
            && ($this->building === '' || (string) $item['room']->building_id === $this->building)
            && ($search === '' || Str::contains(Str::lower($item['room']->name.' '.$item['room']->room_code.' '.$item['room']->code), $search)))->values();

        return view('livewire.admin.room-risk-ranking', [
            'rooms' => $rooms,
            'shown' => $shown,
            'filtered' => $this->search !== '' || $this->building !== '' || $this->level !== '',
            'buildings' => Building::query()->inUse()->pluck('name', 'id'),
            'roomLinks' => RoomLinks::for(auth()->user()),
            // The biggest parts of the scores that someone can act on; equipment value is not one of them.
            'firstFixes' => $rooms->flatMap(fn (array $item) => collect($item['parts'])->filter(fn (array $part) => $part['fix'] && $part['points'] >= 5 && $part['key'] !== 'value')
                ->map(fn (array $part) => $part + ['room' => $item['room']]))
                ->sortByDesc('points')->take(5)->values(),
        ]);
    }
}
