<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Asset;
use App\Models\Building;
use App\Models\DoorCode;
use App\Models\MusterPoint;
use App\Support\QrCode;
use Illuminate\Support\Collection;

/**
 * One printed sign for each lab door: what to do in a fire, a "you are here" plan with the nearest exits, the
 * assembly point, how to fight a small fire in this room, chemicals here that must be kept apart and the room's
 * sign-in QR code. Built from records the system already keeps.
 */
class DoorSafetySign
{
    public function __construct(
        private readonly LobbyScreen $lobby,
        private readonly RoomSignInService $signIns,
        private readonly FirefightingAdvice $advice,
        private readonly ChemicalStorage $chemicals,
    ) {}

    /**
     * @return array{building: Building, plan: ?array, point: ?MusterPoint, signs: Collection<int, array<string, mixed>>}
     */
    public function for(Building $building, string $base, ?int $roomId = null): array
    {
        $screen = $this->lobby->for($building);
        $plan = $screen['plan'];
        $codes = $this->signIns->codesFor($building)->when($roomId, fn (Collection $codes) => $codes->filter(fn (DoorCode $code) => $code->area_id === $roomId))->values();
        $assets = Asset::query()->with('assetType')->whereIn('area_id', $codes->pluck('area_id'))->where('asset_status', '!=', 'Inactive')->get()->groupBy('area_id');

        return [
            'building' => $building,
            'plan' => $plan,
            'point' => $screen['point'],
            'signs' => $codes->map(function (DoorCode $code) use ($plan, $screen, $assets, $base): array {
                $room = $code->room;
                $zone = $plan ? $plan['zones']->first(fn (array $zone) => $zone['room']?->id === $room->id) : null;
                $url = $code->signInUrl($base);

                return [
                    'room' => $room,
                    'zone' => $zone,
                    'exits' => $zone ? $this->nearestExits($screen['exits'], $zone, $room, (float) $plan['aspect']) : collect(),
                    'advice' => $this->advice->for(FirefightingAdvice::itemsFrom($assets->get($room->id, collect()))),
                    'recorded' => $assets->has($room->id),
                    'clashes' => $this->chemicals->rooms($room->id)->first()['clashes'] ?? [],
                    'url' => $url,
                    'qr' => QrCode::svg($url),
                ];
            }),
        ];
    }

    /**
     * Exits nearest the room first, measured on the plan with its real proportions. Straight-line distance only: the
     * sign tells people to follow the exit signs, not a drawn route.
     *
     * @return Collection<int, array{label: string, x: float, y: float, here: bool, rank: int}>
     */
    private function nearestExits(Collection $exits, array $zone, Area $room, float $aspect): Collection
    {
        [$cx, $cy] = [$zone['centre'][0] * 100, $zone['centre'][1] * 100];

        return $exits
            ->map(fn (array $exit) => [
                'label' => $exit['label'],
                'x' => $exit['x'],
                'y' => $exit['y'],
                'here' => $exit['room'] === $room->name,
                'distance' => hypot($exit['x'] - $cx, ($exit['y'] - $cy) / max($aspect, 0.1)),
            ])
            ->sortBy('distance')->values()
            ->map(fn (array $exit, int $index) => [...collect($exit)->except('distance')->all(), 'rank' => $index + 1]);
    }
}
