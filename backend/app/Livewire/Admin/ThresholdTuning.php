<?php

namespace App\Livewire\Admin;

use App\Models\SensorNode;
use App\Services\ActivityLogger;
use App\Services\SensorPolicyService;
use App\Services\ThresholdTrial;
use App\Support\SensorHistoryChart;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Try other temperature and smoke thresholds for a sensor against its past readings before changing them. */
class ThresholdTuning extends Component
{
    #[Url(as: 'sensor')]
    public ?int $nodeId = null;

    #[Url]
    public int $days = 30;

    public bool $simulated = false;

    public float|string $temperature = '';

    public int|string $smoke = '';

    public ?string $applied = null;

    public function mount(SensorPolicyService $policy): void
    {
        abort_unless(auth()->user()?->hasPermission('sensor.manage'), 403);
        if (! in_array($this->days, ThresholdTrial::DAYS, true)) {
            $this->days = 30;
        }
        $this->nodeId = $this->nodes()->firstWhere('id', $this->nodeId)?->id ?? $this->nodes()->first()?->id;
        $this->backToCurrent($policy);
    }

    public function updatedNodeId(): void
    {
        $this->applied = null;
        $this->backToCurrent(app(SensorPolicyService::class));
    }

    public function backToCurrent(SensorPolicyService $policy): void
    {
        $node = $this->node();
        if ($node) {
            $current = $policy->thresholds($node);
            $this->temperature = (float) $current['temperature_threshold'];
            $this->smoke = (int) $current['smoke_threshold'];
        }
    }

    public function useRecommended(ThresholdTrial $trial): void
    {
        $result = $this->result($trial);
        if ($result['recommend'] ?? null) {
            $this->temperature = $result['recommend']['temperature'];
            $this->smoke = $result['recommend']['smoke'];
        }
    }

    public function apply(ActivityLogger $activityLogger, SensorPolicyService $policy): void
    {
        abort_unless(auth()->user()?->hasPermission('sensor.manage'), 403);
        $data = $this->validate($this->rules());
        $node = $this->node();
        abort_unless($node, 404);
        $before = $policy->thresholds($node);
        $node->update([
            'temperature_threshold' => $data['temperature'],
            'smoke_threshold' => $data['smoke'],
            'use_global_thresholds' => false,
        ]);
        $activityLogger->record('sensor_node.thresholds_changed', $node, [
            'node_code' => $node->node_code,
            'before' => ['temperature' => (float) $before['temperature_threshold'], 'smoke' => (int) $before['smoke_threshold']],
            'after' => ['temperature' => (float) $data['temperature'], 'smoke' => (int) $data['smoke']],
            'tried_against_days' => $this->days,
        ]);
        $this->applied = $node->node_code.' now alerts at '.rtrim(rtrim(number_format((float) $data['temperature'], 1), '0'), '.').' °C or smoke '.$data['smoke'].'.';
    }

    /** Puts the sensor back on the system-wide levels. */
    public function useSystemWide(ActivityLogger $activityLogger, SensorPolicyService $policy): void
    {
        abort_unless(auth()->user()?->hasPermission('sensor.manage'), 403);
        $node = $this->node();
        abort_unless($node, 404);
        $before = $policy->thresholds($node);
        $node->update(['use_global_thresholds' => true]);
        $activityLogger->record('sensor_node.thresholds_changed', $node, [
            'node_code' => $node->node_code,
            'before' => ['temperature' => (float) $before['temperature_threshold'], 'smoke' => (int) $before['smoke_threshold']],
            'after' => ['use_global_thresholds' => true],
        ]);
        $this->backToCurrent($policy);
        $this->applied = $node->node_code.' now uses the system-wide alarm levels.';
    }

    public function render(ThresholdTrial $trial): View
    {
        if (! in_array($this->days, ThresholdTrial::DAYS, true)) {
            $this->days = 30;
        }
        $result = $this->result($trial);
        $charts = null;
        if ($result) {
            $markers = $result['alerts']->map(fn (array $alert) => [
                'at' => $alert['alert']->triggered_at,
                'label' => $alert['alert']->alert_type.' · '.['false' => 'false alarm', 'real' => 'real', 'open' => 'not closed'][$alert['kind']],
                'tone' => $alert['kind'] === 'false' ? 'muted' : 'danger',
            ])->all();
            $gap = max($result['bucketSeconds'] * 3, 120);
            $charts = [
                'temperature' => SensorHistoryChart::build($result['points'], 'temperature', $result['current']['temperature'], $result['since'], now(), $markers, '°C', $gap, $result['trial']['temperature']),
                'smoke' => SensorHistoryChart::build($result['points'], 'smoke', $result['current']['smoke'], $result['since'], now(), $markers, '', $gap, $result['trial']['smoke']),
            ];
        }

        return view('livewire.admin.threshold-tuning', [
            'nodes' => $this->nodes(),
            'result' => $result,
            'charts' => $charts,
            'changed' => $result && $result['trial'] != $result['current'],
        ]);
    }

    /** @return array<string, mixed>|null */
    private function result(ThresholdTrial $trial): ?array
    {
        $node = $this->node();
        if (! $node || ! is_numeric($this->temperature) || ! is_numeric($this->smoke)) {
            return null;
        }
        $temperature = min(max((float) $this->temperature, 1), 125);
        $smoke = min(max((int) $this->smoke, 0), 4095);

        return $trial->run($node, $temperature, $smoke, $this->days, $this->simulated);
    }

    private function rules(): array
    {
        return [
            'temperature' => ['required', 'numeric', 'gt:0', 'lte:125'],
            'smoke' => ['required', 'integer', 'min:0', 'max:4095'],
        ];
    }

    private function node(): ?SensorNode
    {
        return $this->nodeId ? SensorNode::query()->with('area')->find($this->nodeId) : null;
    }

    private function nodes()
    {
        return SensorNode::query()->with('area:id,name')->where('node_status', '!=', 'Inactive')->orderBy('node_code')->get(['id', 'node_code', 'area_id']);
    }
}
