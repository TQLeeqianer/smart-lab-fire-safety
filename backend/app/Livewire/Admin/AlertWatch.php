<?php

namespace App\Livewire\Admin;

use App\Models\AlertEvent;
use App\Services\AlertDelivery;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Sits in the admin layout and checks for alert changes every few seconds, so open pages refresh themselves and a
 * new alert pops up wherever the admin is, without reloading.
 */
class AlertWatch extends Component
{
    public int $latestId = 0;

    public string $fingerprint = '';

    /** @var list<int> */
    public array $fresh = [];

    public function mount(): void
    {
        $state = $this->state();
        $this->latestId = $state['latest_id'];
        $this->fingerprint = $state['fingerprint'];
        $this->noteShown();
    }

    public function check(): void
    {
        $state = $this->state();
        if ($state['fingerprint'] === $this->fingerprint) {
            return;
        }
        $this->fingerprint = $state['fingerprint'];
        $newIds = $this->openAlerts()->where('id', '>', $this->latestId)->orderBy('id')->pluck('id')->all();
        $this->fresh = array_slice(array_values(array_unique([...$this->fresh, ...$newIds])), -3);
        $this->latestId = max($this->latestId, $state['latest_id']);
        $this->noteShown();
        // Pages listing alerts listen for this and redraw; the menu count updates from the second event.
        $this->dispatch('alerts-updated');
        if ($newIds !== []) {
            // Read out in the browser, in English, Chinese and Malay.
            $this->dispatch('alerts-announce', alerts: $this->openAlerts()->with('sensorNode.area')->whereIn('id', $newIds)->orderBy('id')->get()
                ->map(fn (AlertEvent $alert): array => ['type' => $alert->alert_type, 'room' => $alert->sensorNode?->area?->name ?? $alert->sensorNode?->location])
                ->all());
        }
        $this->dispatch('open-alerts-changed', url: route('admin.alerts'), count: $state['count']);
    }

    /** Remember when each open alert first reached this person's web page, for the response times in Reports. */
    private function noteShown(): void
    {
        AlertDelivery::shown($this->openAlerts()->pluck('id'), auth()->id(), AlertDelivery::WEB);
    }

    public function dismiss(int $id): void
    {
        $this->fresh = array_values(array_diff($this->fresh, [$id]));
    }

    /** @return array{count: int, latest_id: int, fingerprint: string} */
    private function state(): array
    {
        $row = $this->openAlerts()->toBase()->selectRaw('count(*) as total, max(id) as latest_id, max(updated_at) as changed_at')->first();

        return [
            'count' => (int) $row->total,
            'latest_id' => (int) $row->latest_id,
            'fingerprint' => $row->total.'|'.$row->latest_id.'|'.$row->changed_at,
        ];
    }

    private function openAlerts()
    {
        return AlertEvent::query()->fromDevices()->whereIn('alert_status', ['New', 'Acknowledged']);
    }

    public function render(): View
    {
        return view('livewire.admin.alert-watch', [
            // Alerts closed since they popped up drop out of the notice.
            'alerts' => $this->openAlerts()->with('sensorNode.area')->whereIn('id', $this->fresh)->orderByDesc('id')->get(),
        ]);
    }
}
