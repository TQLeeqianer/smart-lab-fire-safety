<?php

namespace App\Livewire\Admin;

use App\Http\Controllers\Web\MobileRoomThreeDController;
use App\Models\AccessRequest;
use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\DutyRoster;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\LabClass;
use App\Models\MaintenanceTicket;
use App\Models\NotificationRecipient;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Models\ShiftHandover;
use App\Models\TelegramBotSetting;
use App\Services\AssetStatusService;
use App\Services\BuildingSetupProgress;
use App\Services\ChemicalStorage;
use App\Services\EarlyWarningImpact;
use App\Services\HazardEvaluationService;
use App\Services\HotWorkService;
use App\Services\RoomRisk;
use App\Services\SensorFailureForecast;
use App\Services\SensorHealthService;
use App\Services\SensorPolicyService;
use App\Services\SensorReadingCheck;
use App\Services\SignInSecurity;
use App\Support\RoomLinks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

class Dashboard extends Component
{
    /** Redraws when the layout's alert watch sees a new, acknowledged or closed alert. */
    #[On('alerts-updated')]
    public function refreshAlerts(): void {}

    /** The room shown in 3D on the dashboard, once someone picks one. Until then: a room on fire, else the first. */
    public ?int $threeDRoomId = null;

    public function showRoomIn3d(int $roomId): void
    {
        $this->threeDRoomId = $roomId;
    }

    /**
     * Rooms on a published floor plan, which the 3D view can draw, with the one to show.
     *
     * @param  Collection<int, AlertEvent>  $openAlerts
     * @return array{rooms: Collection<int, Area>, buildings: Collection<int, string>, room: ?Area, url: ?string, burning: Collection<int, int>}
     */
    private function threeD(Collection $openAlerts): array
    {
        $roomIds = FloorPlanZone::query()->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)->whereNotNull('area_id')
            ->whereHas('floorPlan', fn ($plan) => $plan->whereNull('area_id')->where('status', FloorPlan::STATUS_PUBLISHED))
            ->pluck('area_id')->unique();
        $rooms = Area::query()->inUse()->whereIn('id', $roomIds)->orderBy('building_id')->orderBy('name')->get();
        $burning = $openAlerts->map(fn (AlertEvent $alert) => $alert->sensorNode?->area_id)->filter()->unique()->values();
        $room = $rooms->firstWhere('id', $this->threeDRoomId)
            ?? $rooms->first(fn (Area $room) => $burning->contains($room->id))
            ?? $rooms->first();

        return ['rooms' => $rooms, 'buildings' => Building::query()->whereIn('id', $rooms->pluck('building_id'))->pluck('name', 'id'), 'room' => $room, 'url' => $room ? MobileRoomThreeDController::link($room, embed: true) : null, 'burning' => $burning];
    }

    public function render(AssetStatusService $assetStatus, SensorHealthService $health, BuildingSetupProgress $setup, EarlyWarningImpact $earlyWarning): View
    {
        $user = auth()->user();
        $now = now(config('app.operational_timezone'));
        $nodes = SensorNode::query()->with('latestReading')->get();
        // Same rule as the Sensor Nodes page: online means any contact within the heartbeat window.
        // Deactivated sensors are not watching anything, so they count on neither side (as on All sensors).
        $nodeStatuses = $nodes->where('node_status', '!=', 'Inactive')->mapWithKeys(fn (SensorNode $node): array => [$node->id => $node->node_status === 'Warning' ? 'maintenance' : ($health->status($node) === 'Online' ? 'online' : 'offline')]);
        $statuses = $nodeStatuses->values();
        $openAlerts = AlertEvent::query()->fromDevices()
            ->with('sensorNode.area')
            ->whereIn('alert_status', ['New', 'Acknowledged'])
            ->mostUrgentFirst()
            ->limit(8)
            ->get();
        $onDuty = DutyRoster::query()->onDutyAt($now)->with(['user', 'substitute'])->orderBy('start_time')->get();
        $sensorHealth = [
            'online' => $statuses->filter(fn (string $status): bool => $status === 'online')->count(),
            'maintenance' => $statuses->filter(fn (string $status): bool => $status === 'maintenance')->count(),
            'offline' => $statuses->filter(fn (string $status): bool => $status === 'offline')->count(),
        ];

        $teaches = $user->role?->role_name === 'Lecturer' || LabClass::query()->where('is_active', true)->where('lecturer_id', $user->id)->exists();
        // The same rule as the phone app: sensors, charts and figures are for those who look after the system.
        $lecturerHome = $teaches && collect(['sensor.manage', 'asset.manage', 'report.export'])->every(fn (string $permission) => ! $user->hasPermission($permission));

        return view('livewire.admin.dashboard', [
            'teaches' => $teaches,
            'lecturerHome' => $lecturerHome,
            'threeD' => $lecturerHome ? ['room' => null] : $this->threeD($openAlerts),
            'openAlertCount' => AlertEvent::query()->fromDevices()->whereIn('alert_status', ['New', 'Acknowledged'])->count(),
            'criticalAlertCount' => AlertEvent::query()->fromDevices()
                ->whereIn('alert_status', ['New', 'Acknowledged'])
                ->whereIn('severity_level', ['Critical', 'High'])
                ->count(),
            'activeNodeCount' => SensorNode::query()->where('node_status', 'Active')->count(),
            'atRiskAssetCount' => $assetStatus->atRiskCount(),
            'personnelOnDutyCount' => $onDuty->count(),
            'onDuty' => $onDuty,
            // Who still gets Telegram alerts while nobody is on duty: recipients not tied to a shift, else the default group.
            'alwaysNotified' => NotificationRecipient::query()->where('is_active', true)->whereNull('user_id')->pluck('display_name'),
            'hasDefaultGroup' => (bool) TelegramBotSetting::query()->active()->latest('id')->value('default_chat_id'),
            'openAlerts' => $openAlerts,
            'rooms' => $this->rooms($nodes, $nodeStatuses->all(), $openAlerts),
            'roomLinks' => RoomLinks::for($user),
            'attention' => $this->attention($user, $statuses->filter(fn (string $status): bool => $status === 'offline')->count(), $setup),
            'earlyWarning' => $earlyWarning->summarize($now->copy()->startOfMonth()->toDateString(), $now->toDateString()),
            'sensorHealth' => $sensorHealth,
            'sensorHealthTotal' => array_sum($sensorHealth),
            'lastReadingAt' => SensorReading::query()->fromDevices()->latest('recorded_at')->value('recorded_at'),
            'recentAlerts' => AlertEvent::query()->fromDevices()
                ->with('sensorNode')
                ->latest('triggered_at')
                ->limit(3)
                ->get(),
            'activity' => $this->activity($now),
        ]);
    }

    /**
     * The last 14 days, one entry a day: how many readings the sensors sent (a gap means they were not reporting)
     * and the alerts raised that day by kind.
     *
     * @return Collection<int, array{day: Carbon, readings: int, fire: int, warning: int, offline: int}>
     */
    private function activity(Carbon $now): Collection
    {
        $days = collect(range(13, 0))->map(fn (int $back): Carbon => $now->copy()->subDays($back)->startOfDay());
        $start = $days->first()->copy()->utc();
        // Counted in the database, by the operational day, so a busy sensor network does not load every reading.
        $minutes = $now->utcOffset();
        $localDay = DB::connection()->getDriverName() === 'sqlite'
            ? "date(recorded_at, '".sprintf('%+d', $minutes)." minutes')"
            : "DATE(DATE_ADD(recorded_at, INTERVAL {$minutes} MINUTE))";
        $readings = SensorReading::query()->fromDevices()->where('recorded_at', '>=', $start)
            ->selectRaw("{$localDay} as reading_day, count(*) as total")->groupBy('reading_day')
            ->pluck('total', 'reading_day');
        $alerts = AlertEvent::query()->fromDevices()->where('triggered_at', '>=', $start)->get(['alert_type', 'triggered_at'])
            ->groupBy(fn (AlertEvent $alert): string => $alert->triggered_at->local()->toDateString());

        return $days->map(function (Carbon $day) use ($readings, $alerts): array {
            $kinds = ($alerts[$day->toDateString()] ?? collect())->map(fn (AlertEvent $alert): string => match (true) {
                in_array($alert->alert_type, HazardEvaluationService::PRE_ALARM_TYPES, true) => 'warning',
                $alert->alert_type === 'Sensor Offline' => 'offline',
                default => 'fire',
            })->countBy();

            return ['day' => $day, 'readings' => (int) ($readings[$day->toDateString()] ?? 0), 'fire' => $kinds['fire'] ?? 0, 'warning' => $kinds['warning'] ?? 0, 'offline' => $kinds['offline'] ?? 0];
        });
    }

    /**
     * Each room with the state its tile shows: alert, not watched, sensor offline or all clear.
     *
     * @param  array<int, string>  $nodeStatuses
     * @return Collection<int, array{room: Area, state: string, label: string, alert: ?AlertEvent, temperature: ?float, threshold: ?float, watched: bool, offline: bool}>
     */
    private function rooms($nodes, array $nodeStatuses, $openAlerts)
    {
        return Area::query()->inUse()->whereNotNull('building_id')->orderBy('building_id')->orderBy('room_code')->get()
            ->map(function (Area $room) use ($nodes, $nodeStatuses, $openAlerts): array {
                $roomNodes = $nodes->where('area_id', $room->id)->where('node_status', '!=', 'Inactive');
                $alert = $openAlerts->first(fn (AlertEvent $alert) => $alert->sensorNode?->area_id === $room->id);
                $offline = $roomNodes->contains(fn (SensorNode $node) => ($nodeStatuses[$node->id] ?? null) === 'offline');
                [$state, $label] = match (true) {
                    $alert !== null => ['danger', $alert->alert_type],
                    $roomNodes->isEmpty() => ['muted', 'Not watched'],
                    $offline => ['warning', 'Sensor offline'],
                    default => ['success', 'All clear'],
                };
                $temperature = $roomNodes->map(fn (SensorNode $node) => $node->latestReading?->temperature)->filter(fn ($value) => $value !== null)->max();
                // The lowest alarm level among the room's sensors: the one that would go off first.
                $threshold = $roomNodes->map(fn (SensorNode $node) => (float) app(SensorPolicyService::class)->thresholds($node)['temperature_threshold'])->filter()->min();

                return ['room' => $room, 'state' => $state, 'label' => $label, 'alert' => $alert, 'temperature' => $temperature === null ? null : (float) $temperature, 'threshold' => $threshold, 'watched' => $roomNodes->isNotEmpty(), 'offline' => $offline];
            });
    }

    /** @return list<array{icon: string, text: string, url: string, tone: string}> */
    private function attention($user, int $offlineSensors, BuildingSetupProgress $setup): array
    {
        $items = [];
        if ($offlineSensors > 0 && $user->hasPermission('sensor.manage')) {
            $items[] = ['icon' => 'wifi-off', 'text' => $offlineSensors.' '.str('sensor')->plural($offlineSensors).' offline', 'url' => route('admin.sensor-nodes'), 'tone' => 'warning'];
        }
        if ($user->hasPermission('sensor.manage') && ($weak = app(SensorFailureForecast::class)->atRisk()->count()) > 0) {
            $items[] = ['icon' => 'battery-low', 'text' => $weak.' '.str('sensor')->plural($weak).' may go offline soon', 'url' => route('admin.sensor-nodes'), 'tone' => 'warning'];
        }
        if ($user->hasPermission('sensor.manage') && ($odd = app(SensorReadingCheck::class)->problems()->count()) > 0) {
            $items[] = ['icon' => 'activity', 'text' => $odd.' '.str('sensor')->plural($odd).' sending readings that look wrong', 'url' => route('admin.sensor-nodes'), 'tone' => 'warning'];
        }
        if ($user->hasPermission('asset.manage') && ($risky = app(RoomRisk::class)->rooms()->where('level', 'high')->count()) > 0) {
            $items[] = ['icon' => 'gauge', 'text' => $risky.' '.str('room')->plural($risky).' at high fire risk', 'url' => route('admin.room-risk'), 'tone' => 'warning'];
        }
        if ($user->hasPermission('asset.manage') && ($mixed = app(ChemicalStorage::class)->rooms()->count()) > 0) {
            $items[] = ['icon' => 'flask-conical', 'text' => $mixed.' '.str('room')->plural($mixed).' '.($mixed === 1 ? 'keeps' : 'keep').' chemicals together that should be apart', 'url' => route('admin.assets'), 'tone' => 'warning'];
        }
        if ($user->hasPermission('alert.view')) {
            foreach (app(HotWorkService::class)->needingAttention() as $permit) {
                $room = $permit->room?->name ?? 'a room';
                $items[] = match ($permit->status()) {
                    'active' => ['icon' => 'flame', 'text' => 'Hot work in '.$room.' until '.$permit->ends_at->local()->format('H:i'), 'url' => route('admin.hot-work'), 'tone' => 'warning'],
                    'fire watch' => ['icon' => 'eye', 'text' => 'Fire watch in '.$room.' until '.$permit->watchEndsAt()->local()->format('H:i'), 'url' => route('admin.hot-work'), 'tone' => 'warning'],
                    default => ['icon' => 'flame', 'text' => 'Sign off the fire watch in '.$room, 'url' => route('admin.hot-work'), 'tone' => 'accent'],
                };
            }
        }
        if ($user->hasPermission('alert.view') && ($handover = ShiftHandover::query()->where('complete', true)->where('ends_at', '>=', now()->subHours(8))->latest('ends_at')->first())) {
            $items[] = ['icon' => 'clipboard-list', 'text' => 'Handover from the '.$handover->starts_at->local()->format('H:i').' to '.$handover->ends_at->local()->format('H:i').' shift', 'url' => route('admin.shift-handovers', ['handover' => $handover->id]), 'tone' => 'accent'];
        }
        if ($user->hasPermission('user.manage') && ($waiting = AccessRequest::query()->where('status', 'Pending')->count()) > 0) {
            $items[] = ['icon' => 'user-check', 'text' => $waiting.' access '.str('request')->plural($waiting).' waiting', 'url' => route('admin.access-requests'), 'tone' => 'accent'];
        }
        if ($user->hasPermission('user.manage')) {
            foreach (app(SignInSecurity::class)->underAttack() as $target) {
                $items[] = ['icon' => 'key-round', 'text' => $target['count'].' wrong passwords on '.($target['user']->is($user) ? 'your' : ($target['user']->full_name ?: $target['user']->name).'\'s').' account in 24 hours', 'url' => route('admin.users', ['search' => $target['user']->email]), 'tone' => 'warning'];
            }
        }
        if ($user->hasPermission('settings.manage')) {
            if (($repairs = MaintenanceTicket::query()->whereIn('status', ['Open', 'In Progress'])->count()) > 0) {
                $items[] = ['icon' => 'wrench', 'text' => $repairs.' open '.str('repair')->plural($repairs), 'url' => route('admin.repairs'), 'tone' => 'accent'];
            }
            foreach (Building::query()->inUse()->orderBy('name')->get() as $building) {
                $progress = $setup->for($building, $user);
                if (! $progress['complete']) {
                    $items[] = ['icon' => 'square-plus', 'text' => $building->name.': setup '.$progress['done'].' of '.$progress['total'], 'url' => route('admin.buildings.setup', $building), 'tone' => 'muted'];
                }
            }
        }

        return $items;
    }
}
