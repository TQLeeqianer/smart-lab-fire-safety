<?php

namespace App\Services;

use App\Models\Area;
use App\Models\LabClass;
use App\Models\RollCall;
use App\Models\RollCallCheckIn;
use App\Models\RollCallPosition;
use App\Models\SensorNode;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\Geo;
use App\Support\SafetyLanguage;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Everyone's part in a fire, from their own phone. The alarm keeps ringing until the person says "I am safe" or
 * "I need help", or their lecturer ticks them off. A call for help goes to every phone, the Telegram group and the
 * lab manager; the bot then asks how they are, and an unanswered call is raised again after a minute.
 */
class EmergencyResponseService
{
    /** A call for help nobody has followed up is raised again after this long, then every few minutes. */
    public const ESCALATE_AFTER_SECONDS = 60;

    public const REPEAT_ESCALATION_SECONDS = 180;

    public const MAX_ESCALATIONS = 3;

    /** The phone waits this long before sending "I need help", so a pocket press can be taken back unseen. */
    public const UNDO_SECONDS = 5;

    /** A position older than this no longer says where the phone is. */
    public const POSITION_FRESH_SECONDS = 120;

    /** "I am safe" from closer than this to where the phone signed in at the lab door is refused: still inside. */
    public const STILL_NEAR_METRES = 25;

    /** This far from where the phone signed in counts as having left the building. */
    public const MOVED_AWAY_METRES = 60;

    /** A GPS fix less sure than this proves nothing either way. */
    public const USEFUL_ACCURACY_METRES = 50;

    /** An "I am safe" nothing could back up rings again after this long, until a lecturer ticks the person off. */
    public const RECHECK_SECONDS = 60;

    /** Lab manager's switch: shows "I am at the assembly point (demo)" on every alarm, for a presentation indoors. */
    public const PRESENTATION_SETTING = 'presentation_mode';

    /** The bot's questions after a call for help. Each is answered yes or no with one tap. */
    public const QUESTIONS = [
        'injured' => 'Are you hurt?',
        'trapped' => 'Are you trapped?',
        'breathing' => 'Is it hard to breathe?',
    ];

    /** First steps for anyone waiting for help, before their answers are known. Plain fire-safety guidance, not AI-written. */
    public const TIPS = ['smoke_low', 'cover_mouth', 'shut_door', 'window'];

    /** Whether the room the person is in keeps chemicals, so the steps warn them off. */
    private static function hasChemicals(?Area $room): bool
    {
        return $room !== null && $room->assets()->where('asset_type', 'like', '%hemical%')->exists();
    }

    /**
     * What to do now, in order, for someone who asked for help. Their yes/no answers and what set the alarm off
     * decide which steps come first, so a student who does not know fire safety is told the next thing to do.
     *
     * @param  array<string, bool>  $answers
     * @return list<string>
     */
    public static function guidanceKeys(array $answers, ?string $alertType, bool $chemicals = false): array
    {
        $steps = [];
        $breathing = ($answers['breathing'] ?? false) || $alertType === 'High Smoke Level';
        $trapped = $answers['trapped'] ?? null;

        if ($breathing) {
            $steps[] = 'crawl';
            $steps[] = 'cover_mouth';
        }
        if ($trapped === true) {
            $steps[] = 'shut_door';
            $steps[] = 'window';
            $steps[] = 'call';
        } else {
            $steps[] = 'touch_door';
            $steps[] = 'stairs';
        }
        if (! $breathing) {
            $steps[] = 'smoke_low';
        }
        if ($answers['injured'] ?? false) {
            $steps[] = 'stay_put';
            $steps[] = 'bleeding';
        }
        if ($chemicals) {
            $steps[] = 'chemicals';
        }
        $steps[] = 'stop_drop_roll';

        return $steps;
    }

    /**
     * The same steps as sentences, in the person's language.
     *
     * @param  array<string, bool>  $answers
     * @return list<string>
     */
    public static function guidance(array $answers, ?string $alertType, bool $chemicals = false, string $language = 'en'): array
    {
        return array_map(fn (string $key) => SafetyLanguage::line('steps.'.$key, $language), self::guidanceKeys($answers, $alertType, $chemicals));
    }

    public function __construct(
        private readonly EmergencyBroadcaster $broadcast,
        private readonly RoomSignInService $signIns,
        private readonly ActivityLogger $activity,
    ) {}

    /** @return Collection<int, RollCall> Headcounts running now, for an open fire alert or started by hand. */
    public function activeRollCalls(): Collection
    {
        return RollCall::query()->whereNull('ended_at')
            ->where(fn ($query) => $query->whereNull('alert_event_id')
                ->orWhereHas('alert', fn ($alert) => $alert->whereIn('alert_status', ['New', 'Acknowledged'])))
            ->with(['alert.sensorNode.area', 'musterPoint.building'])
            ->latest('started_at')->get();
    }

    public function checkInFor(RollCall $call, User $user): ?RollCallCheckIn
    {
        return $call->checkIns()->where('user_id', $user->id)->latest('checked_in_at')->first();
    }

    /** Where this person stands: waiting (the alarm rings), help, safe or confirmed. */
    public function statusOf(?RollCallCheckIn $checkIn): string
    {
        return match (true) {
            $checkIn === null, $checkIn->needs_help && $checkIn->cancelled_at !== null => 'waiting',
            $checkIn->needs_help => 'help',
            $checkIn->confirmed_at !== null => 'confirmed',
            // Only their word, and a minute has passed: ask again, now that they should be outside.
            $checkIn->verified_by === null && $checkIn->checked_in_at?->lte(now()->subSeconds(self::RECHECK_SECONDS)) => 'recheck',
            default => 'safe',
        };
    }

    public static function presentationMode(): bool
    {
        return (bool) SystemSetting::settingValue(self::PRESENTATION_SETTING, false);
    }

    /**
     * What one person's phone shows. "ringing" stays true until they answer, so the alarm cannot just be dismissed.
     *
     * @return array<string, mixed>
     */
    public function alarmFor(User $user, ?string $languageHint = null): array
    {
        $this->escalateDue();
        $lang = SafetyLanguage::for($user, $languageHint ?? request()?->header('Accept-Language'));
        $words = ['language' => $lang, 'languages' => SafetyLanguage::SUPPORTED, 'labels' => SafetyLanguage::labels($lang)];
        $calls = $this->activeRollCalls();
        if ($calls->isEmpty()) {
            return ['active' => false, 'ringing' => false] + $words;
        }
        $call = $calls->first(fn (RollCall $call) => in_array($this->statusOf($this->checkInFor($call, $user)), ['waiting', 'recheck'], true)) ?? $calls->first();
        $mine = $this->checkInFor($call, $user);
        $status = $this->statusOf($mine);
        $room = $call->alert?->sensorNode?->area;
        $building = $call->musterPoint?->building;
        $responder = $user->isResponder();
        $help = $this->openHelp($call);
        $moved = $call->movedToBackup();
        $stepKeys = $status === 'help' ? self::guidanceKeys($mine?->answers ?? [], $call->alert?->alert_type, self::hasChemicals($mine?->area ?? $room)) : self::TIPS;
        $steps = array_map(fn (string $key) => ['icon' => $key, 'text' => SafetyLanguage::line('steps.'.$key, $lang), 'image' => asset('images/safety/'.$key.'.svg')], $stepKeys);

        return [
            'active' => true,
            'ringing' => in_array($status, ['waiting', 'recheck'], true),
            'practice' => (bool) $call->practice,
            // Why the alarm came back after "I am safe".
            'recheck' => $status === 'recheck' ? SafetyLanguage::line('messages.recheck', $lang) : null,
            'demo_assembly' => (bool) $call->practice || self::presentationMode(),
            'situation' => [
                'roll_call_id' => $call->id,
                'alert_id' => $call->alert_event_id,
                'type' => $call->alert?->alert_type ?? 'Fire drill',
                'type_label' => SafetyLanguage::line('alert_types.'.($call->alert?->alert_type ?? 'Fire drill'), $lang),
                'room' => $room?->name,
                'floor' => $room?->floor,
                'building' => $building?->name,
                'muster_point' => $call->assemblyName(),
                // Said plainly on every phone, so nobody walks to the place that was closed.
                'muster_changed' => $moved ? SafetyLanguage::line('messages.muster_changed', $lang, ['old' => $call->musterPoint->name, 'new' => $call->musterPoint->backup_name]) : null,
                // A notice the person has to tap away, so a changed assembly point is not missed under the big buttons.
                'muster_notice' => $moved ? [
                    'key' => $call->id.'-'.$call->moved_to_backup_at?->timestamp,
                    'title' => SafetyLanguage::line('ui.changed_title', $lang),
                    'body' => SafetyLanguage::line('ui.changed_body', $lang, ['old' => $call->musterPoint->name, 'new' => $call->musterPoint->backup_name]),
                    'button' => SafetyLanguage::line('ui.got_it', $lang, ['new' => $call->musterPoint->backup_name]),
                    'map' => $call->musterPoint->backup_latitude !== null ? 'https://maps.google.com/?q='.$call->musterPoint->backup_latitude.','.$call->musterPoint->backup_longitude : null,
                ] : null,
                'started_at' => $call->started_at?->toIso8601String(),
            ],
            'my_status' => $status,
            'my_help' => $status === 'help' ? $this->helpPayload($mine, true) : null,
            'responder' => $responder,
            // Responders see who needs help and where. Everyone else is told someone does, and to stay out.
            'help_requests' => $responder
                ? $help->map(fn (RollCallCheckIn $checkIn) => $this->helpPayload($checkIn, true))->values()->all()
                : $help->map(fn (RollCallCheckIn $checkIn) => ['room' => $checkIn->area?->name ?? $checkIn->room, 'floor' => $checkIn->area?->floor])->values()->all(),
            // Not shown to the person who is the one waiting for help.
            'stay_out' => $responder || $status === 'help' ? null : ($help->isNotEmpty() ? SafetyLanguage::line('messages.stay_out', $lang) : null),
            'beacons' => $building ? $this->beaconsIn($building->id) : [],
            'questions' => collect(self::QUESTIONS)->map(fn (string $question, string $key) => SafetyLanguage::line('questions.'.$key, $lang))->all(),
            'tips' => array_column($steps, 'text'),
            // Each step with its picture, for someone who takes in a picture faster than a sentence.
            'steps' => $steps,
            'undo_seconds' => self::UNDO_SECONDS,
        ] + $words;
    }

    /**
     * "I am safe". Where the phone is backs it up: at the assembly point, or well away from where it signed in at the
     * lab door. Still next to that door, or still hearing a lab beacon in the building, it is refused and the alarm
     * stays, so a press made by mistake inside cannot stop it. With no location at all it is taken on trust, and
     * asked again after a minute until a lecturer ticks the person off.
     *
     * @param  array{latitude?: ?float, longitude?: ?float, accuracy_m?: ?int, heard_area_id?: ?int}  $where
     */
    public function markSafe(User $user, ?int $rollCallId, array $where = [], bool $demoAtAssembly = false): RollCallCheckIn
    {
        $call = $this->callFor($user, $rollCallId);
        $existing = $this->checkInFor($call, $user);
        $wasHelp = $existing?->isOpenHelp() ?? false;
        $this->recordPosition($user, $where, $call);
        $verified = $existing?->confirmed_at ? 'lecturer' : $this->verify($call, $user, $where, $demoAtAssembly);
        $checkIn = $this->save($call, $user, $existing, [
            'needs_help' => false, 'source' => 'self', 'cancelled_at' => null, 'area_id' => null,
            'room' => $this->signIns->current(null, $user)?->room?->name ?? $existing?->room,
            'verified_by' => $verified,
        ], $where);
        $this->signIns->signOut(null, $user, 'safe');
        $this->activity->record('emergency.safe', $checkIn, ['roll_call_id' => $call->id, 'verified_by' => $verified], $user);
        if ($wasHelp) {
            $this->broadcast->help($checkIn, 'safe');
        }

        return $checkIn;
    }

    /**
     * How "I am safe" is backed up, or null when nothing can say. Throws when the phone is plainly still inside.
     *
     * @param  array{latitude?: ?float, longitude?: ?float, accuracy_m?: ?int, heard_area_id?: ?int}  $where
     */
    public function verify(RollCall $call, User $user, array $where, bool $demoAtAssembly = false): ?string
    {
        $call->loadMissing('musterPoint');
        if ($demoAtAssembly && ($call->practice || self::presentationMode())) {
            return 'demo';
        }
        $buildingId = $call->musterPoint?->building_id;
        $heard = ($where['heard_area_id'] ?? null) ? Area::query()->find($where['heard_area_id']) : null;
        if ($heard && (int) $heard->building_id === (int) $buildingId) {
            throw ValidationException::withMessages(['safe' => SafetyLanguage::line('messages.beacon', SafetyLanguage::for($user, request()?->header('Accept-Language')), ['room' => $heard->name])]);
        }
        $lat = $where['latitude'] ?? null;
        $lng = $where['longitude'] ?? null;
        $accuracy = $where['accuracy_m'] ?? null;
        if ($lat === null || $lng === null || ($accuracy !== null && $accuracy > self::USEFUL_ACCURACY_METRES)) {
            return null;
        }
        if ($call->atAssembly($lat, $lng, $accuracy)) {
            return 'assembly';
        }
        $door = $this->signIns->lastCheckIn($user, $call->started_at);
        if (! $door || $door->latitude === null || $door->longitude === null) {
            return null;
        }
        $metres = Geo::metres($door->latitude, $door->longitude, $lat, $lng);
        if ($metres < self::STILL_NEAR_METRES) {
            $room = $door->room?->name ?? 'the lab';
            throw ValidationException::withMessages(['safe' => SafetyLanguage::line('messages.still_at', SafetyLanguage::for($user, request()?->header('Accept-Language')), ['room' => $room])]);
        }

        return $metres >= self::MOVED_AWAY_METRES ? 'moved' : null;
    }

    /** @param array{latitude?: ?float, longitude?: ?float, accuracy_m?: ?int, heard_area_id?: ?int} $where */
    public function askForHelp(User $user, ?int $rollCallId, ?int $areaId, array $where = []): RollCallCheckIn
    {
        $call = $this->callFor($user, $rollCallId);
        // The room the person chose, else the lab door they signed in at, else the room the alarm came from.
        $area = ($areaId ? Area::query()->find($areaId) : null)
            ?? $this->signIns->current(null, $user)?->room
            ?? $call->alert?->sensorNode?->area;
        $checkIn = $this->save($call, $user, $this->checkInFor($call, $user), [
            'needs_help' => true, 'source' => 'self', 'cancelled_at' => null, 'confirmed_by' => null, 'confirmed_at' => null,
            'area_id' => $area?->id, 'room' => $area?->name, 'answers' => null, 'answered_at' => null,
            'escalated_at' => null, 'escalations' => 0,
        ], $where);
        $this->recordPosition($user, $where, $call);
        $this->activity->record('emergency.help_requested', $checkIn, ['roll_call_id' => $call->id, 'room' => $area?->name], $user);
        $this->broadcast->help($checkIn, 'new');

        return $checkIn;
    }

    /** "I pressed it by mistake" / "I am fine now": everyone who was told sees it was taken back. */
    public function cancelHelp(User $user, ?int $rollCallId): RollCallCheckIn
    {
        $checkIn = $this->openHelpOf($user, $rollCallId);
        $checkIn->update(['cancelled_at' => now()]);
        $this->activity->record('emergency.help_cancelled', $checkIn, ['roll_call_id' => $checkIn->roll_call_id], $user);
        $this->broadcast->help($checkIn, 'cancelled');

        return $checkIn;
    }

    /** @param array<string, bool> $answers */
    public function answer(User $user, ?int $rollCallId, array $answers): RollCallCheckIn
    {
        $checkIn = $this->openHelpOf($user, $rollCallId);
        $known = array_intersect_key($answers, self::QUESTIONS);
        $checkIn->update(['answers' => [...($checkIn->answers ?? []), ...array_map('boolval', $known)], 'answered_at' => now()]);
        $this->broadcast->help($checkIn, 'updated');

        return $checkIn;
    }

    /** A lecturer saw this person at the assembly point. It counts more than the person's own word. */
    public function confirm(RollCall $call, User $person, User $by): RollCallCheckIn
    {
        abort_if($call->ended_at !== null, 422, 'This roll call has ended.');
        $existing = $this->checkInFor($call, $person);
        $wasHelp = $existing?->isOpenHelp() ?? false;
        $checkIn = $this->save($call, $person, $existing, [
            'needs_help' => false, 'cancelled_at' => null,
            'source' => $existing && ! $existing->needs_help ? $existing->source : 'lecturer',
            'confirmed_by' => $by->id, 'confirmed_at' => now(), 'verified_by' => 'lecturer',
        ], [], keepTime: $existing !== null && ! $existing->needs_help);
        if ($wasHelp) {
            // Seen safe by their lecturer: everyone who was told about the call for help hears it is over.
            $this->broadcast->help($checkIn, 'safe');
        }
        $this->activity->record('emergency.confirmed', $checkIn, ['roll_call_id' => $call->id, 'person' => $person->full_name], $by);

        return $checkIn;
    }

    /** Undoes a lecturer's tick made by mistake. A tick that was the only answer goes away with it. */
    public function unconfirm(RollCall $call, User $person, User $by): void
    {
        $checkIn = $this->checkInFor($call, $person);
        if (! $checkIn || ! $checkIn->confirmed_at) {
            return;
        }
        $checkIn->source === 'lecturer' ? $checkIn->delete() : $checkIn->update(['confirmed_by' => null, 'confirmed_at' => null, 'verified_by' => $checkIn->verified_by === 'lecturer' ? null : $checkIn->verified_by]);
        $this->activity->record('emergency.unconfirmed', $call, ['person' => $person->full_name], $by);
    }

    /** "Whole class here": ticks every student of the class who is not waiting for help. */
    public function confirmClass(RollCall $call, LabClass $class, User $by): int
    {
        $count = 0;
        foreach ($class->students as $student) {
            if (! ($this->checkInFor($call, $student)?->isOpenHelp() ?? false)) {
                $this->confirm($call, $student, $by);
                $count++;
            }
        }

        return $count;
    }

    /** @param array{latitude?: ?float, longitude?: ?float, accuracy_m?: ?int, heard_area_id?: ?int} $where */
    public function recordPosition(User $user, array $where, ?RollCall $call = null): void
    {
        $call ??= $this->activeRollCalls()->first();
        if (! $call || (($where['latitude'] ?? null) === null && ! array_key_exists('heard_area_id', $where))) {
            return;
        }
        RollCallPosition::query()->updateOrCreate(['roll_call_id' => $call->id, 'user_id' => $user->id], [
            'latitude' => $where['latitude'] ?? null,
            'longitude' => $where['longitude'] ?? null,
            'accuracy_m' => $where['accuracy_m'] ?? null,
            'heard_area_id' => $where['heard_area_id'] ?? null,
            'reported_at' => now(),
        ]);
    }

    /** Raises calls for help that nobody has followed up. Runs every minute and whenever a phone checks in. */
    public function escalateDue(): int
    {
        $due = RollCallCheckIn::query()->with(['user', 'area', 'rollCall.alert'])
            ->where('needs_help', true)->whereNull('cancelled_at')->whereNull('answered_at')
            ->where('escalations', '<', self::MAX_ESCALATIONS)
            ->whereHas('rollCall', fn ($query) => $query->whereNull('ended_at'))
            ->where(fn ($query) => $query
                ->where(fn ($first) => $first->whereNull('escalated_at')->where('checked_in_at', '<=', now()->subSeconds(self::ESCALATE_AFTER_SECONDS)))
                ->orWhere('escalated_at', '<=', now()->subSeconds(self::REPEAT_ESCALATION_SECONDS)))
            ->get();
        foreach ($due as $checkIn) {
            $checkIn->update(['escalated_at' => now(), 'escalations' => $checkIn->escalations + 1]);
            $this->activity->record('emergency.help_escalated', $checkIn, ['times' => $checkIn->escalations]);
            $this->broadcast->help($checkIn, 'escalated');
        }

        return $due->count();
    }

    /** @return Collection<int, RollCallCheckIn> */
    public function openHelp(RollCall $call): Collection
    {
        return $call->checkIns()->with(['user', 'area'])->where('needs_help', true)->whereNull('cancelled_at')->orderBy('checked_in_at')->get();
    }

    /** @return array<string, mixed> */
    public function helpPayload(RollCallCheckIn $checkIn, bool $detail): array
    {
        $checkIn->loadMissing(['user', 'area']);

        return [
            'id' => $checkIn->id,
            'name' => $checkIn->user?->full_name ?? $checkIn->name,
            'phone' => $detail ? $checkIn->user?->phone_number : null,
            'room' => $checkIn->area?->name ?? $checkIn->room,
            'floor' => $checkIn->area?->floor,
            'latitude' => $checkIn->latitude,
            'longitude' => $checkIn->longitude,
            'accuracy_m' => $checkIn->accuracy_m,
            'answers' => $checkIn->answers ?? [],
            'since' => $checkIn->checked_in_at?->toIso8601String(),
            'no_reply' => $checkIn->answered_at === null && $checkIn->escalations > 0,
        ];
    }

    /** @return list<array{code: string, area_id: int, room: string}> The lab beacons a phone listens for in this building. */
    public function beaconsIn(int $buildingId): array
    {
        return SensorNode::query()->with('area')->whereHas('area', fn ($query) => $query->where('building_id', $buildingId))->get()
            ->map(fn (SensorNode $node) => ['code' => $node->node_code, 'area_id' => (int) $node->area_id, 'room' => (string) $node->area?->name])
            ->values()->all();
    }

    private function callFor(User $user, ?int $rollCallId): RollCall
    {
        $calls = $this->activeRollCalls();
        $call = $rollCallId ? $calls->firstWhere('id', $rollCallId) : ($calls->first(fn (RollCall $call) => in_array($this->statusOf($this->checkInFor($call, $user)), ['waiting', 'recheck'], true)) ?? $calls->first());
        if (! $call) {
            throw ValidationException::withMessages(['roll_call_id' => 'There is no fire alarm running now.']);
        }

        return $call;
    }

    private function openHelpOf(User $user, ?int $rollCallId): RollCallCheckIn
    {
        $call = $this->callFor($user, $rollCallId);
        $checkIn = $this->checkInFor($call, $user);
        if (! $checkIn?->isOpenHelp()) {
            throw ValidationException::withMessages(['help' => 'You have no call for help open.']);
        }

        return $checkIn;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array{latitude?: ?float, longitude?: ?float, accuracy_m?: ?int, heard_area_id?: ?int}  $where
     */
    private function save(RollCall $call, User $user, ?RollCallCheckIn $existing, array $values, array $where, bool $keepTime = false): RollCallCheckIn
    {
        $values = [
            'user_id' => $user->id,
            'device' => $existing?->device ?? 'app:'.$user->id,
            'name' => $user->full_name ?: $user->name,
            ...($keepTime ? [] : ['checked_in_at' => now()]),
            ...array_filter([
                'latitude' => $where['latitude'] ?? null,
                'longitude' => $where['longitude'] ?? null,
                'accuracy_m' => $where['accuracy_m'] ?? null,
            ], fn ($value) => $value !== null),
            ...(array_key_exists('heard_area_id', $where) ? ['heard_area_id' => $where['heard_area_id'], 'heard_at' => now()] : []),
            ...$values,
        ];

        return $existing ? tap($existing)->update($values) : $call->checkIns()->create($values + ['checked_in_at' => now()]);
    }
}
