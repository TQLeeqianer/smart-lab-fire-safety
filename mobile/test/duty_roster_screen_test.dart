import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/roster/models/duty_roster.dart';
import 'package:mobile/features/roster/screens/duty_roster_screen.dart';
import 'package:mobile/features/roster/services/duty_roster_service.dart';

void main() {
  testWidgets('shows the assigned duty personnel', (tester) async {
    String? dialedNumber;
    await tester.pumpWidget(
      MaterialApp(
        home: DutyRosterScreen(
          rosterService: _FakeRosterService(),
          onCall: (number) async => dialedNumber = number,
          now: () => DateTime(2026, 7, 24),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('API Duty Personnel'), findsOneWidget);
    expect(find.text('09:00 - 17:00'), findsOneWidget);
    expect(find.byTooltip('Call API Duty Personnel'), findsOneWidget);
    await tester.tap(find.byTooltip('Call API Duty Personnel'));
    await tester.pump();
    expect(dialedNumber, '+60123456789');
  });

  testWidgets('shows duty rosters returned by the API', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: DutyRosterScreen(
          rosterService: _FakeRosterService(),
          now: () => DateTime(2026, 7, 24),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('API Duty Personnel'), findsOneWidget);
    expect(find.text('09:00 - 17:00'), findsOneWidget);
  });

  testWidgets('filters shifts by today and upcoming dates', (tester) async {
    final today = DateTime(2026, 8, 11);
    await tester.pumpWidget(
      MaterialApp(
        home: DutyRosterScreen(
          rosterService: _FilteringRosterService(today),
          now: () => today,
        ),
      ),
    );
    await tester.pumpAndSettle();

    await tester.tap(find.text('Today'));
    await tester.pump();
    expect(find.text('Today Officer'), findsOneWidget);
    expect(find.text('Tomorrow Officer'), findsNothing);

    await tester.tap(find.text('Upcoming'));
    await tester.pump();
    expect(find.text('Today Officer'), findsNothing);
    expect(find.text('Tomorrow Officer'), findsOneWidget);
  });

  testWidgets('clocks the signed-in person in and out of today\'s shift', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(800, 1600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    final service = _AttendanceRosterService();
    await tester.pumpWidget(
      MaterialApp(
        home: DutyRosterScreen(
          rosterService: service,
          now: () => DateTime(2026, 10, 30),
        ),
      ),
    );
    await tester.pumpAndSettle();

    // Only my own shift offers a button.
    expect(find.byKey(const Key('clock-in')), findsOneWidget);
    expect(find.text('Attendance: Not Started'), findsNWidgets(2));

    await tester.tap(find.byKey(const Key('clock-in')));
    await tester.pumpAndSettle();
    expect(service.calls, ['clock-in 5']);
    expect(find.text('Attendance: Present'), findsOneWidget);
    expect(find.byKey(const Key('clock-out')), findsOneWidget);

    await tester.tap(find.byKey(const Key('clock-out')));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byKey(const Key('handover-notes')),
      'Store room door sticks.',
    );
    await tester.tap(find.byKey(const Key('confirm-clock-out')));
    await tester.pumpAndSettle();
    expect(service.calls, [
      'clock-in 5',
      'clock-out 5: Store room door sticks.',
    ]);
    expect(find.text('You have clocked out of this shift.'), findsOneWidget);
  });

  testWidgets('shows the reason when the server refuses a clock in', (
    tester,
  ) async {
    final service = _AttendanceRosterService(
      refuse: 'This shift has already been clocked in.',
    );
    await tester.pumpWidget(
      MaterialApp(
        home: DutyRosterScreen(
          rosterService: service,
          now: () => DateTime(2026, 10, 30),
        ),
      ),
    );
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('clock-in')));
    await tester.pump();
    expect(
      find.text('This shift has already been clocked in.'),
      findsOneWidget,
    );
  });
}

class _AttendanceRosterService implements DutyRosterService {
  _AttendanceRosterService({this.refuse});

  final String? refuse;
  final calls = <String>[];

  DutyRoster _shift(int id, int userId, String name, String attendance) =>
      DutyRoster(
        id: id,
        userId: userId,
        fullName: name,
        shiftDate: DateTime(2026, 10, 30),
        startTime: '08:00',
        endTime: '16:00',
        rosterStatus: 'Active',
        attendanceStatus: attendance,
      );

  @override
  Future<List<DutyRoster>> fetchRosters() async => [
    _shift(5, 3, 'Me', 'Not Started'),
    _shift(6, 4, 'Someone Else', 'Not Started'),
  ];

  @override
  Future<int?> currentUserId() async => 3;

  @override
  Future<DutyRoster> clockIn(DutyRoster roster) async {
    if (refuse != null) throw DutyRosterException(refuse!);
    calls.add('clock-in ${roster.id}');
    return _shift(roster.id, roster.userId, roster.fullName, 'Present');
  }

  @override
  Future<DutyRoster> clockOut(
    DutyRoster roster, {
    String? handoverNotes,
  }) async {
    calls.add('clock-out ${roster.id}: $handoverNotes');
    return _shift(roster.id, roster.userId, roster.fullName, 'Clocked Out');
  }
}

class _FilteringRosterService implements DutyRosterService {
  const _FilteringRosterService(this.today);

  final DateTime today;

  @override
  Future<int?> currentUserId() async => null;

  @override
  Future<DutyRoster> clockIn(DutyRoster roster) async => roster;

  @override
  Future<DutyRoster> clockOut(
    DutyRoster roster, {
    String? handoverNotes,
  }) async => roster;

  @override
  Future<List<DutyRoster>> fetchRosters() async => [
    DutyRoster(
      id: 1,
      userId: 1,
      fullName: 'Today Officer',
      shiftDate: today,
      startTime: '08:00',
      endTime: '16:00',
      rosterStatus: 'Active',
    ),
    DutyRoster(
      id: 2,
      userId: 2,
      fullName: 'Tomorrow Officer',
      shiftDate: today.add(const Duration(days: 1)),
      startTime: '08:00',
      endTime: '16:00',
      rosterStatus: 'Scheduled',
    ),
  ];
}

class _FakeRosterService implements DutyRosterService {
  @override
  Future<int?> currentUserId() async => null;

  @override
  Future<DutyRoster> clockIn(DutyRoster roster) async => roster;

  @override
  Future<DutyRoster> clockOut(
    DutyRoster roster, {
    String? handoverNotes,
  }) async => roster;
  @override
  Future<List<DutyRoster>> fetchRosters() async => [
    DutyRoster(
      id: 99,
      userId: 7,
      fullName: 'API Duty Personnel',
      shiftDate: DateTime(2026, 7, 24),
      startTime: '09:00',
      endTime: '17:00',
      rosterStatus: 'Active',
      phoneNumber: '+60123456789',
      department: 'Laboratory Safety',
      jobTitle: 'Duty Safety Officer',
    ),
  ];
}
