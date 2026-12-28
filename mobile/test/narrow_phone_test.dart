import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/widgets/app_shell.dart';
import 'package:mobile/features/dashboard/screens/dashboard_screen.dart';
import 'package:mobile/features/dashboard/services/monitoring_service.dart';

/// A real lecturer phone is 360 wide (Huawei Mate 30). The dock and the big
/// status word have to fit it, also with larger system text.
void main() {
  setUpAll(() async {
    final font = File('assets/fonts/Geist-Bold.ttf').readAsBytes();
    await (FontLoader(
      'Geist',
    )..addFont(font.then((bytes) => ByteData.view(bytes.buffer)))).load();
  });

  for (final (width, scale) in [(360.0, 1.0), (360.0, 1.3), (320.0, 1.0)]) {
    testWidgets('lecturer Home fits $width wide at text size $scale', (
      tester,
    ) async {
      tester.view.physicalSize = Size(width, 780);
      tester.view.devicePixelRatio = 1;
      tester.platformDispatcher.textScaleFactorTestValue = scale;
      addTearDown(tester.view.reset);
      addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
      const permissions = {'dashboard.view', 'alert.view', 'drill.respond'};
      final router = GoRouter(
        initialLocation: '/dashboard',
        routes: [
          ShellRoute(
            builder: (_, _, child) => AppShell(
              roleName: 'Lecturer',
              permissions: permissions,
              child: child,
            ),
            routes: [
              GoRoute(
                path: '/dashboard',
                builder: (_, _) => DashboardScreen(
                  userName: 'Duty',
                  monitoringService: _Offline(),
                ),
              ),
              for (final path in ['/roll-call', '/alerts', '/profile'])
                GoRoute(path: path, builder: (_, _) => const Scaffold()),
            ],
          ),
        ],
      );
      await tester.pumpWidget(
        MaterialApp.router(
          theme: ThemeData(fontFamily: 'Geist'),
          routerConfig: router,
        ),
      );
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);

      // One line: the word is no taller than its own font size.
      expect(tester.getSize(find.text('Unknown.')).height, lessThan(72 * 1.3));
      expect(
        tester.getRect(find.byType(FittedBox).first).right,
        lessThanOrEqualTo(width),
      );
      for (final label in ['Roll call', 'Alerts', 'Profile', 'Home']) {
        await tester.tap(find.byKey(Key('dock-$label')));
        await tester.pumpAndSettle();
        expect(tester.takeException(), isNull, reason: label);
      }
    });
  }
}

class _Offline implements MonitoringService {
  @override
  Future<DashboardData> fetchDashboard() async => const DashboardData(
    openAlerts: 0,
    nodes: [],
    latestReadings: [],
    role: 'Lecturer',
    managesSensors: false,
  );
}
