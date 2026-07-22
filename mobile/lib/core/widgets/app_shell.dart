import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:go_router/go_router.dart';

import '../theme/app_colors.dart';

class AppShell extends StatefulWidget {
  const AppShell({super.key, required this.child, this.roleName});

  final Widget child;
  final String? roleName;

  @override
  State<AppShell> createState() => _AppShellState();
}

class _AppShellState extends State<AppShell> {
  String? _roleName;

  static const _baseTabs = [
    _ShellTab('Dashboard', Icons.dashboard_outlined, '/dashboard'),
    _ShellTab('Alerts', Icons.warning_amber_outlined, '/alerts'),
    _ShellTab('Reports', Icons.assessment_outlined, '/reports'),
    _ShellTab('Profile', Icons.person_outline, '/profile'),
  ];

  static const _managementTabs = [
    _ShellTab('Assets', Icons.inventory_2_outlined, '/assets'),
    _ShellTab('Sensors', Icons.sensors_outlined, '/sensors'),
    _ShellTab('Roster', Icons.calendar_month_outlined, '/roster'),
  ];

  @override
  void initState() {
    super.initState();
    _roleName = widget.roleName;
    if (_roleName == null) _loadRole();
  }

  Future<void> _loadRole() async {
    final role = await const FlutterSecureStorage().read(key: 'auth_role_name');
    if (mounted) setState(() => _roleName = role);
  }

  @override
  Widget build(BuildContext context) {
    final tabs = _roleName == 'System Administrator'
        ? [..._baseTabs.take(2), ..._managementTabs, ..._baseTabs.skip(2)]
        : _baseTabs;
    final location = GoRouterState.of(context).uri.toString();
    final selectedIndex = tabs.indexWhere(
      (tab) => location.startsWith(tab.path),
    );

    return Scaffold(
      body: widget.child,
      bottomNavigationBar: NavigationBar(
        selectedIndex: selectedIndex < 0 ? 0 : selectedIndex,
        backgroundColor: AppColors.surface,
        indicatorColor: AppColors.secondarySoft,
        onDestinationSelected: (index) => context.go(tabs[index].path),
        destinations: [
          for (final tab in tabs)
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
