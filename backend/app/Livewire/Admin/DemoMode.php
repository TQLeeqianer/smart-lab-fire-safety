<?php

namespace App\Livewire\Admin;

use App\Http\Controllers\Web\LobbyController;
use App\Models\AlertEvent;
use App\Models\Building;
use App\Models\MusterPoint;
use App\Models\RollCall;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Models\SystemSetting;
use App\Services\EmergencyResponseService;
use App\Services\FireDemo;
use App\Services\RollCallService;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Component;

/**
 * One button that plays a whole fire for a presentation, step by step, with what to say beside each step. The page
 * moves itself on every few seconds, or waits for Next.
 */
class DemoMode extends Component
{
    public const PACES = [8 => 'Every 8 seconds', 15 => 'Every 15 seconds', 0 => 'When I click Next'];

    public ?int $nodeId = null;

    public int $pace = 8;

    /** How many steps have been played: 0 before the start, count(STEPS) at the end. */
    public int $done = 0;

    public bool $paused = false;

    public ?int $nextAt = null;

    /** @var array<string, string> when each step ran, by step key */
    public array $times = [];

    /** @var array<string, string> a note on a step that could not run as usual */
    public array $notes = [];

    /** @var list<int> */
    public array $readingIds = [];

    public ?int $warningId = null;

    public ?int $alertId = null;

    public ?int $rollCallId = null;

    public ?string $message = null;

    /** Presentation mode: every alarm shows "I am at the assembly point (demo)", for a talk given indoors. */
    public bool $presentation = false;

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasPermission('sensor.manage'), 403);
        $this->nodeId = $this->nodes()->first()?->id;
        $this->presentation = EmergencyResponseService::presentationMode();
    }

    public function updatedPresentation(): void
    {
        SystemSetting::putValue(EmergencyResponseService::PRESENTATION_SETTING, $this->presentation ? '1' : '0', updatedBy: auth()->id());
        $this->message = $this->presentation
            ? 'Presentation mode on: phones show "I am at the assembly point (demo)" during an alarm. Turn it off after the talk.'
            : 'Presentation mode off.';
    }

    public function start(FireDemo $demo): void
    {
        if ($this->done > 0) {
            return;
        }
        if ($reason = $demo->blocker($this->node())) {
            $this->addError('start', $reason);

            return;
        }
        $this->message = null;
        $this->next($demo);
    }

    /** Plays the next step. */
    public function next(FireDemo $demo): void
    {
        $node = $this->node();
        $keys = array_keys(FireDemo::STEPS);
        if (! $node || $this->done >= count($keys)) {
            return;
        }
        $key = $keys[$this->done];
        $user = auth()->user();
        $room = $node->area?->name ?? $node->node_code;

        switch ($key) {
            case 'normal':
                $this->readingIds[] = $demo->normal($node, $user)->id;
                break;
            case 'warning':
                $warning = $demo->warning($node, SensorReading::query()->findOrFail(end($this->readingIds)));
                [$this->warningId, $this->readingIds[]] = [$warning->id, $warning->sensor_reading_id];
                $this->announce($warning, $room);
                break;
            case 'fire':
                $alert = $demo->fire($node, AlertEvent::query()->findOrFail($this->warningId));
                [$this->alertId, $this->readingIds[]] = [$alert->id, $alert->sensor_reading_id];
                $this->announce($alert, $room);
                $this->rollCallId = RollCall::query()->where('alert_event_id', $alert->id)->value('id');
                if (! $this->rollCallId) {
                    $this->notes['gather'] = MusterPoint::query()->where('building_id', $node->area?->building_id)->exists()
                        ? 'Another roll call was already running at this assembly point, so this step was skipped.'
                        : 'This building has no assembly point yet, so this step was skipped. Set one on the building page.';
                }
                break;
            case 'respond':
                $demo->respond(AlertEvent::query()->findOrFail($this->alertId), $user);
                break;
            case 'gather':
                if ($call = $this->rollCall()) {
                    $demo->gather($call, $node->area?->name);
                }
                break;
            case 'close':
                $this->readingIds[] = $demo->close($node, AlertEvent::query()->findOrFail($this->alertId), $this->rollCall(), $user)->id;
                break;
        }
        $this->times[$key] = now()->toIso8601String();
        $this->done++;
        $this->nextAt = $this->done < count($keys) && $this->pace > 0 ? now()->addSeconds($this->pace)->getTimestamp() : null;
    }

    /** Called every second while the demo plays by itself. */
    public function tick(FireDemo $demo): void
    {
        if (! $this->paused && $this->nextAt && now()->getTimestamp() >= $this->nextAt) {
            $this->next($demo);
        }
    }

    public function pause(): void
    {
        $this->paused = true;
    }

    public function resume(): void
    {
        $this->paused = false;
        if ($this->pace > 0 && $this->done > 0 && $this->done < count(FireDemo::STEPS)) {
            $this->nextAt = now()->addSeconds(3)->getTimestamp();
        }
    }

    public function updatedPace(): void
    {
        $this->pace = array_key_exists($this->pace, self::PACES) ? $this->pace : 8;
        $this->nextAt = $this->pace > 0 && $this->done > 0 && $this->done < count(FireDemo::STEPS) ? now()->addSeconds($this->pace)->getTimestamp() : null;
    }

    /** Back to the start. The last run stays on the Alerts page, marked as practice. */
    public function restart(): void
    {
        $this->clearRun();
        $this->message = 'Ready to run again. The last run stays on the Alerts page, marked as practice.';
    }

    /** Back to the start, deleting the practice alerts, readings and roll call this run made. */
    public function removeAndRestart(FireDemo $demo): void
    {
        $demo->remove(array_filter([$this->warningId, $this->alertId]), $this->readingIds, $this->rollCallId);
        $this->clearRun();
        $this->message = 'The practice records from that run were removed.';
    }

    private function clearRun(): void
    {
        $this->reset(['done', 'paused', 'nextAt', 'times', 'notes', 'readingIds', 'warningId', 'alertId', 'rollCallId']);
    }

    private function announce(AlertEvent $alert, string $room): void
    {
        // Read out like a real alert; practice alerts never pop up on their own.
        $this->dispatch('alerts-announce', alerts: [['type' => $alert->alert_type, 'room' => $room]]);
    }

    private function rollCall(): ?RollCall
    {
        return $this->rollCallId ? RollCall::query()->find($this->rollCallId) : null;
    }

    private function node(): ?SensorNode
    {
        return $this->nodes()->firstWhere('id', $this->nodeId) ?? $this->nodes()->first();
    }

    /** @return Collection<int, SensorNode> */
    private function nodes(): Collection
    {
        return SensorNode::query()->where('node_status', '!=', 'Inactive')->whereNotNull('area_id')
            ->with('area')->orderBy('node_code')->get();
    }

    public function render(FireDemo $demo): View
    {
        $node = $this->node();
        $alert = $this->alertId ? AlertEvent::query()->with(['acknowledgements.user', 'resolver'])->find($this->alertId) : null;
        $warning = $this->warningId ? AlertEvent::query()->find($this->warningId) : null;
        $call = $this->rollCall();
        $board = $call ? app(RollCallService::class)->board($call) : null;
        $reading = $this->readingIds ? SensorReading::query()->whereKey($this->readingIds)->latest('recorded_at')->first() : null;
        $answer = $alert?->acknowledgements->sortBy('acknowledged_at')->first();
        // Read through the relation: rooms also have an old free-text `building` column.
        $building = $node?->area?->building()->with('musterPoint')->first();
        $buildings = Building::query()->pluck('name', 'id');

        return view('livewire.admin.demo-mode', [
            'steps' => FireDemo::STEPS,
            'nodes' => $this->nodes(),
            'node' => $node,
            'blocker' => $this->done === 0 ? $demo->blocker($node) : null,
            'reading' => $reading,
            'warning' => $warning,
            'alert' => $alert,
            'answer' => $answer,
            'board' => $board,
            'finished' => $this->done >= count(FireDemo::STEPS),
            'secondsLeft' => $this->nextAt && ! $this->paused ? max(0, $this->nextAt - now()->getTimestamp()) : null,
            'lobbyUrl' => $building ? LobbyController::link($building) : null,
            'hasPoint' => $building?->musterPoint !== null,
            'buildings' => $buildings,
        ]);
    }
}
