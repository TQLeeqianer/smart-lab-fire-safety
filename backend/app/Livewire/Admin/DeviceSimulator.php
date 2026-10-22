<?php

namespace App\Livewire\Admin;

use App\Models\AlertEvent;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Services\ActivityLogger;
use App\Support\SchedulerStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Hosts the virtual ESP32 (resources/js/device-simulator.js). The board itself runs in the browser and uses the real
 * device API, so this component only picks the sensor, issues a device key and clears old labelled demo data.
 */
class DeviceSimulator extends Component
{
    public ?int $nodeId = null;

    public string $message = '';

    public function mount(): void
    {
        $this->nodeId = $this->nodes()->first()?->id;
    }

    public function generateKey(ActivityLogger $activityLogger): void
    {
        $node = $this->nodes()->firstWhere('id', $this->nodeId) ?? $this->nodes()->first();
        abort_unless($node, 404);
        $key = Str::random(40);
        $node->update(['device_key_hash' => Hash::make($key)]);
        $activityLogger->record('sensor_node.device_key_rotated', $node, ['source' => 'device_simulator']);
        // Only the hash is stored, as for a real board; the plain key goes to this browser tab and nowhere else.
        $this->dispatch('device-simulator-key', nodeCode: $node->node_code, key: $key);
        $this->message = "New key made for {$node->node_code}. Its old key no longer works.";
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
        $this->message = 'Old demo data cleared. Readings from devices, including this simulator, were not changed.';
    }

    /** @return Collection<int, SensorNode> */
    private function nodes(): Collection
    {
        return SensorNode::query()->where('node_status', '!=', 'Inactive')->with('area:id,name')->orderBy('node_code')->get();
    }

    public function render(): View
    {
        $nodes = $this->nodes();

        return view('livewire.admin.device-simulator', [
            'nodes' => $nodes,
            'selectedNode' => $nodes->firstWhere('id', $this->nodeId) ?? $nodes->first(),
            'scheduler' => SchedulerStatus::current(),
        ]);
    }
}
