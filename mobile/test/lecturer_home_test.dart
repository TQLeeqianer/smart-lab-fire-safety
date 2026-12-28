import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/dashboard/screens/dashboard_screen.dart';
import 'package:mobile/features/dashboard/services/monitoring_service.dart';

void main() {
  Future<void> open(WidgetTester tester, DashboardData data) async {
    tester.view.physicalSize = const Size(390, 1600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      MaterialApp(
        home: DashboardScreen(
          monitoringService: _Fake(data),
          userName: 'Farid',
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
  }

  testWidgets('a lecturer sees the class and who is missing, not the sensors', (
    tester,
  ) async {
    await open(
      tester,
      const DashboardData(
        openAlerts: 0,
        nodes: [],
        latestReadings: [],
        role: 'Lecturer',
        managesSensors: false,
        classes: [
          TodayClass(
            id: 1,
            name: 'CHM101',
            room: 'Chemistry Lab',
            startsAt: '09:00',
            endsAt: '11:00',
            state: 'now',
            total: 9,
            came: 1,
            missing: ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'],
          ),
        ],
      ),
    );
    expect(find.textContaining('Lecturer'), findsOneWidget);
    expect(find.text('My classes today'), findsOneWidget);
    expect(find.text(' of 9 students scanned in'), findsOneWidget);
    expect(
      find.textContaining('Not here yet (8): A, B, C, D, E, F and 2 more'),
      findsOneWidget,
    );
    expect(find.text('Duty roster'), findsOneWidget);
    expect(find.text('Drills'), findsOneWidget);
    expect(find.text('Sensors online'), findsNothing);
    expect(find.text('Recent sensor activity'), findsNothing);
  });

  testWidgets('a fire comes before the class', (tester) async {
    await open(
      tester,
      const DashboardData(
        openAlerts: 1,
        nodes: [],
        latestReadings: [],
        role: 'Lecturer',
        managesSensors: false,
      ),
    );
    expect(
      tester.getTopLeft(find.text('Alert.')).dy,
      lessThan(tester.getTopLeft(find.text('My classes today')).dy),
    );
    expect(find.text('No class today.'), findsOneWidget);
  });
}

class _Fake implements MonitoringService {
  const _Fake(this.data);
  final DashboardData data;
  @override
  Future<DashboardData> fetchDashboard() async => data;
}
