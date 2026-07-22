import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/alerts/models/alert_event.dart';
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
  });
}

class _FakeAlertService implements AlertService {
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
    ),
  ];

  @override
  Future<AlertEvent> acknowledge(AlertEvent alert, String remarks) async =>
      alert;
}
