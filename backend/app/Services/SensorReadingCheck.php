<?php

namespace App\Services;

use App\Models\SensorNode;
use App\Models\SensorReading;
use Carbon\CarbonInterval;
use Illuminate\Support\Collection;

/**
 * Readings that a working sensor would not send: a value stuck for hours, values the room or the sensor cannot
 * produce, readings that jump up and straight back down, and a flame sensor that never turns off. Each one points at a
 * fault (a frozen board, a loose wire, sunlight on the flame sensor) that can hide a real fire or cause false alarms.
 * Only readings from the board count; demo readings are left out.
 */
class SensorReadingCheck
{
    /** How far back readings are looked at. */
    public const WINDOW_HOURS = 6;

    /** A value unchanged for this long is stuck: a DHT22 or MQ-2 always moves a little. */
    public const STUCK_MINUTES = 120;

    /** Readings needed before a sensor is judged. */
    private const MIN_READINGS = 10;

    /** Up-and-straight-back-down moves in the window that make a sensor jumpy. */
    private const JUMPS = 3;

    /** The DHT22 measures up to 80 °C; a lab in Malaysia is never below freezing. */
    private const TEMPERATURE_RANGE = [0, 80];

    /**
     * Sensors with readings that look wrong, worst first.
     *
     * @return Collection<int, array{node: SensorNode, risk: string, problems: list<array{risk: string, text: string, advice: string}>}>
     */
    public function problems(): Collection
    {
        return SensorNode::query()->with('area')->where('node_status', '!=', 'Inactive')->orderBy('node_code')->get()
            ->map(fn (SensorNode $node) => ['node' => $node, 'problems' => $this->forNode($node)])
            ->filter(fn (array $item) => $item['problems'] !== [])
            ->map(fn (array $item) => $item + ['risk' => collect($item['problems'])->contains('risk', 'high') ? 'high' : 'medium'])
            ->sortBy(fn (array $item) => $item['risk'] === 'high' ? 0 : 1)
            ->values();
    }

    /**
     * Sensors with too few readings in the window to check at all. They are not "fine": nothing can be said about them.
     *
     * @return Collection<int, SensorNode>
     */
    public function unchecked(): Collection
    {
        return SensorNode::query()->where('node_status', '!=', 'Inactive')->orderBy('node_code')->get()
            ->filter(fn (SensorNode $node) => SensorReading::query()->fromDevices()->where('node_id', $node->id)
                ->where('recorded_at', '>=', now()->subHours(self::WINDOW_HOURS))->count() < self::MIN_READINGS)
            ->values();
    }

    /** @return list<array{risk: string, text: string, advice: string}> */
    public function forNode(SensorNode $node): array
    {
        $readings = SensorReading::query()->fromDevices()->where('node_id', $node->id)
            ->where('recorded_at', '>=', now()->subHours(self::WINDOW_HOURS))
            ->orderBy('recorded_at')->orderBy('id')
            ->get(['temperature', 'humidity', 'smoke_level', 'flame_detected', 'recorded_at']);
        if ($readings->count() < self::MIN_READINGS) {
            return [];
        }

        $problems = array_values(array_filter([
            $this->stuck($readings, 'smoke_level', 'Smoke', fn ($value) => (string) (int) $value, 'high',
                'The smoke sensor may be disconnected or frozen, so smoke from a fire would not be noticed. Restart the board; if the number still does not move, check the MQ-2 wiring.'),
            $this->stuck($readings, 'temperature', 'Temperature', fn ($value) => sprintf('%.1f °C', $value), 'high',
                'The temperature sensor may be frozen, so heat from a fire would not be noticed. Restart the board; if it stays the same, check the DHT22 wiring or replace it.'),
            $this->stuck($readings, 'humidity', 'Humidity', fn ($value) => sprintf('%.0f%%', $value), 'medium',
                'The DHT22 may be frozen. Restart the board; if it stays the same, replace the sensor.'),
            $this->impossible($readings),
            $this->jumpy($readings, 'temperature', 8, 'Temperature', '°C'),
            $this->jumpy($readings, 'smoke_level', 600, 'Smoke', ''),
            $this->flameAlwaysOn($readings, $node),
        ]));

        return collect($problems)->sortBy(fn (array $problem) => $problem['risk'] === 'high' ? 0 : 1)->values()->all();
    }

    /** @return ?array{risk: string, text: string, advice: string} */
    private function stuck(Collection $readings, string $field, string $label, callable $format, string $risk, string $advice): ?array
    {
        // Count back from the latest reading while the value stays exactly the same.
        $latest = $readings->last();
        $since = $latest->recorded_at;
        $count = 0;
        foreach ($readings->reverse() as $reading) {
            if ((string) $reading->{$field} !== (string) $latest->{$field}) {
                break;
            }
            $since = $reading->recorded_at;
            $count++;
        }
        $minutes = (int) $since->diffInMinutes($latest->recorded_at);
        if ($minutes < self::STUCK_MINUTES || $count < self::MIN_READINGS) {
            return null;
        }

        return ['risk' => $risk, 'text' => sprintf('%s has read exactly %s for %s (%d readings in a row)', $label, $format($latest->{$field}), self::duration($minutes), $count), 'advice' => $advice];
    }

    /** @return ?array{risk: string, text: string, advice: string} */
    private function impossible(Collection $readings): ?array
    {
        [$low, $high] = self::TEMPERATURE_RANGE;
        // Above 80 °C with no smoke and no flame is the sensor, not a fire.
        $bad = $readings->filter(fn (SensorReading $reading) => (float) $reading->temperature < $low
            || ((float) $reading->temperature > $high && ! $reading->flame_detected && (int) $reading->smoke_level < 1000)
            || (float) $reading->humidity <= 1);
        if ($bad->isEmpty()) {
            return null;
        }
        $last = $bad->last();
        $value = (float) $last->humidity <= 1 && (float) $last->temperature >= $low && (float) $last->temperature <= $high
            ? sprintf('humidity %.0f%%', $last->humidity)
            : sprintf('%.1f °C', $last->temperature);

        return [
            'risk' => $bad->count() >= 3 ? 'high' : 'medium',
            'text' => sprintf('%d %s that cannot be right for a lab, the latest %s: %s', $bad->count(), str('reading')->plural($bad->count()), $last->recorded_at->diffForHumans(), $value),
            'advice' => 'Usually a loose or broken wire to the DHT22, or a failing sensor. Check the connections; replace the sensor if it keeps happening.',
        ];
    }

    /** @return ?array{risk: string, text: string, advice: string} */
    private function jumpy(Collection $readings, string $field, float $step, string $label, string $unit): ?array
    {
        // A jump is a reading far from both its neighbours, which sit close to each other: up and straight back down.
        $values = $readings->pluck($field)->map(fn ($value) => (float) $value)->values();
        $jumps = 0;
        $biggest = 0.0;
        for ($i = 1; $i < $values->count() - 1; $i++) {
            $out = $values[$i] - $values[$i - 1];
            $back = $values[$i + 1] - $values[$i];
            if (abs($out) >= $step && abs($back) >= $step && ($out > 0) !== ($back > 0) && abs($values[$i + 1] - $values[$i - 1]) < $step / 2) {
                $jumps++;
                $biggest = max($biggest, abs($out));
            }
        }
        if ($jumps < self::JUMPS) {
            return null;
        }

        return [
            'risk' => 'medium',
            'text' => sprintf('%s jumped by up to %s%s and straight back %d times in the last %d hours', $label, $unit === '' ? (string) (int) $biggest : rtrim(rtrim(number_format($biggest, 1), '0'), '.'), $unit === '' ? '' : ' '.$unit, $jumps, self::WINDOW_HOURS),
            'advice' => 'A loose wire or electrical noise. Check the connections, and keep the sensor cable away from mains power and motors. This can set off false alarms.',
        ];
    }

    /** @return ?array{risk: string, text: string, advice: string} */
    private function flameAlwaysOn(Collection $readings, SensorNode $node): ?array
    {
        $latest = $readings->last();
        if (! $latest->flame_detected) {
            return null;
        }
        $run = $readings->reverse()->takeWhile(fn (SensorReading $reading) => $reading->flame_detected);
        $minutes = (int) $run->last()->recorded_at->diffInMinutes($latest->recorded_at);
        $calm = $run->every(fn (SensorReading $reading) => (float) $reading->temperature < (float) $node->temperature_threshold && (int) $reading->smoke_level < (int) $node->smoke_threshold);
        if ($minutes < 30 || ! $calm) {
            return null;
        }

        return [
            'risk' => 'high',
            'text' => sprintf('The flame sensor has seen a flame non-stop for %s with no heat or smoke', self::duration($minutes)),
            'advice' => 'Sunlight, a heat lamp or a strong light may be shining on it. Turn it away or shade it, then turn the sensitivity screw down a little.',
        ];
    }

    private static function duration(int $minutes): string
    {
        return CarbonInterval::minutes($minutes)->cascade()->forHumans(['parts' => 2, 'join' => ' and ']);
    }
}
