<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Asset;
use App\Models\Building;
use App\Models\DutyRoster;
use App\Models\RoomPresence;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What the fire brigade needs on arrival: for every room, what is in it that changes how to fight a fire there, the
 * extinguishers it has, the exits and the assembly point. During a fire it adds where the fire is, who is still
 * signed in to a lab and who to call. Names and phone numbers are only shown during a fire, because the page needs
 * no login.
 */
class FireBrigadeInfo
{
    public function __construct(private readonly LobbyScreen $lobby, private readonly FirefightingAdvice $advice) {}

    /** @return array<string, mixed> */
    public function for(Building $building): array
    {
        $screen = $this->lobby->for($building);
        $fire = $screen['state'] === 'fire';
        $assets = Asset::query()->with('assetType')->whereIn('area_id', $screen['rooms']->map(fn (array $item) => $item['room']->id))->get()->groupBy('area_id');
        $people = $fire ? RoomPresence::query()->inside()->whereIn('area_id', $screen['rooms']->map(fn (array $item) => $item['room']->id))->orderBy('signed_in_at')->get()->groupBy('area_id') : collect();

        $rooms = $screen['rooms']->map(function (array $item) use ($assets, $people): array {
            $roomAssets = $assets->get($item['room']->id, collect());
            $advice = $this->advice->for(FirefightingAdvice::itemsFrom($roomAssets));

            return [
                ...$item,
                'advice' => $advice,
                'worst' => $advice['hazards'][0]['key'] ?? null,
                'recorded' => $roomAssets->isNotEmpty(),
                'people' => $people->get($item['room']->id, collect())->pluck('name')->all(),
            ];
        })
            // Rooms on fire first, then the most dangerous to fight a fire in.
            ->sortBy(fn (array $item) => [$item['state'] === 'fire' ? 0 : 1, array_search($item['worst'], ['metal', 'gas', 'chemical', 'electrical', 'ordinary', null], true), $item['room']->name])
            ->values();

        return [
            ...$screen,
            'rooms' => $rooms,
            'noWater' => $rooms->filter(fn (array $item) => in_array($item['worst'], ['metal', 'gas', 'chemical', 'electrical'], true))->values(),
            'contacts' => $fire ? $this->contacts($screen['rooms']->where('state', 'fire')->pluck('room')) : collect(),
        ];
    }

    /**
     * Who is on duty now and who is in charge of the rooms on fire, with their phone numbers.
     *
     * @param  Collection<int, Area>  $fireRooms
     * @return Collection<int, array{name: string, role: string, phone: ?string}>
     */
    private function contacts(Collection $fireRooms): Collection
    {
        $onDuty = DutyRoster::query()->onDutyAt()->covering($fireRooms->pluck('building_id')->filter()->unique()->values()->all())->with(['user', 'substitute'])->get()
            ->map(fn (DutyRoster $shift) => $shift->substitute ?? $shift->user)->filter()
            ->map(fn (User $user) => ['name' => $user->full_name, 'role' => 'On duty now', 'phone' => $user->phone_number]);
        $inCharge = Area::query()->with('personInCharge')->whereKey($fireRooms->pluck('id'))->get()
            ->filter(fn (Area $room) => $room->personInCharge)
            ->map(fn (Area $room) => ['name' => $room->personInCharge->full_name, 'role' => 'In charge of '.$room->name, 'phone' => $room->personInCharge->phone_number]);

        return $onDuty->concat($inCharge)->unique('name')->values();
    }
}
