<?php

namespace App\Livewire\Admin;

use App\Models\Area;
use App\Models\FloorPlan;
use App\Models\SafetyDrill;
use App\Models\SystemSetting;
use App\Services\ActivityLogger;
use App\Services\SafetyDrillService;
use App\Services\SafetyDrillTemplateService;
use App\Support\RoomLinks;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Every safety drill with its result. Drills can be planned and started here or in the app; responders take part in the app. */
class Drills extends Component
{
    #[Url(except: 'All')]
    public string $status = 'All';

    public ?int $planAreaId = null;

    public string $planScenario = '';

    public bool $planning = false;

    public ?string $message = null;

    /** Time targets a drill is scored against; snapshotted when each drill starts. */
    public int|string $acknowledgementTarget = 60;

    public int|string $responseStartTarget = 120;

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasPermission('drill.view'), 403);
        $profile = SystemSetting::settingValue('safety_drill_training_profile', []);
        $this->acknowledgementTarget = $profile['acknowledgement_target_seconds'] ?? 60;
        $this->responseStartTarget = $profile['response_start_target_seconds'] ?? 120;
    }

    public function planDrill(SafetyDrillService $drills): void
    {
        abort_unless(auth()->user()?->hasPermission('drill.manage'), 403);
        $this->validate([
            'planAreaId' => ['required', 'integer', 'exists:areas,id'],
            'planScenario' => ['required', 'string'],
        ], [], ['planAreaId' => 'room', 'planScenario' => 'scenario']);
        $area = Area::query()->findOrFail($this->planAreaId);
        $plan = FloorPlan::resolveForArea($area, auth()->user());
        if (! $plan) {
            $this->addError('planAreaId', 'Mark '.$area->name.' on a floor plan first: a drill is run on the room map.');

            return;
        }
        $drill = $drills->create(['area_id' => $area->id, 'floor_plan_id' => $plan->id, 'scenario' => $this->planScenario], auth()->user());
        $this->reset('planAreaId', 'planScenario', 'planning');
        $this->message = $drill->reference.' planned in '.$area->name.'. Mark it ready, then start it when the team is set.';
    }

    public function markReady(int $id, SafetyDrillService $drills): void
    {
        abort_unless(auth()->user()?->hasPermission('drill.manage'), 403);
        $drill = $drills->markReady(SafetyDrill::query()->findOrFail($id), auth()->user());
        $this->message = $drill->reference.' is ready to start.';
    }

    public function startDrill(int $id, SafetyDrillService $drills): void
    {
        abort_unless(auth()->user()?->hasPermission('drill.manage'), 403);
        $drill = $drills->start(SafetyDrill::query()->findOrFail($id), auth()->user(), false);
        $this->message = $drill->reference.' started. Responders see it in the app; watch it live from the list.';
    }

    public function saveTargets(ActivityLogger $activityLogger): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        $data = $this->validate([
            'acknowledgementTarget' => ['required', 'integer', 'min:1', 'max:3600'],
            'responseStartTarget' => ['required', 'integer', 'min:1', 'max:7200'],
        ], [], ['acknowledgementTarget' => 'acknowledgement target', 'responseStartTarget' => 'response target']);
        $current = SystemSetting::settingValue('safety_drill_training_profile', ['version' => 0]);
        $setting = SystemSetting::putValue('safety_drill_training_profile', [
            'version' => ((int) ($current['version'] ?? 0)) + 1,
            'acknowledgement_target_seconds' => (int) $data['acknowledgementTarget'],
            'response_start_target_seconds' => (int) $data['responseStartTarget'],
        ], updatedBy: auth()->id());
        $activityLogger->record('settings.safety_drill_training_profile_updated', $setting);
        $this->message = 'Drill targets saved. Drills that start from now on are scored against them.';
    }

    public function render(): View
    {
        $user = auth()->user();
        $drills = SafetyDrill::query()
            ->with('area')
            ->when($this->status !== 'All', fn ($query) => $query->where('status', $this->status))
            ->latest()
            ->get();
        $canOpenTwin = $user->hasPermission('dashboard.view') || $user->hasPermission('settings.manage');
        $twinAreas = $drills->pluck('area')->filter()->unique('id')
            ->filter(fn ($area) => $canOpenTwin && ($user->hasPermission('settings.manage') || FloorPlan::resolveForArea($area, $user)))
            ->pluck('id')->all();

        return view('livewire.admin.drills', [
            'drills' => $drills,
            'statuses' => [SafetyDrill::STATUS_DRAFT, SafetyDrill::STATUS_READY, SafetyDrill::STATUS_RUNNING, SafetyDrill::STATUS_COMPLETED, SafetyDrill::STATUS_CANCELLED],
            'twinAreas' => $twinAreas,
            'canReplay' => config('app.show_replay_links') && $user->hasPermission('alert.view'),
            'roomLinks' => RoomLinks::for($user),
            'canManage' => $user->hasPermission('drill.manage'),
            'canSetTargets' => $user->hasPermission('settings.manage'),
            'scenarios' => collect(app(SafetyDrillTemplateService::class)->templates())->mapWithKeys(fn (array $template, string $key) => [$key => $template['label']]),
            'rooms' => $user->hasPermission('drill.manage') ? Area::query()->inUse()->where('status', '!=', 'Inactive')->orderBy('name')->get(['id', 'name', 'building_id']) : collect(),
        ]);
    }
}
