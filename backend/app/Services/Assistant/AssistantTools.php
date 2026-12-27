<?php

namespace App\Services\Assistant;

use App\Models\AlertEvent;
use App\Models\Building;
use App\Models\DutyRoster;
use App\Models\HotWorkPermit;
use App\Models\RoomPresence;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Models\User;
use App\Services\AlertBriefing;
use App\Services\FireSafetyCompliance;
use App\Services\ResponseTimeReport;
use App\Services\RollCallService;
use App\Services\SensorPolicyService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The only way the AI can see SafeLab data. Each tool reads the database with ordinary code and returns plain
 * values, so every number in a reply can be traced to a tool result (see ReplyVerifier). None of the tools change
 * anything: responding to or closing an alert is done with the buttons on the alert message, never by the AI.
 */
final class AssistantTools
{
    public const PERIODS = ['today', 'yesterday', 'this_week', 'last_week', 'last_7_days', 'this_month', 'last_month', 'last_30_days'];

    /** Tool name => permission the person asking must have. */
    private const PERMISSION = [
        'get_safety_status' => 'alert.view',
        'list_open_alerts' => 'alert.view',
        'get_alert' => 'alert.view',
        'get_alert_briefing' => 'alert.view',
        'get_room_readings' => 'alert.view',
        'get_on_duty' => 'alert.view',
        'get_alert_stats' => 'alert.view',
        'calculate' => null,
    ];

    /** Readings from this many minutes before a sensor's latest one show whether things are getting worse. */
    public const TREND_MINUTES = 15;

    /** Where the firefighting steps in a briefing come from, so a reply can name its source. */
    public const GUIDANCE_SOURCE = 'SafeLab firefighting guidance, worked out by code from the equipment recorded in the room';

    public function __construct(
        private readonly ResponseTimeReport $responseTimes,
        private readonly AlertBriefing $briefings,
        private readonly FireSafetyCompliance $compliance,
        private readonly RollCallService $rollCalls,
    ) {}

    /** @return list<array{name: string, description: string, parameters: array<string, mixed>}> */
    public function definitions(): array
    {
        $none = ['type' => 'object', 'properties' => new \stdClass];

        return [
            ['name' => 'get_safety_status', 'description' => 'Right now: how many alerts are open (New or Acknowledged), the most urgent ones, and which sensors are online or offline.', 'parameters' => $none],
            ['name' => 'list_open_alerts', 'description' => 'Every open alert with its room, type, severity, status, time and who is responding.', 'parameters' => $none],
            ['name' => 'get_alert', 'description' => 'One alert by its number: room, readings that triggered it, who responded, how and when it was closed.', 'parameters' => [
                'type' => 'object', 'properties' => ['alert_id' => ['type' => 'integer', 'description' => 'Alert number, for example 12 for alert #12']], 'required' => ['alert_id'],
            ]],
            ['name' => 'get_alert_briefing', 'description' => 'For one alert, what a responder needs now: whether readings are rising or falling (last '.self::TREND_MINUTES.' minutes), who is signed in to the room, hot work there, assets at risk, how to fight a fire there (which extinguisher, whether water is safe, when to leave), the fire equipment in the room and whether its check is overdue, the muster point and roll call, and who is on duty. Use it for questions such as "what should I do", "is it getting worse", "who is inside" or "where do we gather" about an alert.', 'parameters' => [
                'type' => 'object', 'properties' => ['alert_id' => ['type' => 'integer', 'description' => 'Alert number, for example 12 for alert #12']], 'required' => ['alert_id'],
            ]],
            ['name' => 'get_room_readings', 'description' => 'Latest temperature, humidity, smoke and flame readings and thresholds for a room or sensor. Leave room empty for every room.', 'parameters' => [
                'type' => 'object', 'properties' => ['room' => ['type' => 'string', 'description' => 'Room name or code, building or sensor code as the person wrote it, e.g. "Chemistry Lab", "Lab 2", "NODE-001"']],
            ]],
            ['name' => 'get_on_duty', 'description' => 'Who is on duty now, tonight, tomorrow or on a date, for which building, and their shift times.', 'parameters' => [
                'type' => 'object', 'properties' => ['when' => ['type' => 'string', 'description' => 'now, tonight, tomorrow, or a date YYYY-MM-DD']],
            ]],
            ['name' => 'get_alert_stats', 'description' => 'Alerts in a period: how many, by type and outcome (resolved, false alarm, still open), and how many seconds each response step took (median, fastest, slowest).', 'parameters' => [
                'type' => 'object', 'properties' => ['period' => ['type' => 'string', 'enum' => self::PERIODS]], 'required' => ['period'],
            ]],
            ['name' => 'calculate', 'description' => 'Arithmetic on numbers from other tools (+ - * / and brackets). Use it instead of working numbers out yourself.', 'parameters' => [
                'type' => 'object', 'properties' => ['expression' => ['type' => 'string', 'description' => 'e.g. (3 / 12) * 100']], 'required' => ['expression'],
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    public function run(string $name, array $args, ?User $user): array
    {
        if (! array_key_exists($name, self::PERMISSION)) {
            return ['error' => "Unknown tool {$name}."];
        }
        $permission = self::PERMISSION[$name];
        // A chat an administrator registered (the safety group, or a fixed recipient) may read. A chat linked to a
        // staff account reads only if that account's role allows it.
        if ($permission && $user && ! $user->hasPermission($permission)) {
            return ['error' => 'permission_denied', 'message' => 'This Telegram account is not allowed to see that.'];
        }

        return match ($name) {
            'get_safety_status' => $this->status(),
            'list_open_alerts' => ['open_alerts' => $this->openAlerts()->map(fn (AlertEvent $a) => $this->alertLine($a))->values()->all()],
            'get_alert' => $this->alert((int) ($args['alert_id'] ?? 0)),
            'get_alert_briefing' => $this->briefing((int) ($args['alert_id'] ?? 0)),
            'get_room_readings' => $this->readings(trim((string) ($args['room'] ?? ''))),
            'get_on_duty' => $this->onDuty(trim((string) ($args['when'] ?? 'now'))),
            'get_alert_stats' => $this->alertStats((string) ($args['period'] ?? '')),
            'calculate' => $this->calculate((string) ($args['expression'] ?? '')),
        };
    }

    /**
     * The sensors whose readings a tool result shows, so the reply can come with a picture of them.
     *
     * @param  array<string, mixed>  $result
     * @return list<string>
     */
    public static function sensorsIn(string $name, array $result): array
    {
        return match ($name) {
            'get_room_readings' => array_column($result['sensors'] ?? [], 'sensor'),
            'get_alert_briefing' => isset($result['trend'], $result['sensor']) ? [$result['sensor']] : [],
            default => [],
        };
    }

    /** @return array<string, mixed> */
    private function status(): array
    {
        $open = $this->openAlerts();
        $nodes = SensorNode::query()->with('area')->where('node_status', '!=', 'Inactive')->get();
        $offline = $nodes->where('health_status', 'Offline');

        return [
            'checked_at' => $this->time(now()),
            'open_alerts' => $open->count(),
            'waiting_for_someone_to_respond' => $open->where('alert_status', 'New')->count(),
            'most_urgent' => $open->take(3)->map(fn (AlertEvent $a) => $this->alertLine($a))->values()->all(),
            'sensors_active' => $nodes->count(),
            'sensors_online' => $nodes->where('health_status', 'Online')->count(),
            'sensors_offline' => $offline->count(),
            'offline_sensors' => $offline->map(fn (SensorNode $n) => ['sensor' => $n->node_code, 'room' => $n->area?->name ?? $n->location, 'last_seen' => $this->time($n->last_seen_at)])->values()->all(),
        ];
    }

    /** @return Collection<int, AlertEvent> */
    private function openAlerts(): Collection
    {
        return AlertEvent::query()->fromDevices()->whereIn('alert_status', ['New', 'Acknowledged'])
            ->with(['sensorNode.area', 'acknowledgements.user'])
            ->mostUrgentFirst()->limit(20)->get();
    }

    /** @return array<string, mixed> */
    private function alertLine(AlertEvent $alert): array
    {
        $node = $alert->sensorNode;

        return [
            'alert_id' => $alert->id,
            'type' => $alert->alert_type,
            'severity' => $alert->severity_level,
            'status' => $alert->alert_status,
            'room' => $node?->area?->name ?? $node?->location,
            'sensor' => $node?->node_code,
            'started' => $this->time($alert->triggered_at),
            'responding' => $alert->acknowledgements->map(fn ($ack) => $ack->user?->full_name)->filter()->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function alert(int $id): array
    {
        $alert = AlertEvent::query()->with(['sensorNode.area', 'triggerReading', 'acknowledgements.user', 'resolver', 'assetSnapshots'])->find($id);
        if (! $alert) {
            return ['match' => false, 'message' => "There is no alert #{$id}."];
        }
        $reading = $alert->triggerReading;

        return [
            ...$this->alertLine($alert),
            'trigger_reading' => $reading ? [
                'temperature_c' => $reading->temperature === null ? null : (float) $reading->temperature,
                'smoke' => $reading->smoke_level,
                'flame' => (bool) $reading->flame_detected,
                'taken' => $this->time($reading->recorded_at),
            ] : null,
            'assets_at_risk' => $alert->assetSnapshots->map(fn ($asset) => $asset->asset_name)->values()->all(),
            'responses' => $alert->acknowledgements->map(fn ($ack) => ['by' => $ack->user?->full_name, 'at' => $this->time($ack->acknowledged_at)])->values()->all(),
            'closed' => $alert->alert_status === 'Resolved' ? [
                'outcome' => $alert->resolution_type,
                'by' => $alert->resolver?->full_name,
                'at' => $this->time($alert->resolved_at),
                'closing_note' => $alert->resolution_remarks,
            ] : null,
            'demo' => $alert->source === 'simulation',
        ];
    }

    /**
     * What the person handling an alert needs, from AlertBriefing (the alert page) and the room's records. The
     * firefighting part is fixed guidance worked out by code, never written by the AI.
     *
     * @return array<string, mixed>
     */
    private function briefing(int $id): array
    {
        $alert = AlertEvent::query()->with(['sensorNode.area', 'triggerReading', 'acknowledgements.user', 'assetSnapshots', 'rollCall.musterPoint'])->find($id);
        if (! $alert) {
            return ['match' => false, 'message' => "There is no alert #{$id}."];
        }
        $node = $alert->sensorNode;
        $room = $node?->area;
        $building = $room?->building_id ? Building::query()->with('musterPoint')->find($room->building_id) : null;
        $brief = $this->briefings->for($alert, null);
        $atRisk = collect($brief['atRisk']['items'])->sortByDesc(fn (array $item) => $item['value'] ?? 0)->values();
        $advice = $brief['advice'];
        $rollCall = $alert->rollCall;
        $board = $rollCall && $rollCall->musterPoint ? $this->rollCalls->board($rollCall) : null;

        return [
            ...$this->alertLine($alert),
            'building' => $building?->name,
            'readings_when_it_started' => collect($brief['readings'])->map(fn (array $r) => ['reading' => $r['label'], 'value' => $r['value'], 'alert_level' => $r['limit'], 'over_the_level' => $r['over']])->all(),
            'trend' => $node ? $this->trend($node) : null,
            'early_warning' => $brief['trend'],
            'escalation' => $brief['escalation']['state'] === 'waiting'
                ? 'Escalates to the next people at '.$this->time($brief['escalation']['at']).' if nobody responds'
                : $brief['escalation']['state'],
            'people_signed_in_to_room' => $room ? RoomPresence::query()->inside()->where('area_id', $room->id)->orderBy('signed_in_at')->get()
                ->map(fn (RoomPresence $p) => ['name' => $p->user?->full_name ?? $p->name, 'since' => $this->time($p->signed_in_at)])->values()->all() : [],
            'hot_work_in_room' => $room ? HotWorkPermit::query()->covering($room->id, now())->get()
                ->map(fn (HotWorkPermit $permit) => ['work' => $permit->work, 'by' => $permit->done_by, 'status' => $permit->status(), 'until' => $this->time($permit->ends_at)])->values()->all() : [],
            'assets_at_risk' => [
                'count' => $atRisk->count(),
                'total_value_rm' => round((float) $atRisk->sum('value'), 2),
                'most_valuable' => $atRisk->take(5)->map(fn (array $item) => ['name' => $item['name'], 'type' => $item['type'], 'value_rm' => $item['value']])->all(),
            ],
            'firefighting' => [
                'source' => self::GUIDANCE_SOURCE,
                'headline' => $advice['headline'],
                'extinguisher_to_use' => $advice['extinguisher'],
                'water_is_safe' => $advice['water'],
                'hazards' => collect($advice['hazards'])->map(fn (array $h) => ['what' => $h['label'], 'advice' => $h['advice'], 'items' => $h['items']])->all(),
                'when_to_leave' => $advice['leave'],
            ],
            'fire_equipment_in_room' => $room ? $this->compliance->inRoom($room->id)->map(fn (array $e) => [
                'name' => $e['name'],
                'extinguisher' => $e['extinguisher'],
                'monthly_check' => $e['monthly'],
                'last_checked' => $this->time($e['check']?->checked_at),
                'check_note' => $e['monthlyText'],
                'service' => $e['serviceText'],
            ])->values()->all() : [],
            'muster_point' => $building?->musterPoint?->name,
            'roll_call' => $board ? [
                'started' => $this->time($rollCall->started_at),
                'checked_in_safe' => $board['safe']->count(),
                'need_help' => $board['help']->map(fn ($c) => $c->name)->values()->all(),
                // Where each person who pressed "I need help" is, and what they told the bot.
                'calls_for_help' => $board['help']->map(fn ($c) => [
                    'name' => $c->user?->full_name ?? $c->name,
                    'room' => $c->area?->name ?? $c->room,
                    'floor' => $c->area?->floor,
                    'trapped' => $c->answers['trapped'] ?? null,
                    'injured' => $c->answers['injured'] ?? null,
                    'hard_to_breathe' => $c->answers['breathing'] ?? null,
                    'gps' => $c->latitude !== null ? $c->latitude.','.$c->longitude : null,
                    'since' => $this->time($c->checked_in_at),
                ])->values()->all(),
                'on_duty_not_checked_in' => $board['missing']->map(fn (User $u) => $u->full_name)->values()->all(),
                'signed_in_to_a_lab_not_checked_in' => $board['inside']->map(fn (RoomPresence $p) => $p->user?->full_name ?? $p->name)->values()->all(),
            ] : null,
            'on_duty_now' => DutyRoster::query()->onDutyAt()->covering($building?->id)->with(['user', 'substitute'])->get()
                ->map(fn (DutyRoster $shift) => ($shift->substitute ?? $shift->user)?->full_name)->filter()->unique()->values()->all(),
            'demo' => $alert->source === 'simulation',
        ];
    }

    /**
     * How a sensor's readings moved over the minutes before its latest one, worked out here so the AI never has
     * to do the arithmetic.
     *
     * @return array<string, mixed>|null
     */
    private function trend(SensorNode $node): ?array
    {
        $latest = SensorReading::query()->fromDevices()->where('node_id', $node->id)->latest('recorded_at')->first();
        if (! $latest) {
            return null;
        }
        $rows = SensorReading::query()->fromDevices()->where('node_id', $node->id)
            ->where('recorded_at', '>=', $latest->recorded_at->copy()->subMinutes(self::TREND_MINUTES))
            ->orderBy('recorded_at')->get();
        $first = $rows->first();
        $minutes = max(1, abs($first->recorded_at->diffInSeconds($latest->recorded_at))) / 60;
        $temperature = round((float) $latest->temperature - (float) $first->temperature, 1);
        $smoke = (int) $latest->smoke_level - (int) $first->smoke_level;
        $limits = app(SensorPolicyService::class)->thresholds($node);

        return [
            'from' => $this->time($first->recorded_at),
            'to' => $this->time($latest->recorded_at),
            'readings' => $rows->count(),
            'temperature_c' => ['first' => (float) $first->temperature, 'latest' => (float) $latest->temperature, 'change' => $temperature, 'change_per_minute' => $rows->count() > 1 ? round($temperature / $minutes, 2) : 0, 'alert_level' => (float) $limits['temperature_threshold']],
            'smoke' => ['first' => (int) $first->smoke_level, 'latest' => (int) $latest->smoke_level, 'change' => $smoke, 'alert_level' => $limits['smoke_threshold']],
            'flame_now' => (bool) $latest->flame_detected,
            'direction' => match (true) {
                (bool) $latest->flame_detected || $temperature >= 1 || $smoke >= 30 => 'rising',
                $temperature <= -1 || $smoke <= -30 => 'falling',
                default => 'steady',
            },
        ];
    }

    /** @return array<string, mixed> */
    private function readings(string $room): array
    {
        $nodes = SensorNode::query()->with(['area', 'latestReading'])->where('node_status', '!=', 'Inactive')->get();
        if ($room !== '') {
            $needle = mb_strtolower($room);
            $matched = $nodes->filter(function (SensorNode $node) use ($needle): bool {
                $names = array_filter([$node->node_code, $node->location, $node->area?->name, $node->area?->code, $node->area?->room_code, $node->area?->buildingName()]);
                foreach ($names as $name) {
                    $name = mb_strtolower((string) $name);
                    if (str_contains($name, $needle) || str_contains($needle, $name)) {
                        return true;
                    }
                }

                return false;
            });
            if ($matched->isEmpty()) {
                return ['match' => false, 'asked' => $room, 'rooms_with_sensors' => $nodes->map(fn (SensorNode $n) => $n->area?->name ?? $n->location)->filter()->unique()->values()->all()];
            }
            $nodes = $matched;
        }
        $thresholds = app(SensorPolicyService::class);

        return ['match' => true, 'sensors' => $nodes->map(function (SensorNode $node) use ($thresholds): array {
            $reading = $node->latestReading;
            $limit = $thresholds->thresholds($node);

            return [
                'sensor' => $node->node_code,
                'room' => $node->area?->name ?? $node->location,
                'building' => $node->area?->buildingName(),
                'health' => $node->health_status,
                'latest' => $reading ? [
                    'temperature_c' => $reading->temperature === null ? null : (float) $reading->temperature,
                    'humidity_percent' => $reading->humidity === null ? null : (float) $reading->humidity,
                    'smoke' => $reading->smoke_level,
                    'flame' => (bool) $reading->flame_detected,
                    'taken' => $this->time($reading->recorded_at),
                ] : null,
                'alert_when' => ['temperature_c_above' => (float) $limit['temperature_threshold'], 'smoke_above' => $limit['smoke_threshold']],
            ];
        })->values()->all()];
    }

    /** @return array<string, mixed> */
    private function onDuty(string $when): array
    {
        $tz = config('app.operational_timezone');
        $now = now($tz);
        $moment = match (true) {
            $when === '' || $when === 'now' => $now,
            $when === 'tonight' => $now->copy()->setTime(22, 0),
            $when === 'tomorrow' => $now->copy()->addDay()->setTime(9, 0),
            (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $when) => Carbon::parse($when, $tz)->setTime(9, 0),
            default => null,
        };
        if (! $moment) {
            return ['error' => 'Use now, tonight, tomorrow or a date YYYY-MM-DD.'];
        }
        $query = DutyRoster::query()->with(['user', 'substitute', 'building'])->where('roster_status', 'Scheduled');
        $shifts = $when === '' || $when === 'now' || $when === 'tonight'
            ? $query->onDutyAt($moment)->get()
            : $query->whereDate('shift_date', $moment->toDateString())->orderBy('start_time')->get();

        return [
            'for' => $when === '' ? 'now' : $when,
            'date' => $moment->toDateString(),
            'checked_at' => $this->time($moment),
            'shifts' => $shifts->map(fn (DutyRoster $shift) => [
                'person' => ($shift->substitute ?? $shift->user)?->full_name,
                'building' => $shift->building?->name ?? 'All buildings',
                'shift' => $shift->startsAt()->format('H:i').' - '.$shift->endsAt()->format('H:i'),
                'attendance' => $shift->attendance_status,
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> also used by the weekly Telegram report */
    public function alertStats(string $period): array
    {
        if (! in_array($period, self::PERIODS, true)) {
            return ['error' => 'Period must be one of: '.implode(', ', self::PERIODS)];
        }
        [$from, $to] = self::range($period);
        $alerts = AlertEvent::query()->fromDevices()->triggeredBetweenOperationalDates($from, $to)->get();
        $hazards = $alerts->where('alert_type', '!=', 'Sensor Offline');
        $report = $this->responseTimes->summarize($from, $to);

        return [
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'alerts' => $hazards->count(),
            'by_type' => $hazards->countBy('alert_type')->all(),
            'resolved' => $hazards->where('resolution_type', 'Resolved')->count(),
            'false_alarms' => $hazards->where('resolution_type', 'False Alarm')->count(),
            'still_open' => $hazards->whereIn('alert_status', ['New', 'Acknowledged'])->count(),
            'escalated' => $hazards->whereNotNull('escalated_at')->count(),
            'sensor_offline_alerts' => $alerts->where('alert_type', 'Sensor Offline')->count(),
            'response_seconds' => collect($report['stages'])->mapWithKeys(fn (array $s) => [$s['key'] => [
                'step' => $s['label'], 'alerts_measured' => $s['measured'], 'median' => $s['median'], 'fastest' => $s['fastest'], 'slowest' => $s['slowest'],
            ]])->all(),
            'demo_alerts_left_out' => true,
        ];
    }

    /** @return array{0: string, 1: string} first and last operational date of a period */
    public static function range(string $period): array
    {
        $today = now(config('app.operational_timezone'))->startOfDay();
        [$from, $to] = match ($period) {
            'today' => [$today, $today],
            'yesterday' => [$today->copy()->subDay(), $today->copy()->subDay()],
            'this_week' => [$today->copy()->startOfWeek(), $today],
            'last_week' => [$today->copy()->subWeek()->startOfWeek(), $today->copy()->subWeek()->endOfWeek()],
            'last_7_days' => [$today->copy()->subDays(6), $today],
            'this_month' => [$today->copy()->startOfMonth(), $today],
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
            'last_30_days' => [$today->copy()->subDays(29), $today],
        };

        return [$from->toDateString(), $to->toDateString()];
    }

    /** @return array<string, mixed> */
    private function calculate(string $expression): array
    {
        if (! preg_match('/^[\d\s.+\-*\/()]+$/', $expression) || trim($expression) === '') {
            return ['error' => 'Only numbers, + - * / and brackets are allowed.'];
        }
        try {
            $value = (new ArithmeticParser($expression))->evaluate();
        } catch (\Throwable) {
            return ['error' => 'Could not calculate that.'];
        }

        return ['expression' => $expression, 'result' => round($value, 4)];
    }

    private function time(mixed $at): ?string
    {
        return $at ? Carbon::parse($at)->timezone(config('app.operational_timezone'))->format('Y-m-d H:i') : null;
    }
}
