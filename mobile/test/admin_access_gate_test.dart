import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/widgets/admin_access_gate.dart';

void main() {
  testWidgets('blocks management content for duty personnel', (tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: AdminAccessGate(
          roleName: 'Duty Personnel',
          permissions: {},
          child: Text('Asset management'),
        ),
      ),
    );

    expect(find.text('Access restricted'), findsOneWidget);
    expect(find.text('Asset management'), findsNothing);
  });

  testWidgets(
    'blocks a restricted administrator without the required permission',
    (tester) async {
      await tester.pumpWidget(
        const MaterialApp(
          home: AdminAccessGate(
            roleName: 'System Administrator',
            permissions: {'dashboard.view'},
            requiredPermission: 'sensor.manage',
            child: Text('Sensor management'),
          ),
        ),
      );

      expect(find.text('Access restricted'), findsOneWidget);
      expect(find.text('Sensor management'), findsNothing);
    },
  );

  testWidgets('allows access when the permission profile grants it', (
    tester,
  ) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: AdminAccessGate(
          roleName: 'System Administrator',
          permissions: {'sensor.manage'},
          requiredPermission: 'sensor.manage',
          child: Text('Sensor management'),
        ),
      ),
    );

    expect(find.text('Sensor management'), findsOneWidget);
    expect(find.text('Access restricted'), findsNothing);
  });
}
