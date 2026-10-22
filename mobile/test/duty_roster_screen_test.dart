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
}

class _FilteringRosterService implements DutyRosterService {
  const _FilteringRosterService(this.today);

  final DateTime today;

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
