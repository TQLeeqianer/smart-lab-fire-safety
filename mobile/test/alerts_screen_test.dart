import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/alerts/models/alert_event.dart';
import 'package:mobile/features/alerts/screens/alert_detail_screen.dart';
import 'package:mobile/features/alerts/screens/alerts_list_screen.dart';

void main() {
  testWidgets('filters the alert history by status', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: AlertsListScreen()));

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

    await tester.pumpWidget(MaterialApp(home: AlertDetailScreen(alert: alert)));

    await tester.enterText(
      find.byKey(const Key('remarks-field')),
      'Duty personnel checked the area.',
    );
    await tester.tap(find.text('Acknowledge alert'));
    await tester.pumpAndSettle();

    expect(find.text('Acknowledged'), findsWidgets);
    expect(find.text('Duty personnel checked the area.'), findsWidgets);
  });
}
