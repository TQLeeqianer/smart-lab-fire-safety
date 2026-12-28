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

    for (final label in ['Home', 'Map', 'Alerts', 'More']) {
      expect(find.byKey(Key('dock-$label')), findsOneWidget);
    }
    expect(find.byKey(const Key('dock-emergency')), findsOneWidget);
    expect(_selected(tester), 'Alerts');
    final alertsMark = tester.getRect(find.byKey(const Key('dock-indicator')));
    await tester.tap(find.byKey(const Key('dock-More')));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 60));

    // The grey mark is on its way from Alerts to More, not jumping there.
    final midway = tester.getRect(find.byKey(const Key('dock-indicator')));
    expect(midway.left, greaterThan(alertsMark.left));
    await tester.pumpAndSettle();
    final moreMark = tester.getRect(find.byKey(const Key('dock-indicator')));
    expect(midway.left, lessThan(moreMark.left));
    expect(
      moreMark.center.dx,
      closeTo(tester.getCenter(find.byKey(const Key('dock-More'))).dx, 1),
    );

    expect(find.text('Operations destination'), findsOneWidget);
    expect(_selected(tester), 'More');
  });

  testWidgets('the red dock button offers the call, the alert and a way out', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final router = GoRouter(
      initialLocation: '/alerts',
      routes: [
        ShellRoute(
          builder: (context, state, child) => AppShell(
            roleName: 'Duty Officer',
            permissions: const {'dashboard.view', 'alert.view'},
            child: child,
          ),
          routes: [
            GoRoute(
              path: '/alerts',
              builder: (_, state) => const Scaffold(body: Text('Alerts')),
            ),
            GoRoute(
              path: '/digital-twin',
              builder: (_, state) =>
                  const Scaffold(body: Text('Room map destination')),
            ),
          ],
        ),
      ],
    );

    await tester.pumpWidget(MaterialApp.router(routerConfig: router));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('dock-emergency')));
    await tester.pumpAndSettle();

    expect(find.text('Call 999'), findsOneWidget);
    expect(find.text('Current alert'), findsOneWidget);
    await tester.tap(find.byKey(const Key('emergency-way-out')));
    await tester.pumpAndSettle();

    expect(find.text('Room map destination'), findsOneWidget);
  });

  const lecturer = {
    'admin.access',
    'dashboard.view',
    'alert.view',
    'alert.acknowledge',
    'drill.view',
    'drill.respond',
    'safety.respond',
  };

  for (final (route, tab) in [
    ('/dashboard', 'Home'),
    ('/roll-call', 'Roll call'),
    ('/alerts', 'Alerts'),
    ('/current-alert', 'Alerts'),
    ('/profile', 'Profile'),
    ('/roster', 'Home'),
    ('/operations/drills', 'Home'),
    ('/digital-twin', 'Home'),
  ]) {
    testWidgets('a lecturer has a short dock, with $tab lit on $route', (
      tester,
    ) async {
      final router = GoRouter(
        initialLocation: route,
        routes: [
          GoRoute(
            path: route,
            builder: (context, state) => const AppShell(
              roleName: 'Lecturer',
              permissions: lecturer,
              child: Scaffold(body: Text('Page')),
            ),
          ),
        ],
      );
      await tester.pumpWidget(MaterialApp.router(routerConfig: router));
      await tester.pumpAndSettle();

      for (final label in ['Home', 'Roll call', 'Alerts', 'Profile']) {
        expect(find.byKey(Key('dock-$label')), findsOneWidget);
      }
      expect(find.byKey(const Key('dock-emergency')), findsOneWidget);
      expect(find.byKey(const Key('dock-Map')), findsNothing);
      expect(find.byKey(const Key('dock-More')), findsNothing);
      expect(_selected(tester), tab);
    });
  }

  for (final route in [
    '/assets',
    '/operations',
    '/roster',
    '/current-alert',
    '/roll-call',
    '/fire-safety',
    '/sensors',
    '/reports',
    '/profile',
  ]) {
    testWidgets('keeps More selected on $route', (tester) async {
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

      expect(_selected(tester), 'More');
    });
  }
}

/// The name of the dock item that is lit.
String? _selected(WidgetTester tester) => tester
    .widgetList<AppDockItem>(find.byType(AppDockItem))
    .where((item) => item.selected)
    .firstOrNull
    ?.label;
