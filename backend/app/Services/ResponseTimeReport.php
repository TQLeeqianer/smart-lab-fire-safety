<?php

namespace App\Services;

use App\Models\AlertEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * How long each step took from the sensor's reading to people acting on the alert: reaching the server, showing on
 * the web and in the app, the Telegram message, someone responding and the alert being closed. Demo and drill alerts
 * and sensor offline alerts are left out, like the rest of Reports.
 */
class ResponseTimeReport
{
    public const RECENT = 10;

    /** @var array<string, array{0: string, 1: string}> */
    public const STAGES = [
        'upload' => ['Reached the server', 'From the sensor taking the reading to the server saving it'],
        'web' => ['Shown on the web', 'First time the alert appeared on anyone\'s web page'],
        'app' => ['Shown in the mobile app', 'First time the alert reached anyone\'s app'],
        'telegram' => ['Telegram sent', 'First Telegram message sent for the alert'],
        'responding' => ['Someone responding', 'First person to press I\'m responding'],
        'closed' => ['Closed by a person', 'Someone closed the alert with a note'],
    ];

    /** @return array{total: int, stages: list<array<string, mixed>>, recent: list<array<string, mixed>>} */
    public function summarize(?string $startDate, ?string $endDate, ?int $nodeId = null): array
    {
        $rows = $this->rows($startDate, $endDate, $nodeId);

        return [
            'total' => $rows->count(),
            'stages' => collect(self::STAGES)->map(function (array $stage, string $key) use ($rows): array {
                $seconds = $rows->pluck("seconds.{$key}")->filter(fn ($value) => $value !== null)->values();

                return [
                    'key' => $key,
                    'label' => $stage[0],
                    'hint' => $stage[1],
                    'measured' => $seconds->count(),
                    'median' => AlertAnalytics::percentile($seconds, 50),
                    'fastest' => $seconds->min(),
                    'slowest' => $seconds->max(),
                ];
            })->values()->all(),
            'recent' => $rows->take(self::RECENT)->all(),
        ];
    }

    /**
     * One row per alert, newest first, with the seconds each stage took (null when it has not happened or was not
     * recorded). Every stage counts from the moment the sensor took the reading, except "Reached the server", which
     * is the upload alone.
     *
     * @return Collection<int, array{alert: AlertEvent, seconds: array<string, ?int>}>
     */
    public function rows(?string $startDate, ?string $endDate, ?int $nodeId = null): Collection
    {
        return AlertEvent::query()->fromDevices()
            ->with(['sensorNode.area', 'triggerReading', 'receipts', 'notifications', 'acknowledgements'])
            ->where('alert_type', '!=', 'Sensor Offline')
            ->when($nodeId, fn ($query, $id) => $query->where('node_id', $id))
            ->triggeredBetweenOperationalDates($startDate, $endDate)
            ->orderByDesc('triggered_at')->orderByDesc('id')
            ->get()
            ->map(fn (AlertEvent $alert): array => ['alert' => $alert, 'seconds' => $this->seconds($alert)]);
    }

    /** @return array<string, ?int> */
    private function seconds(AlertEvent $alert): array
    {
        $since = fn (?Carbon $at): ?int => $at ? self::gap($alert->triggered_at, $at) : null;
        $reading = $alert->triggerReading;
        $shown = fn (array $channels): ?Carbon => self::earliest($alert->receipts->whereIn('channel', $channels)
            ->map(fn ($receipt) => $receipt->delivered_at ?? $receipt->opened_at));

        return [
            'upload' => $reading?->recorded_at && $reading->received_at ? self::gap($reading->recorded_at, $reading->received_at) : null,
            'web' => $since($shown([AlertDelivery::WEB])),
            'app' => $since($shown([AlertDelivery::APP, 'push'])),
            'telegram' => $since(self::earliest($alert->notifications->where('message_status', 'sent')->pluck('sent_at'))),
            'responding' => $since(self::earliest($alert->acknowledgements->pluck('acknowledged_at'))),
            'closed' => $alert->resolved_by !== null ? $since($alert->resolved_at) : null,
        ];
    }

    private static function earliest(Collection $moments): ?Carbon
    {
        return $moments->filter()->map(fn ($at) => Carbon::parse($at))->sortBy(fn (Carbon $at) => $at->getTimestamp())->first();
    }

    /** Whole seconds from one moment to a later one; a later step can never come before the reading. */
    private static function gap(Carbon $from, Carbon $to): int
    {
        return max(0, (int) round($from->diffInSeconds($to, false)));
    }

    public static function format(?int $seconds): string
    {
        return match (true) {
            $seconds === null => '--',
            $seconds === 0 => 'under 1 s',
            default => EarlyWarningImpact::duration($seconds),
        };
    }
}
