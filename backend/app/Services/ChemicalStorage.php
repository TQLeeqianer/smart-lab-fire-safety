<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Asset;
use Illuminate\Support\Collection;

/**
 * Finds chemicals kept in the same room that must be stored apart, such as a solvent next to an oxidizer or bleach
 * next to an acid. Each item is sorted into the usual storage groups from its name and type, so the check is only
 * as good as those names: "Acetone" is recognised, "Bottle 3" is not.
 */
class ChemicalStorage
{
    /** Storage groups, each with the words that put an item in it. Matched against the lower-case name and type. */
    public const GROUPS = [
        'flammable' => ['label' => 'Flammable liquid', 'pattern' => '/\b(acetone|ethanol|methanol|isopropanol|isopropyl alcohol|propanol|butanol|alcohol|diethyl ether|ether|hexane|heptane|pentane|toluene|xylene|benzene|petrol|gasoline|kerosene|acetonitrile|ethyl acetate|tetrahydrofuran|thf|flammable|solvent|spirit)\b/'],
        'oxidizer' => ['label' => 'Oxidizer', 'pattern' => '/(peroxide|nitrate|permanganate|chlorate|dichromate|chromate|hypochlorite|bleach|oxidi[sz]|nitric acid|\boxygen\b)/'],
        'acid' => ['label' => 'Acid', 'pattern' => '/(?<!amino )\bacids?\b|hydrochloric|sulfuric|sulphuric/'],
        'base' => ['label' => 'Base (alkali)', 'pattern' => '/(hydroxide|ammonia|caustic|alkali|\blye\b)/'],
        'bleach' => ['label' => 'Bleach', 'pattern' => '/(hypochlorite|bleach)/'],
        'ammonia' => ['label' => 'Ammonia', 'pattern' => '/ammonia|ammonium hydroxide/'],
        'cyanide' => ['label' => 'Cyanide', 'pattern' => '/cyanide/'],
        'waterReactive' => ['label' => 'Reacts with water', 'pattern' => '/\b(sodium|potassium|lithium|calcium) metal\b|\bhydride\b|calcium carbide|water[- ]reactive/'],
        'fuelGas' => ['label' => 'Flammable gas', 'pattern' => '/\b(hydrogen|acetylene|propane|butane|lpg|methane|natural gas)\b(?! peroxide)/'],
    ];

    /**
     * Pairs of groups that must not share a room, with what can happen and what to do. Checked in this order, so
     * the most dangerous reason is listed first when two items clash in more than one way.
     */
    public const RULES = [
        ['cyanide', 'acid', 'Mixed, they give off hydrogen cyanide, a gas that can kill in minutes.', 'Keep cyanides locked away from every acid, in a separate cabinet.'],
        ['bleach', 'acid', 'Mixed, they give off poisonous chlorine gas.', 'Keep bleach in a different cabinet from acids, never on the same shelf or tray.'],
        ['bleach', 'ammonia', 'Mixed, they give off toxic chloramine gas.', 'Keep bleach and ammonia in different cabinets.'],
        ['fuelGas', 'oxidizer', 'An oxygen or oxidizer leak next to a fuel gas turns a small fire into a violent one.', 'Store fuel gas and oxygen cylinders at least 6 m apart, or behind a fire-resistant wall.'],
        ['flammable', 'oxidizer', 'An oxidizer can set a solvent alight by itself and makes any fire far fiercer.', 'Keep oxidizers in their own cabinet, away from the flammables cabinet.'],
        ['waterReactive', 'acid', 'They react violently and give off flammable hydrogen.', 'Keep water-reactive chemicals dry, sealed and in a cabinet with no acids or water.'],
        ['acid', 'base', 'A spill or broken bottle reacts violently, giving off heat and splashing.', 'Store acids and bases in separate corrosives cabinets or trays.'],
    ];

    /** The storage groups an item falls in. Fire equipment and non-chemicals other than gases are left out. */
    public static function groupsFor(Asset $asset): array
    {
        return self::groupsForText($asset->asset_name.' '.($asset->assetType?->name ?? $asset->asset_type), $asset->assetType?->category ?? $asset->asset_type);
    }

    /** The same, from an item's name and type as one string and its category. */
    public static function groupsForText(string $text, ?string $category): array
    {
        if ($category === FirefightingAdvice::SAFETY_CATEGORY) {
            return [];
        }
        $words = strtolower($text);
        $groups = array_keys(array_filter(self::GROUPS, fn (array $group) => preg_match($group['pattern'], $words) === 1));

        // A "lead acid battery" or a "hydrogen generator" in an equipment list is not a stored chemical; gases are.
        return $category === 'Chemical' ? $groups : array_values(array_intersect($groups, ['fuelGas', 'oxidizer']));
    }

    /**
     * Every clashing pair in each room.
     *
     * @return Collection<int, array{room: Area, clashes: list<array{a: Asset, b: Asset, groups: array{0: string, 1: string}, why: string, fix: string}>}>
     */
    public function rooms(?int $roomId = null): Collection
    {
        $assets = Asset::query()->with('assetType')->whereNotNull('area_id')
            ->when($roomId, fn ($query) => $query->where('area_id', $roomId))
            ->where('asset_status', '!=', 'Inactive')
            ->get()->groupBy('area_id');
        $rooms = Area::query()->inUse()->whereKey($assets->keys())->orderBy('name')->get();

        return $rooms->map(fn (Area $room) => ['room' => $room, 'clashes' => $this->clashes($assets->get($room->id))])
            ->filter(fn (array $item) => $item['clashes'] !== [])
            ->values();
    }

    /**
     * Clashes between one item and the others already in its room, for a warning when it is added or moved.
     *
     * @return list<array{a: Asset, b: Asset, groups: array{0: string, 1: string}, why: string, fix: string}>
     */
    public function clashesWith(Asset $asset): array
    {
        if (! $asset->area_id) {
            return [];
        }
        $others = Asset::query()->with('assetType')->where('area_id', $asset->area_id)->whereKeyNot($asset->id)->where('asset_status', '!=', 'Inactive')->get();

        return $this->clashes($others->prepend($asset->loadMissing('assetType')), $asset->id);
    }

    /**
     * @param  Collection<int, Asset>  $assets
     * @return list<array{a: Asset, b: Asset, groups: array{0: string, 1: string}, why: string, fix: string}>
     */
    private function clashes(Collection $assets, ?int $onlyWith = null): array
    {
        $grouped = $assets->map(fn (Asset $asset) => ['asset' => $asset, 'groups' => self::groupsFor($asset)])
            ->filter(fn (array $item) => $item['groups'] !== [])->values();
        $found = [];
        foreach ($grouped as $i => $first) {
            foreach ($grouped->slice($i + 1) as $second) {
                if ($onlyWith !== null && $first['asset']->id !== $onlyWith && $second['asset']->id !== $onlyWith) {
                    continue;
                }
                foreach (self::RULES as [$x, $y, $why, $fix]) {
                    [$a, $b] = match (true) {
                        in_array($x, $first['groups'], true) && in_array($y, $second['groups'], true) => [$first['asset'], $second['asset']],
                        in_array($y, $first['groups'], true) && in_array($x, $second['groups'], true) => [$second['asset'], $first['asset']],
                        default => [null, null],
                    };
                    if ($a) {
                        // One reason per pair: the first rule is the most dangerous.
                        $found[] = ['a' => $a, 'b' => $b, 'groups' => [$x, $y], 'why' => $why, 'fix' => $fix];
                        break;
                    }
                }
            }
        }

        return $found;
    }
}
