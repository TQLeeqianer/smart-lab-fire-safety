import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/dashboard/screens/dashboard_screen.dart';
import 'package:mobile/features/dashboard/services/monitoring_service.dart';
import 'package:mobile/features/dashboard/widgets/today_classes.dart';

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
    expect(find.text('Waiting for 8'), findsOneWidget);
    expect(
      find.textContaining('Not here yet (8): A, B, C, D, E, F and 2 more'),
      findsOneWidget,
    );
    expect(find.text('Duty roster'), findsOneWidget);
    expect(find.text('Drills'), findsOneWidget);
    expect(find.text('Sensors online'), findsNothing);
    expect(find.text('Recent sensor activity'), findsNothing);
  });

  for (final (width, scale) in [(360.0, 1.0), (360.0, 1.3), (320.0, 1.0)]) {
    testWidgets('each student has a seat, $width wide at text size $scale', (
      tester,
    ) async {
      tester.view.physicalSize = Size(width, 1600);
      tester.view.devicePixelRatio = 1;
      tester.platformDispatcher.textScaleFactorTestValue = scale;
      addTearDown(tester.view.reset);
      addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
      Future<void> show(int count, Set<int> came, {Set<int> left = const {}}) =>
          tester
              .pumpWidget(
                MaterialApp(
                  home: Scaffold(
                    body: SingleChildScrollView(
                      child: TodayClassesCard(
                        classes: [
                          TodayClass.fromJson({
                            'id': 1,
                            'name': 'CHM101',
                            'starts_at': '09:00',
                            'ends_at': '11:00',
                            'state': 'now',
                            'register': {
                              'total': count,
                              'came': came.length,
                              'missing': [
                                for (var i = 0; i < count; i++)
                                  if (!came.contains(i)) 'Student $i',
                              ],
                              'students': [
                                for (var i = 0; i < count; i++)
                                  {
                                    'id': i,
                                    'name': 'Student $i',
                                    'came_at': came.contains(i)
                                        ? '09:0$i'
                                        : null,
                                    'left': left.contains(i),
                                  },
                              ],
                            },
                          }),
                        ],
                      ),
                    ),
                  ),
                ),
              )
              .then((_) => tester.pumpAndSettle());

      await show(6, {0});
      expect(tester.takeException(), isNull);
      expect(find.text('09:00'), findsOneWidget);
      expect(find.text('Not yet'), findsNWidgets(5));
      // Four seats in the first row, the fifth below.
      double top(int id) =>
          tester.getTopLeft(find.byKey(ValueKey('seat-$id'))).dy;
      expect(top(3), top(0));
      expect(top(4), greaterThan(top(0)));

      // The next refresh fills the seat of whoever scanned in, or shows who left.
      await show(6, {0, 1, 2, 3, 4, 5}, left: {0});
      expect(find.text('Everyone came'), findsOneWidget);
      expect(find.byIcon(Icons.check_rounded), findsNWidgets(5));
      expect(find.text('Left'), findsOneWidget);

      // A large class: small seats, and the missing people by name.
      await show(40, {0, 1});
      expect(tester.takeException(), isNull);
      expect(find.byKey(const ValueKey('seat-39')), findsOneWidget);
      expect(find.textContaining('Not here yet (38): '), findsOneWidget);
    });
  }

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
