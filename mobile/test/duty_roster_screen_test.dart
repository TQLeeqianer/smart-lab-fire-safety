import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/auth/models/app_user.dart';
import 'package:mobile/features/roster/models/duty_roster.dart';
import 'package:mobile/features/roster/screens/duty_roster_screen.dart';
import 'package:mobile/features/roster/services/duty_roster_service.dart';

void main() {
  testWidgets('shows the assigned duty personnel', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: DutyRosterScreen()));

    expect(find.text('Duty Personnel'), findsOneWidget);
    expect(find.text('20:00 - 23:59'), findsOneWidget);
  });

  testWidgets('rejects a shift ending before it starts', (tester) async {
    await tester.binding.setSurfaceSize(const Size(400, 1100));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(const MaterialApp(home: DutyRosterScreen()));

    await tester.tap(find.widgetWithText(FloatingActionButton, 'Assign shift'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('shift-start')), '18:00');
    await tester.enterText(find.byKey(const Key('shift-end')), '08:00');
    final saveShift = find.text('Save shift');
    await tester.ensureVisible(saveShift);
    await tester.tap(saveShift);
    await tester.pumpAndSettle();

    expect(find.text('End time must be later than start time'), findsOneWidget);
  });

  testWidgets('shows duty rosters returned by the API', (tester) async {
    await tester.pumpWidget(
      MaterialApp(home: DutyRosterScreen(rosterService: _FakeRosterService())),
    );
    await tester.pumpAndSettle();

    expect(find.text('API Duty Personnel'), findsOneWidget);
    expect(find.text('09:00 - 17:00'), findsOneWidget);
  });

  testWidgets('saves a valid shift through the roster service', (tester) async {
    final service = _FakeRosterService();
    await tester.binding.setSurfaceSize(const Size(400, 1100));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      MaterialApp(home: DutyRosterScreen(rosterService: service)),
    );
    await tester.tap(find.widgetWithText(FloatingActionButton, 'Assign shift'));
    await tester.pumpAndSettle();
    final saveShift = find.text('Save shift');
    await tester.ensureVisible(saveShift);
    await tester.tap(saveShift);
    await tester.pumpAndSettle();

    expect(service.created, isNotNull);
  });

  testWidgets('loads available personnel into the shift form', (tester) async {
    await tester.pumpWidget(
      MaterialApp(home: DutyRosterScreen(rosterService: _FakeRosterService())),
    );
    await tester.tap(find.widgetWithText(FloatingActionButton, 'Assign shift'));
    await tester.pumpAndSettle();

    expect(find.text('API Shift User'), findsOneWidget);
  });
}

class _FakeRosterService implements DutyRosterService {
  DutyRoster? created;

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
    ),
  ];

  @override
  Future<DutyRoster> createRoster(DutyRoster roster) async {
    created = roster;
    return roster;
  }

  @override
  Future<List<AppUser>> fetchPersonnel() async => const [
    AppUser(
      id: 12,
      roleId: 2,
      fullName: 'API Shift User',
      email: 'shift@example.test',
      phoneNumber: '',
      roleName: 'Duty Personnel',
      userStatus: 'Active',
    ),
  ];
}
