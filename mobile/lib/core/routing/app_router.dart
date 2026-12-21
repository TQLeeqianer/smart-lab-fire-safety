import 'dart:async';
import 'dart:convert';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:go_router/go_router.dart';

import '../auth/session_controller.dart';

import '../../features/auth/screens/login_screen.dart';
import '../../features/emergency/screens/emergency_alarm_screen.dart';
import '../../features/emergency/services/alarm_watcher.dart';
import '../../features/alerts/screens/active_fire_alert_screen.dart';
import '../../features/alerts/screens/alerts_list_screen.dart';
import '../../features/assets/screens/asset_inventory_screen.dart';
import '../../features/dashboard/screens/dashboard_screen.dart';
import '../../features/digital_twin/screens/digital_twin_screen.dart';
import '../../features/sensors/screens/sensor_management_screen.dart';
import '../../features/roster/screens/duty_roster_screen.dart';
import '../../features/reports/screens/reports_screen.dart';
import '../../features/profile/screens/profile_screen.dart';
import '../../features/incidents/screens/current_alert_screen.dart';
import '../../features/operations/screens/operations_screen.dart';
import '../../features/drills/screens/safety_drills_screen.dart';
import '../../features/drills/screens/safety_drill_detail_screen.dart';
import '../../features/response/screens/hot_work_screen.dart';
import '../../features/response/screens/shift_handover_screen.dart';
import '../../features/safety/screens/fire_safety_screen.dart';
import '../../features/safety/screens/roll_call_screen.dart';
import '../../features/safety/screens/room_risk_screen.dart';
import '../../features/safety/screens/sensor_history_screen.dart';
import '../notifications/safety_notification_service.dart';
import '../widgets/app_shell.dart';
import '../widgets/admin_access_gate.dart';

GoRouter createAppRouter(
  SessionController session, {
  String initialLocation = '/login',
  SafetyNotificationService? notificationService,
  FlutterSecureStorage storage = const FlutterSecureStorage(),
  AlarmWatcher? watcher,
}) {
  late final GoRouter router;

  Future<void> openPendingDrill([int? requestedId]) async {
    final drillId = requestedId ?? notificationService?.pendingDrillId;
    if (drillId == null || !session.initialized || !session.isAuthenticated) {
      return;
    }
    final encoded = await storage.read(key: 'auth_permissions');
    final permissions = encoded == null
        ? <String>{}
        : (jsonDecode(encoded) as List<dynamic>).cast<String>().toSet();
    if (!permissions.contains('drill.view') &&
        !permissions.contains('drill.respond')) {
      return;
    }
    notificationService?.clearPendingDrill(drillId);
    router.go('/operations/drills/$drillId');
  }

  router = GoRouter(
    initialLocation: initialLocation,
    refreshListenable: session,
    redirect: (context, state) {
      if (!session.initialized) return null;
      final atLogin = state.matchedLocation == '/login';
      if (!session.isAuthenticated && !atLogin) return '/login';
      // A student's app is the alarm page: they have no Home or Alerts.
      if (session.answersAlarmOnly &&
          (atLogin || state.matchedLocation == '/dashboard')) {
        return '/alarm';
      }
      if (session.isAuthenticated && atLogin) return '/dashboard';
      return null;
    },
    routes: [
      GoRoute(path: '/login', builder: (context, state) => const LoginScreen()),
      GoRoute(
        path: '/alarm',
        builder: (context, state) => EmergencyAlarmScreen(watcher: watcher),
      ),
      GoRoute(
        path: '/active-alert',
        builder: (context, state) => const ActiveFireAlertScreen(),
      ),
      ShellRoute(
        builder: (context, state, child) => AppShell(child: child),
        routes: [
          GoRoute(
            path: '/dashboard',
            builder: (context, state) => const DashboardScreen(),
          ),
          GoRoute(
            path: '/alerts',
            builder: (context, state) => const AlertsListScreen(),
          ),
          GoRoute(
            path: '/operations',
            builder: (context, state) => const OperationsScreen(),
          ),
          GoRoute(
            path: '/operations/drills',
            builder: (context, state) => const SafetyDrillsScreen(),
          ),
          GoRoute(
            path: '/operations/drills/:id',
            builder: (context, state) => SafetyDrillDetailScreen(
              drillId: int.parse(state.pathParameters['id']!),
            ),
          ),
          GoRoute(
            path: '/assets',
            builder: (context, state) => const AssetInventoryScreen(),
          ),
          GoRoute(
            path: '/digital-twin',
            builder: (context, state) => const DigitalTwinScreen(),
          ),
          GoRoute(
            path: '/sensors',
            builder: (context, state) =>
                const AdminAccessGate(child: SensorManagementScreen()),
          ),
          GoRoute(
            path: '/roster',
            builder: (context, state) => const DutyRosterScreen(),
          ),
          GoRoute(
            path: '/current-alert',
            builder: (context, state) => const CurrentAlertScreen(),
          ),
          // Old links to the incident workspace open the current alert.
          GoRoute(
            path: '/incident-workspace',
            redirect: (context, state) => '/current-alert',
          ),
          GoRoute(
            path: '/roll-call',
            builder: (context, state) => const RollCallScreen(),
          ),
          GoRoute(
            path: '/hot-work',
            builder: (context, state) => const HotWorkScreen(),
          ),
          GoRoute(
            path: '/shift-handover',
            builder: (context, state) => const ShiftHandoverScreen(),
          ),
          GoRoute(
            path: '/fire-safety',
            builder: (context, state) => const FireSafetyScreen(),
          ),
          GoRoute(
            path: '/room-risk',
            builder: (context, state) => const RoomRiskScreen(),
          ),
          GoRoute(
            path: '/sensors/:id/history',
            builder: (context, state) => SensorHistoryScreen(
              nodeId: int.parse(state.pathParameters['id']!),
            ),
          ),
          GoRoute(
            path: '/reports',
            builder: (context, state) => const ReportsScreen(),
          ),
          GoRoute(
            path: '/profile',
            builder: (context, state) => const ProfileScreen(),
          ),
        ],
      ),
    ],
  );

  // The alarm screen comes up by itself when the alarm starts ringing, or when its notification is tapped.
  void openAlarm() {
    if (!session.isAuthenticated) return;
    if (router.routerDelegate.currentConfiguration.uri.path == '/alarm') return;
    router.push('/alarm');
  }

  watcher?.onRing = openAlarm;
  notificationService?.openedAlarm.listen((_) => openAlarm());
  notificationService?.openedDrills.listen(openPendingDrill);
  session.addListener(openPendingDrill);
  scheduleMicrotask(openPendingDrill);
  return router;
}

final appRouter = createAppRouter(
  appSession,
  notificationService: safetyNotificationService,
  watcher: alarmWatcher,
);
