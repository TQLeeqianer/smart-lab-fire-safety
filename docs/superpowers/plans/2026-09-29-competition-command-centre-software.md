# Competition Command Centre Software Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the approved full-screen SmartLab Incident Command Centre and synchronized Flutter companion from the existing Digital Twin, alert lifecycle, and Demo Simulator without creating a second incident authority.

**Architecture:** Laravel remains authoritative for readings, alerts, lifecycle state, assets, and permissions. A focused presentation service derives Normal, Warning, Critical, Response, and short-lived Resolved views from existing records; Livewire renders the competition interface and polls every five seconds, while the existing authenticated API exposes the same contract to Flutter. Presentation Mode uses a dedicated layout and partial but stays on the existing area Digital Twin route through `?presentation=1`.

**Tech Stack:** Laravel, Livewire, Blade, SVG, CSS, small vanilla JavaScript, MySQL, Flutter/Dart, Dio, PHPUnit, Flutter Test, Vite.

**Spec:** `docs/superpowers/specs/2026-09-29-competition-incident-command-centre-design.md`

## Global Constraints

- Preserve `AlertEvent` as the only incident authority; Presentation Mode must not create alerts.
- Preserve `HazardEvaluationService` and `AlertLifecycleService` for incident creation and lifecycle transitions.
- Use a bounded five-second refresh; WebSockets and Three.js are outside this competition version.
- Warning begins at 80% of an enabled temperature or smoke threshold and remains below the threshold; flame has no Warning state.
- Missing, stale, Offline, or No Data readings never produce Warning and never appear operational green.
- Label simulated incidents `SIMULATION`, risk overlays `Detected risk area`, and routes `Configured exit guidance`.
- Never claim predicted fire spread, safest evacuation route, certified evacuation calculation, or estimated loss.
- Browser Physical Link is explicitly a preview until the physical adapter has authenticated successfully.
- Preserve normal administration and layout editing outside Presentation Mode.
- Preserve the existing loopback-only floor-plan URL normalization for real Flutter devices.
- Respect `prefers-reduced-motion`; do not shake, translate, rotate, or continuously animate the stage.
- Do not introduce a presentation-specific database table.

## Review Focus

- A latest reading at exactly 80% of a threshold shows Warning, while a reading at or above the threshold relies on the alert pipeline and is never relabelled as Warning; Task 1 pins both boundaries.
- Missing readings, stale nodes, and disabled thresholds do not create false Warning states; Task 1 covers each condition.
- An incident without a zone or without a configured Safety / Exit zone still renders evidence and never fabricates geometry; Tasks 1 and 3 cover both cases.
- A viewer without `alert.acknowledge` cannot invoke the lifecycle action even by calling the Livewire method directly; Task 2 tests server-side authorization.
- Repeated five-second polling and simulator retries do not duplicate alerts or replay first-appearance animation for the same alert ID; Tasks 2, 3, and 4 verify stable identity handling.

---

### Task 1: Authoritative Presentation State Contract

**Files:**
- Create: `backend/app/Services/DigitalTwinPresentationService.php`
- Modify: `backend/app/Services/DigitalTwinService.php`
- Test: `backend/tests/Unit/DigitalTwinPresentationServiceTest.php`
- Test: `backend/tests/Feature/DigitalTwinApiTest.php`

**Interfaces:**
- Consumes: `Area`, published `FloorPlan`, sensor nodes with `latestReading`, enabled node thresholds, active `AlertEvent`, and the newest recently resolved `AlertEvent`.
- Produces: `DigitalTwinPresentationService::forArea(Area $area, FloorPlan $plan): array` and a backward-compatible `presentation` member in `DigitalTwinService::data()`.
- `presentation` shape:

```php
[
    'state' => 'normal|warning|critical|response|resolved',
    'updated_at' => '?ISO-8601',
    'warning_ratio' => 0.8,
    'incident_id' => '?int',
    'incident_zone_id' => '?int',
    'source' => 'physical|simulation|null',
    'evidence' => [[
        'metric' => 'temperature|smoke|flame',
        'value' => 'float|int|bool',
        'threshold' => 'float|int|null',
        'message' => 'string',
    ]],
    'exit_guidance' => [
        'label' => 'Configured exit guidance',
        'from' => ['x' => 'float', 'y' => 'float'],
        'to' => ['x' => 'float', 'y' => 'float'],
        'exit_zone_id' => 'int',
    ]|null,
    'exit_guidance_status' => 'available|no_incident_zone|not_configured',
    'physical_link' => [
        'mode' => 'preview',
        'status' => 'preview',
        'zone_lights' => [['zone_id' => 'int', 'state' => 'normal|warning|critical|response|resolved|offline']],
    ],
]
```

- Resolved display rule: select the newest alert resolved in the last 120 seconds for a node in the area only when no New or Acknowledged alert exists. After 120 seconds, derive the current Normal or Warning state.
- Exit convention: case-insensitive zone name match for `safety` or `exit`; compute polygon centroid by averaging valid normalized points. Return `null` when either centroid cannot be calculated.

- [ ] **Step 1: Write presentation-state boundary tests**

```php
public function test_temperature_at_warning_ratio_is_warning_but_threshold_value_is_not(): void
{
    $this->seedAreaWithTemperatureThreshold(45.0);
    $this->recordReading(36.0, 100, false, now());
    $this->assertSame('warning', $this->presentation()['state']);

    $this->recordReading(45.0, 100, false, now());
    $this->assertNotSame('warning', $this->presentation()['state']);
}

public function test_missing_stale_or_disabled_threshold_data_never_becomes_warning(): void
{
    $this->assertSame('normal', $this->presentationWithoutReading()['state']);
    $this->assertSame('normal', $this->presentationWithStaleReading()['state']);
    $this->assertSame('normal', $this->presentationWithDisabledThreshold()['state']);
}

public function test_flame_has_no_warning_state(): void
{
    $this->recordReading(27.0, 120, true, now());
    $this->assertNotSame('warning', $this->presentation()['state']);
}
```

- [ ] **Step 2: Run the new unit test and confirm the missing service failure**

Run: `cd backend; php artisan test tests/Unit/DigitalTwinPresentationServiceTest.php`

Expected: FAIL because `DigitalTwinPresentationService` does not exist.

- [ ] **Step 3: Implement the minimal state derivation service**

```php
final class DigitalTwinPresentationService
{
    public const WARNING_RATIO = 0.8;
    public const RESOLVED_WINDOW_SECONDS = 120;

    /** @return array<string, mixed> */
    public function forArea(Area $area, FloorPlan $plan): array
    {
        // Query active incident first, then a recently resolved incident.
        // Derive Warning only from fresh latest readings and enabled thresholds.
        // Build evidence, route availability, and preview zone-light states.
    }
}
```

Implement state priority exactly as `New -> critical`, `Acknowledged -> response`, recent `Resolved -> resolved`, approaching threshold -> `warning`, otherwise `normal`. Reuse `SensorHealthService` for freshness and health semantics instead of inventing a second stale timeout.

- [ ] **Step 4: Add route and evidence tests**

```php
public function test_configured_exit_guidance_uses_zone_centroids(): void
{
    $presentation = $this->presentationWithIncidentAndExitZone();
    $this->assertSame('available', $presentation['exit_guidance_status']);
    $this->assertSame('Configured exit guidance', $presentation['exit_guidance']['label']);
}

public function test_missing_zone_or_exit_never_fabricates_guidance(): void
{
    $this->assertNull($this->presentationWithoutIncidentZone()['exit_guidance']);
    $this->assertSame('no_incident_zone', $this->presentationWithoutIncidentZone()['exit_guidance_status']);
    $this->assertNull($this->presentationWithoutExitZone()['exit_guidance']);
    $this->assertSame('not_configured', $this->presentationWithoutExitZone()['exit_guidance_status']);
}
```

- [ ] **Step 5: Extend `DigitalTwinService::data()` without changing existing keys**

Inject `DigitalTwinPresentationService` and append:

```php
'presentation' => $this->presentation->forArea($area, $plan),
```

Keep `area`, `plan`, `sensors`, `assets`, and `incident` byte-compatible in name and nesting.

- [ ] **Step 6: Add API contract tests for all lifecycle states and sources**

Assert the endpoint returns the same incident ID for repeated GETs, exposes `simulation` versus `physical`, returns the recent resolved state only inside 120 seconds, and preserves the legacy response members.

- [ ] **Step 7: Run focused tests**

Run: `cd backend; php artisan test tests/Unit/DigitalTwinPresentationServiceTest.php tests/Feature/DigitalTwinApiTest.php`

Expected: PASS.

- [ ] **Step 8: Commit**

```bash
git add backend/app/Services/DigitalTwinPresentationService.php backend/app/Services/DigitalTwinService.php backend/tests/Unit/DigitalTwinPresentationServiceTest.php backend/tests/Feature/DigitalTwinApiTest.php
git commit -m "feat: derive digital twin presentation state"
```

### Task 2: Permission-Safe Livewire Presentation Mode

**Files:**
- Modify: `backend/app/Livewire/Admin/AreaDigitalTwin.php`
- Modify: `backend/resources/views/admin/area-digital-twin.blade.php`
- Create: `backend/resources/views/layouts/presentation.blade.php`
- Modify: `backend/tests/Feature/Web/AreaDigitalTwinViewerTest.php`

**Interfaces:**
- Consumes: `DigitalTwinPresentationService::forArea()` from Task 1 and `AlertLifecycleService::acknowledge(AlertEvent $alert, User $actor, ?string $remarks = null): AlertEvent`.
- Produces: `AreaDigitalTwin::$presentationMode`, `AreaDigitalTwin::acknowledgeIncident(int $alertId): void`, five-second polling markup, and a sidebar-free presentation layout.

- [ ] **Step 1: Write failing route-mode and permission tests**

```php
public function test_presentation_query_uses_full_viewport_layout(): void
{
    $this->actingAs($this->admin())
        ->get(route('admin.areas.twin', $this->area()).'?presentation=1')
        ->assertOk()
        ->assertSee('Incident Command Centre')
        ->assertDontSee('Administration navigation');
}

public function test_user_without_acknowledge_permission_cannot_call_command(): void
{
    Livewire::actingAs($this->viewerWithout('alert.acknowledge'))
        ->test(AreaDigitalTwin::class, ['area' => $this->area(), 'presentationMode' => true])
        ->call('acknowledgeIncident', $this->newAlert()->id)
        ->assertForbidden();
}
```

- [ ] **Step 2: Run the focused viewer test and confirm failure**

Run: `cd backend; php artisan test tests/Feature/Web/AreaDigitalTwinViewerTest.php`

Expected: FAIL because Presentation Mode and its action are not implemented.

- [ ] **Step 3: Add the minimal presentation property and lifecycle command**

```php
public bool $presentationMode = false;

public function mount(Area $area, bool $presentationMode = false): void
{
    $this->area = $area;
    $this->presentationMode = $presentationMode;
}

public function acknowledgeIncident(int $alertId, AlertLifecycleService $lifecycle): void
{
    abort_unless(auth()->user()?->can('alert.acknowledge'), 403);
    $alert = $this->areaAlert($alertId, ['New']);
    $lifecycle->acknowledge($alert, auth()->user(), 'Acknowledged from Incident Command Centre');
}
```

Scope the lookup to nodes belonging to the current area, reject non-New alerts, and let the lifecycle service create existing audit evidence.

- [ ] **Step 4: Select the layout from the existing route**

In the wrapper, compute `request()->boolean('presentation')`, extend `layouts.presentation` only for that request, and pass the boolean into the same Livewire component. The normal URL must continue to extend `layouts.admin`.

- [ ] **Step 5: Build the presentation layout shell**

The layout contains Vite CSS/JS, Livewire styles/scripts, one `<main>` region, skip-link support, and no sidebar. Preserve CSRF, title, responsive viewport, and the current authenticated session.

- [ ] **Step 6: Add lifecycle and polling assertions**

Test New -> Acknowledged, already acknowledged rejection, alert from another area rejection, permitted action visibility, absent action visibility, and `wire:poll.5s` occurring once on the presentation root.

- [ ] **Step 7: Run focused tests**

Run: `cd backend; php artisan test tests/Feature/Web/AreaDigitalTwinViewerTest.php`

Expected: PASS.

- [ ] **Step 8: Commit**

```bash
git add backend/app/Livewire/Admin/AreaDigitalTwin.php backend/resources/views/admin/area-digital-twin.blade.php backend/resources/views/layouts/presentation.blade.php backend/tests/Feature/Web/AreaDigitalTwinViewerTest.php
git commit -m "feat: add permission safe presentation mode"
```

### Task 3: Stable Command Centre Interface

**Files:**
- Create: `backend/resources/views/livewire/admin/partials/incident-command-centre.blade.php`
- Modify: `backend/resources/views/livewire/admin/area-digital-twin.blade.php`
- Create: `backend/resources/css/incident-command-centre.css`
- Modify: `backend/resources/css/app.css`
- Create: `backend/resources/js/incident-command-centre.js`
- Modify: `backend/resources/js/app.js`
- Test: `backend/tests/Feature/Web/AreaDigitalTwinViewerTest.php`
- Create: `backend/tests/browser/incident-command-centre.mjs`

**Interfaces:**
- Consumes: `presentation`, existing plan zones, sensors, assets, incident snapshot, and `presentationMode` from Tasks 1-2.
- Produces: semantic full-viewport markup, state tokens (`data-command-state`), stable timer, keyboard-accessible markers, one-time incident focus, exit-guidance SVG line, and Physical Link Preview.

- [ ] **Step 1: Add failing semantic render tests**

Assert exact visible labels for Normal, Warning, Critical, Response in Progress, Resolved, SIMULATION, Detected risk area, Configured exit guidance, No exit zone configured, Physical Link Preview, and current-placement fallback.

- [ ] **Step 2: Run the viewer tests and confirm missing-copy failures**

Run: `cd backend; php artisan test tests/Feature/Web/AreaDigitalTwinViewerTest.php`

Expected: FAIL on the new presentation labels.

- [ ] **Step 3: Extract presentation markup into one partial**

At the top of the existing Livewire view:

```blade
@if ($presentationMode)
    @include('livewire.admin.partials.incident-command-centre')
@else
    {{-- preserve the existing management Digital Twin markup unchanged --}}
@endif
```

The partial must render: top command bar, dominant stage, incident rail, sensor strip, area selector, fullscreen command, exit command, `SIMULATION` badge, and a textual no-route state. Use existing Lucide icons and buttons; do not introduce decorative cards inside cards.

- [ ] **Step 4: Implement bounded CSS states**

Define neutral, green, amber, red, and cyan tokens; fixed grid tracks; tabular timer numerals; responsive breakpoints for 1920x1080, 1440x900, and 1024x768. At `390x844`, stack the command rail below the stage with no horizontal overflow.

Add only these animations: one opening scan, one incident focus, slow active-zone opacity, route stroke draw, evidence reveal, and one resolution sweep. Under `@media (prefers-reduced-motion: reduce)`, set animation and transition duration to `0.01ms` and remove the pulse.

- [ ] **Step 5: Implement small focused JavaScript**

```js
const seenIncidentIds = new Set();

export function initializeIncidentCommandCentre(root) {
    const incidentId = root.dataset.incidentId;
    if (incidentId && !seenIncidentIds.has(incidentId)) {
        seenIncidentIds.add(incidentId);
        root.dataset.firstAppearance = 'true';
    }
    bindFullscreen(root);
    restoreKeyboardFocus(root);
}
```

Initialize on `livewire:navigated` and `livewire:updated`. Do not use intervals for data refresh; Livewire owns the five-second poll. Preserve incident identity across rerenders so polling does not replay the focus effect.

- [ ] **Step 6: Add browser visual assertions**

Create a Playwright-compatible Node script that logs in at `/admin/login`, opens the seeded Main Laboratory presentation URL, captures 1920x1080, 1440x900, 1024x768, and 390x844 screenshots, and asserts:

```js
await page.getByText('Incident Command Centre').waitFor();
const overflow = await page.evaluate(() => document.documentElement.scrollWidth > innerWidth);
if (overflow) throw new Error('Horizontal overflow detected');
const before = await page.locator('[data-command-stage]').boundingBox();
await page.waitForTimeout(2400);
const after = await page.locator('[data-command-stage]').boundingBox();
if (JSON.stringify(before) !== JSON.stringify(after)) throw new Error('Stage moved');
```

Also emulate reduced motion and verify no element reports an active animation name other than `none`.

- [ ] **Step 7: Run focused Laravel and frontend build checks**

Run: `cd backend; php artisan test tests/Feature/Web/AreaDigitalTwinViewerTest.php`

Run: `cd backend; npm run build`

Expected: both PASS.

- [ ] **Step 8: Run the browser script against the local server**

Run the existing Laravel server and Vite production assets, then execute: `node backend/tests/browser/incident-command-centre.mjs`

Expected: screenshots are created, no horizontal overflow is reported, and the stage bounding box remains stable.

- [ ] **Step 9: Commit**

```bash
git add backend/resources/views/livewire/admin/partials/incident-command-centre.blade.php backend/resources/views/livewire/admin/area-digital-twin.blade.php backend/resources/css/incident-command-centre.css backend/resources/css/app.css backend/resources/js/incident-command-centre.js backend/resources/js/app.js backend/tests/Feature/Web/AreaDigitalTwinViewerTest.php backend/tests/browser/incident-command-centre.mjs
git commit -m "feat: build competition incident command centre"
```

### Task 4: Demo Simulator Handoff and Repeatable Story

**Files:**
- Modify: `backend/app/Livewire/Admin/DemoSimulator.php`
- Modify: `backend/resources/views/livewire/admin/demo-simulator.blade.php`
- Test: `backend/tests/Feature/Web/DemoSimulatorTest.php`
- Modify: `backend/tests/browser/incident-command-centre.mjs`

**Interfaces:**
- Consumes: existing Normal, High Temperature, High Smoke, and Flame Detected scenarios and the existing `source = simulation` ingestion path.
- Produces: `presentationUrl(): ?string`, a visible `Open Presentation Mode` command after a successful run, and a deterministic simulator-to-command-centre browser sequence.

- [ ] **Step 1: Write failing simulator handoff tests**

```php
public function test_successful_scenario_links_to_the_target_area_presentation(): void
{
    Livewire::actingAs($this->admin())
        ->test(DemoSimulator::class)
        ->set('sensorNodeId', $this->zonedNode()->id)
        ->call('runScenario', 'flame')
        ->assertSee('Open Presentation Mode');
}

public function test_unzoned_node_explains_why_presentation_focus_is_unavailable(): void
{
    Livewire::actingAs($this->admin())
        ->test(DemoSimulator::class)
        ->set('sensorNodeId', $this->unzonedNode()->id)
        ->call('runScenario', 'flame')
        ->assertSee('Assign this node to an area and zone');
}
```

- [ ] **Step 2: Run the focused simulator test and confirm failure**

Run: `cd backend; php artisan test tests/Feature/Web/DemoSimulatorTest.php`

Expected: FAIL because the presentation handoff does not exist.

- [ ] **Step 3: Add the computed presentation URL and setup explanation**

Return the existing `admin.areas.twin` URL with `presentation=1` only when the selected node belongs to an area with a published plan. If it lacks a zone, still allow the URL but show the explicit missing-focus warning required by the design.

- [ ] **Step 4: Preserve Telegram as optional**

Add a test proving a visual scenario succeeds and the link appears when Telegram is unchecked or its delivery fails. Do not change the simulator reading payloads or alert rules.

- [ ] **Step 5: Extend the browser story**

Automate: open presentation in tab A, run Flame in tab B, wait at most ten seconds for Critical in tab A, acknowledge with permission, verify Response in Progress, resolve through the existing incident workspace with remarks, return to tab A, and verify Resolved. Clear only simulation data and verify Normal.

Capture each state once. Assert the same alert ID is visible in the API, web command rail, and lifecycle workspace.

- [ ] **Step 6: Run focused tests and browser story**

Run: `cd backend; php artisan test tests/Feature/Web/DemoSimulatorTest.php tests/Feature/Web/AreaDigitalTwinViewerTest.php`

Run: `node backend/tests/browser/incident-command-centre.mjs`

Expected: PASS, with exactly one alert used throughout Critical -> Response -> Resolved.

- [ ] **Step 7: Commit**

```bash
git add backend/app/Livewire/Admin/DemoSimulator.php backend/resources/views/livewire/admin/demo-simulator.blade.php backend/tests/Feature/Web/DemoSimulatorTest.php backend/tests/browser/incident-command-centre.mjs
git commit -m "feat: connect simulator to presentation mode"
```

### Task 5: Flutter Incident Companion

**Files:**
- Modify: `mobile/lib/features/digital_twin/models/digital_twin.dart`
- Modify: `mobile/lib/features/digital_twin/screens/digital_twin_screen.dart`
- Test: `mobile/test/digital_twin_screen_test.dart`

**Interfaces:**
- Consumes: the API `presentation` member from Task 1 and the existing `/areas/{areaId}/digital-twin` service.
- Produces: immutable `TwinPresentation`, expanded `TwinIncident`, compact emergency header, semantic zone colors, Simulation badge, response elapsed text, and existing alert-detail navigation.

- [ ] **Step 1: Write failing model tests**

```dart
test('parses shared incident presentation contract', () {
  final data = DigitalTwinData.fromJson(fixture);
  expect(data.presentation.state, 'response');
  expect(data.incident!.status, 'Acknowledged');
  expect(data.incident!.source, 'simulation');
  expect(data.incident!.triggeredAt, isNotNull);
  expect(data.presentation.exitGuidanceStatus, 'available');
});
```

Cover null presentation fallback for compatibility, missing exit guidance, current-placement asset fallback, and physical source without a Simulation badge.

- [ ] **Step 2: Run the Flutter test and confirm parser failures**

Run: `cd mobile; flutter test test/digital_twin_screen_test.dart`

Expected: FAIL because the new fields and UI do not exist.

- [ ] **Step 3: Implement immutable model additions**

Add `TwinPresentation`, `TwinEvidence`, and `TwinExitGuidance`. Expand `TwinIncident` with `status`, `source`, `triggeredAt`, `acknowledgedAt`, `resolvedAt`, `triggerReading`, and `thresholdSnapshot`. Parse absent values safely without changing `_resolveLoopbackUrl()`.

- [ ] **Step 4: Add the compact emergency header**

Render it above the map only for Warning, Critical, Response, or Resolved. Show incident ID, source badge, severity, area, zone or `Zone not configured`, first evidence message, lifecycle status, and elapsed response text. Reuse existing navigation to alert detail; do not add desktop scan effects.

- [ ] **Step 5: Add semantic zone rendering tests at 390x844**

Assert Critical and Response highlight the matching zone, Simulation is visible only for simulated data, missing-zone incidents still show the header, long asset names do not overflow, and no rendering exception is reported.

- [ ] **Step 6: Run focused Flutter checks**

Run: `cd mobile; flutter test test/digital_twin_screen_test.dart`

Run: `cd mobile; flutter analyze`

Expected: PASS and no analyzer issues.

- [ ] **Step 7: Commit**

```bash
git add mobile/lib/features/digital_twin/models/digital_twin.dart mobile/lib/features/digital_twin/screens/digital_twin_screen.dart mobile/test/digital_twin_screen_test.dart
git commit -m "feat: synchronize mobile incident companion"
```

### Task 6: Cross-Layer Verification and Demonstration Artifact

**Files:**
- Modify: `backend/tests/browser/incident-command-centre.mjs`
- Create: `docs/competition/incident-command-centre-demo.md`
- Create: `docs/competition/evidence/incident-command-centre/README.md`

**Interfaces:**
- Consumes: completed Tasks 1-5.
- Produces: reproducible demo instructions, state screenshots/video evidence manifest, current test counts, and explicit software-versus-hardware claims.

- [ ] **Step 1: Run the complete Laravel suite**

Run: `cd backend; php artisan test`

Expected: all tests pass. Record the actual test and assertion counts in the evidence README; do not reuse an older count.

- [ ] **Step 2: Run frontend production validation**

Run: `cd backend; npm run build`

Expected: Vite production build succeeds with no unresolved imports.

- [ ] **Step 3: Run the complete Flutter suite and build**

Run: `cd mobile; flutter test`

Run: `cd mobile; flutter analyze`

Run: `cd mobile; flutter build apk --debug`

Expected: tests pass, analyzer is clean, and `mobile/build/app/outputs/flutter-apk/app-debug.apk` exists.

- [ ] **Step 4: Execute the browser evidence matrix**

Capture Normal, Warning, Critical, Response in Progress, and Resolved at 1920x1080, 1440x900, 1024x768, and 390x844. Confirm no blank stage, clipping, overlap, marker drift, text overflow, stage movement, or continuous shake. Repeat Critical with reduced motion.

- [ ] **Step 5: Verify database, API, web, and mobile identity**

For one Flame simulation, record one `AlertEvent` ID and confirm that exact ID, source, severity, status, zone, and affected asset names match in MySQL, authenticated API JSON, Web presentation, and Flutter. Confirm notification delivery status is independent of presentation success.

- [ ] **Step 6: Record one stable demonstration video**

Record at 1920x1080 or 1440x900: Normal -> Flame -> Critical -> Acknowledge -> Response -> Resolve -> Resolved -> Normal. Keep the stage fixed and show the SIMULATION label. Do not show or claim a connected physical model.

- [ ] **Step 7: Write the operator script and evidence manifest**

Document startup commands, login route `/admin/login`, seeded area/node prerequisites, simulator steps, expected visible labels, fallback if Telegram is unavailable, demo reset, APK path, screenshot paths, video path, test counts, and the statement `Physical Link Preview; hardware bench verification is pending`.

- [ ] **Step 8: Run final hygiene checks**

Run: `git diff --check`

Run: `rg -n "Fire spread|Safest route|estimated loss|Physical Link Connected" backend mobile docs/competition`

Expected: no whitespace errors and no prohibited claims in shipped competition UI or documentation.

- [ ] **Step 9: Commit**

```bash
git add backend/tests/browser/incident-command-centre.mjs docs/competition/incident-command-centre-demo.md docs/competition/evidence/incident-command-centre/README.md
git commit -m "test: verify command centre demonstration"
```

## Self-Review Record

- Spec coverage: Presentation layout, authoritative states, warning boundary, lifecycle controls, exit guidance, affected assets, simulator flow, Flutter companion, browser Physical Link preview, accessibility, failure states, and all requested visual sizes map to Tasks 1-6.
- Deliberate exclusion: real Mini Lab credentials, endpoint, firmware, and electrical bench tests belong to the separate physical-adapter plan.
- Placeholder scan: every implementation and verification step is concrete; no unfinished marker or undefined neighboring interface remains.
- Type consistency: `presentation.state`, `exit_guidance`, `exit_guidance_status`, `physical_link`, `TwinPresentation`, and lifecycle method names are defined once and reused consistently.
- Review focus: all five boundary or failure classes have explicit tests in Tasks 1-4.
