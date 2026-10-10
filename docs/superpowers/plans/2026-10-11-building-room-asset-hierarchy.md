# SmartLab Building, Room and Asset Hierarchy Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build one consistent `Building -> Floor Plan -> Room -> Asset Category -> Asset Type -> Asset` hierarchy across the Laravel portal, API, Building Digital Twin and Flutter application.

**Architecture:** Add `buildings` as the stable owner of floor plans and link the existing `areas` records to a Building while presenting each Area as a Room. Keep `area_id` as the compatibility identifier used by existing alerts, drills, assets and sensors; map `floor_plan_zones.area_id` to the Room represented by each polygon. Add a new building-level Digital Twin without removing the existing room-level `/admin/areas/{area}/twin` route.

**Tech Stack:** PHP 8.2, Laravel 12, Eloquent, Livewire, Blade, Vite/CSS, MySQL/SQLite tests, Flutter/Dart, existing HTTP service patterns, Playwright/Edge and ffmpeg for the pre-implementation design simulation.

**Spec:** `docs/superpowers/specs/2026-10-11-building-room-asset-hierarchy-design.md`

## Global Constraints

- The UI hierarchy is `Building -> Building Floor Plan -> Room -> Asset Category -> Asset Type -> Asset`.
- Existing `Area` and `area_id` identifiers remain compatible; user-facing copy calls an Area a Room.
- A Room remains valid when a Floor Plan or polygon is replaced or deleted.
- `FloorPlanZone` represents geometry and may link to one Room; it is not the Room record.
- `AssetType.category` and `AssetType.name` remain the only classification levels; do not add another category table.
- Use Chinese for design artifacts while preserving exact English identifiers, routes, fields, statuses and permissions.
- Preserve unrelated dirty-worktree changes and stage only files named by the active task.
- Do not begin Task 2 until the user explicitly approves the Task 1 Design Simulation video.
- Do not claim camera scanning, 3D reconstruction, fire-spread prediction or hardware validation.

## Review Focus

- A legacy Area with an empty `building` string must migrate into one deterministic fallback Building without losing assets, sensors or IDs; Task 2 tests this.
- A Room from Building A must be rejected when assigned to a Floor Plan or Sensor in Building B; Tasks 3, 5 and 6 test this.
- Deleting a mapped polygon must leave the Room, assets and sensors intact while clearing only map placement; Task 6 tests this.
- An API consumer still reading `area_id`, `location` and the legacy `asset_type` string must continue to work; Task 7 tests this.
- Flutter must tolerate legacy asset payloads that do not yet contain structured `building`, `room` or `asset_type_details`; Task 9 tests this.

---

### Task 1: Pre-implementation Design Simulation and Approval Gate

**Files:**
- Create: `design_references/building_room_asset_hierarchy_preview/index.html`
- Create: `design_references/building_room_asset_hierarchy_preview/styles.css`
- Create: `design_references/building_room_asset_hierarchy_preview/app.js`
- Create: `design_references/building_room_asset_hierarchy_preview/render.mjs`
- Create: `design_references/building_room_asset_hierarchy_preview/storyboard.json`
- Create: `artifacts/building-room-asset-hierarchy/SmartLab_Building_Room_Asset_Design_Simulation.mp4`
- Create: `artifacts/building-room-asset-hierarchy/contact-sheet.png`

**Interfaces:**
- Consumes: approved hierarchy and visual rules from the design spec.
- Produces: a static interactive design preview, seven stable 1920x1080 scene frames and a Chinese-captioned H.264 MP4. It must not call Laravel or Flutter APIs.

- [ ] **Step 1: Create the storyboard with exact scene checkpoints**

```json
[
  {"id":"building","seconds":8,"caption":"从整栋 Science Block 开始查看"},
  {"id":"floor-plan","seconds":8,"caption":"Floor Plan 属于 Building，而不是单一 Room"},
  {"id":"room","seconds":9,"caption":"进入 R01 Chemical Preparation Room"},
  {"id":"category","seconds":8,"caption":"按 Chemical 与 Flammable Chemical 分类"},
  {"id":"asset","seconds":9,"caption":"查看 Acetone Stock 与 NODE-001"},
  {"id":"twin","seconds":10,"caption":"Digital Twin 聚焦房间 polygon 与风险资产"},
  {"id":"mobile","seconds":8,"caption":"Flutter 使用相同的 Building 与 Room 层级"}
]
```

- [ ] **Step 2: Build the static design preview**

Implement three responsive mock surfaces in `index.html`: Building Inventory, Building Digital Twin and Flutter Asset Inventory. Add a permanent banner:

```html
<div class="simulation-banner">DESIGN SIMULATION · NOT YET IMPLEMENTED</div>
```

Use buttons with `data-scene` values matching the storyboard. `app.js` must expose:

```js
window.showScene = (scene) => {
  document.documentElement.dataset.scene = scene;
  document.querySelectorAll('[data-panel]').forEach((panel) => {
    panel.hidden = panel.dataset.panel !== scene;
  });
};
```

- [ ] **Step 3: Add deterministic rendering and fail-fast checks**

`render.mjs` must load the local file in Edge/Playwright, call `window.showScene(id)`, capture exactly seven 1920x1080 PNG files, and fail if the banner or scene heading is missing. It must write a concat manifest using each storyboard duration.

```js
if (storyboard.length !== 7) throw new Error('Expected exactly seven scenes');
await page.setViewportSize({ width: 1920, height: 1080 });
await page.screenshot({ path: output, animations: 'disabled' });
```

- [ ] **Step 4: Render and encode the simulation**

Run:

```powershell
node design_references/building_room_asset_hierarchy_preview/render.mjs
ffmpeg -y -f concat -safe 0 -i artifacts/building-room-asset-hierarchy/concat.txt -vf "fps=30,format=yuv420p" -c:v libx264 -movflags +faststart artifacts/building-room-asset-hierarchy/SmartLab_Building_Room_Asset_Design_Simulation.mp4
```

Expected: seven PNG scenes and one 60-second 1920x1080 H.264 MP4 with no zoom, pan or camera shake.

- [ ] **Step 5: Verify video metadata and contact sheet**

Run:

```powershell
ffprobe -v error -show_entries format=duration -show_entries stream=codec_name,width,height,r_frame_rate -of json artifacts/building-room-asset-hierarchy/SmartLab_Building_Room_Asset_Design_Simulation.mp4
ffmpeg -y -i artifacts/building-room-asset-hierarchy/SmartLab_Building_Room_Asset_Design_Simulation.mp4 -vf "fps=1/8,scale=480:-1,tile=4x2" -frames:v 1 artifacts/building-room-asset-hierarchy/contact-sheet.png
```

Expected: `codec_name=h264`, `width=1920`, `height=1080`, duration between 55 and 70 seconds, and all seven scenes visible in the contact sheet.

- [ ] **Step 6: Commit the design-only artifacts**

```powershell
git add design_references/building_room_asset_hierarchy_preview artifacts/building-room-asset-hierarchy
git commit -m "design: simulate building room asset hierarchy"
```

- [ ] **Step 7: Stop for explicit approval**

Present the MP4 and contact sheet to the user. Do not start Task 2 until the user confirms that the Building, Room, asset grouping, Digital Twin and mobile flow are visually correct.

### Task 2: Building Schema and Legacy Data Migration

**Files:**
- Create: `backend/database/migrations/2026_10_11_000000_create_buildings_and_link_rooms.php`
- Create: `backend/app/Models/Building.php`
- Create: `backend/app/Services/BuildingRoomBackfill.php`
- Modify: `backend/app/Models/Area.php`
- Modify: `backend/app/Models/FloorPlan.php`
- Modify: `backend/app/Models/FloorPlanZone.php`
- Test: `backend/tests/Feature/BuildingRoomMigrationTest.php`

**Interfaces:**
- Produces: `Building::rooms(): HasMany`, `Building::floorPlans(): HasMany`, `Area::building(): BelongsTo`, `FloorPlan::building(): BelongsTo`, and `FloorPlanZone::room(): BelongsTo` using `area_id`.
- Migration fields: `areas.building_id`, `floor_plans.building_id`, `floor_plans.floor_label`, `floor_plan_zones.area_id`.

- [ ] **Step 1: Write migration preservation tests**

```php
public function test_migration_preserves_room_ids_assets_sensors_and_value(): void
{
    $beforeIds = Asset::query()->pluck('id')->all();
    $beforeValue = (float) Asset::query()->sum('estimated_value');

    Area::query()->update(['building_id' => null]);
    FloorPlan::query()->update(['building_id' => null]);
    app(BuildingRoomBackfill::class)->run();

    $this->assertSame($beforeIds, Asset::query()->pluck('id')->all());
    $this->assertSame($beforeValue, (float) Asset::query()->sum('estimated_value'));
    $this->assertDatabaseHas('buildings', ['name' => 'Science Block']);
    $this->assertNotNull(Area::query()->where('name', 'Main Laboratory')->value('building_id'));
}

public function test_blank_legacy_building_uses_a_deterministic_fallback(): void
{
    $room = Area::query()->create(['code'=>'ROOM-X','name'=>'Legacy Room','area_type'=>'Other','building'=>'','building_id'=>null,'status'=>'Active']);
    app(BuildingRoomBackfill::class)->run();
    $this->assertSame('Unassigned Building', $room->fresh()->building?->name);
}
```

- [ ] **Step 2: Run the migration test and confirm failure**

Run: `C:\xampp\php\php.exe artisan test tests/Feature/BuildingRoomMigrationTest.php`

Expected: FAIL because the `buildings` table and relationships do not exist.

- [ ] **Step 3: Implement the minimal schema and backfill**

Create `buildings` with unique `code`, `name`, nullable `address_or_block`, `status` and timestamps. Add nullable foreign keys first. Implement `BuildingRoomBackfill::run(): void` to create one Building per distinct non-empty `areas.building`, create `BLD-UNASSIGNED` for blanks, and populate floor-plan and zone links. Invoke the same service from the migration after all columns exist.

```php
$table->foreignId('building_id')->nullable()->after('id')->constrained()->restrictOnDelete();
$table->string('floor_label')->nullable()->after('name');
$table->foreignId('area_id')->nullable()->after('floor_plan_id')->constrained('areas')->nullOnDelete();
```

Add a unique index for `areas(building_id, room_code)` while permitting null room codes.

- [ ] **Step 4: Add model relationships and fillable fields**

```php
// Building.php
protected $fillable = ['code', 'name', 'address_or_block', 'status'];
public function rooms(): HasMany { return $this->hasMany(Area::class); }
public function floorPlans(): HasMany { return $this->hasMany(FloorPlan::class); }

// FloorPlanZone.php
public function room(): BelongsTo { return $this->belongsTo(Area::class, 'area_id'); }
```

- [ ] **Step 5: Run focused and schema tests**

Run:

```powershell
C:\xampp\php\php.exe artisan test tests/Feature/BuildingRoomMigrationTest.php tests/Feature/DatabaseSchemaTest.php tests/Feature/AreaDigitalTwinDomainTest.php
```

Expected: PASS, with asset IDs and total value preserved.

- [ ] **Step 6: Commit**

```powershell
git add backend/database/migrations/2026_10_11_000000_create_buildings_and_link_rooms.php backend/app/Models/Building.php backend/app/Models/Area.php backend/app/Models/FloorPlan.php backend/app/Models/FloorPlanZone.php backend/app/Services/BuildingRoomBackfill.php backend/tests/Feature/BuildingRoomMigrationTest.php
git commit -m "feat: add building and room hierarchy"
```

### Task 3: Building and Room Administration

**Files:**
- Modify: `backend/app/Livewire/Admin/OperationsManagement.php`
- Modify: `backend/resources/views/livewire/admin/operations-management.blade.php`
- Modify: `backend/resources/css/admin.css`
- Test: `backend/tests/Feature/Web/BuildingRoomManagementTest.php`

**Interfaces:**
- Consumes: Building and Area relationships from Task 2.
- Produces: `saveBuilding()`, `editBuilding(int $id)`, `deactivateBuilding(int $id)`, and revised `saveArea()` requiring `buildingId` and presenting Area as Room.

- [ ] **Step 1: Write Livewire tests for Building and Room management**

```php
Livewire::test('admin.operations-management')
    ->set('buildingCode', 'BLD-SCI')->set('buildingName', 'Science Block')->call('saveBuilding')
    ->set('areaCode', 'ROOM-R01')->set('areaName', 'Chemical Preparation Room')
    ->set('areaRoomCode', 'R01')->set('areaType', 'Laboratory')
    ->set('buildingId', Building::query()->value('id'))->call('saveArea')
    ->assertHasNoErrors();

$this->assertDatabaseHas('areas', ['room_code'=>'R01','name'=>'Chemical Preparation Room']);
```

Add tests rejecting duplicate room codes within one Building and permitting `R01` in a different Building. Add a test that a Building or Room with active dependencies is deactivated rather than deleted.

- [ ] **Step 2: Run the focused test and confirm failure**

Run: `C:\xampp\php\php.exe artisan test tests/Feature/Web/BuildingRoomManagementTest.php`

Expected: FAIL because Building properties and methods are absent.

- [ ] **Step 3: Implement Building and Room state in the component**

Add typed properties and validation:

```php
public ?int $buildingId = null;
public string $buildingCode = '';
public string $buildingName = '';
public string $buildingStatus = 'Active';

'areaRoomCode' => ['required','string','max:100', Rule::unique('areas','room_code')->where('building_id', $this->buildingId)->ignore($this->areaId)],
```

Use `ActivityLogger` actions `building.created`, `building.updated`, `building.deactivated`, `room.created`, `room.updated` and `room.deactivated`.

- [ ] **Step 4: Replace Area management copy with Building and Room sections**

Render a compact Building list and a dependent Room table. Labels must say `Building`, `Room Code`, `Room Name`, `Room Type`, `Floor`, `Status`; do not expose the internal term Area to users.

- [ ] **Step 5: Run focused tests and visual smoke test**

Run:

```powershell
C:\xampp\php\php.exe artisan test tests/Feature/Web/BuildingRoomManagementTest.php tests/Feature/Web/AreaManagementTest.php tests/Feature/Web/AdminPagesTest.php
```

Expected: PASS and `/admin/operations` contains `Buildings & Rooms` without horizontal overflow at 1440x900 and 390x844.

- [ ] **Step 6: Commit**

```powershell
git add backend/app/Livewire/Admin/OperationsManagement.php backend/resources/views/livewire/admin/operations-management.blade.php backend/resources/css/admin.css backend/tests/Feature/Web/BuildingRoomManagementTest.php backend/tests/Feature/Web/AreaManagementTest.php
git commit -m "feat: manage buildings and rooms"
```

### Task 4: Building-owned Floor Plans

**Files:**
- Modify: `backend/app/Http/Controllers/Api/FloorPlanController.php`
- Modify: `backend/app/Livewire/Admin/OperationsManagement.php`
- Modify: `backend/resources/views/livewire/admin/operations-management.blade.php`
- Create: `backend/app/Http/Resources/FloorPlanResource.php`
- Test: `backend/tests/Feature/FloorPlanApiTest.php`
- Test: `backend/tests/Feature/Web/AreaTwinBuilderTest.php`

**Interfaces:**
- Consumes: `building_id` and `floor_label` from Task 2.
- Produces: Floor Plan create/update payload `{building_id, name, floor_label, image, scan_source, status}` while retaining nullable `area_id` compatibility output.

- [ ] **Step 1: Add failing Building ownership tests**

```php
$response = $this->postJson('/api/floor-plans', [
    'building_id' => $building->id,
    'name' => 'Science Block Ground Floor',
    'floor_label' => 'Ground',
    'scan_source' => 'manual',
]);
$response->assertCreated()->assertJsonPath('building.id', $building->id);
```

Add a test that a room from another Building cannot be mapped to a zone on this plan.

- [ ] **Step 2: Run tests and confirm failure**

Run: `C:\xampp\php\php.exe artisan test tests/Feature/FloorPlanApiTest.php tests/Feature/Web/AreaTwinBuilderTest.php`

Expected: FAIL on missing `building_id` handling.

- [ ] **Step 3: Implement Building-owned plan validation and UI**

Validate `building_id` with `exists:buildings,id`, save `floor_label`, derive legacy `location` from Building name and stop treating an Area as the plan owner. The operations form selects Building first and displays the plan's floor label.

- [ ] **Step 4: Preserve compatibility behaviour**

Keep `area_id` in resource output when populated. Existing area-level twin routes use the Area's Building plan and filter to that room; they must not create duplicate plans.

- [ ] **Step 5: Run focused tests**

Run: `C:\xampp\php\php.exe artisan test tests/Feature/FloorPlanApiTest.php tests/Feature/Web/AreaTwinBuilderTest.php tests/Feature/Web/AreaDigitalTwinViewerTest.php`

Expected: PASS.

- [ ] **Step 6: Commit**

```powershell
git add backend/app/Http/Controllers/Api/FloorPlanController.php backend/app/Http/Resources/FloorPlanResource.php backend/app/Livewire/Admin/OperationsManagement.php backend/resources/views/livewire/admin/operations-management.blade.php backend/tests/Feature/FloorPlanApiTest.php backend/tests/Feature/Web/AreaTwinBuilderTest.php
git commit -m "feat: assign floor plans to buildings"
```

### Task 5: Hierarchical Asset Inventory and Dependent Asset Form

**Files:**
- Modify: `backend/app/Livewire/Admin/Assets.php`
- Modify: `backend/resources/views/livewire/admin/assets.blade.php`
- Modify: `backend/resources/css/admin.css`
- Test: `backend/tests/Feature/Web/AssetManagementTest.php`

**Interfaces:**
- Consumes: `Building::rooms`, `Area::building`, existing `AssetType.category/name`, and sensors scoped by `area_id`.
- Produces: filters `buildingId`, `roomId`, `category`, `assetTypeId`, `status`; asset form selection order Building -> Room -> Type -> Sensor.

- [ ] **Step 1: Write failing hierarchy and tamper-resistance tests**

```php
Livewire::test('admin.assets')
    ->set('buildingId', $science->id)
    ->set('roomId', $chemicalRoom->id)
    ->set('category', 'Chemical')
    ->assertSee('Acetone Stock')
    ->assertDontSee('Centrifuge 5810');

Livewire::test('admin.assets')
    ->set('buildingId', $science->id)
    ->set('areaId', $otherBuildingRoom->id)
    ->set('nodeId', $otherNode->id)
    ->call('save')
    ->assertHasErrors(['areaId']);
```

Also test a duplicate Asset Type name under a different category is not inferred from the legacy string.

- [ ] **Step 2: Run the test and confirm failure**

Run: `C:\xampp\php\php.exe artisan test tests/Feature/Web/AssetManagementTest.php`

Expected: FAIL because Building and Room filters do not exist.

- [ ] **Step 3: Implement relationship-based queries**

Eager-load `area.building`, `assetType`, `floorPlanZone` and `sensorNode.alerts`. Filter by IDs instead of legacy `location` strings:

```php
->when($this->buildingId, fn ($q, $id) => $q->whereHas('area', fn ($room) => $room->where('building_id', $id)))
->when($this->roomId, fn ($q, $id) => $q->where('area_id', $id))
->when($this->category !== 'All', fn ($q) => $q->whereHas('assetType', fn ($type) => $type->where('category', $this->category)))
->when($this->assetTypeId, fn ($q, $id) => $q->where('asset_type_id', $id));
```

Validate selected Room belongs to Building and Sensor belongs to Room.

- [ ] **Step 4: Build the compact hierarchy UI**

Add Building selector, Room navigator with counts, breadcrumb and Category/Type filters. Table columns are Asset Name, Category, Asset Type, Room, Linked Sensor, Estimated Value, Status and Actions. Keep action buttons icon-only with accessible labels.

- [ ] **Step 5: Run tests and viewport checks**

Run:

```powershell
C:\xampp\php\php.exe artisan test tests/Feature/Web/AssetManagementTest.php tests/Feature/Web/AdminPagesTest.php
```

Expected: PASS; browser screenshots at 1440x900 and 390x844 show no clipped filters, overlapping text or nested cards.

- [ ] **Step 6: Commit**

```powershell
git add backend/app/Livewire/Admin/Assets.php backend/resources/views/livewire/admin/assets.blade.php backend/resources/css/admin.css backend/tests/Feature/Web/AssetManagementTest.php
git commit -m "feat: organize assets by building and room"
```

### Task 6: Room Mapping and Building Digital Twin

**Files:**
- Create: `backend/app/Livewire/Admin/BuildingDigitalTwin.php`
- Create: `backend/resources/views/livewire/admin/building-digital-twin.blade.php`
- Create: `backend/resources/views/admin/building-digital-twin.blade.php`
- Modify: `backend/app/Http/Controllers/Api/FloorPlanZoneController.php`
- Modify: `backend/app/Models/FloorPlanZone.php`
- Modify: `backend/routes/web.php`
- Modify: `backend/resources/css/admin.css`
- Test: `backend/tests/Feature/Web/BuildingDigitalTwinTest.php`
- Test: `backend/tests/Feature/FloorPlanApiTest.php`

**Interfaces:**
- Route: `GET /admin/buildings/{building}/twin` named `admin.buildings.twin`.
- Livewire state: `selectedFloorPlanId`, `selectedRoomId`, `selectedAssetId`, `mode`.
- Zone payload accepts nullable `area_id`; validation requires that Room's `building_id` equals the Floor Plan's `building_id`.

- [ ] **Step 1: Write failing mapping and persistence tests**

```php
Livewire::test('admin.building-digital-twin', ['building' => $building])
    ->call('selectRoom', $chemicalRoom->id)
    ->assertSet('selectedRoomId', $chemicalRoom->id)
    ->assertSee('Acetone Stock')
    ->assertDontSee('Other Building Asset');

$this->deleteJson("/api/floor-plan-zones/{$zone->id}")->assertNoContent();
$this->assertDatabaseHas('areas', ['id' => $chemicalRoom->id]);
$this->assertDatabaseHas('assets', ['id' => $asset->id, 'area_id' => $chemicalRoom->id]);
$this->assertNull($asset->fresh()->floor_plan_zone_id);
```

Add tests for unmapped rooms and cross-building room mapping rejection.

- [ ] **Step 2: Run the tests and confirm failure**

Run: `C:\xampp\php\php.exe artisan test tests/Feature/Web/BuildingDigitalTwinTest.php tests/Feature/FloorPlanApiTest.php`

Expected: FAIL because the building route/component and Room mapping do not exist.

- [ ] **Step 3: Implement secure zone-to-room mapping**

Validate:

```php
'area_id' => [
    'nullable', 'integer',
    Rule::exists('areas', 'id')->where('building_id', $floorPlan->building_id),
],
```

Deleting a zone clears `floor_plan_zone_id`, `map_x` and `map_y` on mapped assets/sensors but leaves their `area_id` unchanged.

- [ ] **Step 4: Implement Building Digital Twin read model and route**

Load only rooms, zones, sensors and assets belonging to the route Building. Unmapped rooms appear in a `Not mapped` list. Selecting a Room reveals grouped categories, total value, active alerts and linked sensors.

- [ ] **Step 5: Implement stable visual focus**

Use CSS state changes, not canvas camera movement. Selected room polygon gets a blue outline; critical rooms use red status accents. Do not add zoom animations, 3D transforms or continuous motion.

- [ ] **Step 6: Run focused and legacy twin tests**

Run:

```powershell
C:\xampp\php\php.exe artisan test tests/Feature/Web/BuildingDigitalTwinTest.php tests/Feature/Web/AreaDigitalTwinViewerTest.php tests/Feature/Web/AreaTwinBuilderTest.php tests/Unit/TwinReadinessServiceTest.php
```

Expected: PASS; existing `/admin/areas/{area}/twin` remains operational.

- [ ] **Step 7: Commit**

```powershell
git add backend/app/Livewire/Admin/BuildingDigitalTwin.php backend/resources/views/livewire/admin/building-digital-twin.blade.php backend/resources/views/admin/building-digital-twin.blade.php backend/app/Http/Controllers/Api/FloorPlanZoneController.php backend/app/Models/FloorPlanZone.php backend/routes/web.php backend/resources/css/admin.css backend/tests/Feature/Web/BuildingDigitalTwinTest.php backend/tests/Feature/FloorPlanApiTest.php
git commit -m "feat: add building digital twin room focus"
```

### Task 7: Structured Asset API with Legacy Compatibility

**Files:**
- Modify: `backend/app/Http/Controllers/Api/AssetController.php`
- Modify: `backend/app/Http/Resources/AssetResource.php`
- Test: `backend/tests/Feature/AssetApiTest.php`

**Interfaces:**
- Produces structured keys `building`, `room`, `asset_type_details`, `floor_plan_zone`.
- Preserves scalar keys `area_id`, `location`, `asset_type`, `node_id`, `asset_status`.

- [ ] **Step 1: Add failing response and cross-room tests**

```php
$this->getJson('/api/assets')->assertOk()
    ->assertJsonPath('data.0.building.code', 'BLD-SCI')
    ->assertJsonPath('data.0.room.code', 'R01')
    ->assertJsonPath('data.0.asset_type_details.category', 'Chemical')
    ->assertJsonPath('data.0.area_id', $room->id)
    ->assertJsonPath('data.0.asset_type', 'Flammable Chemical');
```

Add create/update tests rejecting a Sensor whose `area_id` differs from the selected Room and accepting a Room only through `area_id` for legacy clients.

- [ ] **Step 2: Run the API tests and confirm failure**

Run: `C:\xampp\php\php.exe artisan test tests/Feature/AssetApiTest.php`

Expected: FAIL on absent structured keys.

- [ ] **Step 3: Implement eager loading and resource output**

```php
Asset::query()->with(['area.building','assetType','floorPlanZone','sensorNode.alerts']);

$data['building'] = $this->area?->building?->only(['id','code','name']);
$data['room'] = $this->area ? ['id'=>$this->area->id,'code'=>$this->area->room_code,'name'=>$this->area->name,'type'=>$this->area->area_type] : null;
$data['asset_type_details'] = $this->assetType?->only(['id','category','name']);
$data['floor_plan_zone'] = $this->floorPlanZone?->only(['id','name']);
```

- [ ] **Step 4: Run focused and downstream API tests**

Run: `C:\xampp\php\php.exe artisan test tests/Feature/AssetApiTest.php tests/Feature/DigitalTwinApiTest.php tests/Feature/ReportApiTest.php`

Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add backend/app/Http/Controllers/Api/AssetController.php backend/app/Http/Resources/AssetResource.php backend/tests/Feature/AssetApiTest.php
git commit -m "feat: expose structured asset locations"
```

### Task 8: Seeded Building, Room and Map Demonstration

**Files:**
- Modify: `backend/database/seeders/DatabaseSeeder.php`
- Modify: `backend/database/seeders/AreaDigitalTwinDemoSeeder.php`
- Modify: `backend/database/seeders/SafetyDrillStudioSeeder.php`
- Test: `backend/tests/Feature/DatabaseSeederTest.php`
- Test: `backend/tests/Feature/SafetyDrillEndToEndTest.php`

**Interfaces:**
- Produces deterministic `BLD-SCI`, Rooms `R01`, `R02`, `C01`, one Building-owned Ground plan, zones linked to rooms and existing `NODE-001` compatibility.

- [ ] **Step 1: Add failing deterministic-data assertions**

```php
$this->assertDatabaseHas('buildings', ['code'=>'BLD-SCI','name'=>'Science Block']);
$this->assertDatabaseHas('areas', ['room_code'=>'R01','name'=>'Chemical Preparation Room']);
$this->assertDatabaseHas('areas', ['room_code'=>'R02','name'=>'Instrument Room']);
$this->assertDatabaseHas('areas', ['room_code'=>'C01','name'=>'Common Safety Area']);
$this->assertDatabaseHas('assets', ['asset_name'=>'Acetone Stock','area_id'=>$r01->id]);
```

Assert exactly four baseline assets, unchanged total value, and one `NODE-001`.

- [ ] **Step 2: Run seed tests and confirm failure**

Run: `C:\xampp\php\php.exe artisan test tests/Feature/DatabaseSeederTest.php tests/Feature/SafetyDrillEndToEndTest.php`

Expected: FAIL because Building/Room demonstration data are absent.

- [ ] **Step 3: Update seeders idempotently**

Use `updateOrCreate` on stable codes. Link each zone to its Room and each asset/sensor to the correct Room while preserving alert/drill references. Never delete unrelated user-created records.

- [ ] **Step 4: Run seeder twice and verify idempotency**

Run:

```powershell
C:\xampp\php\php.exe artisan migrate:fresh --seed --env=testing
C:\xampp\php\php.exe artisan db:seed --env=testing
C:\xampp\php\php.exe artisan test tests/Feature/DatabaseSeederTest.php tests/Feature/SafetyDrillEndToEndTest.php
```

Expected: no duplicate Buildings, Rooms, Floor Plans, zones, assets or `NODE-001`; tests PASS.

- [ ] **Step 5: Commit**

```powershell
git add backend/database/seeders/DatabaseSeeder.php backend/database/seeders/AreaDigitalTwinDemoSeeder.php backend/database/seeders/SafetyDrillStudioSeeder.php backend/tests/Feature/DatabaseSeederTest.php backend/tests/Feature/SafetyDrillEndToEndTest.php
git commit -m "feat: seed building room asset demonstration"
```

### Task 9: Flutter Structured Asset Model and Legacy Fallback

**Files:**
- Modify: `mobile/lib/features/assets/models/asset_item.dart`
- Modify: `mobile/lib/features/assets/services/asset_service.dart`
- Test: `mobile/test/asset_model_test.dart`
- Test: `mobile/test/asset_inventory_screen_test.dart`

**Interfaces:**
- Produces immutable `AssetBuilding`, `AssetRoom`, `AssetTypeDetails` value classes and nullable structured fields on `AssetItem`.
- Legacy fallback maps `location` to a Room name and `asset_type` to both type label and uncategorized category without throwing.

- [ ] **Step 1: Write parsing tests for new and legacy payloads**

```dart
test('parses structured building room and type data', () {
  final item = AssetItem.fromJson(structuredPayload);
  expect(item.building?.code, 'BLD-SCI');
  expect(item.room?.code, 'R01');
  expect(item.typeDetails?.category, 'Chemical');
});

test('accepts legacy payload without structured location', () {
  final item = AssetItem.fromJson(legacyPayload);
  expect(item.room?.name, 'Main Laboratory');
  expect(item.typeDetails?.name, 'Chemical');
});
```

- [ ] **Step 2: Run tests and confirm failure**

Run: `flutter test test/asset_model_test.dart test/asset_inventory_screen_test.dart`

Expected: FAIL because structured value classes do not exist.

- [ ] **Step 3: Implement minimal value classes and tolerant parsing**

```dart
final buildingJson = json['building'] as Map<String, dynamic>?;
final roomJson = json['room'] as Map<String, dynamic>?;
final typeJson = json['asset_type_details'] as Map<String, dynamic>?;

building = buildingJson == null ? null : AssetBuilding.fromJson(buildingJson);
room = roomJson == null
    ? AssetRoom.legacy(name: json['location'] as String? ?? 'Unassigned')
    : AssetRoom.fromJson(roomJson);
```

Keep `toJson()` compatible with the existing create/update API fields.

- [ ] **Step 4: Run model and service tests**

Run: `flutter test test/asset_model_test.dart test/asset_inventory_screen_test.dart test/api_numeric_models_test.dart`

Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add mobile/lib/features/assets/models/asset_item.dart mobile/lib/features/assets/services/asset_service.dart mobile/test/asset_model_test.dart mobile/test/asset_inventory_screen_test.dart
git commit -m "feat: parse structured asset locations in flutter"
```

### Task 10: Flutter Building and Room Asset Inventory

**Files:**
- Modify: `mobile/lib/features/assets/screens/asset_inventory_screen.dart`
- Modify: `mobile/test/asset_inventory_screen_test.dart`
- Modify: `mobile/test/report_interface_screenshots_test.dart`

**Interfaces:**
- Consumes: structured `AssetItem` fields from Task 9.
- Produces: Building selector, dependent Room selector, Category grouping and detail navigation without administrative create/edit controls.

- [ ] **Step 1: Write failing widget tests**

```dart
await tester.pumpWidget(testApp(assets: structuredAssets));
expect(find.text('Science Block'), findsOneWidget);
await tester.tap(find.text('R01 Chemical Preparation Room'));
await tester.pumpAndSettle();
expect(find.text('Chemical'), findsOneWidget);
expect(find.text('Acetone Stock'), findsOneWidget);
expect(find.text('Centrifuge 5810'), findsNothing);
```

Add a 320-pixel width test asserting no `FlutterError` overflow and a legacy-only payload test showing `Unassigned Building` without crashing.

- [ ] **Step 2: Run widget tests and confirm failure**

Run: `flutter test test/asset_inventory_screen_test.dart`

Expected: FAIL because Building/Room controls and grouping are absent.

- [ ] **Step 3: Implement the read-focused hierarchy UI**

Use compact dropdown/segmented controls, not four summary cards. Group visible assets under Category headings. Each asset card displays Room, Asset Type, linked sensor label when present, status and value. Keep controls at stable heights and wrap long Room names.

- [ ] **Step 4: Run widget and golden screenshot tests**

Run:

```powershell
flutter test test/asset_inventory_screen_test.dart test/report_interface_screenshots_test.dart
```

Expected: PASS with no overflow at phone and tablet viewports.

- [ ] **Step 5: Commit**

```powershell
git add mobile/lib/features/assets/screens/asset_inventory_screen.dart mobile/test/asset_inventory_screen_test.dart mobile/test/report_interface_screenshots_test.dart
git commit -m "feat: browse mobile assets by building and room"
```

### Task 11: Permissions, Audit and Cross-feature Regression

**Files:**
- Modify: `backend/tests/Feature/EnterpriseAuditCoverageTest.php`
- Create: `backend/tests/Feature/BuildingRoomAuthorizationTest.php`
- Modify: `backend/tests/Feature/IncidentReplayApiTest.php`
- Modify: `backend/tests/Feature/Web/SafetyDrillReplayTest.php`

**Interfaces:**
- Consumes: Building/Room actions and route from Tasks 3 and 6.
- Produces: permission and audit evidence for Building/Room management plus proof that incident and drill history still resolves existing `area_id` records.

- [ ] **Step 1: Add failing authorization and audit tests**

```php
$this->actingAs($readOnlyUser)
    ->get('/admin/buildings/'.$building->id.'/twin')->assertOk();

$this->actingAs($readOnlyUser)
    ->get('/admin/operations')->assertForbidden();

$this->assertDatabaseHas('activity_logs', [
    'action' => 'room.updated',
    'subject_type' => Area::class,
    'subject_id' => $room->id,
]);
```

Add replay tests confirming historical Alert and Safety Drill records still find the same Room through unchanged `area_id`.

- [ ] **Step 2: Run focused tests and confirm any failures**

Run:

```powershell
C:\xampp\php\php.exe artisan test tests/Feature/BuildingRoomAuthorizationTest.php tests/Feature/EnterpriseAuditCoverageTest.php tests/Feature/IncidentReplayApiTest.php tests/Feature/Web/SafetyDrillReplayTest.php
```

Expected before implementation: authorization/audit tests FAIL; replay tests identify any compatibility gaps.

- [ ] **Step 3: Implement only the missing policy and audit wiring**

Reuse `settings.manage` for Building, Room and Floor Plan management, `asset.manage` for asset mutations, and `dashboard.view` for read-only Building Twin access. Do not add a new role system. Ensure before/after payloads include `building_id`, `room_code`, `area_id` and affected mapping IDs.

- [ ] **Step 4: Run the focused suite again**

Expected: PASS with no historical replay regression.

- [ ] **Step 5: Commit**

```powershell
git add backend/tests/Feature/EnterpriseAuditCoverageTest.php backend/tests/Feature/BuildingRoomAuthorizationTest.php backend/tests/Feature/IncidentReplayApiTest.php backend/tests/Feature/Web/SafetyDrillReplayTest.php
git commit -m "test: protect building room operations"
```

### Task 12: Full Verification, Browser Evidence and Real-system Demo

**Files:**
- Create: `docs/evidence/building-room-asset-hierarchy/acceptance-matrix.md`
- Create: `docs/evidence/building-room-asset-hierarchy/final-verification.md`
- Create: `artifacts/building-room-asset-hierarchy/real-system/`
- Create: `artifacts/building-room-asset-hierarchy/SmartLab_Building_Room_Asset_Real_System_Demo.mp4`

**Interfaces:**
- Consumes: all implemented backend and Flutter behaviour.
- Produces: AC-by-AC evidence, desktop/mobile screenshots and a real-system video distinct from the Task 1 simulation.

- [ ] **Step 1: Run formatting and static checks**

```powershell
cd backend
C:\xampp\php\php.exe vendor/bin/pint --test
C:\xampp\php\php.exe artisan route:list --path=admin/buildings
cd ..\mobile
dart format --output=none --set-exit-if-changed lib test
flutter analyze
```

Expected: all commands exit 0 and the Building Twin route is listed.

- [ ] **Step 2: Run the full Laravel suite**

Run: `cd backend; C:\xampp\php\php.exe artisan test`

Expected: every test passes; report the actual test and assertion counts from output.

- [ ] **Step 3: Run the full Flutter suite**

Run: `cd mobile; flutter test`

Expected: every test passes; report the actual test count from output.

- [ ] **Step 4: Verify migrated MySQL demonstration data**

Run migrations against the configured local database, seed only the approved demonstration seeders, then query counts and total value before and after. Record Building, Room, Floor Plan, zone, asset and sensor IDs in `final-verification.md`. Do not use `migrate:fresh` on the user's working database.

- [ ] **Step 5: Capture browser and Flutter evidence**

At 1440x900 and 390x844 capture Building Inventory, selected R01 inventory, Add Asset dependent fields, whole-building Digital Twin, selected Room focus and unmapped Room state. Capture Flutter phone and tablet views. Confirm no overlap, clipping, blank maps or layout shift.

- [ ] **Step 6: Record the real-system demonstration**

Record the verified Laravel and Flutter flow at 1920x1080 with stable viewport and no camera movement. The video must display `REAL SYSTEM DEMONSTRATION`, not the Task 1 simulation banner, and must show the same Building, Room and Asset identity across portal, Digital Twin, API evidence and Flutter.

- [ ] **Step 7: Write the acceptance matrix**

For each approved acceptance criterion, cite an exact automated test, route/action, DB/API assertion and screenshot/video path. Mark an item pending instead of inferring success from an unrelated test.

- [ ] **Step 8: Commit verification artifacts**

```powershell
git add docs/evidence/building-room-asset-hierarchy artifacts/building-room-asset-hierarchy/real-system artifacts/building-room-asset-hierarchy/SmartLab_Building_Room_Asset_Real_System_Demo.mp4
git commit -m "docs: verify building room asset hierarchy"
```

## Plan Self-review

- Spec coverage: Building ownership, Room compatibility, classification, portal, Digital Twin, API, Flutter, migration, permissions, audit, design simulation and real-system evidence are each assigned to a task.
- Placeholder scan: every task names concrete files, commands, expected failures and expected passing evidence.
- Type consistency: the internal Room identifier remains `Area.id`/`area_id`; structured API keys consistently use `building`, `room`, `asset_type_details` and `floor_plan_zone`.
- Review Focus coverage: fallback Building migration is in Task 2; cross-Building validation is in Tasks 4-6; polygon deletion persistence is in Task 6; API legacy compatibility is in Task 7; Flutter legacy fallback is in Task 9.
- Scope control: inventory lifecycle, QR/RFID, camera scanning, 3D reconstruction and fire prediction remain excluded.
