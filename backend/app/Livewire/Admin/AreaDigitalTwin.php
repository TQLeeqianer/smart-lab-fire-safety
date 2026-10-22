<?php

namespace App\Livewire\Admin;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\SafetyDrill;
use App\Models\SensorNode;
use App\Services\ActivityLogger;
use App\Services\AlertLifecycleService;
use App\Services\DigitalTwinPresentationService;
use App\Services\IncidentReplayService;
use App\Services\SafetyDrillPresentationService;
use App\Services\SensorHealthService;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class AreaDigitalTwin extends Component
{
    public Area $area;

    public string $mode = 'live';

    public bool $editMode = false;

    public bool $canManage = false;

    public bool $presentationMode = false;

    public ?int $replayAlertId = null;

    public ?array $replay = null;

    public ?int $drillId = null;

    public ?string $selectedKind = null;

    public ?int $selectedId = null;

    public array $zoneNames = [];

    public array $zoneRisks = [];

    public function mount(Area $area, bool $presentationMode = false, ?int $replayAlertId = null, ?int $drillId = null): void
    {
        $user = auth()->user();
        abort_unless($user?->hasPermission('dashboard.view') || $user?->hasPermission('settings.manage'), 403);
        $this->canManage = $user->hasPermission('settings.manage');
        abort_unless($this->canManage || FloorPlan::resolveForArea($area, $user), 403, 'No published digital twin is available for this area.');
        $this->area = $area;
        $this->replayAlertId = $replayAlertId;
        $this->drillId = $drillId;
        $this->presentationMode = $presentationMode || $replayAlertId !== null || $drillId !== null;

        if ($drillId !== null) {
            abort_unless($user->hasPermission('drill.view'), 403);
            abort_unless(SafetyDrill::query()->where('area_id', $area->id)->find($drillId), 404);
        }

        if ($replayAlertId !== null) {
            abort_unless($user->hasPermission('alert.view'), 403);
            $alert = AlertEvent::query()
                ->with('safetyDrill')
                ->whereIn('node_id', $area->sensorNodes()->select('id'))
                ->find($replayAlertId);
            abort_unless($alert, 404);
            abort_if($alert->safetyDrill && ! $user->hasPermission('drill.view'), 403);

            $plan = FloorPlan::resolveForArea($area, $user);
            abort_if(! $plan && ! $this->canManage, 403, 'No published digital twin is available for this incident.');
            $this->replay = app(IncidentReplayService::class)->forAlert($area, $plan, $alert);
        }

        $this->syncZoneFields();
    }

    public function acknowledgeIncident(int $alertId, AlertLifecycleService $lifecycle): void
    {
        abort_unless(auth()->user()?->hasPermission('alert.acknowledge'), 403);
        $alert = AlertEvent::query()
            ->whereIn('node_id', $this->area->sensorNodes()->select('id'))
            ->find($alertId);
        abort_unless($alert, 404);

        $lifecycle->acknowledge($alert, auth()->user(), 'Acknowledged from Incident Command Centre');
    }

    public function toggleEditMode(): void
    {
        $this->authorizeManagement();
        $this->editMode = ! $this->editMode;
    }

    public function setMode(string $mode): void
    {
        $this->mode = in_array($mode, ['live', 'assets', 'risk'], true) ? $mode : 'live';
    }

    /** @param array<int, array<int, float|int>> $points */
    public function saveZone(string $name, array $points, ActivityLogger $logger, string $risk = 'Low'): void
    {
        $this->authorizeManagement();
        $valid = count($points) >= 3 && collect($points)->every(fn ($point) => is_array($point)
            && count($point) === 2 && is_numeric($point[0]) && is_numeric($point[1])
            && $point[0] >= 0 && $point[0] <= 1 && $point[1] >= 0 && $point[1] <= 1);
        if (! $valid) {
            throw ValidationException::withMessages(['zonePoints' => 'Use at least three points inside the floor plan.']);
        }
        $plan = $this->currentPlan();
        abort_unless($plan, 404);
        $zone = $plan->zones()->create([
            'area_id' => $this->area->id,
            'name' => trim($name) ?: 'New Zone',
            'baseline_risk_level' => in_array($risk, ['Low', 'Medium', 'High', 'Critical'], true) ? $risk : 'Low',
            'polygon' => array_map(fn ($point) => [(float) $point[0], (float) $point[1]], $points),
        ]);
        $logger->record('digital_twin.zone_created', $zone, ['area_id' => $this->area->id]);
        $this->syncZoneFields();
    }

    public function positionEntity(string $kind, int $id, float $x, float $y, ?int $zoneId, ActivityLogger $logger): void
    {
        $this->authorizeManagement();
        if ($x < 0 || $x > 1 || $y < 0 || $y > 1) {
            throw ValidationException::withMessages(['placement' => 'Position must be inside the floor plan.']);
        }
        $entity = $kind === 'sensor' ? SensorNode::query()->findOrFail($id) : Asset::query()->findOrFail($id);
        if ($entity->area_id !== $this->area->id) {
            throw ValidationException::withMessages(['placement' => 'The selected item belongs to another room.']);
        }
        $zone = $zoneId ? $this->currentPlan()?->zonesForArea($this->area)->find($zoneId) : $this->zoneAt($x, $y);
        if ($zoneId && ! $zone) {
            throw ValidationException::withMessages(['placement' => 'The selected zone belongs to another room.']);
        }
        $before = $entity->only(['floor_plan_zone_id', 'map_x', 'map_y']);
        $entity->update(['map_x' => $x, 'map_y' => $y, 'floor_plan_zone_id' => $zone?->id]);
        $logger->record("digital_twin.{$kind}_positioned", $entity, ['area_id' => $this->area->id, 'before' => $before, 'after' => $entity->only(['floor_plan_zone_id', 'map_x', 'map_y'])]);
    }

    public function selectEntity(string $kind, int $id): void
    {
        $this->selectedKind = in_array($kind, ['asset', 'sensor'], true) ? $kind : null;
        $this->selectedId = $this->selectedKind ? $id : null;
    }

    public function updateZone(int $id, string $name, string $risk, ActivityLogger $logger): void
    {
        $this->authorizeManagement();
        $zone = $this->zoneForArea($id);
        $data = validator(['name' => $name, 'risk' => $risk], ['name' => ['required', 'string', 'max:255'], 'risk' => ['required', 'in:Low,Medium,High,Critical']])->validate();
        $before = $zone->only(['name', 'baseline_risk_level']);
        $zone->update(['name' => $data['name'], 'baseline_risk_level' => $data['risk']]);
        $logger->record('digital_twin.zone_updated', $zone, ['area_id' => $this->area->id, 'before' => $before, 'after' => $zone->only(['name', 'baseline_risk_level'])]);
    }

    public function deleteZone(int $id, ActivityLogger $logger): void
    {
        $this->authorizeManagement();
        $zone = $this->zoneForArea($id);
        $zone->assets()->update(['floor_plan_zone_id' => null, 'map_x' => null, 'map_y' => null]);
        $zone->sensorNodes()->update(['floor_plan_zone_id' => null, 'map_x' => null, 'map_y' => null]);
        $logger->record('digital_twin.zone_deleted', $zone, ['area_id' => $this->area->id, 'before' => $zone->only(['name', 'baseline_risk_level', 'polygon'])]);
        $zone->delete();
        $this->syncZoneFields();
    }

    public function saveZoneDetails(int $id, ActivityLogger $logger): void
    {
        $this->updateZone($id, $this->zoneNames[$id] ?? '', $this->zoneRisks[$id] ?? '', $logger);
    }

    public function render(): View
    {
        $drill = $this->drillId
            ? SafetyDrill::query()
                ->with(['floorPlan.zones', 'alertEvent.notifications', 'tasks.assignee'])
                ->where('area_id', $this->area->id)
                ->findOrFail($this->drillId)
            : null;
        $plan = $drill?->floorPlan ?? $this->currentPlan();
        $assets = $this->area->assets()->with(['assetType', 'floorPlanZone'])->get();
        $nodes = $this->area->sensorNodes()->with(['latestReading', 'floorPlanZone'])->get();
        $health = app(SensorHealthService::class);
        $nodes->each(fn (SensorNode $node) => $node->setAttribute('health_status', $health->status($node)));
        $alerts = AlertEvent::query()->with(['sensorNode', 'triggerReading', 'assetSnapshots'])->whereIn('node_id', $nodes->pluck('id'))->whereIn('alert_status', ['New', 'Acknowledged'])->mostUrgentFirst()->get();
        $alertZoneIds = $alerts->pluck('sensorNode.floor_plan_zone_id')->filter()->unique();
        $alert = $alerts->first();
        $triggerDescription = $alert ? $this->triggerDescription($alert) : null;
        $usesSnapshot = (bool) $alert?->assetSnapshots->isNotEmpty();
        $affected = ! $alert ? collect() : ($usesSnapshot ? $alert->assetSnapshots : $assets->where('floor_plan_zone_id', $alert->sensorNode?->floor_plan_zone_id));
        $affectedSource = $alert ? ($usesSnapshot ? 'Alert-time snapshot' : 'Current placement fallback') : null;
        $selected = $this->selectedKind === 'asset' ? $assets->firstWhere('id', $this->selectedId) : ($this->selectedKind === 'sensor' ? $nodes->firstWhere('id', $this->selectedId) : null);
        $presentation = $plan ? app(DigitalTwinPresentationService::class)->forArea($this->area, $plan, $drill?->alertEvent) : null;
        $drillPresentation = $drill ? app(SafetyDrillPresentationService::class)->forDrill($drill) : null;
        if ($plan && ! $drill) {
            // The page shows and edits only this area's zones, even on a shared building floor plan.
            $plan->setRelation('zones', $plan->zonesForArea($this->area)->orderBy('id')->get());
        }
        $viewport = $plan && ! $drill ? $plan->viewportForArea($this->area) : null;
        $presentationAlert = $presentation && $presentation['incident_id']
            ? AlertEvent::query()->with(['sensorNode.floorPlanZone', 'triggerReading', 'assetSnapshots', 'acknowledgements.user', 'resolver'])
                ->whereIn('node_id', $nodes->pluck('id'))
                ->find($presentation['incident_id'])
            : null;
        $presentationUsesSnapshot = (bool) $presentationAlert?->assetSnapshots->isNotEmpty();
        $presentationAffected = ! $presentationAlert
            ? collect()
            : ($presentationUsesSnapshot
                ? $presentationAlert->assetSnapshots
                : $assets->where('floor_plan_zone_id', $presentationAlert->sensorNode?->floor_plan_zone_id));
        $presentationAffectedSource = $presentationAlert
            ? ($presentationUsesSnapshot ? 'Alert-time snapshot' : 'Current placement fallback')
            : null;
        $presentationNode = $presentationAlert?->sensorNode ?? $nodes->first();
        $presentationReading = $presentationAlert?->triggerReading ?? $presentationNode?->latestReading;
        $canAcknowledge = (bool) auth()->user()?->hasPermission('alert.acknowledge');

        $allAreas = Area::query()->where('status', '!=', 'Inactive')->orderBy('name')->get()
            ->when(! $this->canManage, fn ($areas) => $areas->filter(fn (Area $option) => $option->is($this->area) || FloorPlan::resolveForArea($option, auth()->user()))->values());

        return view('livewire.admin.area-digital-twin', compact('plan', 'assets', 'nodes', 'alerts', 'alertZoneIds', 'alert', 'triggerDescription', 'affected', 'affectedSource', 'selected', 'allAreas', 'presentation', 'drillPresentation', 'presentationAlert', 'presentationAffected', 'presentationAffectedSource', 'presentationNode', 'presentationReading', 'canAcknowledge', 'viewport'));
    }

    private function zoneAt(float $x, float $y): ?FloorPlanZone
    {
        $zones = $this->currentPlan()?->zonesForArea($this->area)->get() ?? collect();

        return $zones->first(fn (FloorPlanZone $zone) => $this->pointInPolygon($x, $y, $zone->polygon));
    }

    private function zoneForArea(int $id): FloorPlanZone
    {
        $zone = $this->currentPlan()?->zonesForArea($this->area)->find($id);
        abort_unless($zone, 404);

        return $zone;
    }

    private function currentPlan(): ?FloorPlan
    {
        return FloorPlan::resolveForArea($this->area, auth()->user());
    }

    private function syncZoneFields(): void
    {
        $zones = $this->currentPlan()?->zonesForArea($this->area)->orderBy('id')->get() ?? collect();
        $this->zoneNames = $zones->pluck('name', 'id')->all();
        $this->zoneRisks = $zones->pluck('baseline_risk_level', 'id')->all();
    }

    private function authorizeManagement(): void
    {
        abort_unless($this->canManage && auth()->user()?->hasPermission('settings.manage'), 403);
    }

    private function triggerDescription(AlertEvent $alert): ?string
    {
        $reading = $alert->triggerReading;
        $thresholds = $alert->threshold_snapshot ?? [];
        if (! $reading) {
            return null;
        }

        return match ($alert->alert_type) {
            'High Temperature' => isset($thresholds['temperature_threshold'])
                ? sprintf('%.1f C exceeds the %.1f C threshold', $reading->temperature, $thresholds['temperature_threshold']) : null,
            'High Smoke Level' => isset($thresholds['smoke_threshold'])
                ? sprintf('Smoke level %d exceeds the %d threshold', $reading->smoke_level, $thresholds['smoke_threshold']) : null,
            'Flame Detected' => $reading->flame_detected ? 'Flame was detected by the sensor.' : null,
            'Rapid Temperature Rise' => isset($thresholds['rate_of_rise']['temperature_rise_per_minute'])
                ? sprintf('Rising about %.1f C a minute, still below the %.1f C threshold', $thresholds['rate_of_rise']['temperature_rise_per_minute'], $thresholds['temperature_threshold']) : null,
            'Smoke Rising' => isset($thresholds['rate_of_rise']['smoke_rise'])
                ? sprintf('Smoke rose by %d in %d seconds, still below the %d threshold', $thresholds['rate_of_rise']['smoke_rise'], $thresholds['rate_of_rise']['over_seconds'], $thresholds['smoke_threshold']) : null,
            default => null,
        };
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
