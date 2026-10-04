# Use Case Implementation Traceability

| Use case | Implementation evidence | Verification evidence |
| --- | --- | --- |
| Log in to system | `POST /api/login`, Sanctum token storage, `LoginScreen` | `AuthenticationApiTest`, `login_screen_test.dart` |
| Manage profile | `GET, PUT /api/user`, `ProfileScreen` edit dialog | `AuthenticationApiTest`, `profile_screen_test.dart` |
| Monitor real-time sensor data | `GET /api/dashboard`, `DashboardScreen` | `MonitoringApiTest`, `dashboard_screen_test.dart` |
| View historical data logs | `GET /api/sensor-readings`, Reports Logs tab | `MonitoringApiTest`, `reports_screen_test.dart` |
| Manage asset inventory | Admin-only `/api/assets` CRUD, asset form and inventory screen | `AssetApiTest`, `asset_inventory_screen_test.dart` |
| Manage sensor nodes and thresholds | Admin-only `/api/sensor-nodes` and threshold route, sensor management screens | `SensorNodeApiTest`, `sensor_management_screen_test.dart` |
| Manage duty roster and assign personnel | Admin-only `/api/duty-rosters` and `/api/personnel`, shift form | `DutyRosterApiTest`, `duty_roster_screen_test.dart` |
| Receive emergency alert | Alert list, active alert view, `GET /api/alerts` | `AlertApiTest`, `active_fire_alert_screen_test.dart`, `alerts_screen_test.dart` |
| Acknowledge incident and add remarks | `POST /api/alerts/{id}/acknowledgements`, Alert Detail screen | `AlertApiTest`, `alerts_screen_test.dart` |
| View analytics and export reports | `/api/reports/summary`, PDF and CSV exports, Reports screen | `ReportApiTest`, `reports_screen_test.dart` |
| Receive device readings and create alerts | `POST /api/device/readings`, ESP32 firmware template | `DeviceIngestionApiTest` |
| Send Telegram notification | `TelegramNotificationService`, `notification_logs` status | `DeviceIngestionApiTest`, TC-10 |
| Replay retained incident evidence | `GET /api/alerts/{id}/replay`, Incident Replay Theatre, Flutter compact timeline | `IncidentReplayServiceTest`, `IncidentReplayApiTest`, `AreaDigitalTwinViewerTest`, `incident_replay_model_test.dart`, `alerts_screen_test.dart`, browser evidence manifest |

## Incident Replay Theatre

The complete AC-01 through AC-13 verification matrix, regression totals, database read-only scope, and viewport evidence are recorded in `docs/competition/evidence/incident-replay-theatre/README.md`. Replay derives one bounded timeline from retained alert records; it does not create a second incident authority, fabricate missing evidence, or represent CCTV footage or fire-spread prediction.

## Physical Acceptance Still Required

The software and API are test-verified. The following acceptance activities require the purchased hardware and real deployment credentials:

1. Wire the DHT22, MQ-2, flame sensor, buzzer, and LED to the ESP32 pins listed in `firmware/esp32_sensor_node/README.md`.
2. Configure the real API URL and matching `DEVICE_API_KEY`, then upload the firmware.
3. Calibrate smoke and temperature thresholds in the actual laboratory environment.
4. Confirm a real alert activates the local buzzer and LED, stores a reading, creates an alert, and appears in the mobile app.
5. Configure Telegram credentials and confirm the notification status is recorded as `sent`.
