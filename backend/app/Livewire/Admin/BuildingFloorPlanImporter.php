<?php

namespace App\Livewire\Admin;

use App\Models\Area;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanFeature;
use App\Models\FloorPlanZone;
use App\Services\ActivityLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;

class BuildingFloorPlanImporter extends Component
{
    use WithFileUploads;

    public Building $building;

    public string $planName = '';

    public string $floorLabel = 'Ground';

    public $planImage;

    public string $stage = 'upload';

    public ?int $planId = null;

    /** @var list<array{id: string, confidence: float, polygon: list<list<float>>}> */
    public array $proposals = [];

    /** @var array<string, int|string|null> */
    public array $assignments = [];

    /** @var list<string> */
    public array $pendingRemovals = [];

    /**
     * Rooms being created straight from an outline, keyed by proposal id.
     *
     * @var array<string, array{code?: string, name?: string, type?: string}>
     */
    public array $newRooms = [];

    public ?string $successMessage = null;

    public function mount(Building $building): void
    {
        $this->authorizeManagement();
        $this->building = $building;
        $this->planName = $building->name.' Floor Plan';
        $this->planId = $building->floorPlans()->whereNull('area_id')->latest()->value('id');
        $this->floorLabel = $this->currentPlan()?->floor_label ?? 'Ground';
        if ($this->currentPlan()) {
            $this->loadSavedBoundaries();
            $this->stage = 'review';
        }
    }

    public function switchPlan(int $planId): void
    {
        $this->authorizeManagement();
        $plan = $this->building->floorPlans()->whereNull('area_id')->findOrFail($planId);
        $this->planId = $plan->id;
        $this->floorLabel = $plan->floor_label ?? 'Ground';
        $this->planName = $plan->name;
        $this->reset('planImage', 'successMessage');
        $this->resetErrorBag();
        $this->loadSavedBoundaries();
        $this->stage = 'review';
    }

    public function startUpload(): void
    {
        $this->authorizeManagement();
        $this->reset('planImage', 'successMessage');
        $this->resetErrorBag();
        $this->stage = 'upload';
    }

    public function cancelUpload(): void
    {
        $this->authorizeManagement();
        $this->reset('planImage');
        $this->resetErrorBag();
        $this->stage = $this->currentPlan() ? 'review' : 'upload';
    }

    public function editBoundaries(): void
    {
        $this->authorizeManagement();
        $this->loadSavedBoundaries();
        $this->successMessage = null;
        $this->stage = 'review';
    }

    public function publishPlan(): void
    {
        $this->authorizeManagement();
        $plan = $this->currentPlan();
        if (! $plan || ! $plan->zones()->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)->exists()) {
            $this->addError('publish', 'Confirm at least one room boundary before publishing.');

            return;
        }

        $before = $plan->status;
        $plan->update(['status' => 'Published']);
        app(ActivityLogger::class)->record('floor_plan.status_changed', $plan, [
            'building_id' => $this->building->id,
            'before' => ['status' => $before],
            'after' => ['status' => 'Published'],
        ]);
        $this->successMessage = 'Floor plan published. Viewers can now open the 3D rooms.';
    }

    public function saveUpload(): void
    {
        $this->authorizeManagement();
        $data = $this->validate([
            'planName' => ['required', 'string', 'max:255'],
            'floorLabel' => ['required', 'string', 'max:100'],
            'planImage' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:10240'],
        ]);
        $path = $this->planImage->store('floor-plans', 'public');
        $existing = $this->building->floorPlans()->whereNull('area_id')->where('floor_label', $data['floorLabel'])->latest()->first();
        if ($existing) {
            // Same floor: swap the drawing but keep its outlines, doors and exits for review. Hidden until republished.
            $before = $existing->only(['image_path', 'status']);
            $existing->update(['name' => $data['planName'], 'image_path' => $path, 'status' => 'Draft']);
            app(ActivityLogger::class)->record('digital_twin.floor_plan_image_replaced', $existing, [
                'building_id' => $this->building->id,
                'floor_label' => $data['floorLabel'],
                'before' => $before,
            ]);
            $this->planId = $existing->id;
            $this->reset('planImage');
            $this->loadSavedBoundaries();
            $this->successMessage = 'Image replaced. Check the saved outlines against the new drawing, then publish again.';
            $this->stage = 'review';

            return;
        }
        $plan = FloorPlan::query()->create([
            'building_id' => $this->building->id,
            'area_id' => null,
            'name' => $data['planName'],
            'floor_label' => $data['floorLabel'],
            'location' => $this->building->name,
            'image_path' => $path,
            'scan_source' => 'contour-import',
            'status' => 'Draft',
            'created_by' => auth()->id(),
        ]);
        app(ActivityLogger::class)->record('digital_twin.floor_plan_imported', $plan, [
            'building_id' => $this->building->id,
            'floor_label' => $data['floorLabel'],
        ]);
        $this->planId = $plan->id;
        $this->reset('planImage', 'proposals', 'assignments', 'pendingRemovals', 'successMessage');
        $this->stage = 'review';
    }

    /**
     * @param  array<int, mixed>  $proposals
     * @param  ?string  $drawnId  the outline just drawn by hand, given to $roomId or else to the only room still missing
     */
    public function setProposals(array $proposals, ?string $drawnId = null, ?int $roomId = null): void
    {
        $this->authorizeManagement();
        try {
            $validated = validator(['proposals' => $proposals], [
                'proposals' => ['required', 'array', 'min:1'],
                'proposals.*.id' => ['required', 'string', 'max:80', 'distinct'],
                'proposals.*.confidence' => ['nullable', 'numeric', 'between:0,1'],
                'proposals.*.polygon' => ['required', 'array', 'min:3'],
                'proposals.*.polygon.*' => ['required', 'array', 'size:2'],
                'proposals.*.polygon.*.*' => ['required', 'numeric', 'between:0,1'],
            ])->validate();
        } catch (ValidationException) {
            $this->addError('proposals', 'Every room needs a valid closed boundary inside the floor plan.');

            return;
        }

        $this->resetErrorBag('proposals');
        $this->proposals = array_values(array_map(static fn (array $proposal): array => [
            'id' => $proposal['id'],
            'confidence' => (float) ($proposal['confidence'] ?? 0),
            'polygon' => array_map(static fn (array $point): array => [(float) $point[0], (float) $point[1]], $proposal['polygon']),
        ], $validated['proposals']));

        if ($drawnId !== null && collect($this->proposals)->contains('id', $drawnId)) {
            $unmarked = $this->unmarkedRooms()->pluck('id');
            $room = $roomId !== null ? $unmarked->first(fn (int $id): bool => $id === $roomId) : ($unmarked->count() === 1 ? $unmarked->first() : null);
            if ($room !== null) {
                $this->assignments[$drawnId] = $room;
                $this->resetErrorBag('assignments');
            }
        }
    }

    public function deleteProposal(string $proposalId): void
    {
        $this->authorizeManagement();
        $this->proposals = array_values(array_filter(
            $this->proposals,
            static fn (array $proposal): bool => $proposal['id'] !== $proposalId,
        ));
        unset($this->assignments[$proposalId]);
        $this->pendingRemovals = [];
    }

    /** Creates a room in this building from an outline, so rooms do not have to exist before the plan is marked. */
    public function createRoomFromOutline(string $proposalId): void
    {
        $this->authorizeManagement();
        abort_unless(collect($this->proposals)->contains('id', $proposalId), 404);
        $key = 'newRooms.'.$proposalId;
        $data = validator(['room' => $this->newRooms[$proposalId] ?? []], [
            'room.code' => ['required', 'string', 'max:100', Rule::unique('areas', 'room_code')->where('building_id', $this->building->id)],
            'room.name' => ['required', 'string', 'max:255'],
            'room.type' => ['nullable', 'in:Laboratory,Storage,Server Room,Workshop,Other'],
        ], [], ['room.code' => 'room code', 'room.name' => 'room name']);
        if ($data->fails()) {
            foreach ($data->errors()->messages() as $field => $messages) {
                $this->addError($key.'.'.str($field)->after('room.'), $messages[0]);
            }

            return;
        }
        $room = $data->validated()['room'];
        $roomCode = strtoupper(trim($room['code']));
        $area = Area::query()->create([
            'building_id' => $this->building->id,
            'code' => Area::systemCodeFor($this->building, $roomCode),
            'name' => trim($room['name']),
            'area_type' => $room['type'] ?? 'Laboratory',
            'building' => $this->building->name,
            'floor' => $this->currentPlan()?->floor_label ?? $this->floorLabel,
            'room_code' => $roomCode,
            'status' => 'Active',
        ]);
        app(ActivityLogger::class)->record('room.created', $area, ['room_id' => $area->id, 'source' => 'floor_plan_outline', 'after' => $area->only(['code', 'name', 'room_code', 'floor'])]);
        $this->assignments[$proposalId] = $area->id;
        unset($this->newRooms[$proposalId]);
        $this->resetErrorBag([$key.'.code', $key.'.name', $key.'.type', 'assignments']);
    }

    public function unpublishPlan(): void
    {
        $this->authorizeManagement();
        $plan = $this->currentPlan();
        if (! $plan || $plan->status !== 'Published') {
            return;
        }
        $plan->update(['status' => 'Draft']);
        app(ActivityLogger::class)->record('floor_plan.status_changed', $plan, [
            'building_id' => $this->building->id,
            'before' => ['status' => 'Published'],
            'after' => ['status' => 'Draft'],
        ]);
        $this->successMessage = 'Floor plan moved back to Draft. Only managers can see it.';
    }

    public function saveFeature(string $type, int $areaId, float $x, float $y, float $rotation): void
    {
        $this->authorizeManagement();
        $plan = $this->currentPlan();
        $room = $this->building->rooms()->find($areaId);
        if (! $plan
            || ! $room
            || ! in_array($type, [FloorPlanFeature::TYPE_DOOR, FloorPlanFeature::TYPE_EMERGENCY_EXIT], true)
            || $x < 0 || $x > 1 || $y < 0 || $y > 1
            || $rotation < -360 || $rotation > 360) {
            $this->addError('feature', 'Place a valid door or emergency exit inside a room on this floor plan.');

            return;
        }

        $feature = $plan->features()->create([
            'area_id' => $room->id,
            'feature_type' => $type,
            'label' => $type === FloorPlanFeature::TYPE_DOOR ? 'Door' : 'Emergency Exit',
            'map_x' => $x,
            'map_y' => $y,
            'rotation_deg' => $rotation,
        ]);
        app(ActivityLogger::class)->record('digital_twin.feature_placed', $feature, [
            'building_id' => $this->building->id,
            'floor_plan_id' => $plan->id,
            'area_id' => $room->id,
        ]);
        $this->resetErrorBag('feature');
    }

    public function deleteFeature(int $featureId): void
    {
        $this->authorizeManagement();
        $feature = $this->currentPlan()?->features()->findOrFail($featureId);
        app(ActivityLogger::class)->record('digital_twin.feature_removed', $feature, [
            'building_id' => $this->building->id,
            'floor_plan_id' => $feature->floor_plan_id,
            'area_id' => $feature->area_id,
            'feature_type' => $feature->feature_type,
        ]);
        $feature->delete();
    }

    /** @param array<string, int|string|null> $assignments */
    public function confirmRoomBoundaries(array $assignments = [], bool $removeMissing = false): void
    {
        $this->authorizeManagement();
        $plan = $this->currentPlan();
        if (! $plan || $this->proposals === []) {
            $this->addError('assignments', 'Upload a floor plan and confirm at least one room boundary.');

            return;
        }

        $assignments = array_replace($this->assignments, $assignments);
        $proposalIds = collect($this->proposals)->pluck('id')->all();
        $assignedRoomIds = collect($proposalIds)->map(fn (string $id): int => (int) ($assignments[$id] ?? 0));
        $validRoomIds = $this->building->rooms()->pluck('id');
        if ($assignedRoomIds->contains(0)
            || $assignedRoomIds->unique()->count() !== $assignedRoomIds->count()
            || $assignedRoomIds->diff($validRoomIds)->isNotEmpty()) {
            $this->addError('assignments', 'Assign each detected boundary to one unique room in this building.');

            return;
        }

        $missingBoundaries = $plan->zones()
            ->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)
            ->whereNotIn('area_id', $assignedRoomIds->all())
            ->orderBy('name')
            ->get();
        if ($missingBoundaries->isNotEmpty() && ! $removeMissing) {
            $this->pendingRemovals = $missingBoundaries->pluck('name')->all();
            $this->addError('assignments', 'Saved rooms not in this list will lose their boundary: '.implode(', ', $this->pendingRemovals).'.');

            return;
        }

        DB::transaction(function () use ($plan, $assignedRoomIds, $assignments, $missingBoundaries): void {
            foreach ($this->proposals as $proposal) {
                $roomId = (int) ($assignments[$proposal['id']] ?? 0);
                $room = $this->building->rooms()->findOrFail($roomId);
                $boundary = $plan->zones()->firstOrNew([
                    'area_id' => $room->id,
                    'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY,
                ]);
                if (! $boundary->exists) {
                    // Zone type and risk are set in the builder; a re-import only redraws the outline.
                    $boundary->zone_type = FloorPlanZone::TYPE_OPERATIONAL;
                    $boundary->baseline_risk_level = 'Low';
                }
                $boundary->fill(['name' => $room->name, 'polygon' => $proposal['polygon']])->save();
            }

            $plan->zones()->whereKey($missingBoundaries->modelKeys())->delete();
            app(ActivityLogger::class)->record('digital_twin.room_boundaries_confirmed', $plan, [
                'building_id' => $this->building->id,
                'room_ids' => $assignedRoomIds->values()->all(),
            ]);
        });

        $this->resetErrorBag('assignments');
        $this->pendingRemovals = [];
        $this->successMessage = 'Room boundaries saved';
        $this->stage = 'complete';
    }

    public function render(): View
    {
        $plan = $this->currentPlan();
        $rooms = $this->building->rooms()->orderBy('floor')->orderBy('room_code')->get();
        $features = $plan?->features()->with('room')->orderBy('id')->get() ?? collect();
        $mappedRooms = $plan
            ? $rooms->whereIn('id', $plan->zones()->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)->pluck('area_id'))->values()
            : collect();

        $plans = $this->building->floorPlans()->whereNull('area_id')->orderBy('floor_label')->get(['id', 'name', 'floor_label', 'status']);

        $unmarkedRooms = $this->unmarkedRooms();

        return view('livewire.admin.building-floor-plan-importer', compact('plan', 'plans', 'rooms', 'features', 'mappedRooms', 'unmarkedRooms'));
    }

    /**
     * Rooms with no outline in this review and none saved on another floor plan.
     *
     * @return Collection<int, Area>
     */
    private function unmarkedRooms(): Collection
    {
        $outlined = collect($this->proposals)->map(fn (array $proposal): int => (int) ($this->assignments[$proposal['id']] ?? 0));
        $elsewhere = FloorPlanZone::query()
            ->whereIn('floor_plan_id', $this->building->floorPlans()->whereKeyNot($this->currentPlan()?->id)->select('id'))
            ->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)
            ->whereNotNull('area_id')
            ->pluck('area_id');

        return $this->building->rooms()->whereNotIn('id', $outlined->merge($elsewhere))->orderBy('room_code')->get();
    }

    private function loadSavedBoundaries(): void
    {
        $boundaries = $this->currentPlan()?->zones()
            ->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)
            ->whereNotNull('area_id')
            ->orderBy('id')
            ->get() ?? collect();

        $this->proposals = $boundaries->map(static fn (FloorPlanZone $zone): array => [
            'id' => 'saved-'.$zone->id,
            'confidence' => 1.0,
            'polygon' => array_map(static fn (array $point): array => [(float) $point[0], (float) $point[1]], $zone->polygon ?? []),
        ])->filter(static fn (array $proposal): bool => count($proposal['polygon']) >= 3)->values()->all();
        $this->assignments = $boundaries->mapWithKeys(static fn (FloorPlanZone $zone): array => ['saved-'.$zone->id => $zone->area_id])->all();
        $this->pendingRemovals = [];
    }

    private function currentPlan(): ?FloorPlan
    {
        $plans = $this->building->floorPlans()->whereNull('area_id');

        return ($this->planId ? (clone $plans)->find($this->planId) : null) ?? $plans->latest()->first();
    }

    private function authorizeManagement(): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
    }
}
