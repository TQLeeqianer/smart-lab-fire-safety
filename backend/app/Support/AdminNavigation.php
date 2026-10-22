<?php

namespace App\Support;

use App\Models\AccessRequest;
use App\Models\AlertEvent;
use App\Models\User;
use App\Services\SystemReadiness;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The admin sidebar: four groups that follow how people think about the
 * system (what is happening, where things are, how we respond, who runs it).
 * Every entry keeps the permission of the page it opens.
 */
class AdminNavigation
{
    /**
     * @return list<array{label: string, items: list<array{label: string, icon: string, url: string, active: bool, badge: int}>}>
     */
    public static function for(User $user, Request $request): array
    {
        $groups = [];

        foreach (self::definition() as $group) {
            $items = [];

            foreach ($group['items'] as $item) {
                // An item with several pages opens the first one the user may see.
                $target = collect($item['targets'] ?? [[$item['route'], $item['permission'], $item['query'] ?? []]])
                    ->first(fn (array $target) => self::allowed($user, $target[1]));
                if (! $target) {
                    continue;
                }

                $items[] = [
                    'label' => $item['label'],
                    'icon' => $item['icon'],
                    'url' => route($target[0], $target[2] ?? []),
                    'active' => self::isActive($request, $item),
                    'badge' => isset($item['badge']) ? (int) ($item['badge'])() : 0,
                ];
            }

            if ($items !== []) {
                $groups[] = ['label' => $group['label'], 'items' => $items];
            }
        }

        return $groups;
    }

    /**
     * The visible pages of one group as section tabs: [label, url, active, count].
     *
     * @return list<array{0: string, 1: string, 2: bool, 3: int}>
     */
    public static function tabs(string $group, ?User $user, Request $request): array
    {
        if (! $user) {
            return [];
        }

        foreach (self::for($user, $request) as $visible) {
            if ($visible['label'] === $group) {
                return array_map(fn (array $item) => [$item['label'], $item['url'], $item['active'], $item['badge']], $visible['items']);
            }
        }

        return [];
    }

    /**
     * The pages inside one sidebar entry, as section tabs: [label, url, active, count].
     *
     * @return list<array{0: string, 1: string, 2: bool, 3: int}>
     */
    public static function subTabs(string $item, ?User $user, Request $request): array
    {
        if (! $user) {
            return [];
        }

        $pages = match ($item) {
            'People & access' => [
                ['People', 'admin.users', 'user.manage', 0],
                ['Access requests', 'admin.access-requests', 'user.manage', AccessRequest::query()->where('status', 'Pending')->count()],
            ],
            'Notifications' => [
                ['Recipients', 'admin.notifications', 'settings.manage', 0],
                ['Sent messages', 'admin.notifications.sent', 'audit.view', 0],
            ],
            'Reports' => [
                ['Reports', 'admin.reports', 'report.export', 0],
                ['Scheduled reports', 'admin.reports.scheduled', 'settings.manage', 0],
                ['Sensor health', 'admin.reports.sensor-health', 'audit.view', 0],
            ],
            default => [],
        };

        return array_values(array_map(
            fn (array $page) => [$page[0], route($page[1]), $request->routeIs($page[1]), $page[3]],
            array_filter($pages, fn (array $page) => $user->hasPermission($page[2])),
        ));
    }

    private static function definition(): array
    {
        return [
            ['label' => 'Overview', 'items' => [
                ['label' => 'Home', 'icon' => 'house', 'route' => 'admin.dashboard', 'permission' => 'dashboard.view', 'active' => ['admin.dashboard']],
                ['label' => 'Help', 'icon' => 'circle-help', 'route' => 'admin.help', 'permission' => 'admin.access', 'active' => ['admin.help']],
                ['label' => 'Demo mode', 'icon' => 'presentation', 'route' => 'admin.demo', 'permission' => 'sensor.manage', 'active' => ['admin.demo']],
            ]],
            ['label' => 'Places', 'items' => [
                ['label' => 'Buildings & rooms', 'icon' => 'building-2', 'route' => 'admin.places', 'permission' => ['dashboard.view', 'settings.manage'], 'active' => ['admin.places', 'admin.areas.*', 'admin.buildings.twin', 'admin.buildings.rooms.*', 'admin.buildings.floor-plans.*'], 'activeQuery' => [['admin.operations', 'tab', ['floor-plans', null]]]],
                ['label' => 'All equipment', 'icon' => 'package', 'route' => 'admin.assets', 'permission' => 'asset.manage', 'active' => ['admin.assets']],
                ['label' => 'All sensors', 'icon' => 'radio-tower', 'route' => 'admin.sensor-nodes', 'permission' => 'sensor.manage', 'active' => ['admin.sensor-nodes']],
                ['label' => 'Try thresholds', 'icon' => 'sliders-horizontal', 'route' => 'admin.threshold-trial', 'permission' => 'sensor.manage', 'active' => ['admin.threshold-trial']],
                ['label' => 'Room risk', 'icon' => 'gauge', 'route' => 'admin.room-risk', 'permission' => 'asset.manage', 'active' => ['admin.room-risk']],
                ['label' => 'Equipment kinds', 'icon' => 'shapes', 'route' => 'admin.equipment-kinds', 'permission' => 'settings.manage', 'active' => ['admin.equipment-kinds'], 'activeQuery' => [['admin.operations', 'tab', ['asset-types']]]],
                ['label' => 'New building setup', 'icon' => 'square-plus', 'route' => 'admin.setup', 'permission' => 'settings.manage', 'active' => ['admin.setup', 'admin.buildings.setup']],
            ]],
            ['label' => 'Response', 'items' => [
                ['label' => 'Alerts', 'icon' => 'bell-ring', 'route' => 'admin.alerts', 'permission' => 'alert.view', 'active' => ['admin.alerts'], 'badge' => fn () => AlertEvent::query()->fromDevices()->whereIn('alert_status', ['New', 'Acknowledged'])->count()],
                ['label' => 'Duty roster', 'icon' => 'contact-round', 'route' => 'admin.duty-roster', 'permission' => 'roster.manage', 'active' => ['admin.duty-roster']],
                ['label' => 'Drills', 'icon' => 'list-checks', 'route' => 'admin.drills', 'permission' => 'drill.view', 'active' => ['admin.drills', 'admin.safety-drills.*']],
                ['label' => 'Roll call', 'icon' => 'user-round-check', 'route' => 'admin.roll-call', 'permission' => 'alert.view', 'active' => ['admin.roll-call']],
                ['label' => 'Hot work permits', 'icon' => 'flame', 'route' => 'admin.hot-work', 'permission' => 'alert.view', 'active' => ['admin.hot-work']],
                ['label' => 'Shift handover', 'icon' => 'clipboard-list', 'route' => 'admin.shift-handovers', 'permission' => 'alert.view', 'active' => ['admin.shift-handovers']],
                ['label' => 'Fire safety checks', 'icon' => 'clipboard-check', 'route' => 'admin.fire-safety', 'permission' => 'asset.manage', 'active' => ['admin.fire-safety']],
                ['label' => 'Repairs', 'icon' => 'wrench', 'route' => 'admin.repairs', 'permission' => 'settings.manage', 'active' => ['admin.repairs'], 'activeQuery' => [['admin.operations', 'tab', ['maintenance']]]],
            ]],
            ['label' => 'Admin', 'items' => [
                ['label' => 'People & access', 'icon' => 'users-round', 'route' => 'admin.users', 'permission' => 'user.manage', 'active' => ['admin.users', 'admin.access-requests'], 'badge' => fn () => AccessRequest::query()->where('status', 'Pending')->count()],
                ['label' => 'Notifications', 'icon' => 'send', 'targets' => [['admin.notifications', 'settings.manage'], ['admin.notifications.sent', 'audit.view']], 'active' => ['admin.notifications', 'admin.notifications.sent'], 'activeQuery' => [['admin.operations', 'tab', ['recipients']], ['admin.notification-logs', 'logView', ['notifications', null]]]],
                ['label' => 'Reports', 'icon' => 'chart-no-axes-column', 'targets' => [['admin.reports', 'report.export'], ['admin.reports.scheduled', 'settings.manage'], ['admin.reports.sensor-health', 'audit.view']], 'active' => ['admin.reports', 'admin.reports.scheduled', 'admin.reports.sensor-health'], 'activeQuery' => [['admin.operations', 'tab', ['scheduled-reports']], ['admin.notification-logs', 'logView', ['sensor-health']]]],
                ['label' => 'Activity log', 'icon' => 'history', 'route' => 'admin.activity-log', 'permission' => 'audit.view', 'active' => ['admin.activity-log'], 'activeQuery' => [['admin.notification-logs', 'logView', ['audit']]]],
                ['label' => 'System check', 'icon' => 'shield-check', 'route' => 'admin.system-check', 'permission' => 'settings.manage', 'active' => ['admin.system-check'], 'badge' => fn () => Cache::remember('system-check.fails', 60, fn () => rescue(fn () => SystemReadiness::counts(app(SystemReadiness::class)->checks())['fail'], 0))],
                ['label' => 'Settings', 'icon' => 'settings', 'targets' => [['admin.settings', 'settings.manage'], ['admin.device-simulator', 'sensor.manage']], 'active' => ['admin.settings', 'admin.device-simulator']],
            ]],
        ];
    }

    private static function allowed(User $user, string|array $permission): bool
    {
        foreach ((array) $permission as $name) {
            if ($user->hasPermission($name)) {
                return true;
            }
        }

        return false;
    }

    private static function isActive(Request $request, array $item): bool
    {
        if (isset($item['active']) && $request->routeIs(...$item['active'])) {
            return true;
        }

        foreach ($item['activeQuery'] ?? [] as [$route, $key, $values]) {
            if ($request->routeIs($route) && in_array($request->query($key), $values, true)) {
                return true;
            }
        }

        return false;
    }
}
