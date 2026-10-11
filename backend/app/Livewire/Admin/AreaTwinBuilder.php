<?php

namespace App\Livewire\Admin;

use App\Models\Area;
use App\Models\Asset;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\SensorNode;
use App\Services\ActivityLogger;
use App\Services\TwinReadinessService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;

class AreaTwinBuilder extends Component
{
    use WithFileUploads;

    public Area $area;

    public int $currentStep = 1;

    public string $planName = '';

    public $planImage;

    public bool $planReplacementPending = false;

    public bool $planReplacementConfirmed = false;

    public string $zoneName = '';

    public string $zoneType = FloorPlanZone::TYPE_OPERATIONAL;

    public string $zoneRisk = 'Low';

    public ?int $editingZoneId = null;

    public array $readiness = ['is_ready' => false, 'checks' => []];

    public ?string $successMessage = null;

    public function mount(Area $area): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        $this->area = $area;
        $this->planName = $this->latestPlan()?->name ?? $area->name.' Floor Plan';
        $this->refreshReadiness();
        $this->currentStep = $this->maximumAvailableStep();
    }

    public function savePlan(): void
    {
        $this->authorizeManagement();
        $plan = $this->latestPlan();
        $this->validate([
            'planName' => ['required', 'string', 'max:255'],
            'planImage' => [$plan ? 'nullable' : 'required', 'image', 'max:10240'],
        ]);

        if ($plan && $this->planImage && $plan->image_path && ! $this->planReplacementConfirmed) {
            $this->planReplacementPending = true;
            $this->addError('planReplacement', 'Confirm replacement before changing the current floor plan.');

            return;
        }

        $before = $plan?->only(['name', 'image_path', 'status']);
        if (! $plan) {
            $buildingName = $this->area->building()->value('name') ?? $this->area->building ?? $this->area->name;
            $plan = FloorPlan::query()->create([
                'building_id' => $this->area->building_id,
                'area_id' => null,
                'name' => $this->planName,
                'floor_label' => $this->area->floor,
                'location' => $buildingName,
                'image_path' => $this->planImage->store('floor-plans', 'public'),
                'scan_source' => 'manual',
                'status' => 'Draft',
                'created_by' => auth()->id(),
            ]);
            app(ActivityLogger::class)->record('digital_twin.plan_saved', $plan, ['area_id' => $this->area->id]);
        } else {
            $data = ['name' => $this->planName];
            $action = 'digital_twin.plan_saved';
            if ($this->planImage) {
                $oldImagePath = $plan->image_path;
                $data['image_path'] = $this->planImage->store('floor-plans', 'public');
                $data['status'] = 'Draft';
                $this->area->sensorNodes()->update(['floor_plan_zone_id' => null, 'map_x' => null, 'map_y' => null]);
                $this->area->assets()->update(['floor_plan_zone_id' => null, 'map_x' => null, 'map_y' => null]);
                if ($oldImagePath) {
                    Storage::disk('public')->delete($oldImagePath);
                }
                $action = 'floor_plan.image_replaced';
            }
            $plan->update($data);
            app(ActivityLogger::class)->record($action, $plan, [
                'area_id' => $this->area->id,
                'before' => $before,
                'after' => $plan->fresh()->only(['name', 'image_path', 'status']),
            ]);
        }

        $this->reset('planImage', 'planReplacementPending', 'planReplacementConfirmed');
        $this->resetErrorBag(['planReplacement']);
        $this->refreshReadiness();
        $this->currentStep = 2;
    }

    public function confirmPlanReplacement(): void
    {
        $this->authorizeManagement();
        $this->planReplacementConfirmed = true;
        $this->planReplacementPending = false;
        $this->resetErrorBag(['planReplacement']);
    }

    /** @param array<int, array<int, float|int>> $points */
    public function saveZone(array $points): void
    {
        $this->authorizeManagement();
        $data = validator([
            'name' => $this->zoneName,
            'type' => $this->zoneType,
            'risk' => $this->zoneRisk,
            'points' => $points,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:Operational,Hazard,Exit'],
            'risk' => ['required', 'in:Low,Medium,High,Critical'],
            'points' => ['required', 'array', 'min:3'],
            'points.*' => ['required', 'array', 'size:2'],
            'points.*.*' => ['required', 'numeric', 'between:0,1'],
        ])->validate();
        $plan = $this->latestPlanOrFail();
        $zone = $plan->zones()->create([
            'area_id' => $this->area->id,
            'name' => $data['name'],
            'zone_type' => $data['type'],
            'baseline_risk_level' => $data['risk'],
            'polygon' => array_map(fn (array $point): array => [(float) $point[0], (float) $point[1]], $data['points']),
        ]);
        app(ActivityLogger::class)->record('digital_twin.zone_created', $zone, ['area_id' => $this->area->id]);
        $this->reset('zoneName', 'editingZoneId');
        $this->zoneType = FloorPlanZone::TYPE_OPERATIONAL;
        $this->zoneRisk = 'Low';
        $this->refreshReadiness();
    }

    public function updateZone(int $zoneId): void
    {
        $this->authorizeManagement();
        $zone = $this->zoneForCurrentPlan($zoneId);
        $data = validator([
            'name' => $this->zoneName,
            'type' => $this->zoneType,
            'risk' => $this->zoneRisk,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:Operational,Hazard,Exit'],
            'risk' => ['required', 'in:Low,Medium,High,Critical'],
        ])->validate();
        $before = $zone->only(['name', 'zone_type', 'baseline_risk_level']);
        $zone->update([
            'name' => $data['name'],
            'zone_type' => $data['type'],
            'baseline_risk_level' => $data['risk'],
        ]);
        app(ActivityLogger::class)->record('digital_twin.zone_updated', $zone, [
            'area_id' => $this->area->id,
            'before' => $before,
            'after' => $zone->only(array_keys($before)),
        ]);
        $this->refreshReadiness();
    }

    public function positionEntity(string $kind, int $id, float $x, float $y, ?int $zoneId): void
    {
        $this->authorizeManagement();
        if (! in_array($kind, ['sensor', 'asset'], true) || $x < 0 || $x > 1 || $y < 0 || $y > 1) {
            throw ValidationException::withMessages(['placement' => 'Select a valid item and position inside the floor plan.']);
        }
        $entity = $kind === 'sensor' ? SensorNode::query()->findOrFail($id) : Asset::query()->findOrFail($id);
        if ((int) $entity->area_id !== (int) $this->area->id) {
            throw ValidationException::withMessages(['placement' => 'The selected item belongs to another area.']);
        }
        $zone = $zoneId ? $this->zoneForCurrentPlan($zoneId) : $this->zoneAt($x, $y);
        $before = $entity->only(['floor_plan_zone_id', 'map_x', 'map_y']);
        $entity->update(['floor_plan_zone_id' => $zone?->id, 'map_x' => $x, 'map_y' => $y]);
        app(ActivityLogger::class)->record("digital_twin.{$kind}_positioned", $entity, [
            'area_id' => $this->area->id,
            'before' => $before,
            'after' => $entity->only(['floor_plan_zone_id', 'map_x', 'map_y']),
        ]);
        $this->refreshReadiness();
    }

    public function goToStep(int $step): void
    {
        $this->authorizeManagement();
        $step = max(1, min(5, $step));
        if ($step > $this->maximumAvailableStep()) {
            $this->addError('step', 'Complete and save the current step before continuing.');

            return;
        }
        $this->resetErrorBag(['step']);
        $this->currentStep = $step;
    }

    public function publish(): void
    {
        $this->authorizeManagement();
        $plan = $this->latestPlanOrFail();
        $this->currentStep = 5;
        $this->readiness = app(TwinReadinessService::class)->evaluate($this->area, $plan);
        if (! $this->readiness['is_ready']) {
            $this->addError('readiness', 'Resolve readiness blockers before publishing.');

            return;
        }
        $plan->update(['status' => 'Published']);
        app(ActivityLogger::class)->record('digital_twin.plan_published', $plan, ['area_id' => $this->area->id]);
        $this->successMessage = 'Twin published';
        $this->currentStep = 5;
    }

    public function render(): View
    {
        $plan = $this->latestPlan();
        $zones = $plan?->zones()->orderBy('id')->get() ?? collect();
        $sensors = $this->area->sensorNodes()->orderBy('node_code')->get();
        $assets = $this->area->assets()->orderBy('asset_name')->get();
        $groupedChecks = collect($this->readiness['checks'] ?? [])->groupBy('group');

        return view('livewire.admin.area-twin-builder', compact('plan', 'zones', 'sensors', 'assets', 'groupedChecks'));
    }

    private function authorizeManagement(): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
    }

    private function latestPlan(): ?FloorPlan
    {
        if ($this->area->building_id !== null) {
            $query = FloorPlan::query()->where('building_id', $this->area->building_id);
            if ($this->area->floor !== null) {
                $query->where(function ($query): void {
                    $query->where('floor_label', $this->area->floor)->orWhereNull('floor_label');
                });
            }

            $plan = $query->latest()->first();
            if ($plan !== null) {
                return $plan;
            }
        }

        return $this->area->floorPlans()->latest()->first();
    }

    private function latestPlanOrFail(): FloorPlan
    {
        return $this->area->floorPlans()->latest()->firstOrFail();
    }

    private function refreshReadiness(): void
    {
        $plan = $this->latestPlan();
        $this->readiness = $plan
            ? app(TwinReadinessService::class)->evaluate($this->area, $plan)
            : ['is_ready' => false, 'checks' => []];
    }

    private function maximumAvailableStep(): int
    {
        $plan = $this->latestPlan();
        if (! $plan?->image_path) {
            return 1;
        }
        $this->refreshReadiness();
        $groups = collect($this->readiness['checks'])->pluck('group')->unique();
        if ($groups->contains('plan') || $groups->contains('zones')) {
            return 2;
        }
        if ($groups->contains('sensors')) {
            return 3;
        }
        if ($groups->contains('assets')) {
            return 4;
        }

        return 5;
    }

    private function zoneForCurrentPlan(int $zoneId): FloorPlanZone
    {
        $zone = $this->latestPlanOrFail()->zones()->find($zoneId);
        abort_unless($zone, 404);

        return $zone;
    }

    private function zoneAt(float $x, float $y): ?FloorPlanZone
    {
        return $this->latestPlanOrFail()->zones->first(
            fn (FloorPlanZone $zone): bool => $this->pointInPolygon($x, $y, $zone->polygon),
        );
    }

    /** @param array<int, array<int, float|int>> $polygon */
    private function pointInPolygon(float $x, float $y, array $polygon): bool
    {
        $inside = false;
        for ($i = 0, $j = count($polygon) - 1; $i < count($polygon); $j = $i++) {
            [$xi, $yi] = $polygon[$i];
            [$xj, $yj] = $polygon[$j];
            if (($yi > $y) !== ($yj > $y) && $x < ($xj - $xi) * ($y - $yi) / (($yj - $yi) ?: 0.000001) + $xi) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }
}
