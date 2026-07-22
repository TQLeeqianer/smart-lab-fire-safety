import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/reports/screens/reports_screen.dart';
import 'package:mobile/features/reports/services/report_service.dart';
import 'package:mobile/features/dashboard/models/sensor_reading.dart';

void main() {
  testWidgets('filters historical readings by sensor node', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: ReportsScreen()));
    await tester.tap(find.text('NODE-002'));
    await tester.pumpAndSettle();
    expect(find.textContaining('42.1 C'), findsOneWidget);
    expect(find.textContaining('28.4 C'), findsNothing);
  });

  testWidgets('downloads an export through the report service', (tester) async {
    await tester.binding.setSurfaceSize(const Size(400, 1000));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      MaterialApp(home: ReportsScreen(reportService: _FakeReportService())),
    );
    await tester.tap(find.text('Analytics'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Export PDF'));
    await tester.pumpAndSettle();
    expect(
      find.text('PDF saved to /documents/smart-lab-summary.pdf'),
      findsOneWidget,
    );
  });

  testWidgets('shows the analytics summary returned by the API', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(home: ReportsScreen(reportService: _FakeReportService())),
    );
    await tester.tap(find.text('Analytics'));
    await tester.pumpAndSettle();

    expect(find.text('7'), findsOneWidget);
    expect(find.text('2'), findsOneWidget);
    expect(find.text('Temperature'), findsOneWidget);
  });

  testWidgets('shows historical readings returned by the API', (tester) async {
    await tester.pumpWidget(
      MaterialApp(home: ReportsScreen(reportService: _FakeReportService())),
    );
    await tester.pumpAndSettle();

    expect(find.textContaining('51.2 C'), findsOneWidget);
  });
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

  @override
  Future<String> downloadExport(ReportExportFormat format) async =>
      format == ReportExportFormat.pdf
      ? '/documents/smart-lab-summary.pdf'
      : '/documents/smart-lab-readings.csv';
}
