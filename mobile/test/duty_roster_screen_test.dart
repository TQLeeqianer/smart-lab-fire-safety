import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/roster/screens/duty_roster_screen.dart';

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
}
