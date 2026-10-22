<?php

namespace App\Services;

use App\Models\SensorHealthEvent;
use App\Models\SensorHeartbeat;
use App\Models\SensorNode;
use Illuminate\Support\Collection;

/**
 * Which sensors are likely to drop offline soon, from the heartbeats they already send: a battery running down,
 * a weak Wi-Fi signal, check-ins that do not arrive, and how often the sensor dropped out this week. A guide for
 * maintenance, worked out with simple trends rather than a trained model.
 */
class SensorFailureForecast
{
    /** Below this the ESP32 browns out and stops reporting. */
    public const BATTERY_EMPTY = 10;

    /** How far back the battery trend looks. */
    public const BATTERY_WINDOW_HOURS = 6;

    /** How far back missed check-ins are counted. */
    public const CHECK_IN_WINDOW_MINUTES = 10;

    public function __construct(private readonly SensorPolicyService $policy, private readonly SensorHealthService $health) {}

    /**
     * Sensors with something to watch, most at risk first. Sensors that are already offline or switched off are left
     * out: they need fixing, not forecasting.
     *
     * @return Collection<int, array{node: SensorNode, risk: string, reasons: list<array{risk: string, text: string, advice: string}>, battery: ?int, rssi: ?int}>
     */
    public function atRisk(): Collection
    {
        return SensorNode::query()->with(['area', 'latestReading'])->where('node_status', '!=', 'Inactive')->orderBy('node_code')->get()
            ->filter(fn (SensorNode $node) => $this->health->status($node) === 'Online')
            ->map(fn (SensorNode $node) => $this->forNode($node))
            ->filter(fn (array $forecast) => $forecast['risk'] !== 'ok')
            ->sortBy(fn (array $forecast) => $forecast['risk'] === 'high' ? 0 : 1)
            ->values();
    }

    /** @return array{node: SensorNode, risk: string, reasons: list<array{risk: string, text: string, advice: string}>, battery: ?int, rssi: ?int} */
    public function forNode(SensorNode $node): array
    {
        $heartbeats = SensorHeartbeat::query()->where('node_id', $node->id)
            ->where('reported_at', '>=', now()->subHours(self::BATTERY_WINDOW_HOURS))
            ->orderBy('reported_at')->get(['battery_percentage', 'wifi_rssi', 'reported_at']);
        $latest = $heartbeats->last();
        $reasons = array_values(array_filter([
            $this->battery($heartbeats),
            $this->wifi($heartbeats),
            $this->missedCheckIns($heartbeats),
            $this->drops($node),
        ]));
        $risk = collect($reasons)->contains('risk', 'high') ? 'high' : ($reasons === [] ? 'ok' : 'medium');

        return [
            'node' => $node,
            'risk' => $risk,
            'reasons' => collect($reasons)->sortBy(fn (array $reason) => $reason['risk'] === 'high' ? 0 : 1)->values()->all(),
            'battery' => $latest?->battery_percentage !== null ? (int) $latest->battery_percentage : null,
            'rssi' => $latest?->wifi_rssi !== null ? (int) $latest->wifi_rssi : null,
        ];
    }

    /**
     * Least-squares slope of battery against time, in percent per hour, or null without enough points.
     *
     * @param  Collection<int, SensorHeartbeat>  $heartbeats
     */
    public static function batteryTrend(Collection $heartbeats): ?float
    {
        $points = $heartbeats->filter(fn ($beat) => $beat->battery_percentage !== null)->values();
        if ($points->count() < 3 || $points->first()->reported_at->diffInSeconds($points->last()->reported_at) < 60) {
            return null;
        }
        $start = $points->first()->reported_at;
        $xs = $points->map(fn ($beat) => $start->diffInSeconds($beat->reported_at) / 3600);
        $ys = $points->map(fn ($beat) => (float) $beat->battery_percentage);
        $meanX = $xs->avg();
        $meanY = $ys->avg();
        $spread = $xs->sum(fn (float $x) => ($x - $meanX) ** 2);

        return $spread > 0 ? $xs->keys()->sum(fn (int $i) => ($xs[$i] - $meanX) * ($ys[$i] - $meanY)) / $spread : null;
    }

    /** @return ?array{risk: string, text: string, advice: string} */
    private function battery(Collection $heartbeats): ?array
    {
        $level = $heartbeats->last()?->battery_percentage;
        if ($level === null) {
            return null;
        }
        $slope = self::batteryTrend($heartbeats);
        $hoursLeft = $slope !== null && $slope < -0.05 ? max(0, ($level - self::BATTERY_EMPTY) / -$slope) : null;
        $advice = 'Charge or replace the battery.';
        if ($level <= self::BATTERY_EMPTY || ($hoursLeft !== null && $hoursLeft <= 6)) {
            return ['risk' => 'high', 'text' => $hoursLeft !== null ? sprintf('Battery %d%%, falling about %s: likely to stop %s', $level, self::rate(-$slope), self::inHours($hoursLeft)) : sprintf('Battery almost empty (%d%%)', $level), 'advice' => $advice];
        }
        if ($level <= 25 || ($hoursLeft !== null && $hoursLeft <= 48)) {
            return ['risk' => 'medium', 'text' => $hoursLeft !== null ? sprintf('Battery %d%%, falling about %s: likely to stop %s', $level, self::rate(-$slope), self::inHours($hoursLeft)) : sprintf('Battery low (%d%%)', $level), 'advice' => $advice];
        }

        return null;
    }

    /** @return ?array{risk: string, text: string, advice: string} */
    private function wifi(Collection $heartbeats): ?array
    {
        $recent = $heartbeats->filter(fn ($beat) => $beat->wifi_rssi !== null)->take(-10);
        if ($recent->isEmpty()) {
            return null;
        }
        $signal = (int) round($recent->avg('wifi_rssi'));
        $advice = 'Move the sensor or the Wi-Fi router closer together, or add a repeater.';

        return match (true) {
            $signal <= -85 => ['risk' => 'high', 'text' => "Wi-Fi signal very weak ({$signal} dBm): readings may stop getting through", 'advice' => $advice],
            $signal <= -75 => ['risk' => 'medium', 'text' => "Wi-Fi signal weak ({$signal} dBm)", 'advice' => $advice],
            default => null,
        };
    }

    /** @return ?array{risk: string, text: string, advice: string} */
    private function missedCheckIns(Collection $heartbeats): ?array
    {
        $every = $this->policy->cadence()['heartbeat_seconds'];
        $windowStart = now()->subMinutes(self::CHECK_IN_WINDOW_MINUTES);
        $recent = $heartbeats->filter(fn ($beat) => $beat->reported_at->gte($windowStart));
        $first = $recent->first()?->reported_at;
        // Too new to judge: wait for a couple of minutes of heartbeats.
        if (! $first || $first->diffInSeconds(now()) < 120) {
            return null;
        }
        $expected = (int) floor($first->diffInSeconds(now()) / $every) + 1;
        $missed = max(0, $expected - $recent->count());
        $rate = $missed / $expected;
        $text = sprintf('Missed %d of %d check-ins in the last %d minutes', $missed, $expected, self::CHECK_IN_WINDOW_MINUTES);
        $advice = 'Check the power supply and the Wi-Fi connection.';

        return match (true) {
            $rate >= 0.5 => ['risk' => 'high', 'text' => $text, 'advice' => $advice],
            $rate >= 0.2 => ['risk' => 'medium', 'text' => $text, 'advice' => $advice],
            default => null,
        };
    }

    /** @return ?array{risk: string, text: string, advice: string} */
    private function drops(SensorNode $node): ?array
    {
        $drops = SensorHealthEvent::query()->where('node_id', $node->id)->where('to_status', 'Offline')->where('observed_at', '>=', now()->subDays(7))->count();

        return $drops >= 2 ? ['risk' => $drops >= 5 ? 'high' : 'medium', 'text' => "Dropped offline {$drops} times in the past week", 'advice' => 'Check the wiring, power and Wi-Fi where the sensor is mounted.'] : null;
    }

    private static function number(float $value): string
    {
        return $value >= 10 ? (string) (int) round($value) : rtrim(rtrim(number_format($value, 1), '0'), '.');
    }

    /** A fast drain reads better per minute, a slow one per hour. */
    private static function rate(float $perHour): string
    {
        return $perHour >= 60 ? self::number($perHour / 60).'% a minute' : self::number($perHour).'% an hour';
    }

    private static function inHours(float $hours): string
    {
        return match (true) {
            $hours < 1 => 'within the hour',
            $hours < 48 => 'in about '.(int) round($hours).' '.str('hour')->plural((int) round($hours)),
            default => 'in about '.(int) round($hours / 24).' days',
        };
    }
}
