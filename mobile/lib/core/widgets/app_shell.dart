import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../theme/app_colors.dart';

class AppShell extends StatelessWidget {
  const AppShell({super.key, required this.child});

  final Widget child;

  static const _tabs = [
    _ShellTab('Dashboard', Icons.dashboard_outlined, '/dashboard'),
    _ShellTab('Alerts', Icons.warning_amber_outlined, '/alerts'),
    _ShellTab('Assets', Icons.inventory_2_outlined, '/assets'),
    _ShellTab('Sensors', Icons.sensors_outlined, '/sensors'),
    _ShellTab('Reports', Icons.assessment_outlined, '/reports'),
    _ShellTab('Profile', Icons.person_outline, '/profile'),
  ];

  @override
  Widget build(BuildContext context) {
    final location = GoRouterState.of(context).uri.toString();
    final selectedIndex = _tabs.indexWhere(
      (tab) => location.startsWith(tab.path),
    );

    return Scaffold(
      body: child,
      bottomNavigationBar: NavigationBar(
        selectedIndex: selectedIndex < 0 ? 0 : selectedIndex,
        backgroundColor: AppColors.surface,
        indicatorColor: AppColors.secondarySoft,
        onDestinationSelected: (index) => context.go(_tabs[index].path),
        destinations: [
          for (final tab in _tabs)
            NavigationDestination(icon: Icon(tab.icon), label: tab.label),
        ],
      ),
    );
  }
}

class _ShellTab {
  const _ShellTab(this.label, this.icon, this.path);

  final String label;
  final IconData icon;
  final String path;
}
