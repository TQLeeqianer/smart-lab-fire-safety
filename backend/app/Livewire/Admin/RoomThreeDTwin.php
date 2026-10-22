<?php

namespace App\Livewire\Admin;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\SafetyDrill;
use App\Services\ActivityLogger;
use App\Services\AssetAppearanceService;
use App\Services\AssetPhotoRecognitionService;
use App\Services\ChemicalStorage;
use App\Services\FirefightingAdvice;
use App\Services\RoomThreeDSceneService;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;

class RoomThreeDTwin extends Component
{
    use WithFileUploads;

    public Building $building;

    public Area $room;

    public FloorPlan $plan;

    /** @var array<string, mixed> */
    public array $scene = [];

    public bool $adding = false;

    public bool $placing = false;

    public ?int $placingAssetId = null;

    public string $itemName = '';

    public string $itemValue = '';

    /** An asset type id, or 'new' to create a type from the photo or the chosen shape. */
    public string $itemTypeChoice = '';

    public $itemPhoto;

    public string $itemRecognition = '';

    public string $newTypeName = '';

    public string $newTypeShape = 'box';

    public string $newTypeColor = '#8F9AA0';

    /** Which list sits under the room map: equipment, sensors or alerts. */
    public string $detailTab = 'equipment';

    public function mount(Building $building, Area $room): void
    {
        $user = auth()->user();
        abort_unless($user?->hasPermission('dashboard.view') || $user?->hasPermission('settings.manage'), 403);
        abort_unless((int) $room->building_id === (int) $building->id, 404);

        $plan = $building->floorPlans()->visibleTo($user)
            ->whereHas('zones', fn ($query) => $query
                ->where('area_id', $room->id)
                ->where('geometry_role', 'RoomBoundary'))
            ->latest()->firstOrFail();
        $this->building = $building;
        $this->room = $room;
        $this->plan = $plan;
        $this->scene = app(RoomThreeDSceneService::class)->build($room, $plan);
    }

    public function openAddItem(): void
    {
        $this->authorizeItems();
        $this->adding = true;
    }

    public function closeAddItem(): void
    {
        $this->reset('adding', 'placing', 'placingAssetId', 'itemName', 'itemValue', 'itemTypeChoice', 'itemPhoto', 'itemRecognition', 'newTypeName');
        $this->newTypeShape = 'box';
        $this->newTypeColor = AssetAppearanceService::SHAPE_COLORS['box'];
        $this->resetValidation();
    }

    /** A photo is recognised straight away: a matching type is picked, otherwise a new type is prepared from it. */
    public function updatedItemPhoto(): void
    {
        $this->authorizeItems();
        $this->itemRecognition = '';
        $this->validateOnly('itemPhoto', ['itemPhoto' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120']]);
        if (! $this->itemPhoto) {
            return;
        }
        $result = app(AssetPhotoRecognitionService::class)->recognize($this->itemPhoto->getRealPath(), (string) $this->itemPhoto->getMimeType());
        if (isset($result['error'])) {
            $this->itemTypeChoice = 'new';
            $this->addError('itemPhoto', $result['error']);

            return;
        }
        $name = Str::title($result['object']);
        $existing = AssetType::query()->where('is_active', true)->whereRaw('lower(name) = ?', [Str::lower($name)])->first();
        $this->itemTypeChoice = $existing ? (string) $existing->id : 'new';
        $this->newTypeName = $existing ? '' : $name;
        $this->newTypeShape = $result['shape'];
        $this->newTypeColor = $result['color'];
        if ($this->itemName === '') {
            $this->itemName = $name;
        }
        $this->itemRecognition = $existing
            ? "Recognised as {$name}. Using the existing {$existing->name} type."
            : "Recognised as {$name}. A new type will be created as ".AssetAppearanceService::SHAPES[$result['shape']].'.';
    }

    public function updatedNewTypeShape(): void
    {
        $this->newTypeColor = AssetAppearanceService::SHAPE_COLORS[$this->newTypeShape] ?? $this->newTypeColor;
    }

    /** Checks the form, then waits for a click on the 3D floor. */
    public function choosePosition(): void
    {
        $this->authorizeItems();
        $this->validate($this->itemRules());
        if (! $this->room->sensorNodes()->exists()) {
            $this->addError('placement', 'Add a sensor to this room first, so the item has a sensor watching it.');

            return;
        }
        $this->placingAssetId = null;
        $this->placing = true;
    }

    public function startPlacing(int $assetId): void
    {
        $this->authorizeItems();
        $this->room->assets()->findOrFail($assetId);
        $this->adding = true;
        $this->placingAssetId = $assetId;
        $this->placing = true;
    }

    public function cancelPlacing(): void
    {
        $this->placing = false;
        $this->placingAssetId = null;
    }

    /** Called by the 3D view with the clicked floor point in room-normalised coordinates. */
    public function placeAt(float $x, float $y, ActivityLogger $logger, AssetAppearanceService $appearances): void
    {
        $this->authorizeItems();
        if (! $this->placing) {
            return;
        }
        try {
            $point = app(RoomThreeDSceneService::class)->planPoint($this->room, $this->plan, $x, $y);
        } catch (ValidationException $exception) {
            $this->addError('placement', $exception->getMessage());

            return;
        }
        $position = ['floor_plan_zone_id' => $point['zoneId'], 'map_x' => $point['x'], 'map_y' => $point['y']];

        if ($this->placingAssetId) {
            $asset = $this->room->assets()->findOrFail($this->placingAssetId);
            $before = $asset->only(array_keys($position));
            $asset->update($position);
            $logger->record('digital_twin.asset_positioned', $asset, ['area_id' => $this->room->id, 'before' => $before, 'after' => $asset->only(array_keys($position))]);
            session()->flash('room3dNotice', "{$asset->asset_name} placed in {$this->room->name}.");
        } else {
            $data = $this->validate($this->itemRules());
            $type = $this->itemTypeChoice === 'new' ? $this->createType($logger, $appearances) : AssetType::query()->findOrFail((int) $this->itemTypeChoice);
            $asset = Asset::query()->create($position + [
                'node_id' => $this->nearestSensorId($point['x'], $point['y']),
                'area_id' => $this->room->id,
                'asset_type_id' => $type->id,
                'asset_code' => Asset::nextCodeFor($type),
                'asset_name' => $data['itemName'],
                'asset_type' => $type->name,
                'location' => $this->room->name,
                'estimated_value' => $data['itemValue'],
                'asset_status' => 'Active',
            ]);
            $logger->record('asset.created', $asset, ['area_id' => $this->room->id, 'source' => '3d_room', 'after' => $asset->only(['area_id', 'asset_type_id', 'node_id', 'floor_plan_zone_id', 'map_x', 'map_y', 'asset_name', 'estimated_value', 'asset_status'])]);
            session()->flash('room3dNotice', "{$asset->asset_name} added to {$this->room->name}.");
        }

        // Reload so the 3D scene is rebuilt with the new position.
        $this->redirectRoute('admin.buildings.rooms.twin-3d', [$this->building, $this->room], navigate: true);
    }

    public function showDetails(string $tab): void
    {
        $this->detailTab = in_array($tab, ['equipment', 'sensors', 'alerts'], true) ? $tab : 'equipment';
    }

    public function render(): View
    {
        $user = auth()->user();
        $canManage = (bool) $user?->hasPermission('asset.manage');
        $nodes = $this->room->sensorNodes()->with('latestReading')->orderBy('node_code')->get();
        $openAlerts = AlertEvent::query()->fromDevices()
            ->whereIn('node_id', $nodes->pluck('id'))
            ->whereIn('alert_status', ['New', 'Acknowledged'])
            ->latest('triggered_at')->get();
        $assets = $this->room->assets()->with(['assetType', 'sensorNode'])->orderBy('asset_name')->get();
        $risks = $assets->map(fn (Asset $asset) => $asset->assetType?->default_risk_level)->filter();
        $lastDrill = SafetyDrill::query()->where('area_id', $this->room->id)->latest('started_at')->latest('id')->first();

        return view('livewire.admin.room-three-d-twin', [
            'nodes' => $nodes,
            'openAlerts' => $openAlerts,
            'atRiskNodeIds' => $openAlerts->pluck('node_id')->unique(),
            'assets' => $assets,
            'fireAdvice' => app(FirefightingAdvice::class)->for(FirefightingAdvice::itemsFrom($assets)),
            'storageClashes' => app(ChemicalStorage::class)->rooms($this->room->id)->first()['clashes'] ?? [],
            'roomRisk' => collect(['High', 'Medium', 'Low'])->first(fn (string $level) => $risks->contains($level)) ?? 'Not set',
            'lastDrill' => $lastDrill,
            'recentAlerts' => $this->detailTab === 'alerts'
                ? AlertEvent::query()->whereIn('node_id', $nodes->pluck('id'))->with('sensorNode:id,node_code')->latest('triggered_at')->limit(10)->get()
                : collect(),
            'canManageSensors' => (bool) $user?->hasPermission('sensor.manage'),
            'canEditLayout' => (bool) $user?->hasPermission('settings.manage'),
            'canViewAlerts' => (bool) $user?->hasPermission('alert.view'),
            'canManageItems' => $canManage,
            'unplacedAssets' => $canManage
                ? $this->room->assets()->where(fn ($query) => $query->whereNull('map_x')->orWhereNull('map_y'))->orderBy('asset_name')->get(['id', 'asset_name', 'asset_type'])
                : collect(),
            'assetTypes' => $this->adding ? AssetType::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'category']) : collect(),
            'assetShapes' => AssetAppearanceService::SHAPES,
            'placingName' => $this->placingAssetId ? $this->room->assets()->whereKey($this->placingAssetId)->value('asset_name') : $this->itemName,
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    private function itemRules(): array
    {
        $newType = $this->itemTypeChoice === 'new';

        return [
            'itemName' => ['required', 'string', 'max:255'],
            'itemValue' => ['required', 'numeric', 'min:0'],
            'itemTypeChoice' => ['required', $newType ? 'in:new' : Rule::exists('asset_types', 'id')->where('is_active', true)],
            'newTypeName' => $newType ? ['required', 'string', 'max:255'] : ['nullable'],
            'newTypeShape' => $newType ? ['required', Rule::in(array_keys(AssetAppearanceService::SHAPES))] : ['nullable'],
            'newTypeColor' => $newType ? ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'] : ['nullable'],
            'itemPhoto' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
        ];
    }

    /** Reuses a type with the same name so repeated photos of one kind of item do not pile up duplicate types. */
    private function createType(ActivityLogger $logger, AssetAppearanceService $appearances): AssetType
    {
        $existing = AssetType::query()->whereRaw('lower(name) = ?', [Str::lower(trim($this->newTypeName))])->first();
        if ($existing) {
            return $existing;
        }
        $classification = $appearances->categoryForShape($this->newTypeShape);
        $type = AssetType::query()->create([
            'name' => trim($this->newTypeName),
            'category' => $classification['category'],
            'default_risk_level' => $classification['risk'],
            'is_active' => true,
        ]);
        $photoPath = $this->itemPhoto?->store('asset-type-photos', 'public');
        $appearances->save($type, $this->newTypeShape, $this->newTypeColor, $photoPath, auth()->id());
        $logger->record('asset_type.created', $type, ['source' => '3d_room', 'after' => $type->only(['name', 'category', 'default_risk_level']) + ['appearance' => ['shape' => $this->newTypeShape, 'color' => $this->newTypeColor]]]);

        return $type;
    }

    private function nearestSensorId(float $x, float $y): int
    {
        $sensors = $this->room->sensorNodes()->orderBy('id')->get(['id', 'map_x', 'map_y']);
        $placed = $sensors->filter(fn ($sensor): bool => $sensor->map_x !== null && $sensor->map_y !== null);

        return (int) ($placed->sortBy(fn ($sensor): float => hypot((float) $sensor->map_x - $x, (float) $sensor->map_y - $y))->first() ?? $sensors->first())->id;
    }

    private function authorizeItems(): void
    {
        abort_unless(auth()->user()?->hasPermission('asset.manage'), 403);
    }
}
