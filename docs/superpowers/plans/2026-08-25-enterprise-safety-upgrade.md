# Enterprise Safety Upgrade Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Implement the frozen AC-01 through AC-17 enterprise safety upgrade without regressing the existing Laravel portal or Flutter application.

**Architecture:** Laravel remains the authoritative security and operational domain. Flutter consumes permission-aware APIs and receives platform notifications. External Gemini, Telegram, FCM, and APNs integrations sit behind focused services so local tests use fakes without claiming live verification.

**Tech Stack:** Laravel, Livewire, MySQL, Sanctum, Flutter, Dio, GoRouter, Firebase Messaging, Telegram Bot API, Gemini API.

**Spec:** `docs/superpowers/specs/2026-08-25-enterprise-safety-upgrade.md`

## Global Constraints

- Do not reset or discard the existing dirty worktree.
- Do not store a full IC number.
- `Super Admin` always bypasses the role permission pivot; all other access is enforced server-side.
- Normal reading interval is 30 seconds, heartbeat is 10 seconds, incident interval is 2 seconds, and offline threshold is 60 seconds.
- AI mutations require allowlist, authorization, confirmation, and audit.
- Preserve the existing feature and widget test suites.

---

### Task 1: Baseline and schema contract

**Files:**
- Create: `backend/tests/Feature/EnterpriseUpgradeSchemaTest.php`
- Create: `backend/database/migrations/2026_08_25_000000_add_enterprise_upgrade_tables.php`
- Modify: `backend/database/seeders/DatabaseSeeder.php`

**Interfaces:** Produces tables for role profiles, access requests, attendance events, roster handovers, sensor heartbeats/health events, alert receipts, bot settings, system settings, and push devices.

- [ ] Run existing Laravel and Flutter suites and record the baseline.
- [ ] Write schema tests for every required table, index, unique constraint, encrypted-secret field, and foreign key.
- [ ] Run the focused schema test and confirm failure.
- [ ] Add the additive migration and model fillable/cast definitions.
- [ ] Seed Super Admin, Admin, and Duty Personnel roles plus permissions without replacing existing users.
- [ ] Run migrations and schema tests.

### Task 2: Super Admin and role profiles

**Files:**
- Modify: `backend/app/Models/User.php`
- Modify: `backend/app/Models/Role.php`
- Modify: `backend/app/Http/Middleware/EnsureAdministrator.php`
- Modify: `backend/app/Http/Middleware/EnsurePermission.php`
- Modify: `backend/app/Livewire/Admin/UsersRoles.php`
- Modify: `backend/resources/views/livewire/admin/users-roles.blade.php`
- Test: `backend/tests/Feature/SuperAdminRoleProfileTest.php`

**Interfaces:** `User::isSuperAdmin(): bool`, `User::hasPermission(string): bool`, role permission sync restricted to Super Admin.

- [ ] Write tests for Super Admin bypass, Admin profile grants, forbidden direct routes, last-Super-Admin protection, and audit records.
- [ ] Implement the minimal model and middleware rules.
- [ ] Add role-profile editing to Users & Roles and permission-aware navigation data.
- [ ] Run permission, route, and regression tests.

### Task 3: Access request approval

**Files:**
- Create: `backend/app/Models/AccessRequest.php`
- Create: `backend/app/Http/Controllers/Web/AccessRequestController.php`
- Create: `backend/app/Livewire/Admin/AccessRequests.php`
- Create: `backend/resources/views/auth/request-access.blade.php`
- Create: `backend/resources/views/livewire/admin/access-requests.blade.php`
- Modify: `backend/routes/web.php`
- Test: `backend/tests/Feature/AccessRequestLifecycleTest.php`

**Interfaces:** normalized email/phone/staff ID, statuses Pending/Approved/Rejected, cooldown timestamp, approval creates an invitation rather than a password.

- [ ] Write duplicate, throttle, cooldown, approve, reject, authorization, and audit tests.
- [ ] Implement normalization and request validation without IC storage.
- [ ] Implement Super Admin/Admin approval policy and invitation creation.
- [ ] Add request and review screens, then run focused and regression tests.

### Task 4: Duty attendance, absence, substitution, and reports

**Files:**
- Create: `backend/app/Models/DutyAttendanceEvent.php`
- Create: `backend/app/Models/RosterHandover.php`
- Create: `backend/app/Services/DutyAttendanceService.php`
- Modify: `backend/app/Http/Controllers/Api/DutyRosterController.php`
- Modify: `backend/app/Livewire/Admin/DutyRoster.php`
- Modify: `backend/app/Http/Controllers/Api/ReportController.php`
- Test: `backend/tests/Feature/DutyAttendanceLifecycleTest.php`

**Interfaces:** clock-in/out endpoints, server timestamps, 15-minute late/absence evaluation, substitute assignment, handover note, shift-linked incidents and maintenance, CSV/PDF duty report.

- [ ] Write lifecycle and report tests.
- [ ] Implement attendance transitions and idempotency.
- [ ] Add scheduled absence evaluation and admin notification event.
- [ ] Add API/admin controls and report export.
- [ ] Run command, API, report, and roster regression tests.

### Task 5: Sensor cadence, health forensics, and thresholds

**Files:**
- Create: `backend/app/Models/SensorHeartbeat.php`
- Create: `backend/app/Models/SensorHealthEvent.php`
- Create: `backend/app/Services/SensorHealthService.php`
- Modify: `backend/app/Http/Controllers/Api/DeviceIngestionController.php`
- Modify: `backend/app/Console/Commands/DetectStaleSensorNodes.php`
- Modify: `backend/app/Http/Controllers/Api/SensorNodeController.php`
- Modify: `backend/app/Livewire/Admin/Settings.php`
- Test: `backend/tests/Feature/SensorHealthForensicsTest.php`

**Interfaces:** heartbeat endpoint, effective config response, health transition events, pre/post incident reading window, CSV/PDF export.

- [ ] Write credential, cadence, state transition, effective-threshold, forensic-window, and export tests.
- [ ] Implement heartbeat ingestion and 60-second offline state transitions.
- [ ] Implement global threshold defaults with nullable per-node overrides.
- [ ] Move threshold editing into Settings while sensor details show effective read-only values.
- [ ] Add health log/export UI and run tests.

### Task 6: Alerts, receipts, pagination, compact admin UI, and push

**Files:**
- Create: `backend/app/Models/AlertReceipt.php`
- Create: `backend/app/Models/PushDevice.php`
- Create: `backend/app/Services/PushNotificationService.php`
- Modify: `backend/app/Http/Controllers/Api/AlertController.php`
- Modify: `backend/app/Livewire/Admin/Alerts.php`
- Modify: `backend/resources/views/livewire/admin/alerts.blade.php`
- Modify: `mobile/pubspec.yaml`
- Modify: `mobile/lib/features/alerts/services/alert_service.dart`
- Modify: `mobile/lib/features/alerts/screens/alerts_list_screen.dart`
- Test: `backend/tests/Feature/AlertDeliveryAndPaginationTest.php`
- Test: `mobile/test/alerts_pagination_test.dart`

**Interfaces:** cursor pagination, delivered/opened/acknowledged receipts, push-device registration, platform-specific notification payloads and sounds.

- [ ] Write pagination, receipt, permission, and payload tests.
- [ ] Implement API cursor pagination and receipt endpoints.
- [ ] Implement compact expandable Livewire alert rows.
- [ ] Add Firebase Messaging adapter, notification permission screen, Android channel/custom sound, and iOS Time Sensitive configuration.
- [ ] Implement Flutter incremental loading and run backend/Flutter tests.

### Task 7: Telegram bot settings and Gemini assistant

**Files:**
- Create: `backend/app/Models/TelegramBotSetting.php`
- Create: `backend/app/Services/GeminiAssistantService.php`
- Create: `backend/app/Services/TelegramAssistantService.php`
- Create: `backend/app/Http/Controllers/TelegramWebhookController.php`
- Modify: `backend/app/Services/TelegramNotificationService.php`
- Modify: `backend/app/Livewire/Admin/Settings.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/TelegramAssistantTest.php`

**Interfaces:** encrypted bot/API tokens, masked settings response, connection test, Gemini model `gemini-3.1-pro-preview`, read tools and confirmed write actions.

- [ ] Write encryption, rotation, webhook, read-tool, unauthorized write, confirmation expiry, and audit tests.
- [ ] Implement a Gemini HTTP adapter with structured JSON output and no hard-coded credentials.
- [ ] Implement deterministic tool dispatch and one-time confirmation tokens.
- [ ] Add Settings UI for bot/model configuration and Test Connection.
- [ ] Run mocked integration and regression tests; label live verification separately.

### Task 8: Flutter Safety Overview and Operations hub

**Files:**
- Modify: `mobile/lib/features/dashboard/screens/dashboard_screen.dart`
- Create: `mobile/lib/features/operations/screens/operations_hub_screen.dart`
- Modify: `mobile/lib/core/widgets/app_shell.dart`
- Modify: `mobile/lib/core/routing/app_router.dart`
- Modify: `mobile/lib/features/roster/screens/duty_roster_screen.dart`
- Test: `mobile/test/dashboard_screen_test.dart`
- Test: `mobile/test/operations_hub_screen_test.dart`
- Test: `mobile/test/duty_attendance_screen_test.dart`

**Interfaces:** permission-aware grouped destinations, Safety Overview sections, clock-in/out and handover controls.

- [ ] Replace the metric grid tests with Safety Overview semantic tests.
- [ ] Implement the unframed status header, active-alert priority row, node summary list, and recent activity timeline.
- [ ] Replace the Operations bottom sheet with a routed grouped-list screen.
- [ ] Add roster attendance controls and role-aware menu visibility.
- [ ] Run Flutter analyze/tests and inspect 390x844 plus desktop web viewports.

### Task 9: Menu classification and end-to-end regression

**Files:**
- Modify: `backend/resources/views/layouts/admin.blade.php`
- Modify: `mobile/lib/core/widgets/app_shell.dart`
- Create: `docs/testing/enterprise-safety-upgrade-verification.md`

**Interfaces:** Overview, Safety Operations, Administration, and System groups with permission-filtered entries.

- [ ] Write navigation visibility tests for all three roles.
- [ ] Implement grouped backend and mobile menus.
- [ ] Run all Laravel and Flutter tests plus migrations from a fresh test database.
- [ ] Perform responsive browser and Flutter screenshot QA.
- [ ] Record local PASS evidence and external Gemini/FCM/APNs device blockers without weakening criteria.
