# Incident Response Workspace Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a responsive, administrator-only Flutter workspace that visualizes the newest active incident from the existing Laravel alert, roster, asset, and notification data.

**Architecture:** The new screen composes the existing `AlertService` and `DutyRosterService` without changing Laravel endpoints. It selects the first open alert from the existing alert list, loads its detail relation data, matches the alert date to a roster entry, and renders a six-card workflow grid with loading, empty, error, and refresh states.

**Tech Stack:** Flutter, Material 3, GoRouter, existing Dio-backed Laravel services, flutter_test.

## Global Constraints

- Reuse `AlertService.fetchAlerts`, `AlertService.fetchAlert`, and `DutyRosterService.fetchRosters`; add no backend endpoint, migration, hardware work, LLM, or external AI provider.
- The screen is read-only; acknowledgement, remarks, sending notifications, and report export remain in existing screens.
- Only System Administrators may open the route and see its admin-menu entry.
- Use a one-column layout on narrow phones and no more than three columns on wide displays.
- Status copy is exactly `Waiting`, `Processing`, `Completed`, or `Attention required`.

---

## File Structure

- Create: `mobile/lib/features/incidents/screens/incident_response_workspace_screen.dart` - data-loading screen and responsive workflow cards.
- Create: `mobile/test/incident_response_workspace_screen_test.dart` - service fakes and widget tests for active, empty, error, and mobile states.
- Modify: `mobile/lib/core/routing/app_router.dart` - protected workspace route inside the shell.
- Modify: `mobile/lib/core/widgets/app_shell.dart` - administrator menu entry for the workspace.
- Modify: `mobile/test/app_shell_test.dart` - proves the workspace remains in the compact admin menu.

### Task 1: Create the incident workspace screen with an active-alert workflow

**Files:**
- Create: `mobile/lib/features/incidents/screens/incident_response_workspace_screen.dart`
- Test: `mobile/test/incident_response_workspace_screen_test.dart`

**Interfaces:**
- Consumes: `AlertService.fetchAlerts() -> Future<List<AlertEvent>>`, `AlertService.fetchAlert(int) -> Future<AlertEvent>`, `DutyRosterService.fetchRosters() -> Future<List<DutyRoster>>`.
- Produces: `IncidentResponseWorkspaceScreen({AlertService? alertService, DutyRosterService? dutyRosterService})`.

- [x] **Step 1: Write the failing active-workflow widget test**

```dart
testWidgets('shows six live incident workflow cards', (tester) async {
  await tester.pumpWidget(MaterialApp(
    home: IncidentResponseWorkspaceScreen(
      alertService: _FakeAlertService([_newAlert], details: _detailedAlert),
      dutyRosterService: _FakeDutyRosterService([_matchingRoster]),
    ),
  ));
  await tester.pumpAndSettle();

  expect(find.text('Incident response workspace'), findsOneWidget);
  expect(find.text('Alert Coordinator'), findsOneWidget);
  expect(find.text('Sensor Analyst'), findsOneWidget);
  expect(find.text('Asset Impact'), findsOneWidget);
  expect(find.text('Duty Roster'), findsOneWidget);
  expect(find.text('Notification'), findsOneWidget);
  expect(find.text('Incident Report'), findsOneWidget);
  expect(find.text('NODE-002'), findsOneWidget);
  expect(find.text('Ada Personnel'), findsOneWidget);
});
```

- [x] **Step 2: Run the test and verify it fails because the screen does not exist**

Run: `flutter test test/incident_response_workspace_screen_test.dart`

Expected: FAIL with an import or undefined `IncidentResponseWorkspaceScreen` error.

- [x] **Step 3: Implement the minimal screen and private workflow card**

```dart
class IncidentResponseWorkspaceScreen extends StatefulWidget {
  const IncidentResponseWorkspaceScreen({super.key, this.alertService, this.dutyRosterService});
  final AlertService? alertService;
  final DutyRosterService? dutyRosterService;
}

class _WorkflowCard extends StatelessWidget {
  const _WorkflowCard({required this.title, required this.status, required this.details, required this.icon});
  final String title;
  final String status;
  final List<String> details;
  final IconData icon;
}
```

Load the first alert for which `alert.isOpen` is true, fetch its detail, fetch rosters in parallel, and match roster calendar date to `triggeredAt`. Render the six cards using the exact status vocabulary. Use `LayoutBuilder` with one column below 600 pixels, two below 1000 pixels, and three otherwise.

- [x] **Step 4: Run the focused test and verify it passes**

Run: `flutter test test/incident_response_workspace_screen_test.dart`

Expected: PASS with the active-workflow test green.

- [x] **Step 5: Commit the screen and active-workflow test**

```powershell
git add mobile/lib/features/incidents/screens/incident_response_workspace_screen.dart mobile/test/incident_response_workspace_screen_test.dart
git commit -m "feat: add incident response workspace"
```

### Task 2: Add empty, failure, refresh, and phone-layout behavior

**Files:**
- Modify: `mobile/lib/features/incidents/screens/incident_response_workspace_screen.dart`
- Modify: `mobile/test/incident_response_workspace_screen_test.dart`

**Interfaces:**
- Consumes: `IncidentResponseWorkspaceScreen` from Task 1.
- Produces: a retryable error state, no-active-alert state, refresh action, and a narrow one-column grid.

- [x] **Step 1: Write the failing state and mobile tests**

```dart
testWidgets('shows an empty state when no alert is open', (tester) async {
  await tester.pumpWidget(MaterialApp(home: IncidentResponseWorkspaceScreen(
    alertService: _FakeAlertService([_resolvedAlert]),
    dutyRosterService: _FakeDutyRosterService(const []),
  )));
  await tester.pumpAndSettle();
  expect(find.text('No active incident'), findsOneWidget);
});

testWidgets('shows retry after an incident request fails', (tester) async {
  await tester.pumpWidget(MaterialApp(home: IncidentResponseWorkspaceScreen(
    alertService: _FailingAlertService(),
    dutyRosterService: _FakeDutyRosterService(const []),
  )));
  await tester.pumpAndSettle();
  expect(find.text('Unable to load incident workspace.'), findsOneWidget);
  expect(find.text('Retry'), findsOneWidget);
});

testWidgets('uses one workflow column on a phone', (tester) async {
  await tester.binding.setSurfaceSize(const Size(390, 844));
  addTearDown(() => tester.binding.setSurfaceSize(null));
  await tester.pumpWidget(MaterialApp(home: IncidentResponseWorkspaceScreen(
    alertService: _FakeAlertService([_newAlert], details: _detailedAlert),
    dutyRosterService: _FakeDutyRosterService([_matchingRoster]),
  )));
  await tester.pumpAndSettle();
  final cards = tester.widgetList<Container>(find.byKey(
    const Key('workflow-card'),
  ));
  expect(cards.length, 6);
});
```

- [x] **Step 2: Run the focused test and verify it fails for the missing states**

Run: `flutter test test/incident_response_workspace_screen_test.dart`

Expected: FAIL because empty, failure, retry, or phone layout behavior is absent.

- [x] **Step 3: Implement the minimal states and refresh control**

```dart
Future<void> _loadWorkspace() async {
  setState(() { _isLoading = true; _error = false; });
  try {
    final alerts = await _alertService.fetchAlerts();
    final activeAlerts = alerts.where((alert) => alert.isOpen).toList();
    if (activeAlerts.isEmpty) { _alert = null; _rosters = const []; return; }
    final active = activeAlerts.first;
    final results = await Future.wait([
      _alertService.fetchAlert(active.id),
      _dutyRosterService.fetchRosters(),
    ]);
    _alert = results[0] as AlertEvent;
    _rosters = results[1] as List<DutyRoster>;
  }
  catch (_) { if (mounted) setState(() => _error = true); }
  finally { if (mounted) setState(() => _isLoading = false); }
}
```

Render a `RefreshIndicator` around the scroll view, a `Retry` filled button for request failures, and an empty state headed `No active incident` when the API returns only resolved alerts. Preserve the 600/1000 pixel layout breakpoints from Task 1.

- [x] **Step 4: Run the focused test and verify it passes**

Run: `flutter test test/incident_response_workspace_screen_test.dart`

Expected: PASS with active, empty, error, and mobile tests green.

- [x] **Step 5: Commit the resilient screen behavior**

```powershell
git add mobile/lib/features/incidents/screens/incident_response_workspace_screen.dart mobile/test/incident_response_workspace_screen_test.dart
git commit -m "feat: handle incident workspace states"
```

### Task 3: Protect the route and expose it through compact administrator navigation

**Files:**
- Modify: `mobile/lib/core/routing/app_router.dart`
- Modify: `mobile/lib/core/widgets/app_shell.dart`
- Modify: `mobile/test/app_shell_test.dart`

**Interfaces:**
- Consumes: `IncidentResponseWorkspaceScreen` from Task 1 and existing `AdminAccessGate`.
- Produces: `GET`-style Flutter route `/incident-workspace` visible only as an administrator menu destination.

- [x] **Step 1: Write the failing admin-menu assertion**

```dart
await tester.tap(find.text('Admin'));
await tester.pumpAndSettle();
expect(find.text('Incident workspace'), findsOneWidget);
```

- [x] **Step 2: Run the navigation test and verify it fails**

Run: `flutter test test/app_shell_test.dart`

Expected: FAIL because `Incident workspace` is not yet present.

- [x] **Step 3: Add the protected route and menu item**

```dart
GoRoute(
  path: '/incident-workspace',
  builder: (context, state) => const AdminAccessGate(
    child: IncidentResponseWorkspaceScreen(),
  ),
),
```

Add `_ShellTab('Incident workspace', Icons.hub_outlined, '/incident-workspace')` to the administrator bottom-sheet entries only. Keep the bottom navigation at five destinations; do not add another navigation tab.

- [x] **Step 4: Run the navigation test and verify it passes**

Run: `flutter test test/app_shell_test.dart`

Expected: PASS with five bottom destinations and the new admin-menu entry.

- [x] **Step 5: Commit protected navigation**

```powershell
git add mobile/lib/core/routing/app_router.dart mobile/lib/core/widgets/app_shell.dart mobile/test/app_shell_test.dart
git commit -m "feat: route administrators to incident workspace"
```

### Task 4: Verify the integrated Flutter application

**Files:**
- Verify only.

**Interfaces:**
- Consumes: all work from Tasks 1-3.
- Produces: verified analyzer and test results.

- [x] **Step 1: Format changed Dart sources**

Run: `dart format lib/core/routing/app_router.dart lib/core/widgets/app_shell.dart lib/features/incidents/screens/incident_response_workspace_screen.dart test/app_shell_test.dart test/incident_response_workspace_screen_test.dart`

Expected: files are formatted with no syntax error.

- [x] **Step 2: Run the complete Flutter test suite**

Run: `flutter test`

Expected: PASS with all existing and new widget tests green.

- [x] **Step 3: Run Flutter static analysis**

Run: `flutter analyze`

Expected: `No issues found!`

- [x] **Step 4: Review the final change set and commit verification notes**

Run: `git diff --check; git status --short`

Expected: no whitespace errors and only intended files staged or committed.
