import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/widgets/app_shell.dart';

void main() {
  testWidgets('keeps administrator navigation compact on a narrow screen', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    final router = GoRouter(
      initialLocation: '/alerts',
      routes: [
        GoRoute(
          path: '/alerts',
          builder: (context, state) => const AppShell(
            roleName: 'System Administrator',
            child: Scaffold(body: Text('Alert content')),
          ),
        ),
      ],
    );

    await tester.pumpWidget(MaterialApp.router(routerConfig: router));
    await tester.pumpAndSettle();

    expect(find.byType(NavigationDestination), findsNWidgets(5));
    expect(find.text('Admin'), findsOneWidget);
    expect(find.text('Assets'), findsNothing);

    await tester.tap(find.text('Admin'));
    await tester.pumpAndSettle();

    expect(find.text('Assets'), findsOneWidget);
    expect(find.text('Sensors'), findsOneWidget);
    expect(find.text('Roster'), findsOneWidget);
    expect(find.text('Incident workspace'), findsOneWidget);
  });
}
