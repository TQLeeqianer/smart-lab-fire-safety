import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../features/auth/screens/login_screen.dart';
import '../../features/dashboard/screens/dashboard_screen.dart';
import '../widgets/app_shell.dart';
import '../widgets/placeholder_screen.dart';

final appRouter = GoRouter(
  initialLocation: '/login',
  routes: [
    GoRoute(path: '/login', builder: (context, state) => const LoginScreen()),
    ShellRoute(
      builder: (context, state, child) => AppShell(child: child),
      routes: [
        GoRoute(
          path: '/dashboard',
          builder: (context, state) => const DashboardScreen(),
        ),
        GoRoute(
          path: '/alerts',
          builder: (context, state) => const PlaceholderScreen(
            title: 'Alerts',
            description:
                'Emergency alerts, acknowledgement states, and incident details.',
            icon: Icons.warning_amber_outlined,
          ),
        ),
        GoRoute(
          path: '/assets',
          builder: (context, state) => const PlaceholderScreen(
            title: 'Assets',
            description: 'Asset inventory list and CRUD actions.',
            icon: Icons.inventory_2_outlined,
          ),
        ),
        GoRoute(
          path: '/sensors',
          builder: (context, state) => const PlaceholderScreen(
            title: 'Sensors',
            description: 'Sensor node management and threshold configuration.',
            icon: Icons.sensors_outlined,
          ),
        ),
        GoRoute(
          path: '/roster',
          builder: (context, state) => const PlaceholderScreen(
            title: 'Duty Roster',
            description: 'Shift schedule and duty personnel assignment.',
            icon: Icons.calendar_month_outlined,
          ),
        ),
        GoRoute(
          path: '/reports',
          builder: (context, state) => const PlaceholderScreen(
            title: 'Reports',
            description: 'Historical logs, analytics, and export actions.',
            icon: Icons.assessment_outlined,
          ),
        ),
        GoRoute(
          path: '/profile',
          builder: (context, state) => const PlaceholderScreen(
            title: 'Profile',
            description: 'Current user profile, account status, and logout.',
            icon: Icons.person_outline,
          ),
        ),
      ],
    ),
  ],
);
