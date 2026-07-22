import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/widgets/admin_access_gate.dart';

void main() {
  testWidgets('blocks management content for duty personnel', (tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: AdminAccessGate(
          roleName: 'Duty Personnel',
          child: Text('Asset management'),
        ),
      ),
    );

    expect(find.text('Access restricted'), findsOneWidget);
    expect(find.text('Asset management'), findsNothing);
  });
}
