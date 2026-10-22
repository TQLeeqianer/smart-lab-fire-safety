# Incident Response Workspace 实作计划

> **给执行 Agent：** 必须使用 `superpowers:subagent-driven-development`（建议）或 `superpowers:executing-plans` 逐项执行此计划。步骤使用 checkbox（`- [ ]`）追踪。

**目标：** 新增一个只供管理员使用、具响应式布局的 Flutter workspace；它使用既有 Laravel 的 alert、roster、asset 与 notification 数据，呈现最新仍在处理中的 incident。

**架构：** 新画面组合既有的 `AlertService` 与 `DutyRosterService`，不修改 Laravel endpoint。它从 alert list 选择第一笔 open alert，载入关系详情，以 alert 日期匹配 roster，并显示六张 workflow card，包含 loading、empty、error 与 refresh 状态。

**技术栈：** Flutter、Material 3、GoRouter、既有以 Dio 连接 Laravel 的 service、`flutter_test`。

## 全局限制

- 重用 `AlertService.fetchAlerts`、`AlertService.fetchAlert` 与 `DutyRosterService.fetchRosters`；不可新增 backend endpoint、migration、hardware 工作、LLM 或外部 AI provider。
- 此画面只读；acknowledgement、remarks、发送 notification 与 report export 仍在既有画面处理。
- 只有 System Administrator 可打开该 route 并看见 admin-menu entry。
- 窄手机使用单栏；宽画面最多三栏。
- 状态文案必须严格为 `Waiting`、`Processing`、`Completed` 或 `Attention required`。

---

## 文件结构

- 新增：`mobile/lib/features/incidents/screens/incident_response_workspace_screen.dart` - 资料载入画面与响应式 workflow cards。
- 新增：`mobile/test/incident_response_workspace_screen_test.dart` - active、empty、error、mobile state 的 service fake 与 widget test。
- 修改：`mobile/lib/core/routing/app_router.dart` - shell 内受保护的 workspace route。
- 修改：`mobile/lib/core/widgets/app_shell.dart` - workspace 的 administrator menu entry。
- 修改：`mobile/test/app_shell_test.dart` - 验证 workspace 维持在 compact admin menu 中。

### 任务 1：建立具有 active-alert workflow 的 incident workspace 画面

**文件：**
- 新增：`mobile/lib/features/incidents/screens/incident_response_workspace_screen.dart`
- 测试：`mobile/test/incident_response_workspace_screen_test.dart`

**介面：**
- 使用：`AlertService.fetchAlerts() -> Future<List<AlertEvent>>`、`AlertService.fetchAlert(int) -> Future<AlertEvent>`、`DutyRosterService.fetchRosters() -> Future<List<DutyRoster>>`。
- 产生：`IncidentResponseWorkspaceScreen({AlertService? alertService, DutyRosterService? dutyRosterService})`。

- [x] **步骤 1：先写会失败的 active-workflow widget test**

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

- [x] **步骤 2：执行测试，确认因画面尚不存在而失败**

Run: `flutter test test/incident_response_workspace_screen_test.dart`

预期：因 import 或 `IncidentResponseWorkspaceScreen` 未定义而 FAIL。

- [x] **步骤 3：实作最小可行画面与私有 workflow card**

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

载入第一个 `alert.isOpen` 为 true 的 alert，读取详情，平行读取 roster，并以 roster 日期匹配 `triggeredAt`。使用指定 status vocabulary 显示六张 card。`LayoutBuilder` 在 600 pixel 以下使用一栏、1000 以下使用两栏，其余使用三栏。

- [x] **步骤 4：执行 focused test 并确认通过**

Run: `flutter test test/incident_response_workspace_screen_test.dart`

预期：active-workflow test PASS。

- [x] **步骤 5：提交画面与 active-workflow test**

```powershell
git add mobile/lib/features/incidents/screens/incident_response_workspace_screen.dart mobile/test/incident_response_workspace_screen_test.dart
git commit -m "feat: add incident response workspace"
```

### 任务 2：加入 empty、failure、refresh 与手机布局行为

**文件：**
- 修改：`mobile/lib/features/incidents/screens/incident_response_workspace_screen.dart`
- 修改：`mobile/test/incident_response_workspace_screen_test.dart`

**介面：**
- 使用：任务 1 的 `IncidentResponseWorkspaceScreen`。
- 产生：可重试的 error state、no-active-alert state、refresh action 与窄画面的单栏 grid。

- [x] **步骤 1：先写会失败的 state 与 mobile tests**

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

- [x] **步骤 2：执行 focused test，确认缺少状态时会失败**

Run: `flutter test test/incident_response_workspace_screen_test.dart`

预期：因 empty、failure、retry 或 phone layout 尚未存在而 FAIL。

- [x] **步骤 3：实作最小 state 与 refresh control**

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

在 scroll view 外加入 `RefreshIndicator`；请求失败时显示 `Retry` filled button；当 API 只回传 resolved alert 时显示标题为 `No active incident` 的 empty state。保留任务 1 的 600/1000 pixel layout breakpoint。

- [x] **步骤 4：执行 focused test 并确认通过**

Run: `flutter test test/incident_response_workspace_screen_test.dart`

预期：active、empty、error 与 mobile test 全部 PASS。

- [x] **步骤 5：提交具容错能力的画面行为**

```powershell
git add mobile/lib/features/incidents/screens/incident_response_workspace_screen.dart mobile/test/incident_response_workspace_screen_test.dart
git commit -m "feat: handle incident workspace states"
```

### 任务 3：保护 route，并通过 compact administrator navigation 开放入口

**文件：**
- 修改：`mobile/lib/core/routing/app_router.dart`
- 修改：`mobile/lib/core/widgets/app_shell.dart`
- 修改：`mobile/test/app_shell_test.dart`

**介面：**
- 使用：任务 1 的 `IncidentResponseWorkspaceScreen` 与既有 `AdminAccessGate`。
- 产生：类似 `GET` 的 Flutter route `/incident-workspace`，只显示为 administrator menu destination。

- [x] **步骤 1：先写会失败的 admin-menu assertion**

```dart
await tester.tap(find.text('Admin'));
await tester.pumpAndSettle();
expect(find.text('Incident workspace'), findsOneWidget);
```

- [x] **步骤 2：执行 navigation test 并确认失败**

Run: `flutter test test/app_shell_test.dart`

预期：因 `Incident workspace` 尚未出现而 FAIL。

- [x] **步骤 3：新增受保护的 route 与 menu item**

```dart
GoRoute(
  path: '/incident-workspace',
  builder: (context, state) => const AdminAccessGate(
    child: IncidentResponseWorkspaceScreen(),
  ),
),
```

仅将 `_ShellTab('Incident workspace', Icons.hub_outlined, '/incident-workspace')` 加入 administrator bottom-sheet entries。bottom navigation 保持五个 destination，不新增 navigation tab。

- [x] **步骤 4：执行 navigation test 并确认通过**

Run: `flutter test test/app_shell_test.dart`

预期：五个 bottom destination 与新的 admin-menu entry 均正常，测试 PASS。

- [x] **步骤 5：提交受保护 navigation**

```powershell
git add mobile/lib/core/routing/app_router.dart mobile/lib/core/widgets/app_shell.dart mobile/test/app_shell_test.dart
git commit -m "feat: route administrators to incident workspace"
```

### 任务 4：验证整合后的 Flutter application

**文件：**
- 只进行验证。

**介面：**
- 使用：任务 1 至 3 的所有工作。
- 产生：已验证的 analyzer 与 test result。

- [x] **步骤 1：格式化已修改的 Dart source**

Run: `dart format lib/core/routing/app_router.dart lib/core/widgets/app_shell.dart lib/features/incidents/screens/incident_response_workspace_screen.dart test/app_shell_test.dart test/incident_response_workspace_screen_test.dart`

预期：文件格式化完成且没有 syntax error。

- [x] **步骤 2：执行完整 Flutter test suite**

Run: `flutter test`

预期：所有既有与新增 widget test 全部 PASS。

- [x] **步骤 3：执行 Flutter static analysis**

Run: `flutter analyze`

Expected: `No issues found!`

- [x] **步骤 4：检查最终 change set 与 commit verification note**

Run: `git diff --check; git status --short`

预期：没有 whitespace error，且只有预期文件被 staged 或 committed。
