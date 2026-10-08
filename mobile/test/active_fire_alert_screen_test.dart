import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/alerts/models/alert_event.dart';
import 'package:mobile/features/alerts/models/incident_replay.dart';
import 'package:mobile/features/alerts/screens/active_fire_alert_screen.dart';
import 'package:mobile/features/alerts/services/alert_service.dart';

void main() {
  testWidgets('shows the active alert returned by the API', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: ActiveFireAlertScreen(alertService: _FakeAlertService()),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Backend Flame Alert'), findsOneWidget);
    expect(find.text('Active incident - high'), findsOneWidget);
    expect(find.text('Temperature'), findsOneWidget);
  });

  for (final status in ['pending', 'failed']) {
    testWidgets('does not report $status Telegram evidence as delivered', (
      tester,
    ) async {
      await tester.binding.setSurfaceSize(const Size(900, 1600));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      await tester.pumpWidget(
        MaterialApp(
          home: ActiveFireAlertScreen(
            alertService: _FakeAlertService(notificationStatuses: [status]),
          ),
        ),
      );
      await tester.pumpAndSettle();

      expect(find.text('Delivered'), findsNothing);
      expect(
        find.text(status == 'pending' ? 'Pending' : 'Failed'),
        findsOneWidget,
      );
    });
  }

  testWidgets('reports sent Telegram evidence as delivered', (tester) async {
    await tester.binding.setSurfaceSize(const Size(900, 1600));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      MaterialApp(
        home: ActiveFireAlertScreen(
          alertService: _FakeAlertService(notificationStatuses: const ['sent']),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Delivered'), findsOneWidget);
  });
}

class _FakeAlertService implements AlertService {
  _FakeAlertService({this.notificationStatuses = const []});

  final List<String> notificationStatuses;

  @override
  Future<AlertEvent> fetchAlert(int alertId) async =>
      (await fetchAlerts()).first;

  @override
  Future<List<AlertEvent>> fetchAlerts() async => [
    AlertEvent(
      id: 8,
      nodeId: 1,
      alertType: 'Backend Flame Alert',
      severityLevel: 'High',
      alertStatus: 'New',
      triggeredAt: DateTime(2026, 7, 22),
      notificationStatuses: notificationStatuses,
    ),
  ];

  @override
  Future<IncidentReplay> fetchReplay(int alertId) async =>
      throw const AlertException('Replay not used.');

  @override
  Future<AlertEvent> acknowledge(AlertEvent alert, String remarks) async =>
      alert;

  @override
  Future<AlertEvent> updateRemarks(AlertEvent alert, String remarks) async =>
      alert;
}
