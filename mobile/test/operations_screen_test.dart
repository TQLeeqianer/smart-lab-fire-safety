import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/auth/session_controller.dart';
import 'package:mobile/core/notifications/safety_notification_service.dart';
import 'package:mobile/core/routing/app_router.dart';
import 'package:mobile/features/operations/screens/operations_screen.dart';

void main() {
  testWidgets(
    'shows an Apple-style grouped operations list and filters by permission',
    (tester) async {
      await tester.binding.setSurfaceSize(const Size(390, 844));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      final router = GoRouter(
        initialLocation: '/operations',
        routes: [
          GoRoute(
            path: '/operations',
            builder: (_, state) => const OperationsScreen(
              permissions: {'dashboard.view', 'alert.view'},
            ),
          ),
        ],
      );

      await tester.pumpWidget(MaterialApp.router(routerConfig: router));
      await tester.pumpAndSettle();

      expect(find.text('Operations'), findsOneWidget);
      expect(find.text('RESPONSE'), findsOneWidget);
      expect(find.text('RESOURCES'), findsOneWidget);
      expect(find.text('WORKFORCE'), findsOneWidget);
      expect(find.text('Incident workspace'), findsOneWidget);
      expect(find.text('Assets'), findsOneWidget);
      expect(find.text('Digital Twin'), findsOneWidget);
      expect(find.text('Duty roster'), findsOneWidget);
      expect(find.text('Sensor nodes'), findsNothing);
      expect(find.text('Safety Drills'), findsNothing);
      expect(find.textContaining('Builder'), findsNothing);
      expect(find.byType(BottomSheet), findsNothing);
    },
  );

  testWidgets('shows sensor management only with sensor permission', (
    tester,
  ) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: OperationsScreen(
          permissions: {'dashboard.view', 'alert.view', 'sensor.manage'},
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Sensor nodes'), findsOneWidget);
  });

  testWidgets('hides assigned safety drills for drill.view only', (
    tester,
  ) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: OperationsScreen(permissions: {'drill.view'}),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Safety Drills'), findsNothing);
  });

  testWidgets('shows assigned safety drills for drill.respond', (
    tester,
  ) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: OperationsScreen(permissions: {'drill.respond'}),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Safety Drills'), findsOneWidget);
    expect(find.textContaining('Builder'), findsNothing);
  });

  testWidgets('opens an authenticated permitted safety drill notification', (
    tester,
  ) async {
    FlutterSecureStorage.setMockInitialValues({
      'auth_permissions': '["drill.respond"]',
    });
    final session = SessionController(_MemorySessionStore('token'));
    await session.initialize();
    final notifications = SafetyNotificationService();
    final router = createAppRouter(
      session,
      initialLocation: '/operations',
      notificationService: notifications,
    );

    await tester.pumpWidget(MaterialApp.router(routerConfig: router));
    await tester.pump();
    notifications.recordOpenedData({'type': 'safety_drill', 'drill_id': '42'});
    await tester.pump(const Duration(milliseconds: 200));

    expect(
      router.routerDelegate.currentConfiguration.uri.path,
      '/operations/drills/42',
    );
    expect(notifications.pendingDrillId, isNull);
  });

  testWidgets('does not open a safety drill notification without permission', (
    tester,
  ) async {
    FlutterSecureStorage.setMockInitialValues({'auth_permissions': '[]'});
    final session = SessionController(_MemorySessionStore('token'));
    await session.initialize();
    final notifications = SafetyNotificationService();
    final router = createAppRouter(
      session,
      initialLocation: '/operations',
      notificationService: notifications,
    );

    await tester.pumpWidget(MaterialApp.router(routerConfig: router));
    await tester.pump();
    notifications.recordOpenedData({
      'type': 'safety_drill',
      'drill_id': 42,
    });
    await tester.pump(const Duration(milliseconds: 200));

    expect(router.routerDelegate.currentConfiguration.uri.path, '/operations');
    expect(notifications.pendingDrillId, 42);
  });
}

class _MemorySessionStore implements SessionStore {
  _MemorySessionStore(this.token);
  String? token;

  @override
  Future<void> clear() async => token = null;

  @override
  Future<String?> readToken() async => token;
}
