<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\Asset;
use Illuminate\Database\Eloquent\Builder;

/**
 * How much the early warnings (rapid temperature rise, rising smoke) helped: how many fire alerts had one first,
 * how much earlier it came, how many settled before they became an alarm, and what equipment was in those rooms.
 * Demo and drill alerts are left out, like everywhere else in reporting.
 */
class EarlyWarningImpact
{
    /** Alerts that are not about fire: warnings themselves and sensors going quiet. */
    private const NOT_FIRE = [...HazardEvaluationService::PRE_ALARM_TYPES, 'Sensor Offline'];

    /**
     * @return array{fireAlerts: int, warnedAlerts: int, averageLeadSeconds: ?int, longestLeadSeconds: ?int, settledWarnings: int, equipmentCount: int, equipmentValue: float}
     */
    public function summarize(?string $startDate, ?string $endDate, ?int $nodeId = null): array
    {
        $alerts = fn (): Builder => AlertEvent::query()->fromDevices()
            ->when($nodeId, fn (Builder $query, int $nodeId) => $query->where('node_id', $nodeId))
            ->triggeredBetweenOperationalDates($startDate, $endDate);

        $fireAlerts = $alerts()->whereNotIn('alert_type', self::NOT_FIRE)->with('assetSnapshots')->get();
        $warned = $fireAlerts->filter(fn (AlertEvent $alert): bool => isset($alert->threshold_snapshot['pre_alarm']['lead_seconds']));
        $leads = $warned->map(fn (AlertEvent $alert): int => (int) $alert->threshold_snapshot['pre_alarm']['lead_seconds']);
        $settled = $alerts()->whereIn('alert_type', HazardEvaluationService::PRE_ALARM_TYPES)->where('resolution_type', 'Cleared')->get(['id', 'node_id']);

        // Equipment counted once each: what was recorded with a warned alert, plus what sits in rooms where a warning settled.
        $equipment = $warned->flatMap(fn (AlertEvent $alert) => $alert->assetSnapshots)
            ->mapWithKeys(fn ($snapshot): array => [$snapshot->asset_id ?? 'snapshot-'.$snapshot->id => (float) $snapshot->estimated_value]);
        Asset::query()->whereIn('node_id', $settled->pluck('node_id')->unique())->get(['id', 'estimated_value'])
            ->each(function (Asset $asset) use ($equipment): void {
                $equipment->put($asset->id, (float) $asset->estimated_value);
            });

        return [
            'fireAlerts' => $fireAlerts->count(),
            'warnedAlerts' => $warned->count(),
            'averageLeadSeconds' => $leads->isEmpty() ? null : (int) round($leads->avg()),
            'longestLeadSeconds' => $leads->max(),
            'settledWarnings' => $settled->count(),
            'equipmentCount' => $equipment->count(),
            'equipmentValue' => round($equipment->sum(), 2),
        ];
    }

    /** "1 min 25 s" style, short enough for a stat tile. */
    public static function duration(?int $seconds): string
    {
        if ($seconds === null) {
            return '--';
        }

        return $seconds >= 60 ? sprintf('%d min %d s', intdiv($seconds, 60), $seconds % 60) : $seconds.' s';
    }
}
