<?php

namespace App\Livewire\Admin;

use App\Models\AlertEvent;
use App\Models\SensorNode;
use App\Services\HazardEvaluationService;
use App\Services\SensorPolicyService;
use App\Support\SensorHistoryChart;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class SensorHistory extends Component
{
    public const RANGES = ['1h' => ['1 hour', 3600], '6h' => ['6 hours', 21600], '24h' => ['24 hours', 86400], '7d' => ['7 days', 604800]];

    public const RECENT_ROWS = 30;

    public SensorNode $sensorNode;

    #[Url]
    public string $range = '';

    public function mount(SensorNode $sensorNode): void
    {
        $this->sensorNode = $sensorNode;
        if (! array_key_exists($this->range, self::RANGES)) {
            // Open on the shortest period that has data, so a quiet sensor does not start on an empty chart.
            $latest = $sensorNode->readings()->fromDevices()->max('recorded_at');
            $age = $latest ? Carbon::parse($latest)->diffInSeconds(now()) : PHP_INT_MAX;
            $this->range = collect(self::RANGES)->search(fn (array $range) => $age <= $range[1]) ?: '7d';
        }
    }

    public function setRange(string $range): void
    {
        abort_unless(array_key_exists($range, self::RANGES), 422);
        $this->range = $range;
    }

    public function render(SensorPolicyService $policy): View
    {
        $to = now();
        $from = $to->copy()->subSeconds(self::RANGES[$this->range][1]);
        $readings = $this->sensorNode->readings()->fromDevices()
            ->whereBetween('recorded_at', [$from, $to])
            ->orderBy('recorded_at')
            ->get(['recorded_at', 'temperature', 'humidity', 'smoke_level', 'flame_detected']);
        $alerts = AlertEvent::query()->fromDevices()->where('node_id', $this->sensorNode->id)
            ->whereBetween('triggered_at', [$from, $to])->orderBy('triggered_at')->get();
        $markers = $alerts->map(fn (AlertEvent $alert) => [
            'at' => $alert->triggered_at,
            'label' => $alert->alert_type,
            'tone' => in_array($alert->alert_type, HazardEvaluationService::PRE_ALARM_TYPES, true) ? 'warning' : 'danger',
        ])->all();
        $points = SensorHistoryChart::bucket($readings, $from, $to);
        // A break in the line means no reading arrived for well over the device's normal pace.
        $gap = max((int) ceil(self::RANGES[$this->range][1] / 360) * 3, $policy->cadence()['offline_after_seconds'] * 2);
        $thresholds = $policy->thresholds($this->sensorNode);
        $latest = $this->sensorNode->readings()->fromDevices()->latest('recorded_at')->first();

        return view('livewire.admin.sensor-history', [
            'ranges' => self::RANGES,
            'readingCount' => $readings->count(),
            'latest' => $latest,
            'peakTemperature' => $readings->max('temperature'),
            'peakSmoke' => $readings->max('smoke_level'),
            'alerts' => $alerts,
            'thresholds' => $thresholds,
            'temperatureChart' => SensorHistoryChart::build($points, 'temperature', (float) $thresholds['temperature_threshold'], $from, $to, $markers, '°C', $gap),
            'smokeChart' => SensorHistoryChart::build($points, 'smoke', (float) $thresholds['smoke_threshold'], $from, $to, $markers, '', $gap),
            'live' => $this->range === '1h',
            // Every upload in the period, newest first, so each reading can be checked one by one.
            'recentReadings' => $readings->sortByDesc('recorded_at')->take(self::RECENT_ROWS)->values(),
        ]);
    }
}
