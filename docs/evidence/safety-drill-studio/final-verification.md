# Safety Drill Studio Final Verification

Verified on 2026-10-08 against a fresh, isolated SQLite database. The normal MySQL database was not modified.

## Automated regression

- Fresh independent committed checkout: Laravel 290 tests passed, 1590 assertions, 13.01 seconds. Dependencies were installed from `composer.lock`; `.env` was created from `.env.example`; tests used process-scoped SQLite memory and a test application key.
- Vite production build: 1814 modules transformed; CSS and JavaScript bundles emitted successfully.
- Fresh independent committed checkout: Flutter 70 tests passed; static analysis reported `No issues found`.
- Focused start, Scorecard, and Command Centre regression: 17 tests passed, 162 assertions.

## Real end-to-end flow

The seeded Main Laboratory Twin was published in the browser. High Smoke drill `DRL-0002` created simulation alert `ALT-0003`. A responder acknowledged the alert and moved all five required tasks through the real Flutter profile application and Laravel API. The administrator resolved the alert and completed the drill.

The resulting immutable scorecard stored 100/100 with the required dimensions: acknowledgement 25, response start 20, required tasks 35, notification delivery 10, and resolution evidence 10. Command Centre, Flutter, Scorecard, and Replay retained the same `DRL-0002` / `ALT-0003` identity and displayed `SIMULATION`. The five task workflows and ten successful API transitions are retained without credentials in `final-real-flow-network-evidence.md`.

The remaining scenario mappings were also started and verified:

| Scenario | Drill | Alert | Tasks | Evidence |
|---|---:|---:|---:|---|
| High Smoke | DRL-0002 | ALT-0003 | 5 completed | real Flutter-to-Laravel transaction, 100-point Scorecard, and Replay |
| High Temperature | DRL-0004 | ALT-0005 | 5 assigned | `final-high-temperature-1920x1080.png` |
| Flame Detected | DRL-0005 | ALT-0006 | 5 assigned | `final-flame-detected-1920x1080.png` |
| Sensor Offline | DRL-0006 | ALT-0007 | 5 assigned | `final-sensor-offline-1920x1080.png` |

## Browser and mobile evidence

- Builder published state: `final-builder-published-1920x1080.png`.
- Command Centre: `final-command-centre-running-1920x1080.png`, `final-command-centre-1440x900.png`, and `final-command-centre-1024x768.png`; no horizontal overflow.
- Flutter drill detail: `final-flutter-drill-390x844.png`; the real profile build shows `DRL-0002`, Alert #3, the simulation label, and all five completed tasks at the target viewport.
- Scorecard: `final-scorecard-1920x1080.png`; `DRL-0002`, `ALT-0003`, `SIMULATION`, 100/100, and all five evidence dimensions are visible.
- Replay: `final-replay-1920x1080.png`; the same drill, alert, simulation source, outcome, score, and retained trigger evidence are visible.
- Camera boundary: `final-camera-boundary-1920x1080.png`; disabled, labelled Future Enhancement / Not implemented, and produced no scan request.
- Reduced motion: browser reported reduced motion, zero running animations, stable stage geometry after 600 ms, and no horizontal overflow.
- Keyboard: focus reached area selection, fullscreen, Exit, zones, sensors, and assets in a usable order.
- Offline: after Laravel was stopped, the five-second reachability probe changed the Command Centre to `offline`, displayed `Offline · loaded copy`, retained the loaded evidence, and disabled `Acknowledge incident`; see `final-laravel-outage-1920x1080.png`.

## Video verification

`artifacts/safety-drill-studio/Safety_Drill_Studio_Real_System_Demo.mp4` is a 49.84-second H.264 video at 1920x1080 and 25 fps. It is composed only of native Playwright recordings of the running Laravel portal and Flutter profile application: Builder, live Command Centre, responder sign-in, five task workflows with ten real transitions, immutable 100-point Scorecard, and Replay. The recording uses fixed viewports without zoom, pan, or camera shake.

The raw Playwright trace is intentionally excluded from version control because it contains session and authentication material. The retained network evidence contains only operational timestamps, HTTP methods, endpoint paths, and status codes.

## Final result

AC-01 through AC-18 have direct automated, browser, API/DB, screenshot, or video evidence. No acceptance criterion remains pending.
