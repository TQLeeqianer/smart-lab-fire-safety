<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Turns a sensor's readings into the shapes of a small SVG line chart: the line (broken where the sensor went
 * quiet), the alarm level, grid labels and markers. Coordinates use a fixed 1000 x 240 view box.
 */
class SensorHistoryChart
{
    public const WIDTH = 1000;

    public const HEIGHT = 240;

    private const LEFT = 52;

    private const RIGHT = 12;

    private const TOP = 14;

    private const BOTTOM = 30;

    /**
     * Groups readings into at most $buckets time slots, keeping each slot's highest values so short peaks stay visible.
     *
     * @param  Collection<int, object>  $readings  with recorded_at, temperature, smoke_level, flame_detected
     * @return Collection<int, array{at: Carbon, temperature: float, smoke: int, flame: bool}>
     */
    public static function bucket(Collection $readings, Carbon $from, Carbon $to, int $buckets = 360): Collection
    {
        $size = max(1, $from->diffInSeconds($to) / $buckets);

        return $readings
            ->groupBy(fn ($reading) => (int) floor($from->diffInSeconds($reading->recorded_at) / $size))
            ->map(fn (Collection $group, int $slot) => [
                'at' => $from->copy()->addSeconds((int) round(($slot + 0.5) * $size)),
                'temperature' => (float) $group->max('temperature'),
                'smoke' => (int) $group->max('smoke_level'),
                'flame' => $group->contains(fn ($reading) => (bool) $reading->flame_detected),
            ])
            ->sortBy(fn (array $point) => $point['at']->getTimestamp())
            ->values();
    }

    /**
     * @param  Collection<int, array{at: Carbon, temperature: float, smoke: int, flame: bool}>  $points
     * @param  list<array{at: Carbon, label: string, tone: string}>  $markers
     * @param  ?float  $trial  a second level to compare with the alarm level, drawn when given
     * @return array<string, mixed>
     */
    public static function build(Collection $points, string $key, float $limit, Carbon $from, Carbon $to, array $markers, string $unit, int $gapSeconds, ?float $trial = null): array
    {
        $values = $points->pluck($key);
        $limitForScale = max($limit, $trial ?? $limit);
        // Round the scale so the four grid steps land on tidy numbers (5 C or 50 smoke apart at least).
        [$low, $high] = $key === 'temperature'
            ? [min(($values->min() ?? $limit) - 3, min($limit, $trial ?? $limit) - 3, 20.0), max($values->max() ?? 0, $limitForScale) + 3]
            : [0.0, max($values->max() ?? 0, $limitForScale) * 1.1];
        $unitStep = $key === 'temperature' ? 5 : 50;
        $step = ceil(($high - $low) / 4 / $unitStep) * $unitStep;
        $low = floor($low / $unitStep) * $unitStep;
        $high = $low + $step * 4;
        if ($high < max($values->max() ?? 0, $limitForScale)) {
            $high += $step;
        }
        $span = max($from->diffInSeconds($to), 1);
        $x = fn (Carbon $at) => round(self::LEFT + ($from->diffInSeconds($at) / $span) * (self::WIDTH - self::LEFT - self::RIGHT), 1);
        $y = fn (float $value) => round(self::TOP + (1 - ($value - $low) / max($high - $low, 1)) * (self::HEIGHT - self::TOP - self::BOTTOM), 1);

        $path = '';
        $previous = null;
        foreach ($points as $point) {
            $command = $previous && $previous->diffInSeconds($point['at']) <= $gapSeconds ? 'L' : 'M';
            $path .= $command.$x($point['at']).','.$y((float) $point[$key]).' ';
            $previous = $point['at'];
        }

        $slot = (self::WIDTH - self::LEFT - self::RIGHT) / max($points->count(), 1);
        $long = $span > 2 * 86400;

        return [
            'path' => trim($path),
            'limit' => ['y' => $y($limit), 'label' => self::format($limit, $unit)],
            'trial' => $trial === null ? null : ['y' => $y($trial), 'label' => self::format($trial, $unit)],
            'grid' => collect(range(0, (int) round(($high - $low) / $step)))->map(fn (int $index) => $low + $step * $index)
                ->map(fn (float $value) => ['y' => $y($value), 'label' => self::format($value, $unit)])->all(),
            'ticks' => collect(range(0, 4))->map(fn (int $step) => $from->copy()->addSeconds((int) round($span * $step / 4)))
                ->map(fn (Carbon $at) => ['x' => $x($at), 'label' => $at->local()->format($long ? 'd M' : 'H:i')])->all(),
            'markers' => collect($markers)->filter(fn (array $marker) => $marker['at']->between($from, $to))
                ->map(fn (array $marker) => ['x' => $x($marker['at']), ...$marker])->values()->all(),
            'flames' => $points->filter(fn (array $point) => $point['flame'])
                ->map(fn (array $point) => ['x' => round($x($point['at']) - $slot / 2, 1), 'width' => round(max($slot, 2), 1)])->values()->all(),
            'hover' => $points->map(fn (array $point) => [
                'x' => round($x($point['at']) - $slot / 2, 1),
                'width' => round(max($slot, 2), 1),
                'label' => $point['at']->local()->format($long ? 'd M H:i' : 'H:i:s').' · '.self::format((float) $point[$key], $unit).($point['flame'] ? ' · flame' : ''),
            ])->all(),
            'top' => self::TOP,
            'bottom' => self::HEIGHT - self::BOTTOM,
            'left' => self::LEFT,
            'right' => self::WIDTH - self::RIGHT,
        ];
    }

    private static function format(float $value, string $unit): string
    {
        return $unit === '°C' ? rtrim(rtrim(number_format($value, 1), '0'), '.').' °C' : number_format($value);
    }
}
