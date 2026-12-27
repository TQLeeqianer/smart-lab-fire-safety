<?php

namespace App\Livewire\Admin;

use App\Models\AlertEvent;
use App\Models\SensorNode;
use App\Services\HazardEvaluationService;
use App\Services\SensorPolicyService;
use App\Support\SensorHistoryChart;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class SensorHistory extends Component
{
    public const RANGES = ['1h' => ['1 hour', 3600], '6h' => ['6 hours', 21600], '24h' => ['24 hours', 86400], '7d' => ['7 days', 604800], '30d' => ['30 days', 2592000], '90d' => ['90 days', 7776000]];

    /** The range used while the person looks at days they picked themselves. */
    public const PICKED = 'dates';

    /** Readings are kept for 90 days, so a longer search finds nothing more. */
    public const MAX_DAYS = 90;

    public const RECENT_ROWS = 30;

    public SensorNode $sensorNode;

    #[Url]
    public string $range = '';

    /** First and last day to show (Y-m-d, local time). The last day may stay empty for a single day. */
    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(SensorNode $sensorNode): void
    {
        $this->sensorNode = $sensorNode;
        if ($this->range === self::PICKED && $this->pickedDays()) {
            return;
        }
        if (! array_key_exists($this->range, self::RANGES)) {
            // Open on the shortest period that has data, so a quiet sensor does not start on an empty chart.
            $latest = $sensorNode->readings()->fromDevices()->max('recorded_at');
            $age = $latest ? Carbon::parse($latest)->diffInSeconds(now()) : PHP_INT_MAX;
            $this->range = collect(self::RANGES)->search(fn (array $range) => $age <= $range[1]) ?: '90d';
        }
    }

    public function setRange(string $range): void
    {
        abort_unless(array_key_exists($range, self::RANGES), 422);
        $this->range = $range;
        $this->reset('from', 'to');
        $this->resetValidation();
    }

    public function showDates(): void
    {
        $today = now(config('app.operational_timezone'))->toDateString();
        $this->validate([
            'from' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.$today],
        ], [
            'from.required' => 'Pick a date first.',
            'from.before_or_equal' => 'Pick today or an earlier day.',
            'to.after_or_equal' => 'The last day must be on or after the first day.',
            'to.before_or_equal' => 'Pick today or an earlier day.',
        ]);
        if (! $this->pickedDays()) {
            $this->addError('to', 'Pick '.self::MAX_DAYS.' days or fewer.');

            return;
        }
        $this->range = self::PICKED;
    }

    /** Jumps to the day of the last reading, for a sensor that has been quiet. */
    public function showLastDay(): void
    {
        $latest = $this->sensorNode->readings()->fromDevices()->latest('recorded_at')->first();
        if ($latest) {
            $this->from = $latest->recorded_at->copy()->timezone(config('app.operational_timezone'))->toDateString();
            $this->to = '';
            $this->showDates();
        }
    }

    /**
     * The picked days as a start and an end (the midnight after the last day), or null when they do not make sense,
     * for example in a link somebody edited.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    private function pickedDays(): ?array
    {
        $last = $this->to !== '' ? $this->to : $this->from;
        if (! Carbon::hasFormat($this->from, 'Y-m-d') || ! Carbon::hasFormat($last, 'Y-m-d')) {
            return null;
        }
        $start = AlertEvent::operationalDayStart($this->from);
        $end = AlertEvent::operationalDayStart($last)->addDay();

        return $start->lt($end) && $start->lte(now()) && $start->diffInDays($end) <= self::MAX_DAYS ? [$start, $end] : null;
    }

    private function pickedLabel(): string
    {
        $first = Carbon::parse($this->from)->format('d M Y');

        return $this->to === '' || $this->to === $this->from ? 'on '.$first : 'from '.$first.' to '.Carbon::parse($this->to)->format('d M Y');
    }

    /** @return Collection<int, object> one row per slice: its first time and the highest values in it */
    public static function sliced(Builder|HasMany $query, float $seconds): Collection
    {
        $size = max(1, (int) round($seconds));
        // Whole-number division of the time in seconds gives the slice; SQLite has no FLOOR, MySQL has DIV.
        $slice = DB::connection()->getDriverName() === 'sqlite'
            ? "(CAST(strftime('%s', recorded_at) AS INTEGER) / {$size})"
            : "(UNIX_TIMESTAMP(recorded_at) DIV {$size})";

        return (clone $query)->toBase()
            ->selectRaw("MIN(recorded_at) AS recorded_at, MAX(temperature) AS temperature, MAX(smoke_level) AS smoke_level, MAX(flame_detected) AS flame_detected, {$slice} AS slice")
            ->groupBy('slice')->orderBy('slice')->get()
            ->map(function (object $row): object {
                $row->recorded_at = Carbon::parse($row->recorded_at);

                return $row;
            });
    }

    public function render(SensorPolicyService $policy): View
    {
        $picked = $this->range === self::PICKED ? $this->pickedDays() : null;
        if ($picked) {
            // Today is not over yet, so the chart stops at the present time.
            [$from, $to] = [$picked[0], $picked[1]->min(now())];
        } else {
            $this->range = array_key_exists($this->range, self::RANGES) ? $this->range : '24h';
            $to = now();
            $from = $to->copy()->subSeconds(self::RANGES[$this->range][1]);
        }
        $span = (int) max(1, $from->diffInSeconds($to));
        $inRange = $this->sensorNode->readings()->fromDevices()->whereBetween('recorded_at', [$from, $to]);
        // A month or more can hold hundreds of thousands of readings: the database groups them into short slices
        // first (highest value in each), so the chart still shows every peak without loading them all.
        $readings = $span > self::RANGES['7d'][1]
            ? self::sliced($inRange, $span / 720)
            : (clone $inRange)->orderBy('recorded_at')->get(['recorded_at', 'temperature', 'humidity', 'smoke_level', 'flame_detected']);
        $alerts = AlertEvent::query()->fromDevices()->where('node_id', $this->sensorNode->id)
            ->whereBetween('triggered_at', [$from, $to])->orderBy('triggered_at')->get();
        $markers = $alerts->map(fn (AlertEvent $alert) => [
            'at' => $alert->triggered_at,
            'label' => $alert->alert_type,
            'tone' => in_array($alert->alert_type, HazardEvaluationService::PRE_ALARM_TYPES, true) ? 'warning' : 'danger',
        ])->all();
        $points = SensorHistoryChart::bucket($readings, $from, $to);
        // A break in the line means no reading arrived for well over the device's normal pace.
        $gap = max((int) ceil($span / 360) * 3, $policy->cadence()['offline_after_seconds'] * 2);
        $thresholds = $policy->thresholds($this->sensorNode);
        $latest = $this->sensorNode->readings()->fromDevices()->latest('recorded_at')->first();

        return view('livewire.admin.sensor-history', [
            'ranges' => self::RANGES,
            'picked' => $picked !== null,
            'periodLabel' => $picked ? $this->pickedLabel() : 'in the last '.self::RANGES[$this->range][0],
            'today' => now(config('app.operational_timezone'))->toDateString(),
            'readingCount' => $span > self::RANGES['7d'][1] ? (clone $inRange)->count() : $readings->count(),
            'latest' => $latest,
            'peakTemperature' => $readings->max('temperature'),
            'peakSmoke' => $readings->max('smoke_level'),
            'flameCount' => (clone $inRange)->where('flame_detected', true)->count(),
            'alerts' => $alerts,
            'thresholds' => $thresholds,
            'temperatureChart' => SensorHistoryChart::build($points, 'temperature', (float) $thresholds['temperature_threshold'], $from, $to, $markers, '°C', $gap),
            'smokeChart' => SensorHistoryChart::build($points, 'smoke', (float) $thresholds['smoke_threshold'], $from, $to, $markers, '', $gap),
            'live' => $this->range === '1h',
            // Every upload in the period, newest first, so each reading can be checked one by one.
            'recentReadings' => (clone $inRange)->latest('recorded_at')->limit(self::RECENT_ROWS)->get(['recorded_at', 'temperature', 'humidity', 'smoke_level', 'flame_detected']),
        ]);
    }
}
