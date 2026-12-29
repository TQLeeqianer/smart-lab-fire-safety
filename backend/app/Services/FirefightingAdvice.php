<?php

namespace App\Services;

use App\Models\Asset;
use Illuminate\Support\Collection;

/**
 * What a responder should know before fighting a fire in a room: whether water is safe, which extinguisher to
 * take and where the nearest one is. Worked out from the kinds of equipment recorded in the room, using the
 * usual fire classes printed on extinguishers (ordinary materials, flammable liquids, gas, electrical, metals).
 */
class FirefightingAdvice
{
    public const SAFETY_CATEGORY = 'Safety Equipment';

    /** Shown with every piece of advice: it is worked out by the system, not signed off by a fire officer. */
    public const REVIEW_NOTE = 'General guidance worked out from the fire classes printed on extinguishers. It has not been checked by a fire safety officer for this room; if in doubt, leave and call 999.';

    private const LEAVE = 'If the fire is bigger than a waste bin, is spreading or the room is filling with smoke, do not fight it: leave, close the door, sound the alarm and call 999.';

    /** Most dangerous first: the first group found sets the headline and the extinguisher to take. */
    private const GROUPS = [
        'metal' => [
            'label' => 'Burning metal',
            'advice' => 'Never use water, foam or CO2 on it. Only a Class D powder extinguisher puts it out.',
        ],
        'gas' => [
            'label' => 'Gas cylinders',
            'advice' => 'Shut the gas off at the valve if you can reach it safely. Do not put out a gas flame you cannot shut off; leave and let the fire brigade cool the cylinder.',
        ],
        'chemical' => [
            'label' => 'Flammable chemicals',
            'advice' => 'Do not use water: it spreads burning liquid. Use foam, CO2 or dry powder, and keep the containers closed.',
        ],
        'electrical' => [
            'label' => 'Powered equipment',
            'advice' => 'Switch off the power at the switch or breaker if it is safe to. Use CO2 or dry powder, never water or foam.',
        ],
        'ordinary' => [
            'label' => 'Ordinary materials',
            'advice' => 'Paper, wood, cloth and plastic can be put out with water, foam or dry powder.',
        ],
    ];

    /**
     * @param  iterable<array{name: string, type: ?string, category: ?string, metres?: ?float}>  $items
     * @return array{headline: string, extinguisher: string, water: bool, avoid: list<array{what: string, why: string}>, hazards: list<array{key: string, label: string, advice: string, items: list<string>}>, equipment: list<array{name: string, metres: ?float}>, leave: string, unrecorded: list<string>, review: string}
     */
    public function for(iterable $items): array
    {
        $items = collect($items);
        $equipment = $items->filter(fn (array $item): bool => $item['category'] === self::SAFETY_CATEGORY)
            ->map(fn (array $item): array => ['name' => $item['name'], 'metres' => $item['metres'] ?? null])
            ->sortBy(fn (array $item) => $item['metres'] ?? PHP_FLOAT_MAX)->values();
        $grouped = $items->reject(fn (array $item): bool => $item['category'] === self::SAFETY_CATEGORY)
            ->groupBy(fn (array $item): string => self::group($item));
        $hazards = collect(self::GROUPS)
            ->filter(fn (array $group, string $key): bool => $grouped->has($key))
            ->map(fn (array $group, string $key): array => [
                'key' => $key,
                ...$group,
                ...($key === 'chemical' ? self::chemicalWording($grouped[$key]) : []),
                // What is inside (chemical names and amounts) comes after a colon, so it survives where the
                // distance in brackets is cut for speech. Chemicals with nothing recorded are listed in 'unrecorded'.
                'items' => $grouped[$key]->map(fn (array $item): string => $item['name'].(($item['contents'] ?? null) ? ': '.$item['contents'] : '').(isset($item['metres']) ? ' ('.$item['metres'].' m from the sensor)' : ''))->values()->all(),
            ])->values();
        $worst = $hazards->first()['key'] ?? null;
        if ($worst !== null && $worst !== 'ordinary' && $hazards->contains('key', 'ordinary')) {
            // The ordinary-materials line on its own says water is fine, which contradicts the headline in a mixed
            // room. Say plainly that the other hazards win.
            $others = $hazards->reject(fn (array $hazard) => $hazard['key'] === 'ordinary')->pluck('label')->map(fn (string $label) => strtolower($label))->join(', ', ' and ');
            $hazards = $hazards->map(fn (array $hazard) => $hazard['key'] !== 'ordinary' ? $hazard : [
                ...$hazard,
                'advice' => "On their own, paper, wood, cloth and plastic could take water. But this room also has {$others}, so do not use water here unless you are sure nothing else is burning.",
            ]);
        }
        // Chemicals whose contents nobody recorded: unknown is treated as flammable, never as harmless.
        $unrecorded = ($grouped['chemical'] ?? collect())->filter(fn (array $item) => ! ($item['contents'] ?? null))->pluck('name')->values()->all();
        if ($worst === null) {
            // Nothing recorded in the room, so there is no telling what is burning.
            return [
                'headline' => 'Check what is burning first',
                'extinguisher' => 'Dry powder (ABC) works on most fires',
                'water' => false,
                'avoid' => [],
                'hazards' => [],
                'equipment' => $equipment->all(),
                'leave' => self::LEAVE,
                'unrecorded' => [],
                'review' => self::REVIEW_NOTE,
            ];
        }

        return [
            'headline' => match ($worst) {
                'metal' => 'Only a Class D powder extinguisher',
                'gas' => 'Shut off the gas first',
                'chemical', 'electrical' => 'Do not use water',
                default => 'Water is safe for what is here',
            },
            'extinguisher' => match ($worst) {
                'metal' => 'Class D powder',
                'gas', 'chemical', 'electrical' => 'CO2 or dry powder (ABC)',
                default => 'Water, foam or dry powder',
            },
            'water' => $worst === 'ordinary',
            'avoid' => self::avoid($grouped),
            'hazards' => $hazards->values()->all(),
            'equipment' => $equipment->all(),
            'leave' => self::LEAVE,
            'unrecorded' => $unrecorded,
            'review' => self::REVIEW_NOTE,
        ];
    }

    /**
     * What must not be used on a fire in this room, and why, from everything recorded in it and not only the worst.
     *
     * @param  Collection<string, Collection<int, array{name: string, type: ?string, category: ?string}>>  $grouped
     * @return list<array{what: string, why: string}>
     */
    private static function avoid(Collection $grouped): array
    {
        $named = function (string $group) use ($grouped): string {
            $names = $grouped[$group]->pluck('name')->unique()->values();

            return $names->take(2)->join(', ').($names->count() > 2 ? ' and '.($names->count() - 2).' more' : '');
        };
        $avoid = [];
        if ($grouped->has('metal')) {
            $avoid[] = ['what' => 'Water, foam or CO2', 'why' => 'burning metal reacts with them ('.$named('metal').')'];
        }
        $water = [];
        if ($grouped->has('chemical')) {
            $onlyCorrosive = (self::chemicalWording($grouped['chemical'])['label'] ?? null) === 'Acids, bases or oxidizers';
            $water[] = ($onlyCorrosive ? 'it can react with the chemicals' : 'it spreads burning liquid').' ('.$named('chemical').')';
        }
        if ($grouped->has('electrical')) {
            $water[] = 'it can give an electric shock ('.$named('electrical').')';
        }
        if ($water !== [] && ! $grouped->has('metal')) {
            $avoid[] = ['what' => 'Water', 'why' => implode(', and ', $water)];
        }
        if ($grouped->has('electrical') && ! $grouped->has('metal')) {
            $avoid[] = ['what' => 'Foam', 'why' => 'it is mostly water, so it can give an electric shock too'];
        }

        return $avoid;
    }

    /**
     * The room's equipment in the shape for() takes.
     *
     * @param  Collection<int, Asset>  $assets
     * @param  array<int, float>  $metres  distance from the sensor by asset id, where known
     * @return Collection<int, array{name: string, type: ?string, category: ?string, metres: ?float}>
     */
    public static function itemsFrom(Collection $assets, array $metres = []): Collection
    {
        return $assets->map(fn (Asset $asset): array => [
            'name' => $asset->asset_name,
            'type' => $asset->assetType?->name ?? $asset->asset_type,
            'category' => $asset->assetType?->category,
            'contents' => trim((string) $asset->contents) ?: null,
            'metres' => $metres[$asset->id] ?? null,
        ]);
    }

    /**
     * Acids, bases and oxidizers do not burn themselves: when the chemicals in a room are not all solvents, say so
     * rather than calling them all flammable. Names that are not recognised still count as flammable, to be safe.
     *
     * @param  Collection<int, array{name: string, type: ?string, category: ?string}>  $items
     * @return array{label?: string, advice?: string}
     */
    private static function chemicalWording(Collection $items): array
    {
        $notFlammable = $items->filter(function (array $item): bool {
            $groups = ChemicalStorage::groupsForText($item['name'].' '.$item['type'], $item['category']);

            return $groups !== [] && array_intersect($groups, ['flammable', 'fuelGas', 'waterReactive']) === [];
        });
        if ($notFlammable->isEmpty()) {
            return [];
        }

        return [
            'label' => $notFlammable->count() === $items->count() ? 'Acids, bases or oxidizers' : 'Flammable and other chemicals',
            'advice' => ($notFlammable->count() === $items->count() ? '' : 'Do not use water on burning solvent: it spreads burning liquid. ')
                .'Use CO2 or dry powder and keep the containers closed. Acids, bleach and oxidizers give off toxic fumes when heated, and oxidizers make a fire fiercer: keep out of the smoke and tell the fire brigade they are there.',
        ];
    }

    /** @param  array{name: string, type: ?string, category: ?string}  $item */
    private static function group(array $item): string
    {
        // What a cabinet holds decides how to fight it: "Cabinet" holding sodium is a metal fire.
        $words = strtolower($item['name'].' '.$item['type'].' '.($item['contents'] ?? ''));

        return match (true) {
            // Sodium hydroxide or potassium nitrate are salts, not burning metal.
            (bool) preg_match('/\b(sodium|potassium|magnesium)\b(?!\s+(hydroxide|chloride|carbonate|bicarbonate|hydrogen|hypochlorite|nitrate|nitrite|sulfate|sulphate|phosphate|acetate|citrate|azide|cyanide|permanganate|dichromate|chromate|chlorate|perchlorate|iodide|bromide|fluoride|oxide|peroxide|silicate|thiosulfate|thiosulphate|borohydride|sulfide|sulphide|metabisulfite|salt))|\b(lithium metal|metal powder)\b/', $words) => 'metal',
            (bool) preg_match('/\b(gas|cylinder|lpg|hydrogen|acetylene|propane|butane)\b(?! peroxide)/', $words) => 'gas',
            $item['category'] === 'Chemical' => 'chemical',
            in_array($item['category'], ['Electrical / IT', 'Laboratory Equipment'], true) => 'electrical',
            default => 'ordinary',
        };
    }
}
