# Laravel Admin Portal Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use `superpowers:subagent-driven-development` or `superpowers:executing-plans` task-by-task. Steps use checkbox syntax for tracking.

**Goal:** Build a secure, desktop-first Laravel administration portal that follows the supplied Stitch SafeLab Sentinel design and manages the same safety data used by the Flutter app.

**Architecture:** Add a session-authenticated Blade + Livewire web client inside `backend`, protected by an administrator middleware. Keep the existing Sanctum API unchanged for Flutter and ESP32. Web components query and update the existing Eloquent models; new audit entries record administrator actions.

**Tech Stack:** Laravel 12, PHP 8.2, Blade, Livewire 3, Tailwind CSS/Vite, existing MySQL schema, PHPUnit, Livewire test helpers.

## Global Constraints

- Follow the Stitch reference in `design_references/stitch_admin_portal/stitch_smart_fire_detection_system` for layout, colours, density, sidebar and detail drawers.
- All web UI copy is English; plans and developer documentation are Chinese.
- Portal access is limited to users whose role is `System Administrator` and whose `user_status` is `Active`.
- Do not expose Telegram bot tokens or device ingestion API keys in any page or response.
- Keep existing `/api/*` contracts working for Flutter and ESP32.
- Use real database data; no static dashboard rows outside automated tests.

---

## File Structure

- Create `app/Http/Controllers/Web/AdminLoginController.php`: session login/logout.
- Create `app/Http/Middleware/EnsureAdministrator.php`: web administrator guard.
- Create `resources/views/layouts/admin.blade.php`: Stitch sidebar, utility bar and content shell.
- Create `resources/views/auth/admin-login.blade.php`: Stitch login page.
- Create `app/Livewire/Admin/*`: dashboard and management components.
- Create `app/Models/AuditLog.php` and migration: administrator change history.
- Modify `routes/web.php`: named web routes under `admin` prefix.
- Modify `bootstrap/app.php`: middleware alias.
- Modify `resources/css/app.css`: Stitch design tokens and desktop/tablet responsive rules.
- Create `tests/Feature/Web/*Test.php`: portal authorization, CRUD and action coverage.

## Task 1: Web foundation, authentication and Stitch shell

**Files:** create admin login controller, middleware, Blade layout/login, CSS; modify web routes and middleware bootstrap; test `tests/Feature/Web/AdminAuthenticationTest.php`.

- [ ] Write a failing test that an anonymous `GET /admin/dashboard` redirects to `/admin/login`, an inactive user is denied, and an active System Administrator is allowed.
- [ ] Install Livewire with `composer require livewire/livewire` and run `npm install` if Vite dependencies are missing.
- [ ] Implement `AdminLoginController` using `Auth::attempt(['email' => $email, 'password' => $password])`, then verify active administrator role before regenerating the session.
- [ ] Register `admin` middleware that redirects unauthenticated users to `admin.login` and returns HTTP 403 for non-administrators.
- [ ] Build `layouts/admin.blade.php` with the Stitch 260px sidebar, 64px utility bar, sidebar navigation, alert count placeholder, current user menu and `@yield('content')`.
- [ ] Implement `/admin/login`, `/admin/logout`, `/admin/dashboard`; run `php artisan test --filter=AdminAuthenticationTest` and expect PASS.

## Task 2: Dashboard and shared operational data

**Files:** create `app/Livewire/Admin/Dashboard.php`, dashboard Blade view and `DashboardTest.php`.

- [ ] Write failing Livewire assertions for open-alert count, active Sensor Node count, current duty count and one real active alert row.
- [ ] Query `AlertEvent`, `SensorNode`, `DutyRoster`, `SensorReading` and `NotificationLog` in the component; use `New` and `Acknowledged` as open alerts.
- [ ] Render Stitch KPI cards, Active Alerts table, Sensor Health table and Recent Activity using existing model data; include `View Alerts` and `Add Sensor Node` links.
- [ ] Add empty and loading presentation states; run `php artisan test --filter=DashboardTest`.

## Task 3: Sensor Nodes, Assets and Duty Roster management

**Files:** create Livewire list/form components and views for `Sensors`, `Assets`, `DutyRoster`; tests `SensorNodeManagementTest.php`, `AssetManagementTest.php`, `DutyRosterManagementTest.php`.

- [ ] Write failing tests for create, edit, validation failure and delete confirmation for Sensor Nodes and Assets; write a roster overlap validation test.
- [ ] Reuse existing model fillable fields and validation rules: node code unique, temperature threshold greater than zero, smoke threshold non-negative, asset linked to an existing node, shift start before shift end.
- [ ] Render Stitch-style searchable/filterable tables, row actions, modal forms and right-side detail drawers with real related readings, alerts and assets.
- [ ] Reject overlapping shifts for the same user/date/time range before saving a roster.
- [ ] Record successful create/update/delete actions in `AuditLog`.
- [ ] Run each focused test and `php artisan test`.

## Task 4: Users, roles and audit history

**Files:** create `UsersRoles` and `AuditLogs` components/views, `AuditLog` migration/model, tests `UserManagementTest.php` and `AuditLogTest.php`.

- [ ] Write failing tests for create user, edit role, activate/deactivate account, password reset by an administrator and audit-log creation.
- [ ] Add `audit_logs` fields: id, actor_user_id, action, auditable_type, auditable_id, metadata JSON, created_at; add indexes for actor and auditable pair.
- [ ] Implement user forms without ever displaying password hashes; password reset requires a new password plus confirmation.
- [ ] Render Stitch Users & Roles view with role summaries and User Directory; render an Audit Log table in Settings with actor, action, target and timestamp.
- [ ] Ensure an administrator cannot deactivate their own currently authenticated account.
- [ ] Run focused tests and migration test on MySQL-compatible schema.

## Task 5: Alerts, manual alert creation and notification logs

**Files:** create `Alerts`, `AlertDetailDrawer`, `NotificationLogs` components/views; create an alert lifecycle service; tests `AlertManagementTest.php` and `NotificationLogManagementTest.php`.

- [ ] Write failing tests for filtering alerts, opening an alert drawer, creating a manual alert, acknowledging, resolving, and listing its Telegram notification log.
- [ ] Create `AlertLifecycleService` with `createManualAlert(SensorNode $node, string $type, string $severity)` and `resolve(AlertEvent $alert)`; manual creation sets `New`, stores current timestamp and uses `TelegramNotificationService`.
- [ ] Change device ingestion to continue using its existing alert behaviour; do not change its JSON response contract.
- [ ] Implement manual alert form requiring sensor node, type, severity and reason; resolving requires resolution remarks and records the administrator in AuditLog.
- [ ] Render Stitch Alerts table, status/severity filters, sensor snapshot, affected assets, acknowledgement history and notification history in a right drawer.
- [ ] Render Notification Logs table with alert/date/status filters and read-only full message preview; do not add a resend button until a business retry policy exists.
- [ ] Run focused tests with `Http::fake()` so test runs never send a real Telegram message.

## Task 6: Reports, settings and release verification

**Files:** create `Reports` and `SystemSettings` components/views; add tests `ReportsPortalTest.php` and `SystemSettingsTest.php`.

- [ ] Write failing tests that reports filter by date and Sensor Node, export links remain administrator-only, and settings show configuration status without secrets.
- [ ] Reuse `ReportController` calculations through a small query service rather than calling HTTP endpoints from the web UI.
- [ ] Render Stitch report KPIs, alert trend, severity chart and sensor trend; link existing PDF and Excel exports.
- [ ] Render System Settings status cards for Telegram configured/not configured, device ingestion enabled, audit retention and future Building Layouts as `Planned` only.
- [ ] Build frontend assets with `npm run build`, run `php artisan test`, run `vendor/bin/pint --test`, and manually test desktop 1440px plus tablet 1024px layouts.

## Coverage Review

- Stitch screens covered: Login, Dashboard, Alerts, Sensor Nodes, Assets, Duty Roster, Users & Roles, Notification Logs, Reports and System Settings.
- Existing API preserved: login, device ingestion, Flutter CRUD, alert acknowledgement and exports remain independent of web session routes.
- New enterprise gaps covered: web authentication, user lifecycle management, manual/resolved alerts, notification visibility and audit history.
