# Phase 2 Medium Remediation Plan

## Scope

Implement approved acceptance criteria AC-10 through AC-17 without changing the Laravel, Livewire, MySQL, Flutter, or REST architecture.

## Tasks

1. Normalize asset state
   - Add tests proving operational state is stored independently from alert-derived risk.
   - Return one computed display state across Asset API, Admin Assets, Dashboard, and Reports.
   - Restrict editable states to Operational, Maintenance, and Inactive.

2. Derive roster state
   - Add past, current, and future shift tests in the operational timezone.
   - Store scheduling/cancellation intent and compute display state from date/time.
   - Use the same rule in API and Livewire views.

3. Normalize false-alarm closure
   - Add lifecycle and filter tests.
   - Store every closed alert as `Resolved`; preserve `False Alarm` in `resolution_type`.

4. Centralize Flutter session handling
   - Add router and Dio tests for protected deep links and HTTP 401.
   - Introduce one session controller, route refresh notifier, and client interceptor.

5. Complete pagination
   - Add backend tests with more than 50 alerts/readings.
   - Return full pagination metadata.
   - Add Flutter page models and load-more behavior for alerts and readings consumers.

6. Add enterprise management screens
   - Add Livewire tests and pages for floor plans, maintenance tickets, notification recipients, and scheduled reports.
   - Add scheduler execution command and execution records for scheduled reports.
   - Keep camera-generated floor plans outside this phase.

7. Complete invitation lifecycle
   - Add tests for expired/invalid re-invite and valid invitation rejection.
   - Replace stale invitations atomically and audit the action.

8. Correct Operations navigation state
   - Add widget tests for every Operations child route.
   - Derive bottom-navigation selection from route families.

## Verification

- Focused Laravel and Flutter tests after each task.
- Full `php artisan test` and `flutter test`.
- `flutter analyze`, `vendor/bin/pint --test`, and `npm run build`.
- Browser checks at desktop and 390 x 844 mobile viewports.
- MySQL migration and scheduler database evidence.
