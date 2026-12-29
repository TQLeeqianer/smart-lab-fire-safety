<?php

namespace App\Support;

use App\Models\AccessRequest;
use App\Models\AlertEvent;
use App\Models\User;
use App\Services\SystemReadiness;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * The admin sidebar: eight main entries (Home, Alerts, Duty roster, Roll call, Labs, All sensors, Loss & claims,
 * People) and Settings, and every other page folded under "Advanced". Students see only their own safety page. Every entry keeps the permission of the
 * page it opens.
 *
 * Pages still belong to four groups (Overview, Places, Response, Admin), which give each page its section tabs:
 * the Labs page shows Equipment and Sensors next to it, the Alerts page Duty roster, Drills and Roll call.
 */
class AdminNavigation
{
    public const MAIN = 'Menu';

    public const MORE = 'Advanced';

    /**
     * @return list<array{label: string, items: list<array{label: string, icon: string, url: string, active: bool, badge: int}>, more?: bool, open?: bool, badge?: int}>
     */
    public static function for(User $user, Request $request): array
    {
        $main = [];
        $more = [];

        foreach (self::visible($user, $request) as $group) {
            foreach ($group['items'] as $item) {
                $order = $item['main'];
                unset($item['more'], $item['main']);
                $order !== null ? $main[$order] = $item : $more[] = $item;
            }
        }
        ksort($main);

        $groups = $main !== [] ? [['label' => self::MAIN, 'items' => array_values($main)]] : [];
        if ($more !== []) {
            $groups[] = [
                'label' => self::MORE,
                'items' => $more,
                'more' => true,
                'open' => in_array(true, array_column($more, 'active'), true),
                'badge' => array_sum(array_column($more, 'badge')),
            ];
        }

        return $groups;
    }

    /**
     * Every page the user may open, in its own group, marked main line or not.
     *
     * @return list<array{label: string, items: list<array{label: string, icon: string, url: string, active: bool, badge: int, more: bool}>}>
     */
    private static function visible(User $user, Request $request): array
    {
        $groups = [];

        foreach (self::definition() as $group) {
            $items = [];

            foreach ($group['items'] as $item) {
                // An item with several pages opens the first one the user may see.
                $target = collect($item['targets'] ?? [[$item['route'], $item['permission'], $item['query'] ?? []]])
                    ->first(fn (array $target) => self::allowed($user, $target[1]));
                // "unless": a page only for people without this permission (a student's own safety page).
                // "when": shown only to people it fits (my classes: only those who teach).
                if (! $target || (isset($item['unless']) && self::allowed($user, $item['unless'])) || (isset($item['when']) && ! ($item['when'])($user))) {
                    continue;
                }

                $items[] = [
                    'label' => $item['label'],
                    'icon' => $item['icon'],
                    'url' => route($target[0], $target[2] ?? []),
                    'active' => self::isActive($request, $item),
                    'badge' => isset($item['badge']) ? (int) ($item['badge'])() : 0,
                    'more' => $item['more'] ?? false,
                    'main' => $item['main'] ?? null,
                ];
            }

            if ($items !== []) {
                $groups[] = ['label' => $group['label'], 'items' => $items];
            }
        }

        return $groups;
    }

    /**
     * The main-line pages of one group as section tabs: [label, url, active, count].
     * A page from "More" only shows while it is the open page.
     *
     * @return list<array{0: string, 1: string, 2: bool, 3: int}>
     */
    public static function tabs(string $group, ?User $user, Request $request): array
    {
        if (! $user) {
            return [];
        }

        $request = self::pageRequest($request);
        foreach (self::visible($user, $request) as $visible) {
            if ($visible['label'] === $group) {
                $items = array_filter($visible['items'], fn (array $item) => ! $item['more'] || $item['active']);

                return array_values(array_map(fn (array $item) => [$item['label'], $item['url'], $item['active'], $item['badge']], $items));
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

        $request = self::pageRequest($request);
        $pages = match ($item) {
            'People', 'People & access' => [
                ['People', 'admin.users', 'user.manage', 0],
                ['Classes', 'admin.classes', 'class.manage', 0],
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
        // A lecturer's menu follows the phone app: their classes, alerts and roll call. These pages still open from a link.
        $notLecturer = fn (User $user) => $user->role?->role_name !== 'Lecturer';

        return [
            ['label' => 'Overview', 'items' => [
                ['label' => 'My safety', 'main' => 0, 'icon' => 'shield-alert', 'route' => 'admin.my-safety', 'permission' => 'safety.respond', 'unless' => 'dashboard.view', 'active' => ['admin.my-safety']],
                ['label' => 'Home', 'main' => 1, 'icon' => 'house', 'route' => 'admin.dashboard', 'permission' => 'dashboard.view', 'active' => ['admin.dashboard']],
                ['label' => 'Help', 'more' => true, 'icon' => 'circle-help', 'route' => 'admin.help', 'permission' => 'admin.access', 'active' => ['admin.help']],
                ['label' => 'Demo mode', 'more' => true, 'icon' => 'presentation', 'route' => 'admin.demo', 'permission' => 'sensor.manage', 'active' => ['admin.demo']],
            ]],
            ['label' => 'Places', 'items' => [
                ['label' => 'Labs', 'main' => 5, 'when' => $notLecturer, 'icon' => 'building-2', 'route' => 'admin.places', 'permission' => ['dashboard.view', 'settings.manage'], 'active' => ['admin.places', 'admin.areas.*', 'admin.buildings.twin', 'admin.buildings.rooms.*', 'admin.buildings.floor-plans.*'], 'activeQuery' => [['admin.operations', 'tab', ['floor-plans', null]]]],
                ['label' => 'All equipment', 'icon' => 'package', 'route' => 'admin.assets', 'permission' => 'asset.manage', 'active' => ['admin.assets']],
                ['label' => 'All sensors', 'main' => 6, 'icon' => 'radio-tower', 'route' => 'admin.sensor-nodes', 'permission' => 'sensor.manage', 'active' => ['admin.sensor-nodes', 'admin.sensor-nodes.history']],
                ['label' => 'Try thresholds', 'more' => true, 'icon' => 'sliders-horizontal', 'route' => 'admin.threshold-trial', 'permission' => 'sensor.manage', 'active' => ['admin.threshold-trial']],
                ['label' => 'Room risk', 'more' => true, 'icon' => 'gauge', 'route' => 'admin.room-risk', 'permission' => 'asset.manage', 'active' => ['admin.room-risk']],
                ['label' => 'Equipment kinds', 'more' => true, 'icon' => 'shapes', 'route' => 'admin.equipment-kinds', 'permission' => 'settings.manage', 'active' => ['admin.equipment-kinds'], 'activeQuery' => [['admin.operations', 'tab', ['asset-types']]]],
                ['label' => 'New building setup', 'more' => true, 'icon' => 'square-plus', 'route' => 'admin.setup', 'permission' => 'settings.manage', 'active' => ['admin.setup', 'admin.buildings.setup']],
                ['label' => 'Fire safety checks', 'more' => true, 'icon' => 'clipboard-check', 'route' => 'admin.fire-safety', 'permission' => 'asset.manage', 'active' => ['admin.fire-safety']],
                ['label' => 'Repairs', 'more' => true, 'icon' => 'wrench', 'route' => 'admin.repairs', 'permission' => 'settings.manage', 'active' => ['admin.repairs'], 'activeQuery' => [['admin.operations', 'tab', ['maintenance']]]],
            ]],
            ['label' => 'Response', 'items' => [
                ['label' => 'Alerts', 'main' => 2, 'icon' => 'bell-ring', 'route' => 'admin.alerts', 'permission' => 'alert.view', 'active' => ['admin.alerts'], 'badge' => fn () => AlertEvent::query()->fromDevices()->whereIn('alert_status', ['New', 'Acknowledged'])->count()],
                ['label' => 'Duty roster', 'main' => 3, 'icon' => 'contact-round', 'route' => 'admin.duty-roster', 'permission' => 'roster.manage', 'active' => ['admin.duty-roster']],
                ['label' => 'Drills', 'icon' => 'list-checks', 'route' => 'admin.drills', 'permission' => 'drill.view', 'active' => ['admin.drills', 'admin.safety-drills.*']],
                ['label' => 'My classes', 'main' => 9, 'icon' => 'calendar-days', 'route' => 'admin.my-classes', 'permission' => 'admin.access', 'when' => fn (User $user) => $user->role?->role_name === 'Lecturer', 'active' => ['admin.my-classes']],
                ['label' => 'Roll call', 'main' => 4, 'icon' => 'user-round-check', 'route' => 'admin.roll-call', 'permission' => 'alert.view', 'active' => ['admin.roll-call']],
                ['label' => 'Loss & claims', 'main' => 7, 'more' => true, 'icon' => 'receipt', 'route' => 'admin.claims', 'permission' => 'claim.manage', 'active' => ['admin.claims']],
                ['label' => 'Hot work permits', 'more' => true, 'when' => $notLecturer, 'icon' => 'flame', 'route' => 'admin.hot-work', 'permission' => 'alert.view', 'active' => ['admin.hot-work']],
                ['label' => 'Shift handover', 'more' => true, 'when' => $notLecturer, 'icon' => 'clipboard-list', 'route' => 'admin.shift-handovers', 'permission' => 'alert.view', 'active' => ['admin.shift-handovers']],
            ]],
            ['label' => 'Admin', 'items' => [
                ['label' => 'People', 'main' => 8, 'icon' => 'users-round', 'targets' => [['admin.users', 'user.manage'], ['admin.classes', 'class.manage']], 'active' => ['admin.users', 'admin.access-requests', 'admin.classes'], 'badge' => fn () => AccessRequest::query()->where('status', 'Pending')->count()],
                ['label' => 'Notifications', 'icon' => 'send', 'targets' => [['admin.notifications', 'settings.manage'], ['admin.notifications.sent', 'audit.view']], 'active' => ['admin.notifications', 'admin.notifications.sent'], 'activeQuery' => [['admin.operations', 'tab', ['recipients']], ['admin.notification-logs', 'logView', ['notifications', null]]]],
                ['label' => 'Reports', 'icon' => 'chart-no-axes-column', 'targets' => [['admin.reports', 'report.export'], ['admin.reports.scheduled', 'settings.manage'], ['admin.reports.sensor-health', 'audit.view']], 'active' => ['admin.reports', 'admin.reports.scheduled', 'admin.reports.sensor-health'], 'activeQuery' => [['admin.operations', 'tab', ['scheduled-reports']], ['admin.notification-logs', 'logView', ['sensor-health']]]],
                ['label' => 'Activity log', 'more' => true, 'icon' => 'history', 'route' => 'admin.activity-log', 'permission' => 'audit.view', 'active' => ['admin.activity-log'], 'activeQuery' => [['admin.notification-logs', 'logView', ['audit']]]],
                ['label' => 'System check', 'more' => true, 'icon' => 'shield-check', 'route' => 'admin.system-check', 'permission' => 'settings.manage', 'active' => ['admin.system-check'], 'badge' => fn () => Cache::remember('system-check.fails', 60, fn () => rescue(fn () => SystemReadiness::counts(app(SystemReadiness::class)->checks())['fail'], 0))],
                ['label' => 'Settings', 'main' => 10, 'icon' => 'settings', 'route' => 'admin.my-settings', 'permission' => 'safety.respond', 'unless' => ['settings.manage', 'sensor.manage'], 'active' => ['admin.my-settings']],
                ['label' => 'Settings', 'main' => 11, 'icon' => 'settings', 'targets' => [['admin.settings', 'settings.manage'], ['admin.device-simulator', 'sensor.manage']], 'active' => ['admin.settings', 'admin.device-simulator']],
            ]],
        ];
    }

    /**
     * The page on screen. When a button on it is pressed, the request goes to Livewire's own address, so the open
     * page is looked up again; otherwise the marked tab would lose its mark after every press.
     */
    private static function pageRequest(Request $request): Request
    {
        if (! Livewire::isLivewireRequest()) {
            return $request;
        }
        $url = Livewire::originalUrl();
        $referer = (string) $request->headers->get('referer');
        $query = parse_url($referer, PHP_URL_PATH) === parse_url($url, PHP_URL_PATH) ? parse_url($referer, PHP_URL_QUERY) : null;
        $page = Request::create($url.($query ? '?'.$query : ''));

        try {
            $route = app('router')->getRoutes()->match($page);
        } catch (HttpExceptionInterface) {
            return $request;
        }

        return $page->setRouteResolver(fn () => $route);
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
