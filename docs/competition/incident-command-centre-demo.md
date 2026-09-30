# SafeLab Incident Command Centre Demo

## What this demonstration proves

The demonstration follows one simulated flame incident through the existing SafeLab lifecycle:

`Normal -> Critical -> Response in Progress -> Resolved -> Normal`

Laravel remains the source of truth. The simulator creates a labelled simulation reading and one `AlertEvent`; Presentation Mode, the Alerts workspace, the authenticated API, and the Flutter model consume that shared record. Telegram is optional and does not control whether the visual demonstration succeeds.

Physical Link Preview; hardware bench verification is pending.

## Start the application

```powershell
cd C:\Users\User\Documents\Codex\2026-07-02\du\smart_lab_fire_safety\backend
php artisan serve --host=0.0.0.0 --port=8000
```

Open `http://127.0.0.1:8000/admin/login` and sign in with the prepared competition account. The seeded development account is `admin@smartlab.test`; do not display its password publicly.

Prerequisites:

1. Main Laboratory has a `Published` floor plan.
2. `NODE-001` belongs to Main Laboratory and Chemical Workbench.
3. The browser is logged in with `sensor.manage`, `alert.acknowledge`, and `alert.resolve` permissions.
4. Production assets have been built with `npm run build`.

## Live presentation sequence

1. Open **Digital Twin > Main Laboratory > Presentation Mode** and show **Normal**.
2. Keep Presentation Mode open in one tab. Open **Demo Simulator** in a second tab.
3. Select `NODE-001`, leave Telegram unchecked if internet access is uncertain, and choose **Flame Detected**.
4. Return to Presentation Mode. Within the five-second poll interval it shows **Critical**, **SIMULATION**, the incident ID, trigger evidence, Chemical Workbench, affected assets, and configured exit guidance.
5. Choose **Acknowledge incident**. The same incident changes to **Response in Progress**.
6. Open the response workspace, add a short factual remark, and choose **Resolve**.
7. Return to Presentation Mode. The same incident briefly shows **Resolved**.
8. In Demo Simulator, choose **Clear Demo Data**. Only records labelled `simulation` are removed; real device data remains. Presentation Mode returns to **Normal** when no physical incident is open.

If Telegram is unavailable, continue the visual story and explain: "Telegram delivery is an optional secondary channel. Its delivery result is logged independently and does not block the Laravel alert lifecycle or Presentation Mode."

## Warning demonstration

Warning is not an alert. It appears when a fresh temperature or smoke reading reaches 80% of an enabled threshold but remains below it. Flame has no Warning state. The automated evidence run temporarily sets the temperature threshold to `33.75 C`, records the normal `27 C` simulator reading, captures **Warning**, and restores the threshold to `45 C` before the flame scenario.

## Mobile companion

The Flutter Digital Twin presents a compact emergency header with state, incident ID, source, area, zone, evidence, lifecycle status, elapsed response time, and affected asset context. It distinguishes `simulation` from `physical` and uses `Zone not configured` instead of inventing a location.

Debug APK:

`mobile\build\app\outputs\flutter-apk\app-debug.apk`

The phone must be able to reach the Laravel host over the same network. A Windows firewall rule may require an Administrator PowerShell window. Loopback image URLs are rewritten only for `localhost`, `127.0.0.1`, and `0.0.0.0`; real production URLs are preserved.

## Reproduce browser evidence safely

The browser test must use an isolated SQLite database. Do not run its clear/resolve lifecycle against a database containing real demonstration records.

```powershell
cd C:\Users\User\Documents\Codex\2026-07-02\du\smart_lab_fire_safety\backend
$db = (Resolve-Path storage).Path + '\browser-test.sqlite'
if (!(Test-Path $db)) { New-Item -ItemType File -Path $db | Out-Null }
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = $db
php artisan migrate:fresh --seed --force
php artisan serve --host=127.0.0.1 --port=8011
```

In a second PowerShell window:

```powershell
cd C:\Users\User\Documents\Codex\2026-07-02\du\smart_lab_fire_safety\backend
$env:NODE_PATH = 'C:\Users\User\.cache\codex-runtimes\codex-primary-runtime\dependencies\node\node_modules'
$env:SAFELAB_BASE_URL = 'http://127.0.0.1:8011'
$env:SAFELAB_AREA_ID = '1'
& 'C:\Users\User\.cache\codex-runtimes\codex-primary-runtime\dependencies\node\bin\node.exe' tests\browser\incident-command-centre.mjs
```

Set `$env:SAFELAB_RECORD_VIDEO = '1'` before the final command to record the stable 1440x900 lifecycle video instead of the screenshot matrix.
