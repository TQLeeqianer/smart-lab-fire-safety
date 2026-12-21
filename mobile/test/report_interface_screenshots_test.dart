import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/dashboard/models/sensor_reading.dart';
import 'package:mobile/features/dashboard/screens/dashboard_screen.dart';
import 'package:mobile/features/dashboard/services/monitoring_service.dart';
import 'package:mobile/features/operations/screens/operations_screen.dart';
import 'package:mobile/features/sensors/models/sensor_node.dart';

void main() {
  setUpAll(() async {
    greetingClock = () => DateTime(2026, 12, 20, 15);
    Future<void> loadFont(String family, String path) async {
      final bytes = await File(path).readAsBytes();
      final data = ByteData.view(
        bytes.buffer,
        bytes.offsetInBytes,
        bytes.lengthInBytes,
      );
      final loader = FontLoader(family)..addFont(Future.value(data));
      await loader.load();
    }

    await loadFont('ReportArial', 'C:/Windows/Fonts/arial.ttf');
    await loadFont(
      'MaterialIcons',
      'C:/Users/User/Downloads/flutter/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf',
    );
  });

  Future<void> useMobileViewport(WidgetTester tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));
  }

  testWidgets('renders the report Safety Overview evidence', (tester) async {
    await useMobileViewport(tester);
    await tester.pumpWidget(
      MaterialApp(
        debugShowCheckedModeBanner: false,
        theme: ThemeData(fontFamily: 'ReportArial'),
        home: DashboardScreen(monitoringService: _ReportMonitoringService()),
      ),
    );
    await tester.pumpAndSettle();

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/flutter-safety-overview.png'),
    );
  });

  testWidgets('renders the report Operations evidence', (tester) async {
    await useMobileViewport(tester);
    await tester.pumpWidget(
      MaterialApp(
        debugShowCheckedModeBanner: false,
        theme: ThemeData(fontFamily: 'ReportArial'),
        home: const OperationsScreen(
          permissions: {
            'dashboard.view',
            'alert.view',
            'asset.view',
            'sensor.view',
            'sensor.manage',
            'roster.view',
            'report.view',
          },
        ),
      ),
    );
    await tester.pumpAndSettle();

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/flutter-operations-grouped.png'),
    );
  });
}

class _ReportMonitoringService implements MonitoringService {
  @override
  Future<DashboardData> fetchDashboard() async => DashboardData(
    openAlerts: 1,
    nodes: const [
      SensorNode(
        id: 1,
        nodeCode: 'NODE-001',
        location: 'Main Laboratory',
        smokeThreshold: 450,
        temperatureThreshold: 45,
        flameThreshold: true,
        nodeStatus: 'Active',
        healthStatus: 'Online',
      ),
      SensorNode(
        id: 2,
        nodeCode: 'NODE-002',
        location: 'Chemical Storage',
        smokeThreshold: 450,
        temperatureThreshold: 45,
        flameThreshold: true,
        nodeStatus: 'Active',
        healthStatus: 'Delayed',
      ),
    ],
    latestReadings: [
      SensorReading(
        id: 2,
        nodeId: 2,
        temperature: 52.5,
        humidity: 60,
        smokeLevel: 500,
        flameDetected: false,
        recordedAt: DateTime(2026, 8, 25, 17, 30),
      ),
      SensorReading(
        id: 1,
        nodeId: 1,
        temperature: 25.4,
        humidity: 55,
        smokeLevel: 110,
        flameDetected: false,
        recordedAt: DateTime(2026, 8, 25, 17, 29, 30),
      ),
    ],
  );
}
