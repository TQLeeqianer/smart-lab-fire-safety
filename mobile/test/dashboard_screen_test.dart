import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/features/dashboard/models/sensor_reading.dart';
import 'package:mobile/features/dashboard/screens/dashboard_screen.dart';
import 'package:mobile/features/dashboard/services/monitoring_service.dart';
import 'package:mobile/features/sensors/models/sensor_node.dart';
import 'package:mobile/core/widgets/metric_card.dart';

void main() {
  testWidgets(
    'shows the most recent dashboard reading even when it is not first',
    (tester) async {
      // The taller status tile pushes the reading below an 800x600 surface.
      tester.view.physicalSize = const Size(800, 1400);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(
        MaterialApp(
          home: DashboardScreen(monitoringService: _FakeMonitoringService()),
        ),
      );
      await tester.pumpAndSettle();

      expect(find.text('52.5 C'), findsOneWidget);
      expect(find.text('Safety Attention Required'), findsOneWidget);
      expect(find.text('Active alerts'), findsOneWidget);
      expect(find.text('Sensors online'), findsOneWidget);
      expect(find.text('Recent sensor activity'), findsOneWidget);
      expect(find.byType(MetricCard), findsNothing);
      expect(find.byType(GridView), findsNothing);
      await tester.scrollUntilVisible(
        find.text('API-NODE-01'),
        200,
        scrollable: find.byType(Scrollable).first,
      );
      expect(find.text('API-NODE-01'), findsOneWidget);
      expect(find.text('Offline · Active'), findsOneWidget);
    },
  );

  testWidgets('opens the profile when the dashboard avatar is tapped', (
    tester,
  ) async {
    final router = GoRouter(
      initialLocation: '/dashboard',
      routes: [
        GoRoute(
          path: '/dashboard',
          builder: (context, state) =>
              DashboardScreen(monitoringService: _FakeMonitoringService()),
        ),
        GoRoute(
          path: '/profile',
          builder: (context, state) =>
              const Scaffold(body: Text('Profile destination')),
        ),
      ],
    );

    await tester.pumpWidget(MaterialApp.router(routerConfig: router));
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Open profile'));
    await tester.pumpAndSettle();

    expect(find.text('Profile destination'), findsOneWidget);
  });
}

class _FakeMonitoringService implements MonitoringService {
  @override
  Future<DashboardData> fetchDashboard() async => DashboardData(
    openAlerts: 1,
    nodes: const [
      SensorNode(
        id: 1,
        nodeCode: 'API-NODE-01',
        location: 'API Lab',
        smokeThreshold: 400,
        temperatureThreshold: 45,
        flameThreshold: true,
        nodeStatus: 'Active',
        healthStatus: 'Offline',
      ),
    ],
    latestReadings: [
      SensorReading(
        id: 1,
        nodeId: 1,
        temperature: 22.5,
        humidity: 55,
        smokeLevel: 500,
        flameDetected: false,
        recordedAt: DateTime(2026, 7, 21),
      ),
      SensorReading(
        id: 2,
        nodeId: 1,
        temperature: 52.5,
        humidity: 55,
        smokeLevel: 500,
        flameDetected: false,
        recordedAt: DateTime(2026, 7, 22),
      ),
    ],
  );
}
