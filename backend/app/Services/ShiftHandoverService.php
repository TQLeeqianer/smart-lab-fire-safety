<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\DutyRoster;
use App\Models\MaintenanceTicket;
use App\Models\RollCall;
use App\Models\SensorNode;
use App\Models\ShiftHandover;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The handover sheet for the next shift: what happened on this shift, what is still open, and which sensors and
 * fire equipment need attention. Made automatically when a rostered shift ends.
 */
class ShiftHandoverService
{
    public function __construct(
        private readonly SensorHealthService $health,
        private readonly SensorFailureForecast $forecast,
        private readonly FireSafetyCompliance $fireSafety,
        private readonly ActivityLogger $activity,
    ) {}

    /** Makes the handover for every rostered shift that ended in the last day and does not have a final one yet. */
    public function generateDue(): int
    {
        $made = 0;
        foreach ($this->slots(now()->local()->subDay()->toDateString(), now()->local()->toDateString()) as [$start, $end]) {
            if ($end->isFuture() || ShiftHandover::query()->where('starts_at', $start)->where('ends_at', $end)->where('complete', true)->exists()) {
                continue;
            }
            $this->generate($start, $end);
            $made++;
        }

        return $made;
    }

    /** The rostered shift running now, as [start, end], or null when nobody is rostered. */
    public function currentShift(): ?array
    {
        $now = now();

        return $this->slots(now()->local()->toDateString(), now()->local()->toDateString())
            ->first(fn (array $slot) => $slot[0]->lte($now) && $slot[1]->gt($now));
    }

    /** Makes (or remakes) the handover for one shift. Before the shift ends it covers the shift so far. */
    public function generate(Carbon $start, Carbon $end, ?User $by = null): ShiftHandover
    {
        $complete = ! $end->isFuture();
        $until = $complete ? $end : now();
        $handover = ShiftHandover::query()->updateOrCreate(
            ['starts_at' => $start, 'ends_at' => $end],
            ['complete' => $complete, 'summary' => $this->summary($start, $end, $until)],
        );
        if ($by) {
            $this->activity->record('handover.created', $handover, ['complete' => $complete], $by);
        }

        return $handover;
    }

    public function addNotes(ShiftHandover $handover, string $notes, User $user): void
    {
        // Notes are replaced, so the audit record keeps what was there before; another person's notes are never lost.
        $previous = $handover->notes;
        $handover->update(['notes' => trim($notes) ?: null, 'notes_by' => $user->id, 'notes_at' => now()]);
        $this->activity->record('handover.notes', $handover, $previous !== null && $previous !== $handover->notes ? ['previous_notes' => $previous] : [], $user);
    }

    /** @return array<string, mixed> */
    public function summary(Carbon $start, Carbon $end, Carbon $until): array
    {
        $local = $start->local();
        $staff = DutyRoster::query()->with(['user', 'substitute'])
            ->where('roster_status', 'Scheduled')
            ->whereDate('shift_date', $local->toDateString())
            ->whereTime('start_time', $local->format('H:i:s'))
            ->whereTime('end_time', $end->local()->format('H:i:s'))
            ->get()
            ->map(fn (DutyRoster $shift) => [
                'name' => ($shift->substitute ?? $shift->user)?->full_name ?? 'Unknown',
                'attendance' => $shift->attendance_status ?? 'Not recorded',
                'substitute' => $shift->substitute !== null,
            ])->values()->all();

        $alerts = AlertEvent::query()->with(['sensorNode.area', 'acknowledgements.user', 'resolver'])
            ->whereBetween('triggered_at', [$start, $until])
            ->orderBy('triggered_at')->get();
        $open = AlertEvent::query()->with('sensorNode.area')
            ->whereIn('alert_status', ['New', 'Acknowledged'])
            ->where('triggered_at', '<=', $until)
            ->mostUrgentFirst()->get();

        $sensors = SensorNode::query()->with(['area', 'latestReading'])->where('node_status', '!=', 'Inactive')->orderBy('node_code')->get()
            ->filter(fn (SensorNode $node) => $this->health->status($node) !== 'Online')
            ->map(fn (SensorNode $node) => ['code' => $node->node_code, 'room' => $node->area?->name, 'problem' => $this->health->status($node) === 'No Data' ? 'Has never reported' : 'Offline', 'risk' => 'high'])
            ->concat($this->forecast->atRisk()->map(fn (array $forecast) => [
                'code' => $forecast['node']->node_code,
                'room' => $forecast['node']->area?->name,
                'problem' => 'May go offline soon. '.$forecast['reasons'][0]['text'],
                'risk' => $forecast['risk'],
            ]))->values()->all();

        $equipment = $this->fireSafety->equipment()
            ->map(fn (array $item) => ['name' => $item['name'], 'room' => $item['room'], 'problem' => $this->equipmentProblem($item)])
            ->filter(fn (array $item) => $item['problem'] !== null)
            ->values()->all();

        $repairs = MaintenanceTicket::query()->with('sensorNode.area')->whereIn('status', ['Open', 'In Progress'])->latest()->limit(10)->get()
            ->map(fn (MaintenanceTicket $ticket) => ['title' => $ticket->title, 'room' => $ticket->sensorNode?->area?->name, 'priority' => $ticket->priority, 'status' => $ticket->status])
            ->all();

        $rollCalls = RollCall::query()->with(['musterPoint', 'checkIns'])
            ->where('started_at', '<=', $until)
            ->where(fn ($query) => $query->whereNull('ended_at')->orWhere('ended_at', '>=', $start))
            ->orderBy('started_at')->get()
            ->map(fn (RollCall $call) => [
                'point' => $call->musterPoint?->name,
                'started' => $call->started_at->toIso8601String(),
                'ended' => $call->ended_at?->toIso8601String(),
                'safe' => $call->checkIns->where('needs_help', false)->count(),
                'help' => $call->checkIns->where('needs_help', true)->count(),
                'practice' => (bool) $call->practice,
            ])->all();

        $next = $this->slots($end->local()->toDateString(), $end->local()->copy()->addDay()->toDateString())
            ->first(fn (array $slot) => $slot[0]->gte($end));

        return [
            'staff' => $staff,
            'alerts' => $alerts->map(fn (AlertEvent $alert) => $this->describeAlert($alert))->all(),
            'counts' => [
                'alerts' => $alerts->count(),
                'real' => $alerts->where('source', '!=', 'simulation')->count(),
                'resolved' => $alerts->whereNotIn('alert_status', ['New', 'Acknowledged'])->count(),
            ],
            'open' => $open->map(fn (AlertEvent $alert) => $this->describeAlert($alert))->all(),
            'sensors' => $sensors,
            'equipment' => $equipment,
            'repairs' => $repairs,
            'rollCalls' => $rollCalls,
            'next' => $next ? [
                'start' => $next[0]->toIso8601String(),
                'end' => $next[1]->toIso8601String(),
                'staff' => $this->staffFor($next[0], $next[1]),
            ] : null,
            'until' => $until->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function describeAlert(AlertEvent $alert): array
    {
        $first = $alert->acknowledgements->sortBy('acknowledged_at')->first();

        return [
            'id' => $alert->id,
            'type' => $alert->alert_type,
            'severity' => $alert->severity_level,
            'room' => $alert->sensorNode?->area?->name ?? $alert->sensorNode?->node_code ?? 'Unknown room',
            'at' => $alert->triggered_at->toIso8601String(),
            'status' => $alert->alert_status,
            'practice' => $alert->source === 'simulation',
            'acknowledgedBy' => $first?->user?->full_name,
            'acknowledgedAfter' => $first?->acknowledged_at ? IncidentReport::duration($alert->triggered_at, $first->acknowledged_at) : null,
            'resolvedBy' => $alert->resolver?->full_name,
            'outcome' => $alert->resolution_type,
        ];
    }

    private function equipmentProblem(array $item): ?string
    {
        return match (true) {
            $item['service'] === 'expired' => 'Service date has passed',
            $item['monthly'] === 'problem' => 'Last check failed on: '.implode('; ', $item['problems']),
            $item['monthly'] === 'overdue' => 'Monthly check overdue',
            $item['monthly'] === 'never' => 'Never checked',
            $item['service'] === 'soon' => 'Service due soon',
            $item['monthlySoon'] => 'Monthly check due soon',
            default => null,
        };
    }

    /** @return list<string> */
    private function staffFor(Carbon $start, Carbon $end): array
    {
        return DutyRoster::query()->with(['user', 'substitute'])
            ->where('roster_status', 'Scheduled')
            ->whereDate('shift_date', $start->local()->toDateString())
            ->whereTime('start_time', $start->local()->format('H:i:s'))
            ->whereTime('end_time', $end->local()->format('H:i:s'))
            ->get()
            ->map(fn (DutyRoster $shift) => ($shift->substitute ?? $shift->user)?->full_name)
            ->filter()->values()->all();
    }

    /**
     * Distinct rostered shifts between two operational dates, as [start, end] in UTC, earliest first.
     *
     * @return Collection<int, array{0: Carbon, 1: Carbon}>
     */
    private function slots(string $from, string $to): Collection
    {
        return DutyRoster::query()->where('roster_status', 'Scheduled')->betweenDates($from, $to)->get(['shift_date', 'start_time', 'end_time'])
            ->map(fn (DutyRoster $shift) => [$shift->startsAt()->utc(), $shift->endsAt()->utc()])
            ->filter(fn (array $slot) => $slot[1]->gt($slot[0]))
            ->unique(fn (array $slot) => $slot[0]->timestamp.'-'.$slot[1]->timestamp)
            ->sortBy(fn (array $slot) => $slot[0]->timestamp)
            ->values();
    }
}
