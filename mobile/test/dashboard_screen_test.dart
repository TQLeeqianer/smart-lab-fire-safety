import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/dashboard/models/sensor_reading.dart';
import 'package:mobile/features/dashboard/screens/dashboard_screen.dart';
import 'package:mobile/features/dashboard/services/monitoring_service.dart';
import 'package:mobile/features/sensors/models/sensor_node.dart';

void main() {
  testWidgets('shows the latest dashboard reading returned by the API', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(
        home: DashboardScreen(monitoringService: _FakeMonitoringService()),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('52.5 C'), findsOneWidget);
    expect(find.text('System Status: Attention Needed'), findsOneWidget);
    await tester.scrollUntilVisible(
      find.text('API-NODE-01'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('API-NODE-01'), findsOneWidget);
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
      ),
    ],
    latestReadings: [
      SensorReading(
        id: 1,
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
