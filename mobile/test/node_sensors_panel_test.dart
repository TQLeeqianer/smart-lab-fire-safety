import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/sensors/widgets/node_sensors_panel.dart';

void main() {
  Future<void> pump(WidgetTester tester, NodeSensorsPanel panel) =>
      tester.pumpWidget(
        MaterialApp(
          home: Scaffold(body: SingleChildScrollView(child: panel)),
        ),
      );

  testWidgets('gas without a flame reads as a possible leak, in plain words', (
    tester,
  ) async {
    await pump(
      tester,
      const NodeSensorsPanel(
        temperature: 29.6,
        humidity: 64,
        smoke: 1594,
        flame: false,
        temperatureLimit: 45,
        smokeLimit: 450,
        flameAlarm: true,
      ),
    );

    expect(find.textContaining('Smoke or gas but no flame'), findsOneWidget);
    expect(find.text('Detected'), findsOneWidget);
    expect(find.text('No flame'), findsOneWidget);
    expect(find.textContaining('MQ-2 sensor'), findsOneWidget);
  });

  testWidgets(
    'a flame tells people to get out; an old reading gives no advice',
    (tester) async {
      await pump(
        tester,
        const NodeSensorsPanel(
          temperature: 30,
          smoke: 100,
          flame: true,
          temperatureLimit: 45,
          smokeLimit: 450,
          flameAlarm: true,
        ),
      );
      expect(find.textContaining('get everyone out'), findsOneWidget);

      await pump(
        tester,
        const NodeSensorsPanel(
          temperature: 30,
          smoke: 100,
          flame: true,
          temperatureLimit: 45,
          smokeLimit: 450,
          flameAlarm: true,
          stale: true,
        ),
      );
      expect(find.byKey(const Key('sensor-advice')), findsNothing);
      expect(find.text('Last reading'), findsNWidgets(3));
    },
  );
}
