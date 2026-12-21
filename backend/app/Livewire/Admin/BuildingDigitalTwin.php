<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\ManagesBuildingsAndRooms;
use App\Models\AlertEvent;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\MusterPoint;
use App\Models\SensorNode;
use App\Models\SystemSetting;
use App\Services\ActivityLogger;
use App\Services\AssetPhotoRecognitionService;
use App\Services\BuildingSetupProgress;
use App\Services\RollCallService;
use App\Services\RoomRisk;
use App\Support\PlanGeometry;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class BuildingDigitalTwin extends Component
{
    use ManagesBuildingsAndRooms;

    public Building $building;

    public ?int $selectedFloorPlanId = null;

    /** In the address so the setup steps can open a room straight away (e.g. to place its sensor). */
    #[Url(as: 'room', except: null)]
    public ?int $selectedRoomId = null;

    public ?int $selectedAssetId = null;

    public string $mode = 'live';

    /** Set when the user arrives straight after creating the building. */
    #[Url(as: 'new', except: false)]
    public bool $justCreated = false;

    public bool $editingBuilding = false;

    public ?string $successMessage = null;

    /** The sensor waiting for a click on the plan to say where it is installed. */
    public ?int $placingSensorId = null;

    public string $newSensorCode = '';

    public string $assemblyPointName = '';

    /** Where the assembly point is, as "latitude, longitude" (copied from Google Maps). "I am safe" there is accepted. */
    public string $assemblyPointLocation = '';

    /** A second place for a day the main one is closed. Roll call can switch everyone to it with one button. */
    public string $backupPointName = '';

    public string $backupPointLocation = '';

    /** The equipment item waiting for a click on the plan to say where it stands. */
    public ?int $placingAssetId = null;

    public string $newAssetName = '';

    /** An existing kind's id, or "new" to name a kind right here instead of going to Equipment kinds first. */
    public int|string|null $newAssetTypeId = null;

    public string $newKindName = '';

    public string $newKindCategory = 'General';

    public int|float|string $newAssetValue = 0;

    /** Chemicals and amounts inside, read to the fire brigade. */
    public string $newAssetContents = '';

    public string $newSensorLocation = '';

    /** Shown once after a sensor is added: it goes into the ESP32 firmware and is stored only as a hash. */
    public ?string $newDeviceKey = null;

    public ?string $newDeviceKeyFor = null;

    public function mount(Building $building): void
    {
        $user = auth()->user();
        abort_unless($user?->hasPermission('dashboard.view') || $user?->hasPermission('settings.manage'), 403);

        $this->building = $building;
        $this->selectedFloorPlanId = $building->floorPlans()->visibleTo($user)->latest()->value('id');
        $point = MusterPoint::query()->where('building_id', $building->id)->first();
        $this->assemblyPointName = $point?->name ?? '';
        $this->assemblyPointLocation = $point?->latitude !== null && $point?->longitude !== null ? $point->latitude.', '.$point->longitude : '';
        $this->backupPointName = $point?->backup_name ?? '';
        $this->backupPointLocation = $point?->backup_latitude !== null && $point?->backup_longitude !== null ? $point->backup_latitude.', '.$point->backup_longitude : '';
        $this->areaFloor = $building->floorPlans()->whereNull('area_id')->orderBy('floor_label')->value('floor_label') ?? 'Ground';
    }

    protected function scopedBuildingId(): ?int
    {
        return $this->building->id;
    }

    public function startEditingBuilding(): void
    {
        $this->editBuilding($this->building->id);
        $this->editingBuilding = true;
    }

    public function stopEditingBuilding(): void
    {
        $this->cancelBuildingEdit();
        $this->editingBuilding = false;
    }

    public function saveBuilding(ActivityLogger $logger): void
    {
        $this->buildingEditId = $this->building->id;
        $this->building = $this->storeBuilding($logger);
        $this->editingBuilding = false;
    }

    public function saveArea(ActivityLogger $logger): void
    {
        $room = $this->storeArea($logger);
        $this->justCreated = false;
        $this->selectedRoomId = $room->id;
    }

    public function selectFloorPlan(int $id): void
    {
        $this->selectedFloorPlanId = $this->building->floorPlans()->visibleTo(auth()->user())->findOrFail($id)->id;
        $this->selectedRoomId = null;
        $this->selectedAssetId = null;
    }

    public function selectRoom(int $id): void
    {
        $room = $this->building->rooms()->findOrFail($id);
        $this->selectedRoomId = $room->id;
        $this->selectedAssetId = null;
        $this->placingSensorId = null;
        // From the rooms list: show that room's floor, so its equipment panel opens beside the plan.
        $planId = $this->building->floorPlans()->visibleTo(auth()->user())->whereHas('zones', fn ($query) => $query->where('area_id', $room->id))->value('id');
        if ($planId) {
            $this->selectedFloorPlanId = $planId;
        }
    }

    /** Publishing a floor plan is what lets the staff app show its rooms. */
    public function publishFloorPlan(int $id, ActivityLogger $logger): void
    {
        $this->authorizePlaceManagement();
        $plan = $this->buildingPlans()->findOrFail($id);
        if (! $plan->zones()->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)->exists()) {
            $this->addError('publish', 'Mark at least one room on this floor plan before publishing it.');

            return;
        }
        $before = $plan->status;
        $plan->update(['status' => FloorPlan::STATUS_PUBLISHED]);
        $logger->record('floor_plan.status_changed', $plan, ['building_id' => $this->building->id, 'before' => ['status' => $before], 'after' => ['status' => FloorPlan::STATUS_PUBLISHED]]);
        $this->resetErrorBag('publish');
        $this->successMessage = ($plan->floor_label ?: $plan->name).' published. Its rooms now show in the staff app.';
    }

    /** Adds an item to the selected room, watched by the room's sensor, and goes straight on to placing it. */
    public function addEquipment(ActivityLogger $logger): void
    {
        abort_unless(auth()->user()?->hasPermission('asset.manage') || auth()->user()?->hasPermission('settings.manage'), 403);
        $room = $this->building->rooms()->findOrFail((int) $this->selectedRoomId);
        // Every item is watched by a sensor in its room, so a room without one cannot take equipment yet.
        $nodeId = $room->sensorNodes()->where('node_status', '!=', 'Inactive')->orderBy('node_code')->value('id');
        if (! $nodeId) {
            $this->addError('newAssetName', 'Add a sensor to this room first (Sensors in this room, above). Its equipment is watched by that sensor.');

            return;
        }
        $newKind = $this->newAssetTypeId === 'new';
        $data = $this->validate([
            'newAssetName' => ['required', 'string', 'max:255'],
            'newAssetTypeId' => $newKind ? ['required'] : ['required', 'exists:asset_types,id'],
            'newKindName' => $newKind ? ['required', 'string', 'max:120'] : ['nullable'],
            'newKindCategory' => $newKind ? ['required', Rule::in(AssetPhotoRecognitionService::CATEGORIES)] : ['nullable'],
            'newAssetValue' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'newAssetContents' => ['nullable', 'string', 'max:500'],
        ], [], ['newAssetName' => 'name', 'newAssetTypeId' => 'kind', 'newKindName' => 'new kind', 'newKindCategory' => 'group', 'newAssetValue' => 'value', 'newAssetContents' => 'what is inside']);
        if ($newKind) {
            // A kind with the same name is reused, so typing "Fridge" twice does not make two kinds.
            $type = AssetType::query()->whereRaw('lower(name) = ?', [Str::lower(trim($data['newKindName']))])->first()
                ?? AssetType::query()->create(['name' => trim($data['newKindName']), 'category' => $data['newKindCategory'], 'default_risk_level' => $data['newKindCategory'] === 'Chemical' ? 'High' : 'Medium', 'is_active' => true]);
            if ($type->wasRecentlyCreated) {
                $logger->record('asset_type.created', $type, ['source' => 'building_page', 'after' => $type->only(['name', 'category', 'default_risk_level'])]);
            }
        } else {
            $type = AssetType::query()->findOrFail($data['newAssetTypeId']);
        }
        $asset = Asset::query()->create([
            'node_id' => $nodeId,
            'area_id' => $room->id,
            'asset_type_id' => $type->id,
            'asset_code' => Asset::nextCodeFor($type),
            'asset_name' => trim($data['newAssetName']),
            'asset_type' => $type->name,
            'location' => $room->name,
            'estimated_value' => $data['newAssetValue'],
            'contents' => trim((string) $data['newAssetContents']) ?: null,
            'asset_status' => 'Active',
        ]);
        $logger->record('asset.created', $asset, ['area_id' => $room->id, 'after' => $asset->only(['area_id', 'asset_type_id', 'node_id', 'asset_name', 'estimated_value'])]);
        $this->reset('newAssetName', 'newAssetTypeId', 'newAssetContents', 'newKindName', 'newKindCategory');
        $this->newAssetValue = 0;
        $this->successMessage = $asset->asset_name.' added to '.$room->name.'. Click on the plan to place it.';
        $this->placingSensorId = null;
        $this->placingAssetId = $asset->id;
    }

    public function startPlacingAsset(int $id): void
    {
        abort_unless(auth()->user()?->hasPermission('asset.manage') || auth()->user()?->hasPermission('settings.manage'), 403);
        $this->placingAssetId = Asset::query()->where('area_id', $this->selectedRoomId)->whereHas('area', fn ($query) => $query->where('building_id', $this->building->id))->findOrFail($id)->id;
        $this->placingSensorId = null;
        $this->resetErrorBag('placement');
    }

    /** The assembly point is part of setting up a building: a fire alert starts its roll call there. */
    public function saveAssemblyPoint(RollCallService $rollCalls): void
    {
        $this->authorizePlaceManagement();
        $place = ['nullable', 'string', 'max:80', 'regex:/^\s*-?\d{1,2}(\.\d+)?\s*,\s*-?\d{1,3}(\.\d+)?\s*$/'];
        $this->validate([
            'assemblyPointName' => ['required', 'string', 'max:120'],
            'assemblyPointLocation' => $place,
            'backupPointName' => ['nullable', 'string', 'max:120', 'different:assemblyPointName'],
            'backupPointLocation' => $place,
        ], [
            'assemblyPointName.required' => 'Name the assembly point, for example Car park A.',
            'assemblyPointLocation.regex' => 'Paste it as latitude, longitude, for example 1.533161, 103.679852.',
            'backupPointLocation.regex' => 'Paste it as latitude, longitude, for example 1.533161, 103.679852.',
            'backupPointName.different' => 'The backup must be a different place from the main assembly point.',
        ]);
        if (trim($this->backupPointName) === '' && trim($this->backupPointLocation) !== '') {
            $this->addError('backupPointName', 'Name the backup point too, for example Field behind Block C.');

            return;
        }
        $location = $this->mapPlace('assemblyPointLocation');
        $backup = $this->mapPlace('backupPointLocation');
        if ($location === false || $backup === false) {
            return;
        }
        $point = $rollCalls->setUp($this->building, trim($this->assemblyPointName), $location);
        $point->update(['backup_name' => trim($this->backupPointName) ?: null, 'backup_latitude' => $backup[0] ?? null, 'backup_longitude' => $backup[1] ?? null]);
        $this->assemblyPointLocation = $location ? $location[0].', '.$location[1] : '';
        $this->backupPointLocation = $backup ? $backup[0].', '.$backup[1] : '';
        $this->successMessage = 'Assembly point saved: '.$point->name.($location ? ', with its place on the map' : '')
            .($point->hasBackup() ? '. Backup: '.$point->backup_name : '').'. Print its QR poster in Roll call and put it up there.';
    }

    /** @return array{0: float, 1: float}|null|false A place typed as "latitude, longitude"; null when empty, false (with an error) when off the map. */
    private function mapPlace(string $field): array|null|false
    {
        if (trim($this->{$field}) === '') {
            return null;
        }
        [$lat, $lng] = array_map(fn ($part) => (float) trim($part), explode(',', $this->{$field}));
        if (abs($lat) > 90 || abs($lng) > 180) {
            $this->addError($field, 'That is not a place on the map.');

            return false;
        }

        return [round($lat, 7), round($lng, 7)];
    }

    /** Adds a sensor to the selected room and goes straight on to placing it. */
    public function addSensor(ActivityLogger $logger): void
    {
        $this->authorizePlaceManagement();
        $room = $this->building->rooms()->findOrFail((int) $this->selectedRoomId);
        $data = $this->validate([
            'newSensorCode' => ['required', 'string', 'max:100', Rule::unique('sensor_nodes', 'node_code')],
            'newSensorLocation' => ['nullable', 'string', 'max:255'],
        ], [], ['newSensorCode' => 'sensor code']);
        $thresholds = SystemSetting::settingValue('sensor_thresholds', []);
        $deviceKey = Str::random(40);
        $node = SensorNode::query()->create([
            'node_code' => strtoupper(trim($data['newSensorCode'])),
            'area_id' => $room->id,
            'location' => trim($data['newSensorLocation'] ?? '') ?: $room->name,
            'temperature_threshold' => (float) ($thresholds['temperature_threshold'] ?? 45),
            'smoke_threshold' => (int) ($thresholds['smoke_threshold'] ?? 450),
            'flame_threshold' => (bool) ($thresholds['flame_threshold'] ?? true),
            'use_global_thresholds' => true,
            'node_status' => 'Active',
            'device_key_hash' => Hash::make($deviceKey),
        ]);
        $logger->record('sensor_node.created', $node, ['area_id' => $room->id, 'after' => $node->only(['area_id', 'node_code', 'node_status'])]);
        $this->reset('newSensorCode', 'newSensorLocation');
        $this->newDeviceKey = $deviceKey;
        $this->newDeviceKeyFor = $node->node_code;
        $this->placingSensorId = $node->id;
    }

    public function startPlacingSensor(int $id): void
    {
        $this->authorizePlaceManagement();
        $this->placingSensorId = $this->selectedRoomSensors()->findOrFail($id)->id;
        $this->placingAssetId = null;
        $this->resetErrorBag('placement');
    }

    /** Takes an item out of the room. It is only hidden, so Equipment > Show removed can bring it back. */
    public function removeAsset(int $id, ActivityLogger $logger): void
    {
        abort_unless(auth()->user()?->hasPermission('asset.manage') || auth()->user()?->hasPermission('settings.manage'), 403);
        $asset = Asset::query()->where('area_id', $this->selectedRoomId)->whereHas('area', fn ($query) => $query->where('building_id', $this->building->id))->findOrFail($id);
        $logger->record('asset.deleted', $asset, ['area_id' => $asset->area_id, 'before' => $asset->only(['area_id', 'asset_type_id', 'node_id', 'floor_plan_zone_id', 'map_x', 'map_y', 'asset_name', 'estimated_value', 'asset_status'])]);
        $asset->delete();
        if ($this->placingAssetId === $id) {
            $this->placingAssetId = null;
        }
        $this->successMessage = $asset->asset_name.' removed. Bring it back from Equipment with Show removed.';
    }

    /** Takes a sensor out of the room. Its readings and alerts are kept, and Sensor nodes > Show removed can bring it back. */
    public function removeSensor(int $id, ActivityLogger $logger): void
    {
        $this->authorizePlaceManagement();
        $node = $this->selectedRoomSensors()->findOrFail($id);
        if ($node->alerts()->whereIn('alert_status', ['New', 'Acknowledged'])->exists()) {
            $this->addError('removeSensor', $node->node_code.' has an open alert. Close the alert first, then remove the sensor.');

            return;
        }
        $node->update(['node_status' => 'Inactive']);
        $logger->record('sensor_node.deleted', $node, ['area_id' => $node->area_id, 'node_code' => $node->node_code]);
        $node->delete();
        if ($this->placingSensorId === $id) {
            $this->placingSensorId = null;
        }
        $this->successMessage = $node->node_code.' removed from this room. Bring it back from Sensor nodes with Show removed.';
    }

    public function cancelPlacingSensor(): void
    {
        $this->placingSensorId = null;
        $this->placingAssetId = null;
        $this->resetErrorBag('placement');
    }

    public function dismissDeviceKey(): void
    {
        $this->newDeviceKey = null;
        $this->newDeviceKeyFor = null;
    }

    /** Saves where the sensor is installed: a click inside its room's outline on the floor plan shown. */
    public function placeSensorAt(float $x, float $y, ActivityLogger $logger): void
    {
        if ($this->placingAssetId) {
            $this->placeAssetAt($x, $y, $logger);

            return;
        }
        $this->authorizePlaceManagement();
        $node = $this->selectedRoomSensors()->findOrFail((int) $this->placingSensorId);
        $room = $node->area;
        $plan = $this->shownPlan();
        $roomZones = $plan?->zones()->where('area_id', $room->id)->get() ?? collect();
        $boundary = $roomZones->firstWhere('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY);
        if (! $boundary) {
            $this->addError('placement', 'Mark '.$room->name.' on this floor plan first, then place its sensor.');

            return;
        }
        if ($x < 0 || $x > 1 || $y < 0 || $y > 1 || ! PlanGeometry::contains($boundary->polygon, $x, $y)) {
            $this->addError('placement', 'Click inside the outline of '.$room->name.'.');

            return;
        }
        // The smallest marked area the sensor sits in, so an alarm lights up the right part of the room.
        $zone = $roomZones->where('geometry_role', '!=', FloorPlanZone::ROLE_ROOM_BOUNDARY)
            ->first(fn (FloorPlanZone $zone) => PlanGeometry::contains($zone->polygon ?? [], $x, $y)) ?? $boundary;
        $before = $node->only(['floor_plan_zone_id', 'map_x', 'map_y']);
        $node->update(['floor_plan_zone_id' => $zone->id, 'map_x' => round($x, 4), 'map_y' => round($y, 4)]);
        $logger->record('digital_twin.sensor_positioned', $node, ['area_id' => $room->id, 'before' => $before, 'after' => $node->only(['floor_plan_zone_id', 'map_x', 'map_y'])]);
        $this->placingSensorId = null;
        $this->resetErrorBag('placement');
        $this->successMessage = $node->node_code.' placed in '.$room->name.'.';
    }

    private function placeAssetAt(float $x, float $y, ActivityLogger $logger): void
    {
        abort_unless(auth()->user()?->hasPermission('asset.manage') || auth()->user()?->hasPermission('settings.manage'), 403);
        $asset = Asset::query()->where('area_id', $this->selectedRoomId)->findOrFail((int) $this->placingAssetId);
        $room = $asset->area;
        $boundary = $this->shownPlan()?->zones()->where('area_id', $room->id)->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)->first();
        if (! $boundary) {
            $this->addError('placement', 'Mark '.$room->name.' on this floor plan first, then place its equipment.');

            return;
        }
        if ($x < 0 || $x > 1 || $y < 0 || $y > 1 || ! PlanGeometry::contains($boundary->polygon, $x, $y)) {
            $this->addError('placement', 'Click inside the outline of '.$room->name.'.');

            return;
        }
        $before = $asset->only(['floor_plan_zone_id', 'map_x', 'map_y']);
        $asset->update(['floor_plan_zone_id' => $boundary->id, 'map_x' => round($x, 4), 'map_y' => round($y, 4)]);
        $logger->record('digital_twin.asset_positioned', $asset, ['area_id' => $room->id, 'before' => $before, 'after' => $asset->only(['floor_plan_zone_id', 'map_x', 'map_y'])]);
        $this->placingAssetId = null;
        $this->resetErrorBag('placement');
        $this->successMessage = $asset->asset_name.' placed in '.$room->name.'. Alerts now say how far it is from the sensor.';
    }

    private function selectedRoomSensors()
    {
        return SensorNode::query()->whereHas('area', fn ($query) => $query->where('building_id', $this->building->id))
            ->where('area_id', $this->selectedRoomId);
    }

    private function buildingPlans()
    {
        return $this->building->floorPlans()->whereNull('area_id');
    }

    private function shownPlan(): ?FloorPlan
    {
        $plans = $this->building->floorPlans()->visibleTo(auth()->user());

        return (clone $plans)->find($this->selectedFloorPlanId) ?? $plans->orderBy('floor_label')->orderBy('name')->first();
    }

    public function selectAsset(int $id): void
    {
        $asset = Asset::query()->whereHas('area', fn ($query) => $query->where('building_id', $this->building->id))->findOrFail($id);
        $this->selectedAssetId = $asset->id;
        $this->selectedRoomId = $asset->area_id;
    }

    public function setMode(string $mode): void
    {
        $this->mode = in_array($mode, ['live', 'assets', 'risk'], true) ? $mode : 'live';
    }

    public function render(BuildingSetupProgress $setupProgress): View
    {
        $floorPlans = $this->building->floorPlans()->visibleTo(auth()->user())->with('zones')->orderBy('floor_label')->orderBy('name')->get();
        $plan = $floorPlans->firstWhere('id', $this->selectedFloorPlanId) ?? $floorPlans->first();
        $rooms = $this->building->rooms()->withCount(['assets', 'sensorNodes'])->withSum('assets', 'estimated_value')->orderBy('floor')->orderBy('room_code')->get();
        $roomBoundaryZones = $plan?->zones->where('geometry_role', 'RoomBoundary') ?? collect();
        $displayZones = $roomBoundaryZones->isNotEmpty() ? $roomBoundaryZones : ($plan?->zones ?? collect());
        $mappedRoomIds = $displayZones->pluck('area_id')->filter()->unique();
        $threeDReadyRoomIds = $roomBoundaryZones->pluck('area_id')->filter()->unique();
        $unmappedRooms = $rooms->whereNotIn('id', $mappedRoomIds)->values();
        $selectedRoom = $rooms->firstWhere('id', $this->selectedRoomId);
        $assets = $selectedRoom?->assets()->with(['assetType', 'sensorNode'])->orderBy('asset_name')->get() ?? collect();
        $nodes = $selectedRoom?->sensorNodes()->with('latestReading')->orderBy('node_code')->get() ?? collect();
        $alerts = AlertEvent::query()->whereIn('node_id', $nodes->pluck('id'))->whereIn('alert_status', ['New', 'Acknowledged'])->mostUrgentFirst()->get();
        $selectedAsset = $assets->firstWhere('id', $this->selectedAssetId);
        $categories = $assets->groupBy(fn (Asset $asset) => $asset->assetType?->category ?? $asset->asset_type)->map->count();
        $criticalRoomIds = AlertEvent::query()
            ->whereIn('alert_status', ['New', 'Acknowledged'])
            ->whereHas('sensorNode.area', fn ($query) => $query->where('building_id', $this->building->id))
            ->with('sensorNode:id,area_id')
            ->get()->pluck('sensorNode.area_id')->filter()->unique();
        $canManage = auth()->user()?->hasPermission('settings.manage') ?? false;
        $setup = $setupProgress->for($this->building, auth()->user());
        $setupMappedRoomIds = collect($setup['roomList'])->where('mapped', true)->map(fn (array $row) => $row['room']->id)->values();
        // What the staff app can show: rooms drawn on a published building floor plan.
        $draftPlans = $canManage ? $this->buildingPlans()->where('status', '!=', FloorPlan::STATUS_PUBLISHED)->orderBy('floor_label')->get() : collect();
        $appRoomIds = FloorPlanZone::query()->where('geometry_role', FloorPlanZone::ROLE_ROOM_BOUNDARY)
            ->whereHas('floorPlan', fn ($query) => $query->where('building_id', $this->building->id)->whereNull('area_id')->where('status', FloorPlan::STATUS_PUBLISHED))
            ->pluck('area_id')->filter()->unique()->values();
        $placingSensor = $this->placingSensorId ? $nodes->firstWhere('id', $this->placingSensorId) : null;
        $placingAsset = $this->placingAssetId ? $assets->firstWhere('id', $this->placingAssetId) : null;
        // Risk view: each room's score from the Room risk ranking, so the map shows which room needs attention first.
        $roomRisk = $this->mode === 'risk'
            ? app(RoomRisk::class)->rooms()->filter(fn (array $row) => $rooms->contains('id', $row['room']->id))->keyBy(fn (array $row) => $row['room']->id)
            : collect();
        $assetTypes = $canManage || (auth()->user()?->hasPermission('asset.manage') ?? false) ? AssetType::query()->orderBy('name')->get(['id', 'name']) : collect();

        return view('livewire.admin.building-digital-twin', compact(
            'floorPlans', 'plan', 'rooms', 'mappedRoomIds', 'unmappedRooms', 'selectedRoom', 'assets', 'nodes',
            'alerts', 'selectedAsset', 'categories', 'criticalRoomIds', 'threeDReadyRoomIds', 'canManage', 'displayZones', 'setup', 'setupMappedRoomIds', 'draftPlans', 'appRoomIds', 'placingSensor', 'placingAsset', 'assetTypes', 'roomRisk'
        ));
    }
}
