# SmartLab Safety Drill Studio 实施计划

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 建立 SmartLab Safety Drill Studio，让管理员从 Guided Twin Builder 配置 2.5D lab、运行四种 simulation drill、分配手机任务、生成有证据的 Demo Rating，并以同一个 Alert ID 打开 Incident Replay。

**Architecture:** Laravel 是 readiness、drill lifecycle、task transition、scoring 和 permission 的唯一 authority；Livewire/Blade 承担 Builder 与 Command Centre，Flutter 只处理 responder task。现有 AlertEvent、notification logs、sensor evidence、audit 与 Replay 继续作为事实来源，不复制 incident evidence。

**Tech Stack:** PHP 8 / Laravel / Eloquent / Livewire / Blade / Vite / CSS / vanilla JavaScript / MySQL or SQLite tests / Flutter / Dart / go_router / existing HTTP service patterns / ffmpeg for the pre-implementation concept video.

**Spec:** `docs/superpowers/specs/2026-10-04-safety-drill-studio-design-zh-CN.md`

## Global Constraints

- Camera Scan 只能显示 `Future Enhancement` / `Not implemented`，不得调用 camera、建立资料或发 network request。
- Drill source 固定为 `simulation`，不得修改实体 sensor 的真实状态或把 drill evidence 当成 physical evidence。
- 必须显示 `DRILL`、`SIMULATION`、unique `DRL-xxxx` 与 authoritative `ALT-xxxx`。
- Demo Rating 权重固定为 acknowledgement 25、response start 20、required tasks 35、delivery 10、resolution 10。
- 必须显示准确文案 `Training metric — not a safety certification`。
- 时间、duration 与 score 一律使用 server operational time；client time 只用于显示。
- 延续现有 `cc-*` UI，不引入新的 JavaScript framework，不重做 Command Centre 或 Replay。
- 保留 dirty worktree 中与本计划无关的所有修改；每次只 stage 当前 task 的文件。
- 每个 product task 必须先写 failing test，再写最小实现，并单独 commit。
- 在 Task 1 的 design simulation video 获得用户批准前，不得开始 Task 2 或任何 product code。

## Review Focus

1. **Plan 在配置后被替换：** 旧 zone/marker coordinates 可能失真；Builder 必须二次确认并让 readiness 重新失败，Task 4 覆盖。
2. **两位 responder 同时更新 task：** stale transition 必须返回 conflict 并保留第一份 evidence，Task 7 覆盖。
3. **Notification 只有 failed/pending：** drill 可继续，但 delivery 得 0，并明确命名 unavailable evidence，Task 10 覆盖。
4. **Area A 用户尝试读取 Area B drill：** Web/API/Flutter 都必须拒绝，不可只隐藏按钮，Task 2、7、9 覆盖。
5. **浏览器加载后断线：** 已加载 Twin/task/evidence 保留，mutation controls 停用且不建立 offline write queue，Task 13 覆盖。

## Spec Coverage Map

| Acceptance criterion | Owning task(s) | Direct evidence |
|---|---|---|
| AC-01 Upload plan and enter Builder | Task 4, Task 15 | Livewire feature test and browser path |
| AC-02 Guided zone/exit/sensor/asset steps | Task 4 | Livewire state and DB assertions |
| AC-03 Publish readiness failures | Task 3, Task 4 | Unit matrix and publish-blocking test |
| AC-04 Stable `cc-*` staged reveal | Task 5 | Four viewport/reduced-motion screenshots |
| AC-05 Inert Camera Scan | Task 5 | DOM assertion and browser network inspection |
| AC-06 Four drill scenarios | Task 6, Task 8 | Template and start tests |
| AC-07 DRILL/SIMULATION/ref/Alert ID | Task 8, Task 9 | API/DB and Command Centre tests |
| AC-08 Safe predefined tasks | Task 6 | Exact mapping and prohibited-content test |
| AC-09 Assignment and six task statuses | Task 7 | Lifecycle, API, concurrency, DB evidence |
| AC-10 Twin-dominant Command Centre | Task 9 | Presentation tests and three screenshots |
| AC-11 Flutter parity and controls | Task 12 | Model/widget tests and 390x844 evidence |
| AC-12 Five scorecard dimensions and gaps | Task 10 | Score matrix and UI tests |
| AC-13 Deterministic 100-point label/rubric | Task 10 | Boundary tests and rendered scorecard |
| AC-14 Missing evidence gets zero | Task 10 | Missing-data test cases |
| AC-15 Same incident in Replay | Task 11 | Replay unit/API/browser tests |
| AC-16 Permissions/isolation/audit/read-only | Task 2, Task 7, Task 11 | Auth, area isolation, audit, immutable replay tests |
| AC-17 Telegram/offline resilience | Task 8, Task 13 | Failure-mode and offline tests |
| AC-18 Full regressions | Task 15 | Laravel/Vite/Flutter results and acceptance matrix |

---

### Task 1: 实施前设计模拟视频与批准门槛

**Files:**
- Create: `design_references/safety_drill_studio_preview/index.html`
- Create: `design_references/safety_drill_studio_preview/styles.css`
- Create: `design_references/safety_drill_studio_preview/preview.js`
- Create: `design_references/safety_drill_studio_preview/storyboard-zh-CN.md`
- Create: `design_references/safety_drill_studio_preview/render-preview.ps1`
- Produce: `artifacts/safety-drill-studio/Safety_Drill_Studio_Design_Simulation.mp4`

**Interfaces:**
- Consumes: approved Chinese design spec and existing `cc-*` visual language.
- Produces: a 60-90 second 1920x1080 MP4 that previews Builder -> Drill -> Mobile -> Scorecard -> Replay and is explicitly labelled as a design simulation.

- [ ] **Step 1: Write the storyboard with exact scenes and labels**

Create seven timed scenes: title/disclaimer, five-step Builder, readiness failures, staged reveal, High Smoke drill start, Flutter task response, scorecard and Replay handoff. The first and last frame must contain:

```text
DESIGN SIMULATION
Feature not implemented yet
```

The storyboard must name `DRL-0001`, `ALT-0001`, `SIMULATION`, and `Training metric — not a safety certification`.

- [ ] **Step 2: Build a static no-network HTML prototype**

Use semantic HTML, existing SafeLab colors, Lucide only if already available locally, and deterministic CSS/JS scene changes. `preview.js` must expose:

```js
window.preview = {
  sceneCount: 7,
  showScene(index) {},
  reset() {},
};
```

No fetch, camera API, WebSocket, random values, rotation, shake, or continuous zoom is allowed.

- [ ] **Step 3: Add the reproducible render script**

`render-preview.ps1` must locate Edge at `C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe`, create a frames directory, and capture `index.html?scene=0` through `index.html?scene=6` at 1920x1080 with `--headless --disable-gpu --hide-scrollbars --window-size=1920,1080 --screenshot=...`. It then writes `concat.txt` with a 10-second duration per scene and repeats the final file entry as required by the concat demuxer. Run:

```powershell
ffmpeg -y -f concat -safe 0 -i concat.txt -vf "fps=30,format=yuv420p" -c:v libx264 -movflags +faststart artifacts/safety-drill-studio/Safety_Drill_Studio_Design_Simulation.mp4
```

The script must fail when Edge/ffmpeg is unavailable, any screenshot is missing, or exactly seven scene checkpoints were not captured. The result is a 70-second caption-led walkthrough with stable frames and hard scene changes; it uses no misleading movement or synthetic live-system interaction.

- [ ] **Step 4: Verify the preview artifact**

Run:

```powershell
ffprobe -v error -show_entries stream=width,height,duration -of default=noprint_wrappers=1 artifacts/safety-drill-studio/Safety_Drill_Studio_Design_Simulation.mp4
rg -n "DESIGN SIMULATION|Feature not implemented yet|DRL-0001|ALT-0001|Training metric" design_references/safety_drill_studio_preview
```

Expected: 1920x1080 video, 60-90 seconds, all required labels found, no product route or API call.

- [ ] **Step 5: Present the MP4 and stop for user approval**

Provide a clickable local link to the MP4. Do not start Task 2 until the user explicitly approves the video.

- [ ] **Step 6: Commit only preview sources**

```powershell
git add design_references/safety_drill_studio_preview
git commit -m "docs: add safety drill studio design preview"
```

---

### Task 2: Drill schema, models, permissions, and relationships

**Files:**
- Create: `backend/database/migrations/2026_10_04_000000_create_safety_drill_studio_tables.php`
- Create: `backend/app/Models/SafetyDrill.php`
- Create: `backend/app/Models/SafetyDrillTask.php`
- Create: `backend/app/Models/SafetyDrillTaskEvent.php`
- Create: `backend/database/factories/SafetyDrillFactory.php`
- Create: `backend/database/factories/SafetyDrillTaskFactory.php`
- Create: `backend/database/factories/SafetyDrillTaskEventFactory.php`
- Modify: `backend/app/Models/AlertEvent.php`
- Modify: `backend/app/Models/Area.php`
- Modify: `backend/app/Models/FloorPlan.php`
- Modify: `backend/app/Models/FloorPlanZone.php`
- Modify: `backend/app/Models/User.php`
- Modify: `backend/database/seeders/DatabaseSeeder.php`
- Test: `backend/tests/Feature/SafetyDrillSchemaTest.php`
- Test: `backend/tests/Feature/RoleAuthorizationTest.php`

**Interfaces:**
- Consumes: existing Area/FloorPlan/AlertEvent/User relationships and role-permission model.
- Produces: `SafetyDrill`, `SafetyDrillTask`, `SafetyDrillTaskEvent`, zone types, `drill.view`, `drill.respond`, `drill.manage`.

- [ ] **Step 1: Write failing schema and relationship tests**

Tests must assert tables/columns/indexes, foreign-key behavior, default `zone_type = Operational`, unique drill reference, one AlertEvent per drill, model casts, and area-scoped relationships. Add permission assertions that Super Admin has all three drill permissions and a custom role can receive only `drill.respond`.

```php
$this->assertDatabaseHas('permissions', ['name' => 'drill.respond']);
$drill = SafetyDrill::factory()->for($area)->for($plan)->create();
$this->assertTrue($area->safetyDrills->contains($drill));
```

- [ ] **Step 2: Run tests and confirm failure**

```powershell
cd backend
php artisan test tests/Feature/SafetyDrillSchemaTest.php tests/Feature/RoleAuthorizationTest.php
```

Expected: FAIL because drill tables/models/permissions do not exist.

- [ ] **Step 3: Add the migration and model constants**

The migration creates:

```php
Schema::create('safety_drills', function (Blueprint $table) {
    $table->id();
    $table->string('reference')->unique();
    $table->foreignId('area_id')->constrained()->restrictOnDelete();
    $table->foreignId('floor_plan_id')->constrained()->restrictOnDelete();
    $table->foreignId('alert_event_id')->nullable()->unique()->constrained()->nullOnDelete();
    $table->string('scenario');
    $table->string('status')->default('Draft');
    $table->string('source')->default('simulation');
    $table->json('scenario_snapshot');
    $table->json('training_profile_snapshot');
    $table->json('scorecard_snapshot')->nullable();
    $table->unsignedTinyInteger('demo_rating')->nullable();
    $table->text('resolution_outcome')->nullable();
    $table->text('resolution_remarks')->nullable();
    $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
    $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
    $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamp('started_at')->nullable();
    $table->timestamp('completed_at')->nullable();
    $table->timestamp('cancelled_at')->nullable();
    $table->timestamps();
    $table->index(['area_id', 'status']);
});
```

`safety_drill_tasks` includes sequence, code, title, safety note, required, assignee, status, lock version, notes, and server timestamps. `safety_drill_task_events` is append-only. Add `zone_type` to `floor_plan_zones` with an indexed default of `Operational`.

- [ ] **Step 4: Add relationships and permission seed data**

Use model constants for all scenarios/statuses. Do not add PHP enums because the existing domain uses stored strings. Seed the three permissions idempotently and attach them to Super Admin through the existing permission-seeding path.

- [ ] **Step 5: Run focused tests**

```powershell
php artisan migrate:fresh --seed --env=testing
php artisan test tests/Feature/SafetyDrillSchemaTest.php tests/Feature/RoleAuthorizationTest.php
```

Expected: PASS.

- [ ] **Step 6: Commit**

```powershell
git add backend/database/migrations/2026_10_04_000000_create_safety_drill_studio_tables.php backend/app/Models/SafetyDrill.php backend/app/Models/SafetyDrillTask.php backend/app/Models/SafetyDrillTaskEvent.php backend/app/Models/AlertEvent.php backend/app/Models/Area.php backend/app/Models/FloorPlan.php backend/app/Models/FloorPlanZone.php backend/app/Models/User.php backend/database/factories/SafetyDrillFactory.php backend/database/factories/SafetyDrillTaskFactory.php backend/database/factories/SafetyDrillTaskEventFactory.php backend/database/seeders/DatabaseSeeder.php backend/tests/Feature/SafetyDrillSchemaTest.php backend/tests/Feature/RoleAuthorizationTest.php
git commit -m "feat: add safety drill domain schema"
```

---

### Task 3: Twin readiness authority

**Files:**
- Create: `backend/app/Services/TwinReadinessService.php`
- Test: `backend/tests/Unit/TwinReadinessServiceTest.php`
- Test: `backend/tests/Feature/TwinReadinessIsolationTest.php`

**Interfaces:**
- Consumes: `Area`, `FloorPlan`, zones, active sensors, and active assets.
- Produces: `TwinReadinessService::evaluate(Area $area, FloorPlan $plan): array{is_ready: bool, checks: array<int, array{code: string, group: string, passed: bool, message: string, entity_type: ?string, entity_id: ?int}>}`.

- [ ] **Step 1: Write table-driven failing tests for every readiness rule**

Cover no image, no zones, no exit, unzoned sensor, invalid sensor coordinates, monitored zone without sensor, unpositioned asset, invalid asset coordinates, polygon outside bounds, and plan belonging to another area. Also assert inactive sensors/assets do not block readiness.

```php
$result = app(TwinReadinessService::class)->evaluate($area, $plan);
$this->assertFalse($result['is_ready']);
$this->assertContains('exit.missing', array_column($result['checks'], 'code'));
```

- [ ] **Step 2: Run tests and confirm failure**

```powershell
cd backend
php artisan test tests/Unit/TwinReadinessServiceTest.php tests/Feature/TwinReadinessIsolationTest.php
```

Expected: FAIL because the service does not exist.

- [ ] **Step 3: Implement the stateless readiness service**

Return one stable code per failure. Query only entities whose `area_id` matches the supplied area. A monitored zone means `zone_type` is `Operational` or `Hazard`. `Exit` does not require a sensor.

- [ ] **Step 4: Run focused tests and static syntax check**

```powershell
php -l app/Services/TwinReadinessService.php
php artisan test tests/Unit/TwinReadinessServiceTest.php tests/Feature/TwinReadinessIsolationTest.php
```

Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add backend/app/Services/TwinReadinessService.php backend/tests/Unit/TwinReadinessServiceTest.php backend/tests/Feature/TwinReadinessIsolationTest.php
git commit -m "feat: evaluate digital twin readiness"
```

---

### Task 4: Guided Twin Builder server flow

**Files:**
- Create: `backend/app/Livewire/Admin/AreaTwinBuilder.php`
- Create: `backend/resources/views/admin/area-twin-builder.blade.php`
- Create: `backend/resources/views/livewire/admin/area-twin-builder.blade.php`
- Modify: `backend/routes/web.php`
- Modify: `backend/app/Livewire/Admin/AreaDigitalTwin.php`
- Modify: `backend/resources/views/livewire/admin/area-digital-twin.blade.php`
- Modify: `backend/app/Http/Controllers/Api/FloorPlanController.php`
- Modify: `backend/app/Http/Controllers/Api/FloorPlanZoneController.php`
- Test: `backend/tests/Feature/Web/AreaTwinBuilderTest.php`
- Test: `backend/tests/Feature/FloorPlanApiTest.php`

**Interfaces:**
- Consumes: `TwinReadinessService::evaluate()` and existing placement validation.
- Produces: `/admin/areas/{area}/twin/builder`, persisted step state derived from current DB, `publish()` guarded by readiness.

- [ ] **Step 1: Write failing Livewire and API tests**

Assert `settings.manage` is required, another area's plan/zone/entity is rejected, steps cannot skip required saved state, publish returns grouped failures, and a ready plan becomes Published. Add the replace-plan case: confirmation is required and existing positions are cleared so readiness becomes false.

```php
Livewire::actingAs($manager)
    ->test(AreaTwinBuilder::class, ['area' => $area])
    ->call('publish')
    ->assertHasErrors(['readiness']);
```

- [ ] **Step 2: Run tests and confirm failure**

```powershell
cd backend
php artisan test tests/Feature/Web/AreaTwinBuilderTest.php tests/Feature/FloorPlanApiTest.php
```

- [ ] **Step 3: Implement the focused Livewire component**

Public actions are limited to:

```php
public function savePlan(): void;
public function confirmPlanReplacement(): void;
public function saveZone(array $points): void;
public function updateZone(int $zoneId): void;
public function positionEntity(string $kind, int $id, float $x, float $y, ?int $zoneId): void;
public function goToStep(int $step): void;
public function publish(): void;
```

`currentStep` is 1-5. Completion markers are calculated from persisted DB state, not trusted from browser state. Reuse existing point-in-polygon/placement behavior through a small shared method only if duplication becomes real in both components.

- [ ] **Step 4: Add route and entry links**

Add named route `admin.areas.twin.builder` with `settings.manage`. Add **Build Twin** to the existing Twin header. Do not alter the normal Viewer/Presentation route.

- [ ] **Step 5: Run focused tests**

```powershell
php artisan test tests/Feature/Web/AreaTwinBuilderTest.php tests/Feature/FloorPlanApiTest.php tests/Feature/Web/AreaDigitalTwinViewerTest.php
```

Expected: PASS.

- [ ] **Step 6: Commit**

```powershell
git add backend/app/Livewire/Admin/AreaTwinBuilder.php backend/resources/views/admin/area-twin-builder.blade.php backend/resources/views/livewire/admin/area-twin-builder.blade.php backend/routes/web.php backend/app/Livewire/Admin/AreaDigitalTwin.php backend/resources/views/livewire/admin/area-digital-twin.blade.php backend/app/Http/Controllers/Api/FloorPlanController.php backend/app/Http/Controllers/Api/FloorPlanZoneController.php backend/tests/Feature/Web/AreaTwinBuilderTest.php backend/tests/Feature/FloorPlanApiTest.php
git commit -m "feat: add guided digital twin builder"
```

---

### Task 5: Builder presentation, reveal stability, and Camera Scan boundary

**Files:**
- Modify: `backend/resources/views/livewire/admin/area-twin-builder.blade.php`
- Modify: `backend/resources/css/digital-twin.css`
- Modify: `backend/resources/js/app.js`
- Test: `backend/tests/Feature/Web/AreaTwinBuilderTest.php`
- Create: `docs/evidence/safety-drill-studio/builder-visual-checklist.md`
- Produce: `docs/evidence/safety-drill-studio/builder-1920x1080.png`
- Produce: `docs/evidence/safety-drill-studio/builder-1440x900.png`
- Produce: `docs/evidence/safety-drill-studio/builder-1024x768.png`
- Produce: `docs/evidence/safety-drill-studio/builder-reduced-motion.png`

**Interfaces:**
- Consumes: Builder state/actions from Task 4.
- Produces: stable `cc-*` five-step UI, one-shot staged reveal, reduced-motion fallback, and inert Camera Scan control.

- [ ] **Step 1: Add failing DOM assertions**

Assert five step labels, readiness groups, `data-twin-reveal`, disabled Camera Scan, `aria-disabled=true`, and no `wire:click`, form action, href, camera input, or JS handler on the Camera Scan element.

- [ ] **Step 2: Implement stable CSS dimensions and reveal states**

Use fixed responsive grid tracks and one-shot classes:

```css
.twin-builder-stage { min-height: 520px; contain: layout paint; }
.twin-reveal-layer { opacity: 0; transition: opacity 180ms ease; }
.is-revealed { opacity: 1; }
@media (prefers-reduced-motion: reduce) {
  .twin-reveal-layer { opacity: 1; transition: none; }
}
```

No keyframe may modify `transform: rotate`, repeated scale, or translate of the whole stage.

- [ ] **Step 3: Implement deterministic one-shot reveal**

`app.js` reveals plan, zones, sensors, assets once within 900ms, then removes timers. It must listen for Livewire navigation and not create duplicate timers.

- [ ] **Step 4: Run tests and build**

```powershell
cd backend
php artisan test tests/Feature/Web/AreaTwinBuilderTest.php
npm run build
```

- [ ] **Step 5: Browser verification at required viewports**

Use browser automation at 1920x1080, 1440x900, 1024x768, then emulate reduced motion. Save screenshots under `docs/evidence/safety-drill-studio/`. Verify no stage movement, overlap, hidden controls, or Camera Scan network activity.

- [ ] **Step 6: Commit**

```powershell
git add backend/resources/views/livewire/admin/area-twin-builder.blade.php backend/resources/css/digital-twin.css backend/resources/js/app.js backend/tests/Feature/Web/AreaTwinBuilderTest.php docs/evidence/safety-drill-studio/builder-visual-checklist.md docs/evidence/safety-drill-studio/builder-1920x1080.png docs/evidence/safety-drill-studio/builder-1440x900.png docs/evidence/safety-drill-studio/builder-1024x768.png docs/evidence/safety-drill-studio/builder-reduced-motion.png
git commit -m "feat: polish guided twin builder presentation"
```

---

### Task 6: Safe drill templates and lifecycle service

**Files:**
- Create: `backend/app/Services/SafetyDrillTemplateService.php`
- Create: `backend/app/Services/SafetyDrillService.php`
- Test: `backend/tests/Unit/SafetyDrillTemplateServiceTest.php`
- Test: `backend/tests/Feature/SafetyDrillLifecycleTest.php`

**Interfaces:**
- Consumes: models from Task 2 and readiness from Task 3.
- Produces: `templates(): array`, `create(array $data, User $actor): SafetyDrill`, `markReady(SafetyDrill $drill, User $actor): SafetyDrill`, `complete(...)`, `cancel(...)`.

- [ ] **Step 1: Write failing template content tests**

Assert exactly four scenarios, five ordered tasks each, stable task codes, safe wording, and absence of prohibited phrases such as `enter the fire`, `fight the fire`, `extinguish`, or `approach the flame`.

- [ ] **Step 2: Write failing lifecycle tests**

Cover Draft -> Ready, missing assignee, inactive assignee, wrong area, one Running drill per area, completion requiring all required tasks terminal plus outcome/remarks, and cancellation reason.

- [ ] **Step 3: Run tests and confirm failure**

```powershell
cd backend
php artisan test tests/Unit/SafetyDrillTemplateServiceTest.php tests/Feature/SafetyDrillLifecycleTest.php
```

- [ ] **Step 4: Implement template snapshots and lifecycle transitions**

Create tasks from immutable template snapshots. Generate drill reference after insert as `DRL-` plus zero-padded ID inside a transaction. Use `now(config('app.operational_timezone'))` only through the repository's operational-time convention.

- [ ] **Step 5: Run focused tests and commit**

```powershell
php artisan test tests/Unit/SafetyDrillTemplateServiceTest.php tests/Feature/SafetyDrillLifecycleTest.php
git add backend/app/Services/SafetyDrillTemplateService.php backend/app/Services/SafetyDrillService.php backend/tests/Unit/SafetyDrillTemplateServiceTest.php backend/tests/Feature/SafetyDrillLifecycleTest.php
git commit -m "feat: add safe drill templates and lifecycle"
```

---

### Task 7: Task assignment, transitions, API, and concurrency

**Files:**
- Create: `backend/app/Services/SafetyDrillTaskService.php`
- Create: `backend/app/Http/Controllers/Api/SafetyDrillController.php`
- Create: `backend/app/Http/Controllers/Api/SafetyDrillTaskController.php`
- Create: `backend/app/Http/Resources/SafetyDrillResource.php`
- Create: `backend/app/Http/Resources/SafetyDrillTaskResource.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/SafetyDrillApiTest.php`
- Test: `backend/tests/Feature/SafetyDrillTaskConcurrencyTest.php`

**Interfaces:**
- Consumes: SafetyDrill lifecycle and task event model.
- Produces: list/show/assigned endpoints and `transition(SafetyDrillTask $task, string $to, User $actor, ?string $note, int $expectedVersion): SafetyDrillTask`.

- [ ] **Step 1: Write failing API authorization tests**

Cover `drill.view`, `drill.respond`, `drill.manage`, assigned-only responder updates, inactive user rejection, area isolation, immutable server timestamps, required notes, and completed/cancelled immutability.

- [ ] **Step 2: Write stale-update test**

Two requests submit the same `expected_version`; the first succeeds and increments `lock_version`, the second returns HTTP 409 with the current task resource and creates no second event.

- [ ] **Step 3: Run tests and confirm failure**

```powershell
cd backend
php artisan test tests/Feature/SafetyDrillApiTest.php tests/Feature/SafetyDrillTaskConcurrencyTest.php
```

- [ ] **Step 4: Implement transaction-safe transition service**

Use `lockForUpdate()`, verify expected version, validate the exact transition matrix, write one task event, update timestamps, increment lock version, and call ActivityLogger within one DB transaction.

- [ ] **Step 5: Add routes**

```php
Route::get('/safety-drills/assigned', [SafetyDrillController::class, 'assigned'])->middleware('permission:drill.respond');
Route::get('/safety-drills/{safetyDrill}', [SafetyDrillController::class, 'show'])->middleware('permission:drill.view');
Route::patch('/safety-drill-tasks/{safetyDrillTask}', [SafetyDrillTaskController::class, 'update'])->middleware('permission:drill.respond');
```

Manager create/assign/start/complete/cancel routes stay inside the existing admin middleware group.

- [ ] **Step 6: Run tests and commit**

```powershell
php artisan test tests/Feature/SafetyDrillApiTest.php tests/Feature/SafetyDrillTaskConcurrencyTest.php tests/Feature/AuditPermissionTest.php
git add backend/app/Services/SafetyDrillTaskService.php backend/app/Http/Controllers/Api/SafetyDrillController.php backend/app/Http/Controllers/Api/SafetyDrillTaskController.php backend/app/Http/Resources/SafetyDrillResource.php backend/app/Http/Resources/SafetyDrillTaskResource.php backend/routes/api.php backend/tests/Feature/SafetyDrillApiTest.php backend/tests/Feature/SafetyDrillTaskConcurrencyTest.php
git commit -m "feat: add drill task response API"
```

---

### Task 8: Start Drill and simulation integration

**Files:**
- Modify: `backend/app/Services/SafetyDrillService.php`
- Modify: `backend/app/Services/DemoSimulationService.php`
- Modify: `backend/app/Models/AlertEvent.php`
- Test: `backend/tests/Feature/SafetyDrillStartTest.php`
- Test: `backend/tests/Feature/DemoSimulatorAuditTest.php`

**Interfaces:**
- Consumes: templates, readiness, existing DemoSimulationService and notification behavior.
- Produces: `start(SafetyDrill $drill, User $actor, bool $sendTelegram): SafetyDrill` and one authoritative simulation AlertEvent.

- [ ] **Step 1: Write failing tests for all four scenarios**

Assert alert type, trigger data, source simulation, unique drill ref, linked Alert ID, threshold/profile snapshot, and task set. For Sensor Offline assert no SensorNode health/heartbeat field changes. Add rollback test when alert creation throws.

- [ ] **Step 2: Write Telegram failure test**

Mock Telegram failure and assert drill becomes Running, notification evidence stores failure, no duplicate alert is made, and physical readings remain unchanged except the intended simulation reading for the selected scenario.

- [ ] **Step 3: Run tests and confirm failure**

```powershell
cd backend
php artisan test tests/Feature/SafetyDrillStartTest.php tests/Feature/DemoSimulatorAuditTest.php
```

- [ ] **Step 4: Extend simulation behind an explicit drill entry point**

Do not change existing simulator defaults. Add a method such as:

```php
public function runDrillScenario(
    SafetyDrill $drill,
    SensorNode $node,
    bool $sendTelegram
): AlertEvent;
```

The method returns the created AlertEvent. Sensor Offline creates a simulation alert/evidence record without mutating physical heartbeat truth.

- [ ] **Step 5: Run focused and regression tests, then commit**

```powershell
php artisan test tests/Feature/SafetyDrillStartTest.php tests/Feature/DemoSimulatorAuditTest.php tests/Feature/DeviceIngestionApiTest.php tests/Feature/AlertApiTest.php
git add backend/app/Services/SafetyDrillService.php backend/app/Services/DemoSimulationService.php backend/app/Models/AlertEvent.php backend/tests/Feature/SafetyDrillStartTest.php backend/tests/Feature/DemoSimulatorAuditTest.php
git commit -m "feat: start drills through simulation pipeline"
```

---

### Task 9: Command Centre Drill Director

**Files:**
- Create: `backend/app/Services/SafetyDrillPresentationService.php`
- Modify: `backend/app/Livewire/Admin/AreaDigitalTwin.php`
- Modify: `backend/resources/views/livewire/admin/partials/incident-command-centre.blade.php`
- Create: `backend/resources/views/livewire/admin/partials/safety-drill-mission-rail.blade.php`
- Modify: `backend/resources/css/digital-twin.css`
- Test: `backend/tests/Unit/SafetyDrillPresentationServiceTest.php`
- Test: `backend/tests/Feature/Web/SafetyDrillCommandCentreTest.php`
- Produce: `docs/evidence/safety-drill-studio/command-centre-1920x1080.png`
- Produce: `docs/evidence/safety-drill-studio/command-centre-1440x900.png`
- Produce: `docs/evidence/safety-drill-studio/command-centre-1024x768.png`

**Interfaces:**
- Consumes: active drill, linked AlertEvent, tasks, and existing DigitalTwinPresentationService output.
- Produces: presentation array with drill identity, elapsed server duration, responders, progress, unresolved tasks, and delivery state.

- [ ] **Step 1: Write failing presentation tests**

Assert Twin remains the main stage; top bar shows DRILL/SIMULATION/ref/Alert ID; mission rail orders tasks; elapsed is derived from server timestamps; unresolved count and responder names are correct; another area's drill returns 404/403.

- [ ] **Step 2: Implement the presentation adapter**

Return a stable array instead of placing aggregation logic in Blade:

```php
[
    'reference' => 'DRL-0001',
    'alert_reference' => 'ALT-0001',
    'elapsed_seconds' => 82,
    'progress' => ['terminal' => 2, 'required' => 5],
    'unresolved_count' => 3,
    'tasks' => [],
    'delivery' => ['status' => 'Unavailable', 'evidence_id' => null],
]
```

- [ ] **Step 3: Extend AreaDigitalTwin with a drill query parameter**

Accept `drill` only when it belongs to the area and user has `drill.view`. Preserve existing live presentation and replay query behavior when no drill is supplied.

- [ ] **Step 4: Build the mission rail and compact bottom strip**

Use the existing `cc-*` palette. Do not move, rotate, or continuously zoom the Twin. Keep task detail inside the rail and preserve the 1024x768 layout.

- [ ] **Step 5: Run tests and browser checks**

```powershell
cd backend
php artisan test tests/Unit/SafetyDrillPresentationServiceTest.php tests/Feature/Web/SafetyDrillCommandCentreTest.php tests/Feature/Web/AreaDigitalTwinViewerTest.php
npm run build
```

Capture 1920x1080, 1440x900, 1024x768 screenshots and keyboard-tab order evidence.

- [ ] **Step 6: Commit**

```powershell
git add backend/app/Services/SafetyDrillPresentationService.php backend/app/Livewire/Admin/AreaDigitalTwin.php backend/resources/views/livewire/admin/partials/incident-command-centre.blade.php backend/resources/views/livewire/admin/partials/safety-drill-mission-rail.blade.php backend/resources/css/digital-twin.css backend/tests/Unit/SafetyDrillPresentationServiceTest.php backend/tests/Feature/Web/SafetyDrillCommandCentreTest.php docs/evidence/safety-drill-studio/command-centre-1920x1080.png docs/evidence/safety-drill-studio/command-centre-1440x900.png docs/evidence/safety-drill-studio/command-centre-1024x768.png
git commit -m "feat: add command centre drill director"
```

---

### Task 10: Deterministic Scorecard and completion flow

**Files:**
- Create: `backend/app/Services/SafetyDrillScoreService.php`
- Create: `backend/app/Livewire/Admin/SafetyDrillScorecard.php`
- Create: `backend/resources/views/livewire/admin/safety-drill-scorecard.blade.php`
- Create: `backend/resources/views/admin/safety-drill-scorecard.blade.php`
- Modify: `backend/routes/web.php`
- Modify: `backend/app/Services/SafetyDrillService.php`
- Modify: `backend/app/Livewire/Admin/SystemSettings.php`
- Modify: `backend/resources/views/livewire/admin/system-settings.blade.php`
- Test: `backend/tests/Unit/SafetyDrillScoreServiceTest.php`
- Test: `backend/tests/Feature/Web/SafetyDrillScorecardTest.php`

**Interfaces:**
- Consumes: alert acknowledgement, first qualifying task event, required tasks, notification logs, resolution fields, snapshotted targets.
- Produces: `calculate(SafetyDrill $drill): array` and immutable `scorecard_snapshot`/`demo_rating` at completion.

- [ ] **Step 1: Write failing score matrix tests**

Cover exact-target boundary, one second late, no acknowledgement, no task start, fractional required-task score rounding, only failed notifications, one successful delivery, missing remarks, and complete 100-point case.

```php
$score = app(SafetyDrillScoreService::class)->calculate($drill);
$this->assertSame(100, $score['total']);
$this->assertSame('Training metric — not a safety certification', $score['label']);
```

- [ ] **Step 2: Write settings and snapshot tests**

Validate acknowledgement target 1-3600 seconds and response-start target 1-7200 seconds. Start a drill, change settings, then assert the drill still scores against its original snapshot.

- [ ] **Step 3: Run tests and confirm failure**

```powershell
cd backend
php artisan test tests/Unit/SafetyDrillScoreServiceTest.php tests/Feature/Web/SafetyDrillScorecardTest.php
```

- [ ] **Step 4: Implement explicit dimensions with no hidden credit**

Each dimension returns `name`, `weight`, `target`, `actual`, `points`, `evidence_reference`, and `gap`. Missing evidence sets `actual = null`, `points = 0`, and a human-readable gap.

- [ ] **Step 5: Implement completion and read-only Scorecard UI**

Completion saves outcome/remarks, calculates once inside the transaction, then stores snapshot and total. Scorecard displays 25/20/35/10/10, actual evidence, missing gaps, and the exact disclaimer.

- [ ] **Step 6: Run tests and commit**

```powershell
php artisan test tests/Unit/SafetyDrillScoreServiceTest.php tests/Feature/Web/SafetyDrillScorecardTest.php tests/Feature/Web/SystemSensorSettingsTest.php
git add backend/app/Services/SafetyDrillScoreService.php backend/app/Livewire/Admin/SafetyDrillScorecard.php backend/resources/views/livewire/admin/safety-drill-scorecard.blade.php backend/resources/views/admin/safety-drill-scorecard.blade.php backend/routes/web.php backend/app/Services/SafetyDrillService.php backend/app/Livewire/Admin/SystemSettings.php backend/resources/views/livewire/admin/system-settings.blade.php backend/tests/Unit/SafetyDrillScoreServiceTest.php backend/tests/Feature/Web/SafetyDrillScorecardTest.php
git commit -m "feat: score completed safety drills"
```

---

### Task 11: Replay handoff with same Alert ID

**Files:**
- Modify: `backend/app/Services/IncidentReplayService.php`
- Modify: `backend/resources/views/livewire/admin/partials/incident-replay-theatre.blade.php`
- Modify: `backend/resources/js/app.js`
- Modify: `backend/app/Http/Controllers/Api/IncidentReplayController.php`
- Test: `backend/tests/Unit/IncidentReplayServiceTest.php`
- Test: `backend/tests/Feature/IncidentReplayApiTest.php`
- Test: `backend/tests/Feature/Web/SafetyDrillReplayTest.php`

**Interfaces:**
- Consumes: linked drill, append-only task events, resolution, and stored scorecard snapshot.
- Produces: replay `events` containing drill/task events and a `drill` summary without recalculation or mutation.

- [ ] **Step 1: Write failing same-identity and read-only tests**

Assert replay Alert ID/reference/source exactly match the drill's linked AlertEvent; events include task transitions in server-time order; resolution and score snapshot are present; opening/scrubbing replay creates no audit mutation and changes no DB state.

- [ ] **Step 2: Run tests and confirm failure**

```powershell
cd backend
php artisan test tests/Unit/IncidentReplayServiceTest.php tests/Feature/IncidentReplayApiTest.php tests/Feature/Web/SafetyDrillReplayTest.php
```

- [ ] **Step 3: Extend replay payload without replacing existing evidence**

Merge task events into the timeline using stable types such as `drill_started`, `task_assigned`, `task_started`, `task_completed`, `drill_completed`, and `demo_rating_generated`. Keep existing reading/alert/notification events unchanged.

- [ ] **Step 4: Add Replay drill evidence panel and scorecard link**

Show DRILL/SIMULATION, drill ref, task event detail, outcome, score total, and a link to the stored Scorecard. Replay stays read-only.

- [ ] **Step 5: Run tests, build, and commit**

```powershell
php artisan test tests/Unit/IncidentReplayServiceTest.php tests/Feature/IncidentReplayApiTest.php tests/Feature/Web/SafetyDrillReplayTest.php
npm run build
git add backend/app/Services/IncidentReplayService.php backend/resources/views/livewire/admin/partials/incident-replay-theatre.blade.php backend/resources/js/app.js backend/app/Http/Controllers/Api/IncidentReplayController.php backend/tests/Unit/IncidentReplayServiceTest.php backend/tests/Feature/IncidentReplayApiTest.php backend/tests/Feature/Web/SafetyDrillReplayTest.php
git commit -m "feat: replay safety drill evidence"
```

---

### Task 12: Flutter responder models, service, routing, and screen

**Files:**
- Create: `mobile/lib/features/drills/models/safety_drill.dart`
- Create: `mobile/lib/features/drills/models/safety_drill_task.dart`
- Create: `mobile/lib/features/drills/services/safety_drill_service.dart`
- Create: `mobile/lib/features/drills/screens/safety_drills_screen.dart`
- Create: `mobile/lib/features/drills/screens/safety_drill_detail_screen.dart`
- Modify: `mobile/lib/features/operations/screens/operations_screen.dart`
- Modify: `mobile/lib/core/routing/app_router.dart`
- Modify: `mobile/lib/core/notifications/safety_notification_service.dart`
- Test: `mobile/test/safety_drill_model_test.dart`
- Test: `mobile/test/safety_drills_screen_test.dart`
- Test: `mobile/test/safety_drill_detail_screen_test.dart`
- Test: `mobile/test/operations_screen_test.dart`

**Interfaces:**
- Consumes: `/api/safety-drills/assigned`, drill detail, and task transition endpoints.
- Produces: `/operations/drills`, `/operations/drills/:id`, assigned-only controls, and authenticated notification deep link.

- [ ] **Step 1: Write failing JSON model tests**

Cover numeric/string IDs, null evidence, all six statuses, server timestamps, permission flags, missing optional assignee, and same drill/Alert references.

- [ ] **Step 2: Write failing widget tests at 390x844**

Assert Operations has one **Safety Drills** row when `drill.respond` or `drill.view` exists, no builder link, active banner, compact tasks, simulation labels, note requirement, disabled unauthorized transitions, loading/error/offline states, and no overflow.

- [ ] **Step 3: Run tests and confirm failure**

```powershell
cd mobile
flutter test test/safety_drill_model_test.dart test/safety_drills_screen_test.dart test/safety_drill_detail_screen_test.dart test/operations_screen_test.dart
```

- [ ] **Step 4: Implement models and HTTP service**

Follow existing service authentication/error patterns. Task updates send `status`, `note`, and `expected_version`; HTTP 409 replaces local task data with the server's current resource and shows a refresh message.

- [ ] **Step 5: Implement compact responder screens and routes**

Use list rows, status chips, bottom sheet only for note entry, and full page navigation for task detail. Keep the mobile app read-only for Builder and Score calculation.

- [ ] **Step 6: Add deep-link handling**

Notification payload with `type=safety_drill` and `drill_id` navigates to `/operations/drills/{id}` only after the authenticated session is ready and permission is present.

- [ ] **Step 7: Run tests, analyze, and commit**

```powershell
flutter test test/safety_drill_model_test.dart test/safety_drills_screen_test.dart test/safety_drill_detail_screen_test.dart test/operations_screen_test.dart
flutter analyze
git add mobile/lib/features/drills mobile/lib/features/operations/screens/operations_screen.dart mobile/lib/core/routing/app_router.dart mobile/lib/core/notifications/safety_notification_service.dart mobile/test/safety_drill_model_test.dart mobile/test/safety_drills_screen_test.dart mobile/test/safety_drill_detail_screen_test.dart mobile/test/operations_screen_test.dart
git commit -m "feat: add mobile safety drill response"
```

---

### Task 13: Offline, delivery failure, and loaded-demo resilience

**Files:**
- Modify: `backend/resources/views/livewire/admin/partials/incident-command-centre.blade.php`
- Modify: `backend/resources/js/app.js`
- Modify: `mobile/lib/features/drills/screens/safety_drill_detail_screen.dart`
- Modify: `mobile/lib/features/drills/services/safety_drill_service.dart`
- Test: `backend/tests/Feature/SafetyDrillFailureModeTest.php`
- Test: `mobile/test/safety_drill_offline_test.dart`
- Create: `docs/evidence/safety-drill-studio/offline-checklist.md`

**Interfaces:**
- Consumes: stored drill presentation and notification status.
- Produces: explicit Offline/Unavailable states with mutation disabled and no fabricated success.

- [ ] **Step 1: Write failing backend failure-mode tests**

Cover Telegram exception, all deliveries failed, no delivery configured, partial success, score-generation exception, and retrying Start after rollback without duplicate alert/task events.

- [ ] **Step 2: Write failing Flutter offline tests**

After one successful load, make service refresh fail. Assert cached in-memory screen remains visible, Offline banner appears, status controls disable, and no queued transition is sent after reconnection.

- [ ] **Step 3: Implement explicit failure states**

Browser uses `online`/`offline` events only to disable controls and label the loaded copy. Flutter keeps the current state in memory for the screen lifetime only. Neither platform creates an offline mutation queue.

- [ ] **Step 4: Run focused tests and manual network verification**

```powershell
cd backend
php artisan test tests/Feature/SafetyDrillFailureModeTest.php
cd ..\mobile
flutter test test/safety_drill_offline_test.dart
```

In browser automation, block external Telegram/network requests after the page loads and verify the Twin/task evidence remains readable and delivery is labelled unavailable.

- [ ] **Step 5: Commit**

```powershell
git add backend/resources/views/livewire/admin/partials/incident-command-centre.blade.php backend/resources/js/app.js mobile/lib/features/drills/screens/safety_drill_detail_screen.dart mobile/lib/features/drills/services/safety_drill_service.dart backend/tests/Feature/SafetyDrillFailureModeTest.php mobile/test/safety_drill_offline_test.dart docs/evidence/safety-drill-studio/offline-checklist.md
git commit -m "fix: preserve drill evidence during delivery failures"
```

---

### Task 14: Demo fixtures and end-to-end acceptance path

**Files:**
- Create: `backend/database/seeders/SafetyDrillStudioSeeder.php`
- Modify: `backend/database/seeders/DatabaseSeeder.php`
- Create: `backend/tests/Feature/SafetyDrillEndToEndTest.php`
- Create: `docs/evidence/safety-drill-studio/acceptance-matrix.md`

**Interfaces:**
- Consumes: all product services and UI routes.
- Produces: deterministic Main Laboratory demo records and AC-01..AC-18 evidence index.

- [ ] **Step 1: Write the failing end-to-end feature test**

The test starts from a fresh database, builds/publishes Main Laboratory, creates each scenario, completes one representative High Smoke drill through the same task service used by API, calculates the score, and obtains Replay with the same Alert ID.

- [ ] **Step 2: Run test and confirm failure**

```powershell
cd backend
php artisan test tests/Feature/SafetyDrillEndToEndTest.php
```

- [ ] **Step 3: Add idempotent demonstration seeder**

Seed one draft/not-ready builder example, one ready Main Laboratory, active duty staff, positioned sensors/assets, and deterministic training targets. Do not seed a completed drill unless explicitly running the demo fixture mode.

- [ ] **Step 4: Complete the AC matrix**

For each AC, record exact automated test, browser route/action, DB/API evidence, screenshot/video path, and pass/fail. No AC may cite a test that does not exercise its behavior.

- [ ] **Step 5: Run end-to-end test and commit**

```powershell
php artisan test tests/Feature/SafetyDrillEndToEndTest.php
git add backend/database/seeders/SafetyDrillStudioSeeder.php backend/database/seeders/DatabaseSeeder.php backend/tests/Feature/SafetyDrillEndToEndTest.php docs/evidence/safety-drill-studio/acceptance-matrix.md
git commit -m "test: cover safety drill studio end to end"
```

---

### Task 15: Full regression, browser evidence, Flutter evidence, and real demo video

**Files:**
- Update: `docs/evidence/safety-drill-studio/acceptance-matrix.md`
- Create: `docs/evidence/safety-drill-studio/final-verification.md`
- Produce: `artifacts/safety-drill-studio/Safety_Drill_Studio_Real_System_Demo.mp4`

**Interfaces:**
- Consumes: completed implementation and all prior evidence.
- Produces: independent proof for AC-01..AC-18 and the final real-system demonstration video.

- [ ] **Step 1: Run full Laravel suite**

```powershell
cd backend
php artisan test
```

Expected: all tests pass; record exact count and assertions, not only exit code.

- [ ] **Step 2: Run Vite production build**

```powershell
npm run build
```

Expected: successful production build with no unresolved asset error.

- [ ] **Step 3: Run full Flutter verification**

```powershell
cd ..\mobile
flutter test
flutter analyze
```

Expected: all tests pass and analyze reports no issues. Record exact test count.

- [ ] **Step 4: Browser E2E from fresh seeded database**

Run `Builder -> Publish -> Start High Smoke Drill -> Flutter-equivalent API task response -> Scorecard -> Replay` with browser/API/DB evidence. Separately start the other three scenarios and verify their alert/task mappings.

- [ ] **Step 5: Required viewport, motion, keyboard, and network checks**

Capture 1920x1080, 1440x900, 1024x768 and Flutter 390x844. Verify reduced motion, keyboard access, no overlaps, stable Twin framing, inert Camera Scan, and offline/Telegram failure labels.

- [ ] **Step 6: Record the real-system demonstration video**

Record the complete verified flow at 1920x1080. The video must show that this is a SIMULATION drill, then show the same drill reference and Alert ID across Command Centre, mobile, Scorecard, and Replay. It must not reuse the `Feature not implemented yet` design-video disclaimer.

- [ ] **Step 7: Audit every AC against authoritative evidence**

Mark AC-01..AC-18 PASS only when the matrix links to direct test/browser/API/DB evidence. Any missing or indirect evidence keeps the goal incomplete.

- [ ] **Step 8: Commit final documentation only**

```powershell
git add docs/evidence/safety-drill-studio
git commit -m "docs: verify safety drill studio acceptance"
```

Do not stage unrelated dirty files or generated runtime data.
