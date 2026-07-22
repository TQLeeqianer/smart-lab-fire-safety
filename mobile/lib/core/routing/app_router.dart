import 'package:go_router/go_router.dart';

import '../../features/auth/screens/login_screen.dart';
import '../../features/alerts/screens/active_fire_alert_screen.dart';
import '../../features/alerts/screens/alerts_list_screen.dart';
import '../../features/assets/screens/asset_inventory_screen.dart';
import '../../features/dashboard/screens/dashboard_screen.dart';
import '../../features/sensors/screens/sensor_management_screen.dart';
import '../../features/roster/screens/duty_roster_screen.dart';
import '../../features/reports/screens/reports_screen.dart';
import '../../features/profile/screens/profile_screen.dart';
import '../../features/incidents/screens/incident_response_workspace_screen.dart';
import '../widgets/app_shell.dart';
import '../widgets/admin_access_gate.dart';

final appRouter = GoRouter(
  initialLocation: '/login',
  routes: [
    GoRoute(path: '/login', builder: (context, state) => const LoginScreen()),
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
          path: '/assets',
          builder: (context, state) =>
              const AdminAccessGate(child: AssetInventoryScreen()),
        ),
        GoRoute(
          path: '/sensors',
          builder: (context, state) =>
              const AdminAccessGate(child: SensorManagementScreen()),
        ),
        GoRoute(
          path: '/roster',
          builder: (context, state) =>
              const AdminAccessGate(child: DutyRosterScreen()),
        ),
        GoRoute(
          path: '/incident-workspace',
          builder: (context, state) =>
              const AdminAccessGate(child: IncidentResponseWorkspaceScreen()),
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
