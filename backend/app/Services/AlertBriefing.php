<?php

namespace App\Services;

use App\Models\AlertAssetSnapshot;
use App\Models\AlertEvent;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\FloorPlanZone;
use App\Models\NotificationLog;
use App\Models\NotificationRecipient;
use App\Models\TelegramBotSetting;
use App\Models\User;
use Carbon\CarbonInterval;
use Illuminate\Support\Carbon;

/**
 * Everything the alert detail shows in one place: how far the response has
 * got, who is on it, what is at risk and how close it is to the sensor that
 * raised the alert. Read-only: it is worked out from existing records.
 */
class AlertBriefing
{
    /** The 3D room view draws a room's longest side this many metres across (ROOM_SCALE in room-three-d-twin.js). */
    public const ROOM_MODEL_METRES = 10;

    public function __construct(private readonly RoomThreeDSceneService $scenes, private readonly FirefightingAdvice $advice) {}

    /** @return array<string, mixed> */
    public function for(AlertEvent $alert, ?User $user): array
    {
        $alert->loadMissing(['sensorNode.area', 'triggerReading', 'assetSnapshots', 'acknowledgements.user', 'notifications.user', 'receipts.user', 'resolver']);
        $node = $alert->sensorNode;
        $room = $node?->area;
        // Area also has a plain "building" text column, so load the relation explicitly.
        $building = $room?->building_id ? Building::query()->find($room->building_id) : null;
        $plan = $building && $user
            ? $building->floorPlans()->visibleTo($user)
                ->whereHas('zones', fn ($query) => $query->where('area_id', $room->id)->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY))
                ->latest()->first()
            : null;
        $scene = $plan ? rescue(fn () => $this->scenes->build($room, $plan), null, false) : null;
        $source = collect($scene['sensors'] ?? [])->firstWhere('id', $node?->id)['position'] ?? null;
        $positions = collect($scene['assets'] ?? [])->mapWithKeys(fn (array $asset) => [$asset['id'] => $asset['position']]);
        $atRisk = $this->atRisk($alert, $positions->all(), $source);
        $advice = $this->advice($alert, $atRisk['items'], $positions->all(), $source);

        return [
            'room' => $room,
            'building' => $building,
            'roomUrl' => $scene ? route('admin.buildings.rooms.twin-3d', [$room->building_id, $room]) : null,
            'map' => $scene ? [
                'outline' => $scene['boundary']['polygon'],
                'source' => $source,
                'items' => collect($atRisk['items'])->whereNotNull('position')->values()->all(),
            ] : null,
            'steps' => $this->steps($alert),
            'escalation' => $this->escalation($alert),
            'responders' => $alert->acknowledgements->sortBy('acknowledged_at')->values(),
            'notified' => $alert->notifications->where('message_status', 'sent')->map(fn ($log) => $log->user?->full_name)->filter()->unique()->values(),
            'opened' => $alert->receipts->whereNotNull('opened_at')->map(fn ($receipt) => $receipt->user?->full_name)->filter()->unique()->values(),
            'readings' => $this->readings($alert),
            'trend' => $this->trend($alert),
            'atRisk' => $atRisk,
            'advice' => $advice,
            'timeline' => $this->timeline($alert),
        ];
    }

    /** @return list<array{key: string, label: string, at: ?Carbon, done: bool}> */
    private function steps(AlertEvent $alert): array
    {
        $notifiedAt = collect([
            $alert->notifications->where('message_status', 'sent')->min('sent_at'),
            $alert->receipts->min('delivered_at'),
        ])->filter()->min();
        $respondedAt = $alert->acknowledgements->min('acknowledged_at');
        $resolved = ! in_array($alert->alert_status, ['New', 'Acknowledged'], true);

        return [
            ['key' => 'detected', 'label' => 'Detected', 'at' => $alert->triggered_at, 'done' => true],
            ['key' => 'notified', 'label' => $this->onlyDefaultGroup($alert) ? 'Default chat notified' : 'Team notified', 'at' => $notifiedAt ? Carbon::parse($notifiedAt) : null, 'done' => $notifiedAt !== null],
            ['key' => 'responding', 'label' => 'Someone responding', 'at' => $respondedAt ? Carbon::parse($respondedAt) : null, 'done' => $respondedAt !== null || $alert->alert_status === 'Acknowledged' || $alert->resolved_by !== null],
            ['key' => 'resolved', 'label' => match ($alert->resolution_type) {
                'False Alarm' => 'False alarm',
                'Escalated' => 'Became an alert',
                'Cleared' => 'Back to normal',
                default => 'Resolved',
            }, 'at' => $alert->resolved_at, 'done' => $resolved],
        ];
    }

    /** @return array{state: string, at: ?Carbon, minutes: int} */
    private function escalation(AlertEvent $alert): array
    {
        $minutes = AlertEscalationService::ESCALATE_AFTER_MINUTES;

        if ($alert->escalated_at) {
            return ['state' => 'escalated', 'at' => $alert->escalated_at, 'minutes' => $minutes];
        }
        if ($alert->alert_status !== 'New') {
            return ['state' => 'answered', 'at' => null, 'minutes' => $minutes];
        }
        if ($alert->source === 'simulation' || $alert->sensorNode?->node_status === 'Inactive') {
            return ['state' => 'off', 'at' => null, 'minutes' => $minutes];
        }

        return ['state' => 'waiting', 'at' => $alert->triggered_at?->copy()->addMinutes($minutes), 'minutes' => $minutes];
    }

    /** Why an early warning fired, or how much earlier one came before this alert. */
    private function trend(AlertEvent $alert): ?string
    {
        $snapshot = $alert->threshold_snapshot ?? [];
        $rise = $snapshot['rate_of_rise'] ?? null;
        if (isset($rise['temperature_rise_per_minute'])) {
            return sprintf('Temperature climbed from %.1f °C at about %.1f °C a minute, before reaching the %.1f °C alarm level.', $rise['from_temperature'], $rise['temperature_rise_per_minute'], $snapshot['temperature_threshold'] ?? 0);
        }
        if (isset($rise['smoke_rise'])) {
            return sprintf('Smoke rose by %d in %d seconds, before reaching the %d alarm level.', $rise['smoke_rise'], $rise['over_seconds'], $snapshot['smoke_threshold'] ?? 0);
        }
        if (isset($snapshot['pre_alarm']['lead_seconds'])) {
            return sprintf('A %s warning came %s before this alert.', $snapshot['pre_alarm']['alert_type'], CarbonInterval::seconds($snapshot['pre_alarm']['lead_seconds'])->cascade()->forHumans());
        }

        return null;
    }

    /** @return list<array{label: string, value: string, limit: ?string, over: bool}> */
    private function readings(AlertEvent $alert): array
    {
        $reading = $alert->triggerReading;
        if (! $reading) {
            return [];
        }
        $limits = $alert->threshold_snapshot ?? [];
        $temperatureLimit = isset($limits['temperature_threshold']) ? (float) $limits['temperature_threshold'] : null;
        $smokeLimit = isset($limits['smoke_threshold']) ? (int) $limits['smoke_threshold'] : null;

        return [
            ['label' => 'Temperature', 'value' => number_format((float) $reading->temperature, 1).' °C', 'limit' => $temperatureLimit === null ? null : number_format($temperatureLimit, 1).' °C', 'over' => $temperatureLimit !== null && (float) $reading->temperature >= $temperatureLimit],
            ['label' => 'Smoke', 'value' => (string) (int) $reading->smoke_level, 'limit' => $smokeLimit === null ? null : (string) $smokeLimit, 'over' => $smokeLimit !== null && (int) $reading->smoke_level >= $smokeLimit],
            ['label' => 'Flame', 'value' => $reading->flame_detected ? 'Detected' : 'None', 'limit' => ($limits['flame_threshold'] ?? true) ? 'Any flame' : 'Off', 'over' => (bool) $reading->flame_detected && ($limits['flame_threshold'] ?? true)],
            ['label' => 'Humidity', 'value' => number_format((float) $reading->humidity, 0).' %', 'limit' => null, 'over' => false],
        ];
    }

    /**
     * Items recorded when the alert started; without that record, what is in the room now.
     *
     * @param  array<int, list<float>>  $positions
     * @param  ?list<float>  $source
     * @return array{recorded: bool, items: list<array{id: ?int, name: string, type: ?string, value: ?float, metres: ?float, position: ?list<float>}>, total: float}
     */
    private function atRisk(AlertEvent $alert, array $positions, ?array $source): array
    {
        $recorded = $alert->assetSnapshots->isNotEmpty();
        $items = $recorded
            ? $alert->assetSnapshots->map(fn (AlertAssetSnapshot $snapshot) => ['id' => $snapshot->asset_id, 'name' => $snapshot->asset_name, 'type' => $snapshot->asset_type, 'value' => $snapshot->estimated_value])
            : Asset::query()->where('area_id', $alert->sensorNode?->area_id ?? 0)->orderBy('asset_name')->get()
                ->map(fn (Asset $asset) => ['id' => $asset->id, 'name' => $asset->asset_name, 'type' => $asset->asset_type, 'value' => $asset->estimated_value]);

        $items = $items->map(function (array $item) use ($positions, $source): array {
            $position = $positions[$item['id']] ?? null;

            return [
                'id' => $item['id'],
                'name' => $item['name'],
                'type' => $item['type'],
                'value' => $item['value'] === null ? null : (float) $item['value'],
                'metres' => $position && $source ? round(hypot($position[0] - $source[0], $position[1] - $source[1]) * self::ROOM_MODEL_METRES, 1) : null,
                'position' => $position,
            ];
        })->sortBy(fn (array $item) => $item['metres'] ?? PHP_FLOAT_MAX)->values();

        return ['recorded' => $recorded, 'items' => $items->all(), 'total' => (float) $items->sum('value')];
    }

    /**
     * How to fight a fire in this room, from what was in it when the alert started and the fire safety
     * equipment kept there now.
     *
     * @param  list<array{id: ?int, name: string, type: ?string, metres: ?float}>  $items
     * @param  array<int, list<float>>  $positions
     * @param  ?list<float>  $source
     * @return array<string, mixed>
     */
    private function advice(AlertEvent $alert, array $items, array $positions, ?array $source): array
    {
        $assets = Asset::query()->with('assetType')->whereIn('id', collect($items)->pluck('id')->filter())->get()
            ->merge(Asset::query()->with('assetType')
                ->where('area_id', $alert->sensorNode?->area_id ?? 0)
                ->whereHas('assetType', fn ($query) => $query->where('category', FirefightingAdvice::SAFETY_CATEGORY))
                ->get())
            ->unique('id');
        $metres = $assets->mapWithKeys(fn (Asset $asset): array => [
            $asset->id => isset($positions[$asset->id]) && $source ? round(hypot($positions[$asset->id][0] - $source[0], $positions[$asset->id][1] - $source[1]) * self::ROOM_MODEL_METRES, 1) : null,
        ])->all();
        // Items recorded with the alert but deleted since keep their recorded kind.
        $gone = collect($items)->filter(fn (array $item): bool => ! $assets->contains('id', $item['id']))
            ->map(fn (array $item): array => ['name' => $item['name'], 'type' => $item['type'], 'category' => AssetType::query()->where('name', $item['type'])->value('category'), 'metres' => $item['metres']]);

        return $this->advice->for(FirefightingAdvice::itemsFrom($assets->values(), $metres)->concat($gone));
    }

    /** @return list<array{at: Carbon, text: string, tone: string}> */
    private function timeline(AlertEvent $alert): array
    {
        $events = collect([['at' => $alert->triggered_at, 'text' => $alert->alert_type.' detected by '.($alert->sensorNode?->node_code ?? 'the sensor'), 'tone' => 'danger']]);

        // Say who each Telegram message went to, so nobody assumes the duty staff got it when they did not.
        $alert->notifications->where('message_status', 'sent')->each(fn ($log) => $events->push(['at' => $log->sent_at ?? $log->created_at, 'text' => 'Telegram alert sent to '.$this->recipientName($log), 'tone' => 'muted']));
        $alert->notifications->where('message_status', 'failed')->each(fn ($log) => $events->push(['at' => $log->created_at, 'text' => 'Telegram alert not delivered'.($log->last_error ? ': '.$log->last_error : ''), 'tone' => 'warning']));
        $alert->receipts->whereNotNull('opened_at')->each(fn ($receipt) => $events->push(['at' => $receipt->opened_at, 'text' => ($receipt->user?->full_name ?? 'Someone').' opened the alert', 'tone' => 'muted']));
        $alert->acknowledgements->each(fn ($ack) => $events->push(['at' => $ack->acknowledged_at, 'text' => ($ack->user?->full_name ?? 'Someone').' is responding', 'tone' => 'accent']));
        if ($alert->escalated_at) {
            $events->push(['at' => $alert->escalated_at, 'text' => 'Escalated: nobody responded within '.AlertEscalationService::ESCALATE_AFTER_MINUTES.' minutes', 'tone' => 'warning']);
        }
        if ($alert->resolved_at) {
            $events->push(['at' => $alert->resolved_at, 'text' => ($alert->resolution_type ?? 'Resolved').($alert->resolver ? ' by '.$alert->resolver->full_name : ''), 'tone' => 'success']);
        }

        return $events->filter(fn (array $event) => $event['at'] !== null)->sortBy('at')->values()->all();
    }

    /** Who a Telegram message went to: the recipient's name, or the default group used when nobody on duty gets alerts. */
    private function recipientName(NotificationLog $log): string
    {
        if ($log->user) {
            return $log->user->full_name;
        }
        if ($this->wentToDefaultChat($log)) {
            // Nobody on duty was due to get it, so it went to the default chat set in Settings.
            $owner = NotificationRecipient::query()->where('telegram_chat_id', $log->telegram_chat_id)->value('display_name');

            return 'the default chat in Settings'.($owner ? ' ('.$owner.')' : '').', because nobody on duty gets alerts';
        }

        return NotificationRecipient::query()->where('telegram_chat_id', $log->telegram_chat_id)->value('display_name') ?? 'chat '.$log->telegram_chat_id;
    }

    /** A message with no staff member that went to the default chat, and not to a recipient who always gets alerts. */
    private function wentToDefaultChat(NotificationLog $log): bool
    {
        return ! $log->user_id
            && $this->isDefaultChat($log->telegram_chat_id)
            && ! NotificationRecipient::query()->where('telegram_chat_id', $log->telegram_chat_id)->whereNull('user_id')->where('is_active', true)->exists();
    }

    private function onlyDefaultGroup(AlertEvent $alert): bool
    {
        $sent = $alert->notifications->where('message_status', 'sent');

        return $sent->isNotEmpty() && $sent->every(fn (NotificationLog $log) => $this->wentToDefaultChat($log));
    }

    private function isDefaultChat(?string $chatId): bool
    {
        return $chatId !== null && $chatId === TelegramBotSetting::query()->active()->latest('id')->value('default_chat_id');
    }
}
