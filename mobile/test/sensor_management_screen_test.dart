import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/sensors/screens/sensor_management_screen.dart';

void main() {
  testWidgets('filters sensor nodes by location', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: SensorManagementScreen()));

    await tester.enterText(find.byKey(const Key('sensor-search')), 'Chemical');
    await tester.pumpAndSettle();

    expect(find.text('NODE-002'), findsOneWidget);
    expect(find.text('NODE-001'), findsNothing);
  });

  testWidgets('rejects a non-positive temperature threshold', (tester) async {
    await tester.binding.setSurfaceSize(const Size(400, 1400));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(const MaterialApp(home: SensorManagementScreen()));
    await tester.tap(find.text('NODE-001'));
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('temperature-threshold')), '0');
    await tester.tap(find.text('Save thresholds'));
    await tester.pumpAndSettle();

    expect(find.text('Temperature threshold must be above 0'), findsOneWidget);
  });

  testWidgets('saves threshold changes to the sensor node', (tester) async {
    await tester.binding.setSurfaceSize(const Size(400, 1400));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(const MaterialApp(home: SensorManagementScreen()));
    await tester.tap(find.text('NODE-001'));
    await tester.pumpAndSettle();

    await tester.enterText(
      find.byKey(const Key('temperature-threshold')),
      '55',
    );
    await tester.tap(find.text('Save thresholds'));
    await tester.pumpAndSettle();

    expect(find.text('Temp threshold: 55 C'), findsOneWidget);
  });
}
