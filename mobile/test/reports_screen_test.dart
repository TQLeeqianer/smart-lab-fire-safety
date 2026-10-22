import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/theme/app_theme.dart';
import 'package:mobile/features/reports/screens/reports_screen.dart';
import 'package:mobile/features/reports/services/report_service.dart';
import 'package:mobile/features/dashboard/models/sensor_reading.dart';
import 'package:mobile/features/sensors/models/sensor_node.dart';
import 'package:mobile/features/sensors/services/sensor_node_service.dart';

void main() {
  testWidgets('loads sensor readings beyond the first fifty', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: ReportsScreen(
          reportService: _PagedReportService(),
          sensorNodeService: _FakeSensorNodeService(),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Load more'));
    await tester.pumpAndSettle();
    expect(find.text('Load more'), findsOneWidget);
    await tester.tap(find.text('Load more'));
    await tester.pumpAndSettle();

    await tester.ensureVisible(find.text('51 of 51 readings'));
    await tester.pumpAndSettle();
    expect(find.text('51 of 51 readings'), findsOneWidget);
  });

  testWidgets('filters historical readings by sensor node', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: ReportsScreen(
          reportService: _FakeReportService(),
          sensorNodeService: _FakeSensorNodeService(),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('NODE-002'));
    await tester.pumpAndSettle();
    expect(find.textContaining('51.2 C'), findsOneWidget);
  });

  testWidgets('shows the analytics summary returned by the API', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(
        home: ReportsScreen(
          reportService: _FakeReportService(),
          sensorNodeService: _FakeSensorNodeService(),
        ),
      ),
    );
    await tester.tap(find.text('Analytics').last);
    await tester.pumpAndSettle();

    expect(find.text('TOTAL ALERTS'), findsOneWidget);
    expect(find.text('7'), findsWidgets);
    expect(find.text('2'), findsOneWidget);
    expect(find.text('Temperature'), findsOneWidget);
  });

  testWidgets('shows historical readings returned by the API', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: ReportsScreen(
          reportService: _FakeReportService(),
          sensorNodeService: _FakeSensorNodeService(),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.textContaining('51.2 C'), findsOneWidget);
  });

  testWidgets('renders the report controls on a narrow mobile screen', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.lightTheme(),
        home: ReportsScreen(
          reportService: _FakeReportService(),
          sensorNodeService: _FakeSensorNodeService(),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Historical Data Logs'), findsOneWidget);
    expect(find.text('Logs'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}

class _PagedReportService extends _FakeReportService
    implements PaginatedReportService {
  int page = 0;

  @override
  Future<List<SensorReading>> fetchReadings({int? nodeId}) async {
    page++;
    final count = page == 1 ? 50 : 1;
    return List.generate(
      count,
      (index) => SensorReading(
        id: page == 1 ? index + 1 : 51,
        nodeId: nodeId ?? 1,
        temperature: 25,
        humidity: 50,
        smokeLevel: 100,
        flameDetected: false,
        recordedAt: DateTime(2026, 8, 12),
      ),
    );
  }

  @override
  Future<ReadingPage> fetchReadingPage({
    int? nodeId,
    int page = 1,
    int perPage = 50,
  }) async {
    this.page = page - 1;
    final items = await fetchReadings(nodeId: nodeId);
    return ReadingPage(items: items, total: 51, hasMore: page == 1);
  }
}

class _FakeSensorNodeService implements SensorNodeService {
  @override
  Future<List<SensorNode>> fetchNodes() async => const [
    SensorNode(
      id: 1,
      nodeCode: 'NODE-001',
      location: 'Main Laboratory',
      smokeThreshold: 450,
      temperatureThreshold: 45,
      flameThreshold: true,
      nodeStatus: 'Active',
    ),
    SensorNode(
      id: 2,
      nodeCode: 'NODE-002',
      location: 'Chemical Storage',
      smokeThreshold: 380,
      temperatureThreshold: 40,
      flameThreshold: true,
      nodeStatus: 'Warning',
    ),
  ];

  @override
  Future<SensorNode> update(SensorNode node) async => node;
}

class _FakeReportService implements ReportService {
  @override
  Future<ReportSummary> fetchSummary() async => const ReportSummary(
    totalAlerts: 7,
    openAlerts: 3,
    mostFrequentAlertType: 'Temperature',
    assetsAtRisk: 2,
  );

  @override
  Future<List<SensorReading>> fetchReadings({int? nodeId}) async => [
    SensorReading(
      id: 91,
      nodeId: nodeId ?? 1,
      temperature: 51.2,
      humidity: 50,
      smokeLevel: 520,
      flameDetected: false,
      recordedAt: DateTime(2026, 7, 22),
    ),
  ];
}
