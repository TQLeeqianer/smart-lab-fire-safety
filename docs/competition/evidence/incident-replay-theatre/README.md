# Incident Replay Theatre Evidence Manifest

Verification date: 4 October 2026

Final browser lifecycle: simulation Alert `#32`.

## Regression Receipt

| Check | Result |
| --- | --- |
| Focused replay backend suites | PASS: 34 tests, 154 assertions |
| Complete Laravel suite | PASS: 218 tests, 1045 assertions |
| Complete Flutter suite | PASS: 72 tests |
| Flutter static analysis | PASS: no issues found |
| Vite production build | PASS: 1814 modules transformed |
| Browser lifecycle and interaction story | PASS: Alert `#32` |

## Acceptance Criteria

| Criterion | Status | Independent evidence |
| --- | --- | --- |
| AC-01 correct entry and identity | PASS | `AreaDigitalTwinViewerTest::test_replay_links_open_the_matching_incident_without_live_polling`; browser verifies page/API Alert ID and area URL |
| AC-02 complete retained sequence | PASS | `IncidentReplayServiceTest::test_builds_complete_ordered_replay_from_retained_evidence`; browser requires trigger, notification, acknowledgement, resolution in order |
| AC-03 playback controls | PASS | Browser exercises play, pause, restart, previous, next, scrubber, and each of `0.5x`, `1x`, and `2x` |
| AC-04 synchronized evidence | PASS | Browser compares every event marker and retained sample with the API, including zone state, readings, health, delivery, lifecycle state, and affected-asset markers |
| AC-05 Command Centre visual consistency | PASS | Visual inspection of the three desktop screenshots below confirms existing dark `cc-*` surface, typography, icons, colors, floor plan and compact controls |
| AC-06 replay/source labels | PASS | Browser requires exact `REPLAY`, `SIMULATION`, and `ALT-xxxx` labels; screenshots show all three |
| AC-07 factual explanation and gaps | PASS | Incident replay unit tests verify retained threshold comparisons and unavailable-trigger explanation |
| AC-08 read-only playback | PASS | API test compares full rows before/after; browser compares row counts for seven operational tables before/after controls |
| AC-09 authorization and area isolation | PASS | `IncidentReplayApiTest` and `AreaDigitalTwinViewerTest` cover permission denial, inactive area, unpublished plan, and cross-area rejection |
| AC-10 compact Flutter companion | PASS | model/widget tests verify matching `ALT-0241`, source, ordered lifecycle and no Play control; mobile screenshot inspected at 400x1400 |
| AC-11 stable missing-evidence states | PASS | unit/API/Web tests cover no plan, zone, reading, delivery, acknowledgement, resolution, and deleted resolver fallback |
| AC-12 keyboard, motion and stable canvas | PASS | Browser verifies Space, Home, Left/Right Arrow, reduced motion, no stage movement, and no horizontal overflow at all three viewports; controller pauses on hidden tab |
| AC-13 regressions | PASS | full Laravel and Flutter suites, Flutter analysis, Vite build, focused Digital Twin/simulator/API suites, and browser story all pass |

## Visual Evidence

- `replay-1920x1080.png`: full desktop competition layout.
- `replay-1440x900.png`: laptop layout.
- `replay-1024x768.png`: minimum required desktop layout; primary controls, map and selected evidence remain visible without horizontal overflow.
- `incident-replay-mobile-400x1400.png`: compact Flutter Alert Detail timeline with no desktop playback controls.

## Database Read-Only Scope

The browser story compares record counts before and after playback for:

- `alert_events`
- `sensor_readings`
- `notification_logs`
- `alert_asset_snapshots`
- `sensor_health_events`
- `alert_acknowledgements`
- `activity_logs`

The API feature test additionally compares complete ordered rows before and after repeated replay requests.

## Reproduction Commands

```powershell
cd backend
C:\xampp\php\php.exe artisan test tests/Unit/IncidentReplayServiceTest.php tests/Feature/IncidentReplayApiTest.php tests/Feature/Web/AreaDigitalTwinViewerTest.php tests/Feature/DigitalTwinApiTest.php tests/Feature/Web/DemoSimulatorTest.php
C:\xampp\php\php.exe artisan test
npm run build

cd ..\mobile
C:\Users\User\Downloads\flutter\bin\flutter.bat test
C:\Users\User\Downloads\flutter\bin\flutter.bat analyze
```

The browser script is `backend/tests/browser/incident-replay-theatre.mjs`. It requires a running Laravel server and a Playwright runtime; Playwright is intentionally not added to the application dependencies.
