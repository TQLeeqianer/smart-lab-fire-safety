import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/alerts/models/alert_event.dart';
import 'package:mobile/features/alerts/screens/alert_detail_screen.dart';
import 'package:mobile/features/alerts/screens/alerts_list_screen.dart';
import 'package:mobile/features/alerts/services/alert_service.dart';
import 'package:mobile/mock/mock_data.dart';

class _InMemoryAlertService implements AlertService {
  _InMemoryAlertService([List<AlertEvent>? alerts]) : _alerts = [...?alerts];

  final List<AlertEvent> _alerts;

  @override
  Future<AlertEvent> fetchAlert(int alertId) async =>
      _alerts.firstWhere((alert) => alert.id == alertId);

  @override
  Future<List<AlertEvent>> fetchAlerts() async => List.of(_alerts);

  @override
  Future<AlertEvent> acknowledge(AlertEvent alert, String remarks) async {
    final updated = AlertEvent(
      id: alert.id,
      nodeId: alert.nodeId,
      alertType: alert.alertType,
      severityLevel: alert.severityLevel,
      alertStatus: 'Acknowledged',
      triggeredAt: alert.triggeredAt,
      resolvedAt: alert.resolvedAt,
      remarks: remarks,
    );
    _alerts[_alerts.indexWhere((item) => item.id == alert.id)] = updated;
    return updated;
  }
}

void main() {
  testWidgets('filters the alert history by status', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: AlertsListScreen(alertService: _InMemoryAlertService(mockAlerts)),
      ),
    );

    expect(find.text('Alert History'), findsOneWidget);
    expect(find.text('High Temperature'), findsOneWidget);
    expect(find.text('Smoke Level'), findsOneWidget);

    await tester.tap(find.widgetWithText(ChoiceChip, 'New'));
    await tester.pumpAndSettle();

    expect(find.text('High Temperature'), findsOneWidget);
    expect(find.text('Smoke Level'), findsNothing);
  });

  testWidgets('acknowledges an alert with incident remarks', (tester) async {
    await tester.binding.setSurfaceSize(const Size(400, 1000));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    final alert = AlertEvent(
      id: 1,
      nodeId: 2,
      alertType: 'High Temperature',
      severityLevel: 'Warning',
      alertStatus: 'New',
      triggeredAt: DateTime(2026, 7, 20, 22, 6),
    );

    await tester.pumpWidget(
      MaterialApp(
        home: AlertDetailScreen(
          alert: alert,
          alertService: _InMemoryAlertService([alert]),
        ),
      ),
    );

    await tester.enterText(
      find.byKey(const Key('remarks-field')),
      'Duty personnel checked the area.',
    );
    await tester.tap(find.text('Acknowledge alert'));
    await tester.pumpAndSettle();

    expect(find.text('Acknowledged'), findsWidgets);
    expect(find.text('Duty personnel checked the area.'), findsWidgets);
  });

  testWidgets('loads alerts from the configured API service', (tester) async {
    final alert = AlertEvent(
      id: 9,
      nodeId: 1,
      alertType: 'Backend Smoke Alert',
      severityLevel: 'High',
      alertStatus: 'New',
      triggeredAt: DateTime(2026, 7, 21),
    );

    await tester.pumpWidget(
      MaterialApp(
        home: AlertsListScreen(alertService: _InMemoryAlertService([alert])),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Backend Smoke Alert'), findsOneWidget);
  });

  testWidgets('uses the alert node details returned by the API', (tester) async {
    final alert = AlertEvent(
      id: 10,
      nodeId: 999,
      nodeCode: 'API-NODE-99',
      nodeLocation: 'Remote Lab',
      alertType: 'Remote API Alert',
      severityLevel: 'High',
      alertStatus: 'New',
      triggeredAt: DateTime(2026, 7, 22),
    );

    await tester.pumpWidget(
      MaterialApp(
        home: AlertsListScreen(alertService: _InMemoryAlertService([alert])),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Remote Lab - API-NODE-99'), findsOneWidget);
  });
}
