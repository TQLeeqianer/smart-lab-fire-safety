<?php

namespace App\Livewire\Admin;

use App\Models\AlertEvent;
use App\Models\SensorNode;
use App\Services\AlertBriefing;
use App\Services\AlertConfidence;
use App\Services\AlertSettled;
use App\Services\AlertLifecycleService;
use App\Services\VoiceCall\BrigadeCaller;
use App\Services\VoiceCall\CallToken;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

class Alerts extends Component
{
    /** Open shows New and Acknowledged alerts, so a resolved alert leaves the list. */
    public string $status = 'Open';

    public string $severity = 'All';

    public ?int $nodeId = null;

    public ?int $selectedAlertId = null;

    public string $resolutionRemarks = '';

    public string $incidentRemarks = '';

    public ?string $successMessage = null;

    /** Why the last response step was refused; kept while the page refreshes itself. */
    public ?string $actionError = null;

    /** The result of the last "Call Bomba" press: ok, message and the call link (for a QR code if Telegram is not set up). */
    public ?array $brigadeCall = null;

    public function mount(): void
    {
        $this->selectedAlertId = null;
        $this->incidentRemarks = '';

        // Links from room pages and notifications open one alert: /admin/alerts?alert=12
        $linked = request()->integer('alert');
        if ($linked && AlertEvent::query()->whereKey($linked)->exists()) {
            $this->selectAlert($linked);
        } elseif (request()->filled('show') && $top = AlertEvent::query()->whereIn('alert_status', ['New', 'Acknowledged'])->mostUrgentFirst()->value('id')) {
            // A Help step pointing at the alert detail opens the top alert so there is something to show.
            $this->selectAlert($top);
        }
    }

    /** Redraws when the layout's alert watch sees a new, acknowledged or closed alert. */
    #[On('alerts-updated')]
    public function refreshAlerts(): void {}

    public function selectAlert(int $id): void
    {
        $this->selectedAlertId = $id;
        $this->resolutionRemarks = '';
        $this->incidentRemarks = (string) (AlertEvent::query()->findOrFail($id)
            ->acknowledgements()->latest('acknowledged_at')->value('remarks') ?? '');
        $this->successMessage = null;
        $this->actionError = null;
        $this->brigadeCall = null;
        $this->dispatch('alert-selected');
    }

    public function acknowledge(int $id, AlertLifecycleService $lifecycle): void
    {
        abort_unless(auth()->user()?->hasPermission('alert.acknowledge'), 403);
        if (! $this->attempt($id, fn (AlertEvent $alert) => $lifecycle->acknowledge($alert, auth()->user(), $this->incidentRemarks ?: null))) {
            return;
        }
        $this->successMessage = 'Alert acknowledged and remarks recorded.';
        $this->announceOpenCount();
    }

    public function updateRemarks(int $id, AlertLifecycleService $lifecycle): void
    {
        abort_unless(auth()->user()?->hasPermission('alert.acknowledge'), 403);
        $this->validate(['incidentRemarks' => ['required', 'string', 'max:2000']]);
        if (! $this->attempt($id, fn (AlertEvent $alert) => $lifecycle->updateRemarks($alert, auth()->user(), $this->incidentRemarks))) {
            return;
        }
        $this->successMessage = 'Incident remarks updated.';
    }

    public function resolve(int $id, string $resolutionType, AlertLifecycleService $lifecycle): void
    {
        abort_unless(auth()->user()?->hasPermission('alert.resolve'), 403);
        abort_unless(in_array($resolutionType, ['Resolved', 'False Alarm'], true), 422);
        // A closing note is required, the same rule as closing in the mobile app (decision of 22 Oct): it is the record
        // of what was found, and Reports counts this step as closed by a person with a note.
        $this->resolutionRemarks = trim($this->resolutionRemarks);
        $this->validate(
            ['resolutionRemarks' => ['required', 'string', 'min:3', 'max:2000']],
            ['resolutionRemarks.required' => 'Write a closing note: what you found and how it was closed.', 'resolutionRemarks.min' => 'Write a closing note of at least 3 characters.'],
        );
        if (! $this->attempt($id, fn (AlertEvent $alert) => $lifecycle->resolve($alert, auth()->user(), $resolutionType, $this->resolutionRemarks))) {
            return;
        }
        $this->resolutionRemarks = '';
        $this->successMessage = 'Alert marked as '.$resolutionType.'.';
        $this->announceOpenCount();
    }

    /** "Call Bomba": SafeLab AI rings the fire brigade contact through Telegram and reports this fire when they answer. */
    public function callBrigade(int $id, BrigadeCaller $caller): void
    {
        abort_unless(auth()->user()?->hasPermission('alert.acknowledge'), 403);
        $alert = AlertEvent::query()->findOrFail($id);
        $result = $caller->call($alert, auth()->user());
        // On this page the link uses the address the browser is on, so it also works without the public tunnel.
        $this->brigadeCall = [...$result, 'url' => route('call.show', ['t' => CallToken::brigade($alert->id)->sign()])];
    }

    /**
     * Runs one response step. When it is refused, usually because someone else acted on this alert first, the reason
     * is shown next to the buttons and the page shows the alert as it is now.
     */
    private function attempt(int $id, callable $step): bool
    {
        $this->successMessage = null;
        $this->actionError = null;
        try {
            $step(AlertEvent::query()->findOrFail($id));

            return true;
        } catch (ValidationException $exception) {
            $this->actionError = $this->handledBySomeoneElse($id) ?? collect($exception->errors())->flatten()->first();
            $this->announceOpenCount();

            return false;
        }
    }

    private function handledBySomeoneElse(int $id): ?string
    {
        $alert = AlertEvent::query()->with(['resolver', 'acknowledgements.user'])->findOrFail($id);
        if ($alert->alert_status === 'Resolved') {
            return sprintf('%s already closed this alert%s at %s.', $alert->resolver?->full_name ?? 'Someone', $alert->resolution_type === 'False Alarm' ? ' as a false alarm' : '', $alert->resolved_at?->local()->format('H:i') ?? '--');
        }
        $acknowledgement = $alert->acknowledgements->sortByDesc('acknowledged_at')->first();
        if ($alert->alert_status === 'Acknowledged' && $acknowledgement && $acknowledgement->user_id !== auth()->id()) {
            return sprintf('%s already acknowledged this alert at %s. You can add your remarks or close it below.', $acknowledgement->user?->full_name ?? 'Someone', $acknowledgement->acknowledged_at?->local()->format('H:i') ?? '--');
        }

        return null;
    }

    /** Lets the menu's Alerts count update without reloading the page. */
    private function announceOpenCount(): void
    {
        $this->dispatch('open-alerts-changed', url: route('admin.alerts'), count: AlertEvent::query()->fromDevices()->whereIn('alert_status', ['New', 'Acknowledged'])->count());
    }

    public function render(): View
    {
        $with = ['sensorNode.area.floorPlans', 'triggerReading', 'resolver', 'assetSnapshots', 'acknowledgements'];
        $alerts = AlertEvent::query()
            ->with($with)
            ->when($this->status === 'Open', fn ($query) => $query->whereIn('alert_status', ['New', 'Acknowledged']))
            ->when(! in_array($this->status, ['All', 'Open'], true), fn ($query) => $query->where('alert_status', $this->status))
            ->when($this->severity !== 'All', fn ($query) => $query->where('severity_level', $this->severity))
            ->when($this->nodeId, fn ($query, $nodeId) => $query->where('node_id', $nodeId))
            ->mostUrgentFirst()
            ->get();

        // Keep showing the selected alert after it is resolved and leaves the filtered list.
        $selectedAlert = $alerts->firstWhere('id', $this->selectedAlertId)
            ?? ($this->selectedAlertId ? AlertEvent::query()->with($with)->find($this->selectedAlertId) : null);

        // Only open alerts get the badge in the list: closed ones no longer need sorting out, and All can be long.
        $confidence = app(AlertConfidence::class);
        $badges = $alerts->filter(fn (AlertEvent $alert) => in_array($alert->alert_status, ['New', 'Acknowledged'], true))
            ->mapWithKeys(fn (AlertEvent $alert) => [$alert->id => $confidence->for($alert)])->filter();

        return view('livewire.admin.alerts', [
            'alerts' => $alerts,
            'badges' => $badges,
            'selectedAlert' => $selectedAlert,
            'settledSince' => $selectedAlert ? app(AlertSettled::class)->since($selectedAlert) : null,
            'confidence' => $selectedAlert ? ($badges[$selectedAlert->id] ?? $confidence->for($selectedAlert)) : null,
            'briefing' => $selectedAlert ? app(AlertBriefing::class)->for($selectedAlert, auth()->user()) : null,
            'staffCallUrl' => $selectedAlert ? route('call.show', ['t' => CallToken::staff($selectedAlert->id, auth()->id())->sign()]) : null,
            'brigadeContact' => BrigadeCaller::contact()?->brigade_name ?: (BrigadeCaller::contact() ? 'the fire brigade contact' : null),
            'brigadeCalledAt' => $selectedAlert ? BrigadeCaller::lastCall($selectedAlert) : null,
            'nodes' => SensorNode::query()->orderBy('node_code')->get(),
        ]);
    }
}
