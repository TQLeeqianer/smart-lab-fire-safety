<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\SensorReading;
use App\Models\User;
use Carbon\CarbonInterval;
use Dompdf\Dompdf;
use Illuminate\Support\Carbon;

/**
 * A one-file record of a single alert for the safety officer's files or a BOMBA visit: what happened, the readings,
 * who did what and when, what was in the room and how to fight a fire there. Built from the alert detail's briefing,
 * so the PDF and the screen always agree.
 */
class IncidentReport
{
    /** Readings shown from this long before the alert. */
    public const BEFORE_SECONDS = 60;

    /** Readings shown up to this long after the alert, or until it was closed if that came first. */
    public const AFTER_SECONDS = 600;

    /** The readings table and chart keep at most this many rows so the report stays on a couple of pages. */
    public const MAX_SAMPLES = 16;

    public function __construct(private readonly AlertBriefing $briefing) {}

    /** @return array<string, mixed> */
    public function for(AlertEvent $alert, ?User $user): array
    {
        $briefing = $this->briefing->for($alert, $user);
        $samples = $this->samples($alert);

        return [
            'alert' => $alert,
            'reference' => 'AL-'.str_pad((string) $alert->id, 4, '0', STR_PAD_LEFT),
            'briefing' => $briefing,
            'practice' => $alert->source === 'simulation',
            'outcome' => $this->outcome($alert),
            'responseTimes' => $this->responseTimes($alert, $briefing['steps']),
            'samples' => $samples,
            'peaks' => $samples === [] ? null : [
                'temperature' => max(array_column($samples, 'temperature')),
                'smoke' => max(array_column($samples, 'smoke')),
                'flame' => in_array(true, array_column($samples, 'flame'), true),
            ],
            'hotWork' => app(HotWorkService::class)->forAlert($alert),
            'rollCall' => $alert->rollCall()->with(['musterPoint', 'checkIns' => fn ($query) => $query->orderByDesc('needs_help')->orderBy('checked_in_at')])->first(),
            'generatedAt' => now(),
            'generatedBy' => $user?->full_name ?: $user?->name,
        ];
    }

    public function pdf(AlertEvent $alert, ?User $user): string
    {
        $dompdf = new Dompdf;
        $dompdf->loadHtml(view('pdf.incident-report', $this->for($alert, $user))->render());
        $dompdf->setPaper('A4');
        $dompdf->render();

        return $dompdf->output();
    }

    public static function filename(AlertEvent $alert): string
    {
        return 'incident-AL-'.str_pad((string) $alert->id, 4, '0', STR_PAD_LEFT).'-'.$alert->triggered_at->local()->format('Y-m-d').'.pdf';
    }

    private function outcome(AlertEvent $alert): string
    {
        return match (true) {
            $alert->alert_status === 'New' => 'Open: nobody has responded yet',
            $alert->alert_status === 'Acknowledged' => 'Open: someone is responding',
            $alert->resolution_type === 'False Alarm' => 'Closed as a false alarm',
            $alert->resolution_type === 'Escalated' => 'Warning that became an alert',
            $alert->resolution_type === 'Cleared' => 'Warning that went back to normal by itself',
            default => 'Resolved',
        };
    }

    /**
     * How long each stage took from the moment the sensor raised the alert.
     *
     * @param  list<array{key: string, label: string, at: ?Carbon, done: bool}>  $steps
     * @return list<array{label: string, at: ?Carbon, after: ?string}>
     */
    private function responseTimes(AlertEvent $alert, array $steps): array
    {
        return collect($steps)->reject(fn (array $step): bool => $step['key'] === 'detected')->map(fn (array $step): array => [
            'label' => $step['label'],
            'at' => $step['at'],
            'after' => $step['at'] ? self::duration($alert->triggered_at, $step['at']) : null,
        ])->values()->all();
    }

    public static function duration(Carbon $from, Carbon $to): string
    {
        $seconds = max(0, (int) round($from->diffInSeconds($to, true)));

        return $seconds < 60 ? $seconds.' s' : CarbonInterval::seconds($seconds)->cascade()->forHumans(['short' => true, 'parts' => 2]);
    }

    /**
     * The sensor's readings around the alert, evenly thinned out to MAX_SAMPLES.
     *
     * @return list<array{at: Carbon, temperature: float, smoke: int, flame: bool, trigger: bool}>
     */
    private function samples(AlertEvent $alert): array
    {
        $end = collect([$alert->triggered_at->copy()->addSeconds(self::AFTER_SECONDS), $alert->resolved_at, now()])->filter()->min();
        $readings = SensorReading::query()
            ->where('node_id', $alert->node_id)
            ->whereBetween('recorded_at', [$alert->triggered_at->copy()->subSeconds(self::BEFORE_SECONDS), $end])
            ->orderBy('recorded_at')->orderBy('id')
            ->get();
        if ($readings->count() > self::MAX_SAMPLES) {
            $step = ($readings->count() - 1) / (self::MAX_SAMPLES - 1);
            $keep = collect(range(0, self::MAX_SAMPLES - 1))->map(fn (int $i): int => (int) round($i * $step));
            // Always keep the reading that raised the alert.
            $trigger = $readings->search(fn (SensorReading $reading): bool => $reading->id === $alert->sensor_reading_id);
            if ($trigger !== false && ! $keep->contains($trigger)) {
                $keep = $keep->sortBy(fn (int $i): int => abs($i - $trigger))->slice(1)->push($trigger)->sort()->values();
            }
            $readings = $keep->unique()->map(fn (int $i) => $readings[$i])->values();
        }

        return $readings->map(fn (SensorReading $reading): array => [
            'at' => $reading->recorded_at,
            'temperature' => (float) $reading->temperature,
            'smoke' => (int) $reading->smoke_level,
            'flame' => (bool) $reading->flame_detected,
            'trigger' => $reading->id === $alert->sensor_reading_id,
        ])->all();
    }
}
