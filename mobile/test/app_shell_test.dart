import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/widgets/app_shell.dart';

void main() {
  testWidgets('keeps operations navigation compact on a narrow screen', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    final router = GoRouter(
      initialLocation: '/alerts',
      routes: [
        ShellRoute(
          builder: (context, state, child) => AppShell(
            roleName: 'System Administrator',
            permissions: const {
              'dashboard.view',
              'alert.view',
              'report.export',
              'sensor.manage',
            },
            child: child,
          ),
          routes: [
            GoRoute(
              path: '/alerts',
              builder: (_, state) =>
                  const Scaffold(body: Text('Alert content')),
            ),
            GoRoute(
              path: '/operations',
              builder: (_, state) =>
                  const Scaffold(body: Text('Operations destination')),
            ),
          ],
        ),
      ],
    );

    await tester.pumpWidget(MaterialApp.router(routerConfig: router));
    await tester.pumpAndSettle();

    expect(find.byType(NavigationDestination), findsNWidgets(5));
    expect(find.text('More'), findsOneWidget);
    await tester.tap(find.text('More'));
    await tester.pumpAndSettle();

    expect(find.text('Operations destination'), findsOneWidget);
  });

  for (final route in [
    '/assets',
    '/operations',
    '/roster',
    '/current-alert',
    '/roll-call',
    '/fire-safety',
    '/sensors',
  ]) {
    testWidgets('keeps Operations selected on $route', (tester) async {
      final router = GoRouter(
        initialLocation: route,
        routes: [
          GoRoute(
            path: route,
            builder: (context, state) => const AppShell(
              roleName: 'System Administrator',
              permissions: {
                'dashboard.view',
                'alert.view',
                'report.export',
                'sensor.manage',
              },
              child: Scaffold(body: Text('Operation content')),
            ),
          ),
        ],
      );

      await tester.pumpWidget(MaterialApp.router(routerConfig: router));
      await tester.pumpAndSettle();

      expect(
        tester.widget<NavigationBar>(find.byType(NavigationBar)).selectedIndex,
        2,
      );
    });
  }
}
