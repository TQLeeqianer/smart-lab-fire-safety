import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/reports/screens/reports_screen.dart';

void main() {
  testWidgets('filters historical readings by sensor node', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: ReportsScreen()));
    await tester.tap(find.text('NODE-002'));
    await tester.pumpAndSettle();
    expect(find.textContaining('42.1 C'), findsOneWidget);
    expect(find.textContaining('28.4 C'), findsNothing);
  });

  testWidgets('shows export integration feedback', (tester) async {
    await tester.binding.setSurfaceSize(const Size(400, 1000));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(const MaterialApp(home: ReportsScreen()));
    await tester.tap(find.text('Analytics'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Export PDF'));
    await tester.pumpAndSettle();
    expect(
      find.text('PDF export will be available after Laravel API integration.'),
      findsOneWidget,
    );
  });
}
