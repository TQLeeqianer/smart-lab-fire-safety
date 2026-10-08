import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/alerts/models/alert_event.dart';
import 'package:mobile/features/alerts/models/incident_replay.dart';
import 'package:mobile/features/incidents/screens/incident_response_workspace_screen.dart';
import 'package:mobile/features/alerts/services/alert_service.dart';
import 'package:mobile/features/assets/models/asset_item.dart';
import 'package:mobile/features/roster/models/duty_roster.dart';
import 'package:mobile/features/roster/services/duty_roster_service.dart';

final _newAlert = AlertEvent(
  id: 12,
  nodeId: 2,
  alertType: 'High Temperature',
  severityLevel: 'High',
  alertStatus: 'New',
  triggeredAt: DateTime(2026, 7, 22, 8, 30),
);

final _detailedAlert = AlertEvent(
  id: 12,
  nodeId: 2,
  nodeCode: 'NODE-002',
  nodeLocation: 'Chemical Storage',
  alertType: 'High Temperature',
  severityLevel: 'High',
  alertStatus: 'New',
  triggeredAt: DateTime(2026, 7, 22, 8, 30),
  affectedAssets: [
    AssetItem(
      id: 1,
      nodeId: 2,
      assetName: 'Chemical Cabinet',
      assetType: 'Storage',
      location: 'Chemical Storage',
      estimatedValue: 3200,
      assetStatus: 'Active',
    ),
  ],
  notificationStatuses: ['Sent'],
);

final _resolvedAlert = AlertEvent(
  id: 13,
  nodeId: 2,
  alertType: 'Smoke Level',
  severityLevel: 'Medium',
  alertStatus: 'Resolved',
  triggeredAt: DateTime(2026, 7, 20),
);

final _matchingRoster = DutyRoster(
  id: 4,
  userId: 7,
  fullName: 'Ada Personnel',
  shiftDate: DateTime(2026, 7, 22),
  startTime: '08:00',
  endTime: '16:00',
  rosterStatus: 'Active',
);

class _FakeAlertService implements AlertService {
  _FakeAlertService(this.alerts, {this.details});

  final List<AlertEvent> alerts;
  final AlertEvent? details;

  @override
  Future<AlertEvent> acknowledge(AlertEvent alert, String remarks) async =>
      alert;

  @override
  Future<AlertEvent> fetchAlert(int alertId) async => details ?? alerts.first;

  @override
  Future<List<AlertEvent>> fetchAlerts() async => alerts;

  @override
  Future<IncidentReplay> fetchReplay(int alertId) async =>
      throw const AlertException('Replay not used.');

  @override
  Future<AlertEvent> updateRemarks(AlertEvent alert, String remarks) async =>
      alert;
}

class _FailingAlertService implements AlertService {
  @override
  Future<AlertEvent> acknowledge(AlertEvent alert, String remarks) async =>
      alert;

  @override
  Future<AlertEvent> fetchAlert(int alertId) async =>
      throw const AlertException('Failed');

  @override
  Future<List<AlertEvent>> fetchAlerts() async =>
      throw const AlertException('Failed');

  @override
  Future<IncidentReplay> fetchReplay(int alertId) async =>
      throw const AlertException('Failed');

  @override
  Future<AlertEvent> updateRemarks(AlertEvent alert, String remarks) async =>
      throw const AlertException('Failed');
}

class _FakeDutyRosterService implements DutyRosterService {
  _FakeDutyRosterService(this.rosters);

  final List<DutyRoster> rosters;

  @override
  Future<List<DutyRoster>> fetchRosters() async => rosters;

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

void main() {
  Widget buildWorkspace({
    required AlertService alertService,
    required DutyRosterService dutyRosterService,
  }) => MaterialApp(
    home: IncidentResponseWorkspaceScreen(
      alertService: alertService,
      dutyRosterService: dutyRosterService,
    ),
  );

  testWidgets('shows six live incident workflow cards', (tester) async {
    await tester.pumpWidget(
      buildWorkspace(
        alertService: _FakeAlertService([_newAlert], details: _detailedAlert),
        dutyRosterService: _FakeDutyRosterService([_matchingRoster]),
      ),
    );
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 50));

    expect(find.text('ACTIVE INCIDENT'), findsOneWidget);
    expect(find.byKey(const Key('command-station')), findsOneWidget);
    expect(find.byKey(const Key('station-zone-incident')), findsOneWidget);
    expect(find.byKey(const Key('response-task-incident')), findsOneWidget);
  });

  testWidgets('shows an empty state when no alert is open', (tester) async {
    await tester.pumpWidget(
      buildWorkspace(
        alertService: _FakeAlertService([_resolvedAlert]),
        dutyRosterService: _FakeDutyRosterService(const []),
      ),
    );
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 50));

    expect(find.text('No active incident'), findsOneWidget);
  });

  testWidgets('opens the monitoring dashboard from the sensor response zone', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(1200, 1200));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(
      buildWorkspace(
        alertService: _FakeAlertService([_newAlert], details: _detailedAlert),
        dutyRosterService: _FakeDutyRosterService([_matchingRoster]),
      ),
    );
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 50));

    tester
        .widget<InkWell>(find.byKey(const Key('station-zone-sensor')))
        .onTap!();
    await tester.pump();

    expect(find.text('Open monitoring dashboard'), findsOneWidget);
  });

  testWidgets('shows retry after an incident request fails', (tester) async {
    await tester.pumpWidget(
      buildWorkspace(
        alertService: _FailingAlertService(),
        dutyRosterService: _FakeDutyRosterService(const []),
      ),
    );
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 50));

    expect(find.text('Failed'), findsOneWidget);
    expect(find.text('Retry'), findsOneWidget);
  });

  testWidgets('uses one workflow column on a phone', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(
      buildWorkspace(
        alertService: _FakeAlertService([_newAlert], details: _detailedAlert),
        dutyRosterService: _FakeDutyRosterService([_matchingRoster]),
      ),
    );
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 50));

    expect(find.byKey(const Key('command-station')), findsOneWidget);
  });
}
