# Phase 1 Critical and High Remediation Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Satisfy frozen Goal Contract AC-02 through AC-09 without changing the approved stack or sending real Telegram messages from tests.

**Architecture:** Centralize hazard classification and open-alert handling in one service used by device ingestion and demo simulation. Keep API response shaping in Laravel JSON resources, apply existing permission middleware per route, and record security/management events through the existing `ActivityLogger` service.

**Tech Stack:** Laravel 12, Livewire 3, Sanctum, PHPUnit, SQLite test database, Flutter/Dart.

## Global Constraints

- Preserve Laravel, Livewire, MySQL, Flutter, and the existing API architecture.
- Preserve the approved Stitch visual design.
- Do not clear existing business data.
- Keep simulated records visibly labelled with `source=simulation`.
- Automated tests must use fakes and must never contact Telegram.
- Store instants in UTC while using `Asia/Kuala_Lumpur` for operational dates and display.

---

### Task 1: Hazard policy and open-alert lifecycle

**Files:**
- Create: `backend/app/Services/HazardEvaluationService.php`
- Modify: `backend/app/Http/Controllers/Api/DeviceIngestionController.php`
- Modify: `backend/app/Services/DemoSimulationService.php`
- Test: `backend/tests/Feature/DeviceIngestionApiTest.php`
- Test: `backend/tests/Feature/Web/DemoSimulatorAuditTest.php`

**Interfaces:**
- Produces: `HazardEvaluationService::evaluate(SensorNode $node, array $reading): array{alert_type:?string,severity_level:?string}`.
- Produces: open-alert matching by `node_id`, `alert_type`, and open statuses; existing same-type alert is reused or escalated, while a different hazard creates a separate alert.

- [ ] Add a test where High Temperature is open and a later Flame Detected reading creates a second Critical alert.
- [ ] Run `php artisan test --filter=DeviceIngestionApiTest` and confirm the new assertion fails because the existing query checks any open node alert.
- [ ] Add tests proving same-type readings do not create duplicate alerts and a stronger same-type evaluation updates severity.
- [ ] Add parameterized device/demo assertions for High Temperature, High Smoke Level, and Critical Flame Detected.
- [ ] Implement the minimal shared evaluation service and replace the two separate classification branches.
- [ ] Run the two focused test files and confirm all hazard assertions pass.

### Task 2: Stale-node and Telegram isolation

**Files:**
- Modify: `backend/app/Console/Commands/DetectStaleSensorNodes.php`
- Modify: `backend/app/Services/DemoSimulationService.php`
- Modify: `backend/app/Livewire/Admin/DemoSimulator.php`
- Test: `backend/tests/Feature/DeviceIngestionApiTest.php`
- Test: `backend/tests/Feature/Web/DemoSimulatorAuditTest.php`

**Interfaces:**
- Consumes: existing `last_seen_at` and reading `source` fields.
- Produces: only nodes with a real prior check-in can become stale; Telegram dispatch occurs only for real stale nodes or an explicitly checked demo-send action.

- [ ] Add tests proving an Active node with no first reading never creates an offline alert or notification.
- [ ] Add tests proving stale real nodes do create one offline alert and use an HTTP fake.
- [ ] Add tests proving demo scenarios create no notification unless `sendTelegram=true`.
- [ ] Run the focused tests and confirm the uninitialized-node test fails under the current query.
- [ ] Remove the `created_at` fallback from stale detection and keep explicit demo-send gating.
- [ ] Re-run focused tests and inspect `notification_logs` assertions.

### Task 3: Operational timezone and safe personnel resources

**Files:**
- Modify: `backend/config/app.php`
- Create: `backend/app/Http/Resources/DutyRosterResource.php`
- Create: `backend/app/Http/Resources/OperationalUserResource.php`
- Create: `backend/app/Http/Resources/AlertAcknowledgementResource.php`
- Modify: `backend/app/Http/Controllers/Api/DutyRosterController.php`
- Modify: `backend/app/Http/Controllers/Api/AlertController.php`
- Test: `backend/tests/Feature/DutyRosterApiTest.php`
- Test: `backend/tests/Feature/AlertApiTest.php`
- Test: `backend/tests/Feature/ReportApiTest.php`

**Interfaces:**
- Produces: Laravel operational timezone `Asia/Kuala_Lumpur`.
- Produces: nested users expose only `id`, `full_name`, `phone_number`, `staff_id`, `department`, `job_title`, and role name where required.

- [ ] Add a frozen-time test across the UTC/Malaysia date boundary and confirm the correct local-day roster is selected.
- [ ] Add JSON assertions that duty roster and acknowledgement users omit `email`, `last_login_at`, `emergency_contact_name`, and `emergency_contact_phone`.
- [ ] Run focused tests and confirm timezone/privacy assertions fail.
- [ ] Configure the operational timezone and return explicit resources instead of raw related `User` models.
- [ ] Re-run focused API tests and verify timestamp payloads remain ISO-8601 parseable.

### Task 4: Granular Web and API authorization

**Files:**
- Modify: `backend/routes/web.php`
- Modify: `backend/routes/api.php`
- Modify: `backend/database/migrations/2026_08_01_031000_seed_administrator_permissions.php`
- Modify: `backend/database/seeders/DatabaseSeeder.php`
- Test: `backend/tests/Feature/RoleAuthorizationTest.php`
- Test: `backend/tests/Feature/AuditPermissionTest.php`
- Test: `backend/tests/Feature/Web/AdminPagesTest.php`

**Interfaces:**
- Consumes: existing `permission:<name>` middleware and permissions table.
- Produces: page/action routes mapped to `dashboard.view`, `alert.view`, `alert.acknowledge`, `alert.resolve`, `sensor.manage`, `asset.manage`, `roster.manage`, `user.manage`, `report.export`, `audit.view`, and `settings.manage`.

- [ ] Add allow/deny tests for representative read and write routes for Administrator, Duty Personnel, and a restricted custom role.
- [ ] Run focused authorization tests and confirm routes currently guarded only by `admin` fail the restricted-role expectations.
- [ ] Attach default operational read/acknowledge permissions to Duty Personnel and full permissions to Administrator in seed data.
- [ ] Add permission middleware to each Web/API route according to its action.
- [ ] Re-run authorization tests and verify unauthenticated requests still return the established redirect/401 behavior.

### Task 5: Complete audit coverage and role-aware invitation completion

**Files:**
- Modify: `backend/app/Http/Controllers/Web/AdminLoginController.php`
- Modify: `backend/app/Http/Controllers/Web/InvitationController.php`
- Modify: `backend/app/Http/Controllers/Api/AuthenticationController.php`
- Modify: `backend/app/Http/Controllers/Api/FloorPlanController.php`
- Modify: `backend/app/Http/Controllers/Api/FloorPlanZoneController.php`
- Modify: `backend/app/Http/Controllers/Api/ScheduledReportController.php`
- Modify: `backend/app/Http/Controllers/Api/NotificationRecipientController.php`
- Modify: `backend/app/Livewire/Admin/Profile.php`
- Modify: `backend/resources/views/auth/accept-invitation.blade.php`
- Test: `backend/tests/Feature/Web/AdminAuthenticationTest.php`
- Test: `backend/tests/Feature/AuthenticationApiTest.php`
- Test: `backend/tests/Feature/Web/AdminManagementActionsTest.php`

**Interfaces:**
- Consumes: `ActivityLogger::record(string $action, ?Model $subject, array $metadata = [])`.
- Produces: audit events for successful login/logout, profile/password changes, invitation creation/acceptance, and listed enterprise CRUD.
- Produces: Administrator activation redirects to Admin login; Duty Personnel activation shows Flutter login instructions and never directs to Admin login.

- [ ] Add audit assertions for each missing action and role-aware activation tests for both roles.
- [ ] Run focused tests and confirm missing events and Duty Personnel redirect assertions fail.
- [ ] Inject `ActivityLogger` into the affected actions and record only successful state changes without passwords, tokens, or secrets in metadata.
- [ ] Add the minimal role-aware activation result copy while preserving the existing visual template.
- [ ] Re-run focused audit and invitation tests and inspect stored metadata for secret fields.

### Task 6: Phase 1 regression and independent verification

**Files:**
- Modify only files required to fix failures introduced by Tasks 1-5.

**Interfaces:**
- Produces: evidence for frozen AC-02 through AC-09.

- [ ] Run `php artisan test` from `backend` and record test/assertion counts.
- [ ] Run `vendor\\bin\\pint --test` from `backend`.
- [ ] Run `npm run build` from `backend`.
- [ ] Run `flutter test` and `flutter analyze` from `mobile`.
- [ ] Use a temporary SQLite database or test transaction to independently exercise High Temperature followed by Flame Detected and inspect the two open alert rows.
- [ ] Inspect representative duty-roster and alert JSON for forbidden user fields.
- [ ] Inspect the Audit Logs UI and invitation completion pages at desktop and mobile viewports.
- [ ] Produce a Phase 1 Goal Receipt covering AC-02 through AC-09 before starting Phase 2.
