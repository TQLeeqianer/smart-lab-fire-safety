# Incident Replay Theatre Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a read-only Incident Replay Theatre that reconstructs one retained SmartLab incident across the existing Web Digital Twin and a compact Flutter timeline.

**Architecture:** A focused `IncidentReplayService` derives a bounded, ordered replay envelope from existing alert, reading, health, notification, acknowledgement, resolution, asset, and floor-plan records. Laravel API and Livewire expose that envelope without duplicating incident data; the existing Command Centre gains a replay mode driven by a small JavaScript playback controller, while Flutter consumes the same event contract as a compact timeline.

**Tech Stack:** PHP 8.2+, Laravel, Eloquent, Livewire, Blade, SVG, existing vanilla ES modules, existing Lucide icon bundle, Playwright browser script, Flutter/Dart, Dio.

**Spec:** `docs/superpowers/specs/2026-10-01-incident-replay-theatre-design.md`

## Global Constraints

- Reuse the existing `cc-*` structure, CSS variables, dark command surface, typography, icons, state colors, floor-plan geometry, marker positions, and 5-7 px control radii.
- The alert and its retained related records remain the only incident authority.
- Do not add a replay database table, JavaScript framework, charting package, WebSocket transport, CCTV, prediction, export, AR, voice, or Mini Lab protocol work.
- Replay controls are read-only and must not create activity-log entries or mutate operational records.
- Use ISO 8601 timestamps in transport and `config('app.operational_timezone')` / `OperationalTime` at presentation boundaries.
- Preserve all unrelated tracked and untracked workspace changes.
- Use TDD for each task and make one scoped commit after its tests pass.

## Review Focus

- An old unresolved alert must not cause an unbounded sensor-reading query; sample only from `triggered_at - 30 seconds` through the earlier of now or `triggered_at + 5 minutes`, while still including lifecycle events recorded later.
- Events sharing one timestamp must remain deterministic in this order: trigger, notification, health, acknowledgement, resolution.
- Deleted users, missing floor plans/zones/readings/notifications, and null delivery timestamps must produce explicit labels rather than null errors or invented facts.
- Livewire polling must be disabled in replay mode so the selected historical state is not replaced by the current live incident.
- Reinitializing after a Livewire morph must not bind duplicate playback listeners or start more than one timer.

---

### Task 1: Build the authoritative replay envelope

**Files:**
- Create: `backend/app/Services/IncidentReplayService.php`
- Create: `backend/tests/Unit/IncidentReplayServiceTest.php`

**Interfaces:**
- Consumes: `Area`, `FloorPlan`, `AlertEvent`, `SensorReading`, `SensorHealthEvent`, `NotificationLog`, `AlertAcknowledgement`, `AlertAssetSnapshot`.
- Produces: `IncidentReplayService::forAlert(Area $area, ?FloorPlan $plan, AlertEvent $alert): array<string,mixed>` with keys `alert`, `plan`, `window`, `samples`, `events`, `affected_assets`, `explanation`, and `missing_evidence`.
- Event records use `{id,type,occurred_at,label,state,payload}`. Supported types are `pre_trigger`, `trigger`, `notification`, `health`, `acknowledgement`, and `resolution`.

- [ ] **Step 1: Write failing service tests for complete evidence and deterministic ordering**

Create fixtures for a published Main Laboratory plan, zoned sensor, readings at `T-30`, `T-10`, and trigger, a health event, two notification results, acknowledgement, asset snapshot, and resolution. Assert:

```php
$replay = app(IncidentReplayService::class)->forAlert($area, $plan, $alert);

$this->assertSame($alert->id, $replay['alert']['id']);
$this->assertSame('simulation', $replay['alert']['source']);
$this->assertSame(
    ['pre_trigger', 'trigger', 'notification', 'health', 'acknowledgement', 'resolution'],
    array_values(array_unique(array_column($replay['events'], 'type'))),
);
$this->assertSame('48.0 C exceeds 45.0 C', $replay['explanation']['conditions'][0]);
$this->assertSame('alert_snapshot', $replay['affected_assets']['source']);
```

Add a same-timestamp test that asserts the required type order exactly.

- [ ] **Step 2: Run the focused tests and confirm they fail**

Run:

```powershell
cd backend
C:\xampp\php\php.exe artisan test tests/Unit/IncidentReplayServiceTest.php
```

Expected: FAIL because `IncidentReplayService` does not exist.

- [ ] **Step 3: Implement bounded evidence queries and normalized events**

Implement:

```php
final class IncidentReplayService
{
    private const PRE_TRIGGER_SECONDS = 30;
    private const SAMPLE_WINDOW_SECONDS = 300;

    /** @return array<string, mixed> */
    public function forAlert(Area $area, ?FloorPlan $plan, AlertEvent $alert): array
    {
        abort_unless($alert->sensorNode?->area_id === $area->id, 404);

        $sampleStart = $alert->triggered_at->copy()->subSeconds(self::PRE_TRIGGER_SECONDS);
        $sampleEnd = collect([
            now(),
            $alert->triggered_at->copy()->addSeconds(self::SAMPLE_WINDOW_SECONDS),
            $alert->resolved_at,
        ])->filter()->sort()->first();

        // Query only this node and bounded sample window, then construct factual events.
        // Sort by occurred_at, then explicit type priority, then stable source ID.
    }
}
```

Use `sent_at ?? created_at` for notification time. Load acknowledgement user and resolver with soft-null-safe labels. Build the deterministic explanation from `threshold_snapshot` plus the retained trigger reading; put absent evidence names in `missing_evidence`.

- [ ] **Step 4: Add failing tests for all missing-evidence states and bounded queries**

Cover no plan image, no zone, no trigger reading, no pre-trigger reading, no notifications, no acknowledgement, no resolution, deleted acknowledgement user, and an unresolved alert older than five minutes. Assert explicit values such as `Pre-trigger samples unavailable`, `No retained delivery evidence`, and `Former or unavailable user`, and assert samples do not extend past five minutes after trigger.

- [ ] **Step 5: Run the service tests until they pass**

Run the focused command from Step 2.

Expected: all `IncidentReplayServiceTest` cases PASS.

- [ ] **Step 6: Commit the service slice**

```powershell
git add backend/app/Services/IncidentReplayService.php backend/tests/Unit/IncidentReplayServiceTest.php
git commit -m "feat: derive incident replay evidence"
```

### Task 2: Expose a read-only, permission-safe replay API

**Files:**
- Create: `backend/app/Http/Controllers/Api/IncidentReplayController.php`
- Modify: `backend/routes/api.php`
- Create: `backend/tests/Feature/IncidentReplayApiTest.php`

**Interfaces:**
- Consumes: `IncidentReplayService::forAlert(...)` from Task 1.
- Produces: authenticated `GET /api/alerts/{alertEvent}/replay` returning `{data: <replay envelope>}`.
- Authorization: requires `alert.view`; alert node must belong to an active area visible to the user. Administrators with `settings.manage` may receive a replay with `plan: null`; non-managers require a published plan.

- [ ] **Step 1: Write failing API tests for identity, permission, area isolation, and read-only behavior**

Use `RefreshDatabase` and `Sanctum::actingAs`. Assert:

```php
$response = $this->getJson("/api/alerts/{$alert->id}/replay");
$response->assertOk()
    ->assertJsonPath('data.alert.id', $alert->id)
    ->assertJsonPath('data.alert.area_id', $area->id)
    ->assertJsonPath('data.alert.source', 'simulation');
```

Also test 403 without `alert.view`, 403 for an unpublished plan viewed by a non-manager, and 404 when the alert belongs to an inactive area.

Record row counts and `updated_at` values for alerts, readings, notification logs, asset snapshots, health events, acknowledgements, and activity logs before and after two replay GET requests; assert they remain identical.

- [ ] **Step 2: Run the API test and confirm it fails**

```powershell
cd backend
C:\xampp\php\php.exe artisan test tests/Feature/IncidentReplayApiTest.php
```

Expected: FAIL with route not found.

- [ ] **Step 3: Implement the controller and route**

Controller shape:

```php
final class IncidentReplayController extends Controller
{
    public function show(Request $request, AlertEvent $alertEvent, IncidentReplayService $service): JsonResponse
    {
        abort_unless($request->user()->hasPermission('alert.view'), 403);
        $alertEvent->load('sensorNode.area');
        $area = $alertEvent->sensorNode?->area;
        abort_unless($area && $area->status !== 'Inactive', 404);
        $canManage = $request->user()->hasPermission('settings.manage');
        $plan = $area->floorPlans()
            ->when(! $canManage, fn ($query) => $query->where('status', 'Published'))
            ->latest()->first();
        abort_if(! $plan && ! $canManage, 403, 'No published digital twin is available for this incident.');

        return response()->json(['data' => $service->forAlert($area, $plan, $alertEvent)]);
    }
}
```

Register the route inside the existing authenticated group with `permission:alert.view`.

- [ ] **Step 4: Run API and relevant Digital Twin tests**

```powershell
C:\xampp\php\php.exe artisan test tests/Feature/IncidentReplayApiTest.php tests/Feature/DigitalTwinApiTest.php
```

Expected: PASS.

- [ ] **Step 5: Commit the API slice**

```powershell
git add backend/app/Http/Controllers/Api/IncidentReplayController.php backend/routes/api.php backend/tests/Feature/IncidentReplayApiTest.php
git commit -m "feat: expose incident replay evidence"
```

### Task 3: Add replay entry points and Livewire state

**Files:**
- Modify: `backend/resources/views/admin/area-digital-twin.blade.php`
- Modify: `backend/app/Livewire/Admin/AreaDigitalTwin.php`
- Modify: `backend/resources/views/livewire/admin/area-digital-twin.blade.php`
- Modify: `backend/app/Livewire/Admin/Alerts.php`
- Modify: `backend/resources/views/livewire/admin/alerts.blade.php`
- Modify: `backend/tests/Feature/Web/AreaDigitalTwinViewerTest.php`

**Interfaces:**
- Consumes: `IncidentReplayService::forAlert(...)`.
- Produces: `AreaDigitalTwin::$replayAlertId`, `AreaDigitalTwin::$replay`, and URL `admin/areas/{area}/twin?presentation=1&replay={alertId}`.
- Replay mode disables `wire:poll.5s`; live Presentation Mode keeps polling unchanged.

- [ ] **Step 1: Write failing Livewire and page tests for both replay entry points**

Assert the alert detail contains `Replay incident` with the correct area/twin URL. Request that URL and assert `REPLAY`, `ALT-xxxx`, and `data-replay-root` are rendered. Add tests that a different-area alert returns 404 and a user without area/alert visibility receives 403.

Assert HTML in replay mode does not contain `wire:poll.5s`; live presentation still contains exactly one polling root.

- [ ] **Step 2: Run the focused Web test and confirm failure**

```powershell
cd backend
C:\xampp\php\php.exe artisan test tests/Feature/Web/AreaDigitalTwinViewerTest.php
```

Expected: FAIL because replay mode and links are absent.

- [ ] **Step 3: Bind the query parameter and load replay state**

Pass query state into Livewire:

```blade
@php
    $replayAlertId = request()->integer('replay') ?: null;
    $presentationMode = request()->boolean('presentation') || $replayAlertId !== null;
@endphp
<livewire:admin.area-digital-twin
    :area="$area"
    :presentation-mode="$presentationMode"
    :replay-alert-id="$replayAlertId"
/>
```

Add `public ?int $replayAlertId = null;` and `public ?array $replay = null;`. During `mount`, require `alert.view`, resolve the requested alert through the current area's sensor IDs, and call the replay service. Do not mutate the alert or log a user action.

- [ ] **Step 4: Add the two navigation links without changing existing action behavior**

In alert detail, render the replay link when the alert has an area and the user either has `settings.manage` or can access its published plan. In the live Digital Twin incident area, add a compact `Replay incident` link beside `View alert`. Preserve acknowledgement and resolution buttons as separate commands.

- [ ] **Step 5: Render replay partial selection and disable polling**

Update the Presentation Mode include decision:

```blade
@if($replay)
    @include('livewire.admin.partials.incident-replay-theatre')
@else
    @include('livewire.admin.partials.incident-command-centre')
@endif
```

Keep the existing partial unchanged except for the added live-mode replay entry link.

- [ ] **Step 6: Run the focused Web tests**

```powershell
C:\xampp\php\php.exe artisan test tests/Feature/Web/AreaDigitalTwinViewerTest.php tests/Feature/Web/AdminManagementActionsTest.php
```

Expected: PASS, including current lifecycle actions.

- [ ] **Step 7: Commit the routing and state slice**

```powershell
git add backend/app/Livewire/Admin/AreaDigitalTwin.php backend/app/Livewire/Admin/Alerts.php backend/resources/views/admin/area-digital-twin.blade.php backend/resources/views/livewire/admin/area-digital-twin.blade.php backend/resources/views/livewire/admin/alerts.blade.php backend/tests/Feature/Web/AreaDigitalTwinViewerTest.php
git commit -m "feat: open incidents in replay mode"
```

### Task 4: Build the Command Centre-consistent replay theatre

**Files:**
- Create: `backend/resources/views/livewire/admin/partials/incident-replay-theatre.blade.php`
- Modify: `backend/resources/css/incident-command-centre.css`
- Modify: `backend/resources/js/app.js`
- Modify: `backend/tests/Feature/Web/AreaDigitalTwinViewerTest.php`

**Interfaces:**
- Consumes: `$replay`, `$plan`, `$nodes`, `$assets`, and the existing zone/marker coordinate contract.
- Produces: semantic DOM hooks `data-replay-root`, `data-replay-payload`, `data-replay-stage`, `data-replay-event`, `data-replay-scrubber`, `data-replay-play`, `data-replay-restart`, `data-replay-previous`, `data-replay-next`, and `data-replay-speed`.

- [ ] **Step 1: Add failing rendered-markup tests**

Assert the partial contains:

```php
->assertSee('Incident Replay Theatre')
->assertSee('REPLAY')
->assertSee('Why was this alert triggered?')
->assertSee('data-replay-scrubber', false)
->assertSee('aria-label="Play incident replay"', false)
```

Test `SIMULATION`, complete evidence, no-plan/no-zone/no-reading/no-delivery messages, and escaped JSON payload.

- [ ] **Step 2: Run the focused Web test and confirm failure**

Run `AreaDigitalTwinViewerTest.php` and confirm the partial is missing.

- [ ] **Step 3: Implement the replay partial by reusing the existing stage**

Use the current `.cc-root`, `.cc-topbar`, `.cc-workspace`, `.cc-stage`, `.cc-floor-shell`, `.cc-zone`, `.cc-marker`, `.cc-rail`, and state tokens. Differences are limited to:

```blade
<div class="cc-root cc-replay-root"
     data-command-centre
     data-replay-root
     data-command-state="normal"
     data-replay-payload='@json($replay)'>
```

Render the same plan/zones/sensors/assets. Initial server state is replay start; JavaScript updates text and classes. Add one fixed-height bottom `.cc-replay-timeline` replacing the live sensor strip. Use icon-only controls with visible tooltips and accessible labels.

- [ ] **Step 4: Add narrowly scoped replay CSS**

Extend existing variables instead of introducing a palette. Define stable dimensions for controls, marker labels, evidence rows, and the timeline. At `max-width:1100px`, collapse secondary delivery evidence; at `1024x768`, keep plan, selected evidence, and controls in the first viewport. Add no gradient beyond the existing stage grid and risk-field treatment.

Under `prefers-reduced-motion`, disable all replay transitions and zone pulse while retaining immediate state updates.

- [ ] **Step 5: Register only the required Lucide icons**

Add `Play`, `Pause`, `SkipBack`, `SkipForward`, and `RotateCcw` to `resources/js/app.js`. Do not add manual SVGs.

- [ ] **Step 6: Run rendered-markup tests and Vite build**

```powershell
cd backend
C:\xampp\php\php.exe artisan test tests/Feature/Web/AreaDigitalTwinViewerTest.php
npm run build
```

Expected: tests PASS and Vite build completes.

- [ ] **Step 7: Commit the visual shell**

```powershell
git add backend/resources/views/livewire/admin/partials/incident-replay-theatre.blade.php backend/resources/css/incident-command-centre.css backend/resources/js/app.js backend/tests/Feature/Web/AreaDigitalTwinViewerTest.php
git commit -m "feat: render incident replay theatre"
```

### Task 5: Implement deterministic browser playback

**Files:**
- Create: `backend/resources/js/incident-replay-theatre.js`
- Modify: `backend/resources/js/app.js`
- Create: `backend/tests/browser/incident-replay-theatre.mjs`

**Interfaces:**
- Consumes: normalized replay JSON and DOM hooks from Task 4.
- Produces: `initializeIncidentReplayTheatre(root)` and one controller per replay root with `play()`, `pause()`, `restart()`, `step(direction)`, `seek(milliseconds)`, and `setSpeed(multiplier)`.

- [ ] **Step 1: Create a failing Playwright lifecycle script**

Reuse the isolated SQLite/login/simulator pattern from `incident-command-centre.mjs`. The test must:

- create and resolve one labelled simulation incident;
- open its replay URL;
- assert `REPLAY`, `SIMULATION`, and the exact Alert ID;
- verify initial position, play/pause, restart, previous/next, each speed, and scrubber;
- verify trigger/notification/acknowledgement/resolution evidence at matching markers;
- compare database/API identity through `/api/alerts/{id}/replay`;
- record table counts before and after playback and confirm no mutation;
- assert one initialized controller after a Livewire morph;
- run reduced-motion and keyboard checks;
- assert stage bounding box is stable after 750 ms at 1920x1080, 1440x900, and 1024x768;
- save screenshots under `backend/test-results/incident-replay-theatre/`.

- [ ] **Step 2: Run the script and confirm it fails**

With the isolated server running as documented:

```powershell
$env:NODE_PATH = 'C:\Users\User\.cache\codex-runtimes\codex-primary-runtime\dependencies\node\node_modules'
& 'C:\Users\User\.cache\codex-runtimes\codex-primary-runtime\dependencies\node\bin\node.exe' tests\browser\incident-replay-theatre.mjs
```

Expected: FAIL because playback behavior is not initialized.

- [ ] **Step 3: Implement a single-instance replay controller**

Use `root.dataset.replayInitialized` to prevent duplicate binding. Parse payload once. Use `performance.now()` for elapsed playback and `requestAnimationFrame` only while playing. Pause when `document.visibilityState !== 'visible'`.

Apply the latest event/sample at or before the selected timestamp. Update `data-command-state`, active zone, primary sensor, affected assets, evidence text, clock, marker positions, and `aria-valuenow`. Interpolate only the scrubber position; never interpolate evidence values.

- [ ] **Step 4: Wire lifecycle-safe initialization**

Import and call `initializeIncidentReplayTheatre()` on `DOMContentLoaded`, `livewire:navigated`, and the existing `morph.updated` hook. The initializer must return immediately when no replay root exists.

- [ ] **Step 5: Run Playwright and Vite verification**

Run the command from Step 2 and `npm run build`.

Expected: browser story, three viewport screenshots, reduced motion, keyboard controls, stable canvas, read-only comparison, and build all PASS.

- [ ] **Step 6: Commit playback and browser evidence automation**

```powershell
git add backend/resources/js/incident-replay-theatre.js backend/resources/js/app.js backend/tests/browser/incident-replay-theatre.mjs
git commit -m "feat: control incident replay timeline"
```

### Task 6: Add the compact Flutter incident timeline

**Files:**
- Create: `mobile/lib/features/alerts/models/incident_replay.dart`
- Modify: `mobile/lib/features/alerts/services/alert_service.dart`
- Modify: `mobile/lib/features/alerts/screens/alert_detail_screen.dart`
- Modify: `mobile/test/alerts_screen_test.dart`
- Modify: `mobile/test/active_fire_alert_screen_test.dart`
- Modify: `mobile/test/incident_response_workspace_screen_test.dart`
- Create: `mobile/test/incident_replay_model_test.dart`

**Interfaces:**
- Consumes: `GET /alerts/{id}/replay` from Task 2.
- Produces: `IncidentReplay.fromJson(Map<String,dynamic>)`, `ReplayEvent`, and `AlertService.fetchReplay(int alertId)`.
- UI: compact list of trigger, notification, acknowledgement, and resolution items. No desktop playback controls.

- [ ] **Step 1: Write failing model tests for complete and incomplete replay envelopes**

Assert source, Alert ID, event ordering, operational-time parsing, actor fallback, and missing-evidence labels:

```dart
final replay = IncidentReplay.fromJson(replayJson);
expect(replay.alertId, 241);
expect(replay.source, 'simulation');
expect(replay.events.map((event) => event.type), [
  'trigger', 'notification', 'acknowledgement', 'resolution',
]);
```

- [ ] **Step 2: Run the model test and confirm failure**

```powershell
cd mobile
C:\Users\User\Downloads\flutter\bin\flutter.bat test test/incident_replay_model_test.dart
```

Expected: FAIL because the model does not exist.

- [ ] **Step 3: Implement model and service loading**

Add `Future<IncidentReplay> fetchReplay(int alertId)` to `AlertService` and `LaravelAlertService`. Update all existing fake services with deterministic replay fixtures so compilation remains explicit.

Use `OperationalTime.parse` for timestamps and preserve backend event order.

- [ ] **Step 4: Write failing widget tests for timeline identity and missing evidence**

Test that Alert Detail shows `Alert ALT-0241`, `SIMULATION`, Triggered, Telegram sent/failed, Acknowledged by named or unavailable user, Resolved, and explicit missing-evidence text. Assert there is no Play button or desktop theatre control.

- [ ] **Step 5: Implement the compact timeline**

Load alert detail and replay concurrently without hiding existing alert content when replay loading fails. Render a vertical list using current app typography, `AppColors`, `StatusBadge`, and 8 px maximum card radius. Keep acknowledgement/remarks actions unchanged.

- [ ] **Step 6: Run focused Flutter tests and analysis**

```powershell
C:\Users\User\Downloads\flutter\bin\flutter.bat test test/incident_replay_model_test.dart test/alerts_screen_test.dart test/active_fire_alert_screen_test.dart test/incident_response_workspace_screen_test.dart
C:\Users\User\Downloads\flutter\bin\flutter.bat analyze
```

Expected: all tests PASS and no analysis issues.

- [ ] **Step 7: Commit the Flutter slice**

```powershell
git add mobile/lib/features/alerts/models/incident_replay.dart mobile/lib/features/alerts/services/alert_service.dart mobile/lib/features/alerts/screens/alert_detail_screen.dart mobile/test/incident_replay_model_test.dart mobile/test/alerts_screen_test.dart mobile/test/active_fire_alert_screen_test.dart mobile/test/incident_response_workspace_screen_test.dart
git commit -m "feat: show mobile incident timeline"
```

### Task 7: Document and verify the complete replay demonstration

**Files:**
- Create: `docs/competition/incident-replay-theatre-demo.md`
- Create: `docs/competition/evidence/incident-replay-theatre/README.md`
- Modify: `docs/testing/requirements-traceability.md`

**Interfaces:**
- Consumes: verified backend, Web, browser, and Flutter behavior from Tasks 1-6.
- Produces: reproducible demo instructions and evidence mapping for AC-01 through AC-13.

- [ ] **Step 1: Run focused backend suites**

```powershell
cd backend
C:\xampp\php\php.exe artisan test tests/Unit/IncidentReplayServiceTest.php tests/Feature/IncidentReplayApiTest.php tests/Feature/Web/AreaDigitalTwinViewerTest.php tests/Feature/DigitalTwinApiTest.php tests/Feature/Web/DemoSimulatorTest.php
```

Expected: all focused tests PASS.

- [ ] **Step 2: Run complete Laravel regression**

```powershell
C:\xampp\php\php.exe artisan test
```

Record exact test and assertion totals. Expected: zero failures.

- [ ] **Step 3: Run complete Flutter regression and analysis**

```powershell
cd ..\mobile
C:\Users\User\Downloads\flutter\bin\flutter.bat test
C:\Users\User\Downloads\flutter\bin\flutter.bat analyze
```

Record exact test total. Expected: zero failures and no analysis issues.

- [ ] **Step 4: Run Vite production build**

```powershell
cd ..\backend
npm run build
```

Expected: build completes without errors; record transformed module count.

- [ ] **Step 5: Run independent API/database/browser verification**

Use a fresh isolated SQLite database and the new Playwright script. Confirm one Alert ID across database, replay API, Web timeline, and Flutter fixture. Inspect the generated `1920x1080`, `1440x900`, and `1024x768` screenshots for UI continuity, readable text, no overlap, no horizontal overflow, stable stage dimensions, and no canvas shake.

- [ ] **Step 6: Write the demonstration guide and evidence manifest**

Document prerequisites, login route, simulator sequence, replay entry points, expected labels, every control, offline fallback, missing-evidence behavior, optional MP4 screen-recording procedure, and the exact verification results. State explicitly that replay reconstructs retained system evidence and is not CCTV or fire-spread prediction.

Map AC-01 through AC-13 to test commands, screenshots, API evidence, and database checks in the evidence README and requirements traceability document.

- [ ] **Step 7: Check the final diff for scope and accidental files**

```powershell
git status --short
git diff --check
git diff --stat 44ee2fa..HEAD
```

Confirm every changed implementation line traces to the approved replay feature and no pre-existing unrelated modification is staged.

- [ ] **Step 8: Commit verified documentation only**

```powershell
git add docs/competition/incident-replay-theatre-demo.md docs/competition/evidence/incident-replay-theatre/README.md docs/testing/requirements-traceability.md
git commit -m "docs: record incident replay evidence"
```

### Task 8: Final contract receipt

**Files:**
- No product-file changes.

**Interfaces:**
- Consumes: all verification evidence from Tasks 1-7.
- Produces: Goal Receipt covering every frozen acceptance criterion.

- [ ] **Step 1: Audit AC-01 through AC-13 individually**

For each criterion, record `PASS`, `FAIL`, or `BLOCKED` and cite at least one independent evidence source. Build or compilation alone cannot satisfy a product criterion.

- [ ] **Step 2: Re-run any evidence that is stale or ambiguous**

Re-run the smallest relevant test, API request, database comparison, screenshot, or interaction check. Do not infer a pass from a neighboring criterion.

- [ ] **Step 3: Update the Goal only when the completion condition is met**

Call `update_goal(status: complete)` only if AC-01 through AC-13 all pass, all regression requirements pass, required viewport inspection passes, and no blocker remains. Otherwise leave the goal active and issue a `PARTIAL` receipt, or use the host blocking rules when a repeated unresolved blocker qualifies.

- [ ] **Step 4: Deliver the Goal Receipt**

Include acceptance-criterion status, verification performed, regression checks, files changed, and remaining issues. Include final Goal token usage if the Goal is completed.
