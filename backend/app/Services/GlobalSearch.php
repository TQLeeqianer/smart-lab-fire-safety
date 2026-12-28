<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\SensorNode;
use App\Models\User;
use App\Support\AdminNavigation;
use App\Support\HelpGuide;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The Ctrl+K search on every admin page: one box that finds pages, rooms, buildings, sensors, equipment, alerts,
 * people and help guides, each only when the user may open it. Every word typed must appear somewhere in a result.
 */
class GlobalSearch
{
    private const PER_GROUP = 5;

    /**
     * @return list<array{label: string, items: list<array{label: string, sub: string, url: string, icon: string}>}>
     */
    public function search(User $user, string $query, Request $request): array
    {
        $words = array_values(array_filter(preg_split('/\s+/', mb_strtolower(trim($query))) ?: []));
        if ($words === []) {
            return [];
        }
        $can = fn (string ...$permissions) => collect($permissions)->contains(fn (string $permission) => $user->hasPermission($permission));

        $groups = [
            'Pages' => $this->pages($user, $request, $words),
            'Rooms' => $can('dashboard.view', 'settings.manage') ? $this->rooms($user, $words) : collect(),
            'Buildings' => $can('dashboard.view', 'settings.manage') ? $this->buildings($words) : collect(),
            'Sensors' => $can('dashboard.view') ? $this->sensors($words) : collect(),
            'Equipment' => $can('asset.manage') ? $this->equipment($words) : collect(),
            'Alerts' => $can('alert.view') ? $this->alerts($words) : collect(),
            'People' => $can('user.manage') ? $this->people($words) : collect(),
            'Help' => $this->help($user, $words),
        ];

        return collect($groups)
            ->filter(fn (Collection $items) => $items->isNotEmpty())
            ->map(fn (Collection $items, string $label) => ['label' => $label, 'items' => $items->take(self::PER_GROUP)->values()->all()])
            ->values()->all();
    }

    private function pages(User $user, Request $request, array $words): Collection
    {
        $pages = collect(AdminNavigation::for($user, $request))
            ->flatMap(fn (array $group) => collect($group['items'])->map(fn (array $item) => ['label' => $item['label'], 'sub' => $group['label'], 'url' => $item['url'], 'icon' => $item['icon']]))
            ->push(['label' => 'My profile', 'sub' => 'Account', 'url' => route('admin.profile'), 'icon' => 'circle-user-round']);

        // Pages whose name starts with what was typed come first: "ro" finds Roll call before Room risk's neighbours.
        return $pages->filter(fn (array $page) => $this->matches($page['label'].' '.$page['sub'], $words))
            ->sortBy(fn (array $page) => str_starts_with(mb_strtolower($page['label']), $words[0]) ? 0 : 1)
            ->values();
    }

    private function rooms(User $user, array $words): Collection
    {
        $rooms = $this->rank($this->where(Area::query()->inUse()->with('building'), ['name', 'code', 'room_code', 'area_type'], $words), 'name', $words)->limit(self::PER_GROUP)->get();
        // Rooms drawn on a floor plan the user may see open in 3D, the most useful page about one room.
        $mapped = FloorPlanZone::query()->whereIn('area_id', $rooms->pluck('id'))->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)
            ->whereHas('floorPlan', fn (Builder $plans) => $plans->visibleTo($user))->pluck('area_id')->all();

        return $rooms->map(fn (Area $room) => [
            'label' => $room->name,
            'sub' => collect([$room->room_code, $room->getRelation('building')?->name, $room->area_type])->filter()->join(' · '),
            'url' => match (true) {
                $room->building_id && in_array($room->id, $mapped) => route('admin.buildings.rooms.twin-3d', [$room->building_id, $room]),
                (bool) FloorPlan::resolveForArea($room, $user) || $user->hasPermission('settings.manage') => route('admin.areas.twin', $room),
                (bool) $room->building_id => route('admin.buildings.twin', $room->building_id),
                default => route('admin.places'),
            },
            'icon' => 'door-open',
        ]);
    }

    private function buildings(array $words): Collection
    {
        return $this->rank($this->where(Building::query()->inUse()->withCount('rooms'), ['name', 'code'], $words), 'name', $words)->limit(self::PER_GROUP)->get()
            ->map(fn (Building $building) => ['label' => $building->name, 'sub' => trim($building->code.' · '.$building->rooms_count.' '.str('room')->plural($building->rooms_count), ' ·'), 'url' => route('admin.buildings.twin', $building), 'icon' => 'building-2']);
    }

    private function sensors(array $words): Collection
    {
        return $this->rank($this->where(SensorNode::query()->inUse()->with('area'), ['node_code', 'location', 'area.name'], $words), 'node_code', $words)->limit(self::PER_GROUP)->get()
            ->map(fn (SensorNode $node) => ['label' => $node->node_code, 'sub' => collect([$node->area?->name, $node->location !== $node->area?->name ? $node->location : null, $node->node_status])->filter()->join(' · '), 'url' => route('admin.sensor-nodes.history', $node), 'icon' => 'radio-tower']);
    }

    private function equipment(array $words): Collection
    {
        return $this->rank($this->where(Asset::query()->inUse()->with(['area', 'assetType']), ['asset_name', 'asset_type', 'location', 'area.name', 'assetType.name'], $words), 'asset_name', $words)->limit(self::PER_GROUP)->get()
            ->map(fn (Asset $asset) => ['label' => $asset->asset_name, 'sub' => collect([$asset->assetType?->name ?? $asset->asset_type, $asset->area?->name, $asset->asset_status === 'Inactive' ? 'Inactive' : null])->filter()->join(' · '), 'url' => route('admin.assets', ['search' => $asset->asset_name]), 'icon' => 'package']);
    }

    private function alerts(array $words): Collection
    {
        // "#12" or "12" finds alert 12; otherwise match the kind of alert and the room.
        $id = count($words) === 1 && preg_match('/^#?(\d+)$/', $words[0], $match) ? (int) $match[1] : null;
        $query = AlertEvent::query()->with('sensorNode.area');
        $query = $id ? $query->whereKey($id) : $this->where($query, ['alert_type', 'severity_level', 'alert_status', 'sensorNode.node_code', 'sensorNode.area.name'], $words);

        return $query->mostUrgentFirst()->limit(self::PER_GROUP)->get()
            ->map(fn (AlertEvent $alert) => [
                'label' => trim($alert->alert_type.' · '.($alert->sensorNode?->area?->name ?? $alert->sensorNode?->node_code), ' ·'),
                'sub' => collect(['#'.$alert->id, $alert->severity_level, $alert->alert_status === 'Resolved' ? ($alert->resolution_type ?: 'Closed') : $alert->alert_status, $alert->triggered_at?->diffForHumans()])->filter()->join(' · '),
                'url' => route('admin.alerts', ['alert' => $alert->id]),
                'icon' => $alert->alert_status === 'Resolved' ? 'circle-check' : 'bell-ring',
            ]);
    }

    private function people(array $words): Collection
    {
        // Email only when one is being typed: every address shares the same domain, so "lab" would list everyone.
        $columns = collect($words)->contains(fn (string $word) => str_contains($word, '@')) ? ['full_name', 'name', 'email', 'role.role_name'] : ['full_name', 'name', 'role.role_name'];

        return $this->rank($this->where(User::query()->with('role'), $columns, $words), 'full_name', $words)->limit(self::PER_GROUP)->get()
            ->map(fn (User $person) => ['label' => $person->full_name ?: $person->name, 'sub' => collect([$person->role?->role_name, $person->email, $person->user_status !== 'Active' ? $person->user_status : null])->filter()->join(' · '), 'url' => route('admin.users', ['search' => $person->email]), 'icon' => 'circle-user-round']);
    }

    private function help(User $user, array $words): Collection
    {
        return collect(HelpGuide::for($user))
            ->filter(fn (array $guide) => $this->matches($guide['title'].' '.$guide['intro'], $words))
            ->map(fn (array $guide) => ['label' => $guide['title'], 'sub' => 'Help guide', 'url' => route('admin.help').'#'.$guide['key'], 'icon' => 'circle-help'])
            ->values();
    }

    /** Every word must be in one of the columns; "area.name" looks in a related record. */
    private function where(Builder $query, array $columns, array $words): Builder
    {
        foreach ($words as $word) {
            $like = '%'.$word.'%';
            $query->where(function (Builder $any) use ($columns, $like): void {
                foreach ($columns as $column) {
                    if (str_contains($column, '.')) {
                        $relation = str($column)->beforeLast('.')->toString();
                        $field = str($column)->afterLast('.')->toString();
                        $any->orWhereHas($relation, fn (Builder $related) => $related->where($field, 'like', $like));
                    } else {
                        $any->orWhere($column, 'like', $like);
                    }
                }
            });
        }

        return $query;
    }

    /** Names that start with the first word come first, then names that contain it, then other matches. */
    private function rank(Builder $query, string $column, array $words): Builder
    {
        // % and _ typed in the box act as wildcards; harmless for a search box.
        return $query->orderByRaw("case when lower({$column}) like ? then 0 when lower({$column}) like ? then 1 else 2 end", [$words[0].'%', '%'.$words[0].'%'])->orderBy($column);
    }

    private function matches(string $text, array $words): bool
    {
        $text = mb_strtolower($text);

        return collect($words)->every(fn (string $word) => str_contains($text, $word));
    }
}
