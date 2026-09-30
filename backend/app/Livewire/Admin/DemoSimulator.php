<?php

namespace App\Livewire\Admin;

use App\Models\AlertEvent;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Services\ActivityLogger;
use App\Services\DemoSimulationService;
use Illuminate\View\View;
use Livewire\Component;

class DemoSimulator extends Component
{
    public ?int $nodeId = null;

    public bool $sendTelegram = false;

    public string $message = '';

    public ?int $lastRunNodeId = null;

    public function run(string $scenario, DemoSimulationService $simulator, ActivityLogger $activityLogger): void
    {
        $node = SensorNode::query()->findOrFail($this->nodeId ?: SensorNode::query()->value('id'));
        $alert = $simulator->run($node, $scenario, $this->sendTelegram);
        $this->lastRunNodeId = $node->id;
        $activityLogger->record('demo.simulation_run', $node, [
            'scenario' => $scenario,
            'send_telegram' => $this->sendTelegram,
            'alert_id' => $alert?->id,
        ]);
        $this->message = $alert ? "Demo alert #{$alert->id} created." : 'Normal demo reading recorded. No alert created.';
    }

    public function clearDemoData(ActivityLogger $activityLogger): void
    {
        $alertCount = AlertEvent::query()->where('source', 'simulation')->delete();
        $readingCount = SensorReading::query()->where('source', 'simulation')->delete();
        $subject = SensorNode::query()->orderBy('id')->first();
        if ($subject) {
            $activityLogger->record('demo.data_cleared', $subject, [
                'alert_count' => $alertCount,
                'reading_count' => $readingCount,
            ]);
        }
        $this->message = 'Simulation data cleared. Real device data was not changed.';
        $this->lastRunNodeId = null;
    }

    public function presentationUrl(): ?string
    {
        $node = SensorNode::query()->with('area.floorPlans')->find($this->lastRunNodeId ?? $this->nodeId);
        $area = $node?->area;

        if (! $area?->floorPlans->contains('status', 'Published')) {
            return null;
        }

        return route('admin.areas.twin', $area).'?presentation=1';
    }

    public function presentationHandoffMessage(): ?string
    {
        $node = SensorNode::query()->with('area.floorPlans')->find($this->lastRunNodeId ?? $this->nodeId);
        if (! $node?->area_id || ! $node->floor_plan_zone_id) {
            return 'Assign this node to an area and zone for automatic incident focus.';
        }
        if (! $node->area?->floorPlans->contains('status', 'Published')) {
            return 'Publish a floor plan to enable Presentation Mode.';
        }

        return null;
    }

    public function render(): View
    {
        return view('livewire.admin.demo-simulator', [
            'nodes' => SensorNode::query()->orderBy('node_code')->get(),
            'presentationUrl' => $this->lastRunNodeId ? $this->presentationUrl() : null,
            'presentationHandoffMessage' => $this->lastRunNodeId ? $this->presentationHandoffMessage() : null,
        ]);
    }
}
