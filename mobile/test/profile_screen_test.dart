import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/profile/screens/profile_screen.dart';

void main() {
  testWidgets('shows the current administrator profile', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: ProfileScreen()));
    expect(find.text('System Administrator'), findsWidgets);
    expect(find.text('admin@safelab.test'), findsOneWidget);
  });
}
