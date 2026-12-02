<?php

namespace App\Livewire\Admin;

use App\Models\AccessRequest;
use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\DutyRoster;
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
use App\Services\HotWorkService;
use App\Services\RoomRisk;
use App\Services\SensorFailureForecast;
use App\Services\SensorHealthService;
use App\Services\SensorReadingCheck;
use App\Services\SignInSecurity;
use App\Support\RoomLinks;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

class Dashboard extends Component
{
    /** Redraws when the layout's alert watch sees a new, acknowledged or closed alert. */
    #[On('alerts-updated')]
    public function refreshAlerts(): void {}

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

        return view('livewire.admin.dashboard', [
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
        ]);
    }

    /**
     * Each room with the state its tile shows: alert, not watched, sensor offline or all clear.
     *
     * @param  array<int, string>  $nodeStatuses
     * @return Collection<int, array{room: Area, state: string, label: string, alert: ?AlertEvent, temperature: ?float}>
     */
    private function rooms($nodes, array $nodeStatuses, $openAlerts)
    {
        return Area::query()->whereNotNull('building_id')->orderBy('building_id')->orderBy('room_code')->get()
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

                return ['room' => $room, 'state' => $state, 'label' => $label, 'alert' => $alert, 'temperature' => $temperature === null ? null : (float) $temperature];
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
            foreach (Building::query()->orderBy('name')->get() as $building) {
                $progress = $setup->for($building, $user);
                if (! $progress['complete']) {
                    $items[] = ['icon' => 'square-plus', 'text' => $building->name.': setup '.$progress['done'].' of '.$progress['total'], 'url' => route('admin.buildings.setup', $building), 'tone' => 'muted'];
                }
            }
        }

        return $items;
    }
}
