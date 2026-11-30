<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\SensorNode;
use Illuminate\Support\Collection;

final class DigitalTwinPresentationService
{
    public const WARNING_RATIO = 0.8;

    public const RESOLVED_WINDOW_SECONDS = 120;

    public function __construct(
        private readonly SensorHealthService $sensorHealth,
        private readonly SensorPolicyService $sensorPolicy,
    ) {}

    /** @return array<string, mixed> */
    public function forArea(Area $area, FloorPlan $plan, ?AlertEvent $selectedAlert = null): array
    {
        $plan->load('zones');
        $nodes = $area->sensorNodes()->with('latestReading')->orderBy('node_code')->get();
        $selectedAlert?->loadMissing(['sensorNode', 'triggerReading', 'acknowledgements.user']);
        $activeAlert = $selectedAlert ?? $this->alertQuery($nodes)
            ->whereIn('alert_status', ['New', 'Acknowledged'])
            ->latest('triggered_at')
            ->first();
        $resolvedAlert = ($activeAlert || $selectedAlert) ? null : $this->alertQuery($nodes)
            ->where('alert_status', 'Resolved')
            ->where('resolved_at', '>=', now()->subSeconds(self::RESOLVED_WINDOW_SECONDS))
            ->latest('resolved_at')
            ->first();
        $alert = $activeAlert ?? $resolvedAlert;
        $warning = $alert ? null : $this->warning($nodes);
        $state = $this->state($alert, $warning);
        $zoneId = $alert?->sensorNode?->floor_plan_zone_id ?? $warning['zone_id'] ?? null;
        // A sensor that stopped reporting is a device problem, not a fire: nobody needs to leave the room.
        $kind = $alert && $alert->alert_type === 'Sensor Offline' ? 'device' : 'hazard';
        [$guidance, $guidanceStatus] = $kind === 'device'
            ? [null, 'not_required']
            : $this->exitGuidance($plan->zones, $zoneId, $alert !== null);

        return [
            'state' => $state,
            'updated_at' => $this->updatedAt($nodes, $alert),
            'warning_ratio' => self::WARNING_RATIO,
            'incident_id' => $alert?->id,
            'alert_kind' => $kind,
            'incident_zone_id' => $zoneId,
            'source' => $alert ? ($alert->source ?: $alert->triggerReading?->source ?: 'physical') : null,
            'evidence' => $alert
                ? ($kind === 'device' ? $this->offlineEvidence($alert) : $this->alertEvidence($alert))
                : ($warning ? [$warning['evidence']] : []),
            'exit_guidance' => $guidance,
            'exit_guidance_status' => $guidanceStatus,
            'physical_link' => [
                'mode' => 'preview',
                'status' => 'preview',
                'zone_lights' => $plan->zones->map(fn (FloorPlanZone $zone) => [
                    'zone_id' => $zone->id,
                    'state' => $zoneId === $zone->id ? $state : 'normal',
                ])->values()->all(),
            ],
        ];
    }

    private function alertQuery(Collection $nodes)
    {
        return AlertEvent::query()
            ->with(['sensorNode', 'triggerReading', 'acknowledgements.user'])
            ->whereIn('node_id', $nodes->pluck('id'));
    }

    /** @return array<string, mixed>|null */
    private function warning(Collection $nodes): ?array
    {
        $warnings = $nodes->map(function (SensorNode $node): ?array {
            $reading = $node->latestReading;
            if (! $reading
                || $this->sensorHealth->status($node) !== 'Online'
                || $reading->recorded_at->lt(now()->subSeconds($this->sensorPolicy->cadence()['offline_after_seconds']))) {
                return null;
            }

            $thresholds = $this->sensorPolicy->thresholds($node);
            $candidates = collect([
                $this->warningCandidate('temperature', (float) $reading->temperature, (float) $thresholds['temperature_threshold'], $node),
                $this->warningCandidate('smoke', (int) $reading->smoke_level, (int) $thresholds['smoke_threshold'], $node),
            ])->filter();

            return $candidates->sortByDesc('ratio')->first();
        })->filter();

        return $warnings->sortByDesc('ratio')->first();
    }

    /** @return array<string, mixed>|null */
    private function warningCandidate(string $metric, float|int $value, float|int $threshold, SensorNode $node): ?array
    {
        if ($threshold <= 0 || $value < ($threshold * self::WARNING_RATIO) || $value >= $threshold) {
            return null;
        }

        $unit = $metric === 'temperature' ? ' C' : '';

        return [
            'ratio' => $value / $threshold,
            'zone_id' => $node->floor_plan_zone_id,
            'evidence' => [
                'metric' => $metric,
                'value' => $value,
                'threshold' => $threshold,
                'message' => sprintf('%s%s is approaching %s%s', $value, $unit, $threshold, $unit),
            ],
        ];
    }

    private function state(?AlertEvent $alert, ?array $warning): string
    {
        return match ($alert?->alert_status) {
            'New' => 'critical',
            'Acknowledged' => 'response',
            'Resolved' => 'resolved',
            default => $warning ? 'warning' : 'normal',
        };
    }

    /** @return array<int, array<string, mixed>> */
    private function offlineEvidence(AlertEvent $alert): array
    {
        $node = $alert->sensorNode;
        $lastContact = collect([$node?->last_heartbeat_at, $node?->last_seen_at])->filter()->max();
        $code = $node?->node_code ?? 'The sensor';
        $local = $lastContact?->copy()->timezone(config('app.operational_timezone'));
        // Add the date once it is not today, so "since 16:58" is never read as this afternoon.
        $since = $local?->isSameDay(now(config('app.operational_timezone'))) ? $local->format('H:i') : $local?->format('j M H:i');

        return [[
            'metric' => 'connection',
            'value' => $lastContact?->toIso8601String(),
            'threshold' => null,
            'message' => $lastContact
                ? sprintf('%s has not reported since %s.', $code, $since)
                : sprintf('%s has not reported yet.', $code),
        ]];
    }

    /** @return array<int, array<string, mixed>> */
    private function alertEvidence(AlertEvent $alert): array
    {
        $reading = $alert->triggerReading;
        if (! $reading) {
            return [];
        }

        $thresholds = $alert->threshold_snapshot ?? [];
        $evidence = [];
        if ($reading->flame_detected) {
            $evidence[] = ['metric' => 'flame', 'value' => true, 'threshold' => $thresholds['flame_threshold'] ?? true, 'message' => 'Flame detected'];
        }
        if (isset($thresholds['temperature_threshold']) && (float) $reading->temperature >= (float) $thresholds['temperature_threshold']) {
            $evidence[] = [
                'metric' => 'temperature',
                'value' => (float) $reading->temperature,
                'threshold' => (float) $thresholds['temperature_threshold'],
                'message' => sprintf('%.1f C exceeds %.1f C', $reading->temperature, $thresholds['temperature_threshold']),
            ];
        }
        if (isset($thresholds['smoke_threshold']) && (int) $reading->smoke_level >= (int) $thresholds['smoke_threshold']) {
            $evidence[] = [
                'metric' => 'smoke',
                'value' => (int) $reading->smoke_level,
                'threshold' => (int) $thresholds['smoke_threshold'],
                'message' => sprintf('%d exceeds smoke threshold %d', $reading->smoke_level, $thresholds['smoke_threshold']),
            ];
        }

        return $evidence;
    }

    /** @return array{0: array<string, mixed>|null, 1: string} */
    private function exitGuidance(Collection $zones, ?int $zoneId, bool $hasIncident): array
    {
        if (! $hasIncident) {
            return [null, 'not_required'];
        }

        if (! $zoneId || ! ($incidentZone = $zones->firstWhere('id', $zoneId))) {
            return [null, 'no_incident_zone'];
        }

        $exitZone = $zones->first(fn (FloorPlanZone $zone) => preg_match('/safety|exit/i', $zone->name) === 1);
        if (! $exitZone) {
            return [null, 'not_configured'];
        }

        $from = $this->centroid($incidentZone->polygon);
        $to = $this->centroid($exitZone->polygon);
        if (! $from || ! $to) {
            return [null, 'not_configured'];
        }

        return [[
            'label' => 'Configured exit guidance',
            'from' => $from,
            'to' => $to,
            'exit_zone_id' => $exitZone->id,
        ], 'available'];
    }

    /** @return array{x: float, y: float}|null */
    private function centroid(?array $polygon): ?array
    {
        $points = collect($polygon)->filter(fn ($point) => is_array($point)
            && count($point) === 2
            && is_numeric($point[0])
            && is_numeric($point[1]));
        if ($points->isEmpty()) {
            return null;
        }

        return [
            'x' => round((float) $points->avg(fn ($point) => (float) $point[0]), 6),
            'y' => round((float) $points->avg(fn ($point) => (float) $point[1]), 6),
        ];
    }

    private function updatedAt(Collection $nodes, ?AlertEvent $alert): ?string
    {
        $timestamps = $nodes->map(fn (SensorNode $node) => $node->latestReading?->recorded_at)
            ->push($alert?->resolved_at)
            ->push($alert?->triggered_at)
            ->filter()
            ->sortDesc();

        return $timestamps->first()?->toIso8601String();
    }
}
