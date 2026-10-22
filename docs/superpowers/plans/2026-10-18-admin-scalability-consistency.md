# SafeLab Admin Scalability & Consistency Implementation Plan

> **For Codex:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** 在不改变现有权限、告警、邀请及 IoT 数据流程的前提下，完成管理后台的规模化数据操作、统一视觉系统和三层资产分类。

**Architecture:** 继续使用现有 Laravel 12 + Livewire 管理后台。共享 UI 通过现有 `backend/resources/css/app.css` 和小型 Blade 片段统一；业务筛选和视图状态保留在各 Livewire 组件中。资产分类固定为 `Category -> Asset Type -> Asset Item`，空间归属固定为 `Building -> Room -> Zone`，两条层级不混合。

**Tech Stack:** PHP 8.2, Laravel 12, Livewire, Blade, MySQL/SQLite tests, Vite, Lucide icons, Playwright.

## Global Constraints

- 只改本规格直接涉及的后台文件与覆盖测试，不整理用户已有的未提交修改。
- 所有页面继续使用 `Inter, ui-sans-serif, system-ui, sans-serif`。
- Graphite Copper 作为统一视觉语言：石墨色主操作、铜色强调、白色内容卡、语义色只用于状态和危险操作。
- 按钮必须使用现有 Lucide 图标；图标操作提供 `aria-label` 和 tooltip。
- 资产分类和空间位置必须分开选择，禁止把 Room 当 Category。
- 保留现有 Super Admin、邀请、WhatsApp/Email、设备密钥、告警和删除恢复行为。
- 每个任务先增加会失败的测试，再写最小实现，最后运行该模块测试。

### Task 1: Shared admin controls and action-column contract

**Files:**
- Modify: `backend/resources/css/app.css`
- Modify: affected Blade views under `backend/resources/views/livewire/admin/`
- Test: `backend/tests/Feature/Web/GraphiteCopperThemeTest.php`
- Test: `backend/tests/Feature/Web/AdminPagesTest.php`

1. Add assertions for one toolbar structure, icon-action wrapper, danger action, tooltip/ARIA, non-wrapping date labels, and Inter stack.
2. Run the focused tests and confirm the new assertions fail.
3. Add minimal reusable CSS classes for `.admin-toolbar`, `.admin-actions`, `.admin-icon-button`, `.admin-date-field`, and responsive stacking.
4. Replace escaped action cells and inconsistent search/filter containers on Assets, Users & Roles, Alerts, Logs, Sensors, Access Requests, and Reports.
5. Run focused tests and Vite build.

### Task 2: Asset taxonomy, codes, cascading selector, and Table/Tree views

**Files:**
- Create: migration adding asset taxonomy codes
- Modify: `backend/app/Models/Asset.php`
- Modify: `backend/app/Models/AssetType.php`
- Modify: `backend/app/Livewire/Admin/Assets.php`
- Modify: `backend/resources/views/livewire/admin/assets.blade.php`
- Modify: `backend/database/seeders/AreaDigitalTwinDemoSeeder.php`
- Test: `backend/tests/Feature/Web/AssetManagementTest.php`

1. Add failing tests for `category -> asset type -> item`, codes such as `CHEM -> CHEM-FLAM -> CHEM-FLAM-001`, independent room/zone/sensor linkage, cascading form choices, breadcrumbs, and Table/Tree modes.
2. Run the focused test and record the expected failures.
3. Add nullable/backfilled code columns with unique indexes where appropriate; preserve legacy rows.
4. Implement category selection and deterministic item code generation using the selected Asset Type code.
5. Add Table/Tree segmented view without changing edit/delete semantics.
6. Update demo seeding idempotently and run migration + focused tests twice.

### Task 3: Duty Roster Week, Month, and List views

**Files:**
- Modify: `backend/app/Livewire/Admin/DutyRoster.php`
- Modify: `backend/resources/views/livewire/admin/duty-roster.blade.php`
- Test: `backend/tests/Feature/Web/AdminManagementActionsTest.php`

1. Add failing tests for `Week`, `Month`, `List`, shared roster source, navigation, and unchanged edit/cancel actions.
2. Implement `viewMode`, date-window helpers, list search/status filters, and server pagination for List.
3. Build a compact month grid and list table using the shared action controls.
4. Run focused tests at month boundaries.

### Task 4: Scalable sensor registration and commissioning

**Files:**
- Modify: `backend/app/Livewire/Admin/SensorNodes.php`
- Modify: `backend/resources/views/livewire/admin/sensor-nodes.blade.php`
- Test: `backend/tests/Feature/Web/SensorNodeManagementTest.php`

1. Add failing tests with one building and 100 rooms for Building-first searchable Room selection.
2. Assert the form presents Node Code, default ESP32/DHT22/MQ-2/Flame Sensor profile, installation location, status, thresholds, firmware/calibration information, credential generation, and commissioning result.
3. Implement Building state and room query narrowing while keeping `area_id` as the stored relationship.
4. Reuse existing `firmware_version`, `last_calibrated_at`, thresholds, and one-time device key fields; avoid speculative schema.
5. Add a visible commissioning checklist/status and run focused ingestion and node-management tests.

### Task 5: Role Profiles and Users layout repair

**Files:**
- Modify: `backend/resources/views/livewire/admin/users-roles.blade.php`
- Modify only if needed: `backend/app/Livewire/Admin/UsersRoles.php`
- Test: `backend/tests/Feature/Web/AdminManagementActionsTest.php`
- Test: `backend/tests/Feature/Web/AdminAuthorizationTest.php`

1. Add failing assertions for row-aligned Actions, protected Super Admin, and consistent profile cards/toolbars.
2. Rebuild only the malformed Role Profiles markup using the shared card/table/action classes.
3. Preserve permission mutation and locked-role rules.
4. Run focused role and authorization tests.

### Task 6: Access Request triage at scale

**Files:**
- Modify: `backend/app/Livewire/Admin/AccessRequests.php`
- Modify: `backend/resources/views/livewire/admin/access-requests.blade.php`
- Test: `backend/tests/Feature/Web/AdminManagementActionsTest.php`

1. Add failing tests for Pending/Approved/Rejected tabs, name/email/staff-id search, submitted-date range, pending-first ordering, and server pagination.
2. Add `WithPagination`, query filters, date validation, and reset-page hooks.
3. Use the shared toolbar and action column while preserving approval, role selection, rejection, email, and WhatsApp flows.
4. Run focused access-request tests.

### Task 7: Reports and Logs date/filter consistency

**Files:**
- Modify: `backend/app/Livewire/Admin/Reports.php`
- Modify: `backend/app/Livewire/Admin/NotificationLogs.php`
- Modify: corresponding Blade views
- Test: `backend/tests/Feature/Web/AdminPagesTest.php`

1. Add failing tests for `start <= end`, Apply/Reset, stable applied range, node/channel/status filters, and non-wrapping labels.
2. Separate draft date inputs from applied filters so typing does not refresh reports prematurely.
3. Adopt the shared toolbar and date-field components/classes.
4. Run focused report/log tests.

### Task 8: Settings visual alignment and responsive acceptance

**Files:**
- Modify: `backend/resources/views/livewire/admin/system-settings.blade.php`
- Modify: `backend/resources/css/app.css`
- Modify only directly affected admin Blade files
- Test: `backend/tests/Feature/Web/GraphiteCopperThemeTest.php`

1. Add failing assertions that Settings and forms use the same white-card, heading, button, and field language as Admin Profile.
2. Remove the isolated dark settings hero and adopt the shared page header/card structure.
3. Run Laravel module tests and Vite build.
4. Use Playwright at 1440px, 1024px, and 390px to verify no overlap, clipped text, detached action cells, or horizontal page overflow.

### Task 9: Full regression and real-system evidence

**Files:**
- Create: `docs/evidence/admin-scalability-consistency/` screenshots and acceptance matrix
- Create: `artifacts/admin-scalability-consistency/SafeLab_Admin_Scalability_Real_System_Demonstration.mp4`

1. Run the full Laravel test suite.
2. Run `npm run build` in `backend`.
3. Run Flutter `analyze` and tests to confirm backend changes did not break mobile contracts.
4. Exercise the real Laravel UI through Playwright, capture desktop/tablet/mobile evidence, and check browser console errors.
5. Record a concise real-system demonstration distinct from the approved design simulation.
6. Compare every AC-01 through AC-13 against saved evidence; do not declare completion with an unverified item.
