<?php

namespace App\Services;

use App\Models\SensorNode;
use App\Models\SensorReading;
use GdImage;
use Illuminate\Support\Collection;

/**
 * A picture of one sensor's readings for a Telegram reply: the latest values, then temperature and smoke over the hour
 * before the latest reading, with their alert levels. Drawn by code from the database, never by the AI. It says when
 * the sensor is offline or over a level, and never that a room is safe.
 */
final class ReadingsPicture
{
    public const MINUTES = 60;

    /** A longer silence than this is a gap in the line, not a straight line across it. */
    private const GAP_SECONDS = 120;

    private const WIDTH = 1200;

    private const HEIGHT = 1080;

    /** Drawn at twice the size and scaled down, because GD has no smooth thick lines. */
    private const SCALE = 2;

    private const COLOURS = [
        'page' => 0xF5F5F7, 'card' => 0xFFFFFF, 'ink' => 0x1D1D1F, 'soft' => 0x6E6E73, 'grid' => 0xE5E5EA,
        'line' => 0x1F4E8C, 'alert' => 0xC9252D, 'alertSoft' => 0xFBE9EA, 'grey' => 0x6E6E73, 'online' => 0x1F4E8C,
    ];

    private GdImage $image;

    public function __construct(private readonly SensorPolicyService $policy) {}

    /** PNG bytes, or null when the sensor has sent nothing yet or this server cannot draw. */
    public function draw(SensorNode $node): ?string
    {
        $latest = $node->latestReading;
        if (! $latest || ! function_exists('imagettftext')) {
            return null;
        }
        $rows = SensorReading::query()->fromDevices()->where('node_id', $node->id)
            ->whereBetween('recorded_at', [$latest->recorded_at->copy()->subMinutes(self::MINUTES), $latest->recorded_at])
            ->orderByDesc('recorded_at')->limit(2000)->get()->reverse()->values();
        $limits = $this->policy->thresholds($node);
        $tempLimit = (float) $limits['temperature_threshold'];
        $smokeLimit = (float) $limits['smoke_threshold'];
        $tempOver = $latest->temperature !== null && (float) $latest->temperature >= $tempLimit;
        $smokeOver = $latest->smoke_level !== null && (float) $latest->smoke_level >= $smokeLimit;
        $flame = (bool) $latest->flame_detected;
        $offline = $node->health_status === 'Offline';
        $zone = config('app.operational_timezone');
        $taken = $latest->recorded_at->copy()->timezone($zone);

        $this->image = imagecreatetruecolor(self::WIDTH * self::SCALE, self::HEIGHT * self::SCALE);
        $this->box(0, 0, self::WIDTH, self::HEIGHT, 'page');

        $this->text(48, 80, $this->fit($this->title($node), 36, 720), 36, 'ink', true);
        $this->text(48, 122, ($offline ? 'Last reading ' : 'Reading at ').$taken->format('H:i:s, j M Y').'  ·  '.$node->node_code, 20, 'soft');
        [$state, $colour] = match (true) {
            $offline => ['Offline, old readings', 'grey'],
            $flame || $tempOver || $smokeOver => ['Alert level reached', 'alert'],
            default => ['Online', 'online'],
        };
        $width = $this->width($state, 20, true) + 48;
        $this->box(self::WIDTH - 48 - $width, 46, self::WIDTH - 48, 94, $colour, 24);
        $this->text(self::WIDTH - 24 - $width, 77, $state, 20, 'card', true);

        $cards = [
            ['Temperature', $latest->temperature === null ? '-' : self::number($latest->temperature).' °C', 'Alert at '.self::number($tempLimit).' °C', $tempOver],
            ['Smoke', $latest->smoke_level === null ? '-' : (string) $latest->smoke_level, 'Alert at '.self::number($smokeLimit), $smokeOver],
            ['Flame', $flame ? 'Detected' : 'None seen', 'By the flame sensor', $flame],
            ['Humidity', $latest->humidity === null ? '-' : self::number($latest->humidity).'%', 'No alert level', false],
        ];
        foreach ($cards as $i => [$label, $value, $note, $over]) {
            $x = 48 + $i * 280;
            $this->box($x, 152, $x + 264, 312, $over ? 'alertSoft' : 'card', 18);
            $this->text($x + 24, 192, $label, 19, 'soft');
            $this->text($x + 24, 246, $value, 33, $over ? 'alert' : 'ink', true);
            $this->text($x + 24, 286, $note, 17, 'soft');
        }

        $points = fn (string $field): Collection => $rows->filter(fn ($r) => $r->{$field} !== null)
            ->map(fn ($r) => [$r->recorded_at->getTimestamp(), (float) $r->{$field}])->values();
        $flames = $rows->filter(fn ($r) => (bool) $r->flame_detected)->map(fn ($r) => $r->recorded_at->getTimestamp())->values();
        $end = $latest->recorded_at->getTimestamp();
        $this->chart(336, 'Temperature (°C)', $points('temperature'), $tempLimit, $end, $flames, $zone);
        $this->chart(680, 'Smoke level', $points('smoke_level'), $smokeLimit, $end, $flames, $zone);
        $note = 'SafeLab  ·  '.self::MINUTES.' minutes up to the last reading'.($flames->isEmpty() ? '' : '  ·  Red bands: flame detected').'  ·  Not proof that a room is safe';
        $this->text(48, 1054, $note, 17, 'soft');

        $small = imagescale($this->image, self::WIDTH, self::HEIGHT, IMG_BICUBIC);
        ob_start();
        imagepng($small, null, 6);

        return (string) ob_get_clean();
    }

    /**
     * @param  Collection<int, array{0: int, 1: float}>  $points
     * @param  Collection<int, int>  $flames
     */
    private function chart(int $top, string $title, Collection $points, float $limit, int $end, Collection $flames, string $zone): void
    {
        $this->box(48, $top, self::WIDTH - 48, $top + 328, 'card', 18);
        $this->text(72, $top + 44, $title, 21, 'ink', true);
        [$left, $right, $high, $low] = [140, self::WIDTH - 84, $top + 76, $top + 276];
        $max = max($limit, (float) $points->max(fn ($p) => $p[1])) * 1.15 ?: 1;
        $min = min(0, (float) $points->min(fn ($p) => $p[1]));
        $start = $end - self::MINUTES * 60;
        $x = fn (int $at): float => $left + ($at - $start) / ($end - $start) * ($right - $left);
        $y = fn (float $value): float => $low - ($value - $min) / ($max - $min) * ($low - $high);

        foreach ($flames as $at) {
            $this->box((int) max($left, $x($at) - 4), $high, (int) min($right, $x($at) + 4), $low, 'alertSoft');
        }
        foreach ([0, $limit / 2] as $tick) {
            $this->line($left, $y($tick), $right, $y($tick), 'grid', 1);
            $this->right($left - 14, $y($tick) + 6, self::number($tick), 17, 'soft');
        }
        for ($from = $left; $from < $right; $from += 18) {
            $this->line($from, $y($limit), min($right, $from + 10), $y($limit), 'alert', 2);
        }
        $this->right($left - 14, $y($limit) + 6, self::number($limit), 17, 'alert', true);
        // On the left, because a fire climbs through the line on the right.
        $this->text($left, $y($limit) - 10, 'Alert level', 17, 'alert', true);

        $previous = null;
        foreach ($points as $point) {
            if ($previous && $point[0] - $previous[0] <= self::GAP_SECONDS) {
                $this->line($x($previous[0]), $y($previous[1]), $x($point[0]), $y($point[1]), 'line', 3);
            } else {
                $this->dot($x($point[0]), $y($point[1]), 5);
            }
            $previous = $point;
        }
        if ($previous) {
            $this->dot($x($previous[0]), $y($previous[1]), 13);
        }
        foreach ([$start, intdiv($start + $end, 2), $end] as $i => $at) {
            $label = now()->setTimestamp($at)->timezone($zone)->format('H:i');
            $this->text($x($at) - $this->width($label, 17) * $i / 2, $low + 32, $label, 17, 'soft');
        }
    }

    /** The bundled font has Latin letters only, so a room named in Chinese is shown by its sensor code. */
    private function title(SensorNode $node): string
    {
        $name = trim((string) ($node->area?->name ?? $node->location));

        return $name === '' || preg_match('/[^\x20-\x7E\x{A0}-\x{FF}–—’]/u', $name) ? $node->node_code : $name;
    }

    private static function number(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 1, '.', ''), '0'), '.');
    }

    private function fit(string $text, int $size, int $room): string
    {
        while (mb_strlen($text) > 4 && $this->width($text, $size, true) > $room) {
            $text = rtrim(mb_substr($text, 0, -2), ' …').'…';
        }

        return $text;
    }

    private static function font(bool $bold): string
    {
        return resource_path($bold ? 'fonts/Inter-Bold.ttf' : 'fonts/Inter-Regular.ttf');
    }

    /** GD sizes are points; 0.75 makes them pixels. */
    private function width(string $text, int $size, bool $bold = false): float
    {
        $box = imagettfbbox($size * 0.75, 0, self::font($bold), $text);

        return $box[2] - $box[0];
    }

    private function text(float $x, float $y, string $text, int $size, string $colour, bool $bold = false): void
    {
        imagettftext($this->image, $size * 0.75 * self::SCALE, 0, (int) round($x * self::SCALE), (int) round($y * self::SCALE), self::COLOURS[$colour], self::font($bold), $text);
    }

    private function right(float $x, float $y, string $text, int $size, string $colour, bool $bold = false): void
    {
        $this->text($x - $this->width($text, $size, $bold), $y, $text, $size, $colour, $bold);
    }

    private function line(float $x1, float $y1, float $x2, float $y2, string $colour, int $thickness): void
    {
        imagesetthickness($this->image, $thickness * self::SCALE);
        imageline($this->image, (int) round($x1 * self::SCALE), (int) round($y1 * self::SCALE), (int) round($x2 * self::SCALE), (int) round($y2 * self::SCALE), self::COLOURS[$colour]);
        imagesetthickness($this->image, 1);
    }

    private function dot(float $x, float $y, int $size): void
    {
        imagefilledellipse($this->image, (int) round($x * self::SCALE), (int) round($y * self::SCALE), $size * self::SCALE, $size * self::SCALE, self::COLOURS['line']);
    }

    private function box(int $x1, int $y1, int $x2, int $y2, string $colour, int $radius = 0): void
    {
        [$x1, $y1, $x2, $y2, $r, $c] = [$x1 * self::SCALE, $y1 * self::SCALE, $x2 * self::SCALE, $y2 * self::SCALE, $radius * self::SCALE, self::COLOURS[$colour]];
        imagefilledrectangle($this->image, $x1 + $r, $y1, $x2 - $r, $y2, $c);
        if ($r > 0) {
            imagefilledrectangle($this->image, $x1, $y1 + $r, $x2, $y2 - $r, $c);
            foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$x, $y]) {
                imagefilledellipse($this->image, $x, $y, 2 * $r, 2 * $r, $c);
            }
        }
    }
}
