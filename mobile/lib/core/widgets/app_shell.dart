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
    _ShellTab('Incident workspace', Icons.hub_outlined, '/incident-workspace'),
    _ShellTab('Assets', Icons.inventory_2_outlined, '/assets'),
    _ShellTab('Sensors', Icons.sensors_outlined, '/sensors'),
    _ShellTab('Roster', Icons.calendar_month_outlined, '/roster'),
  ];

  static const _adminTab = _ShellTab(
    'Admin',
    Icons.admin_panel_settings_outlined,
    null,
  );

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
        ? [..._baseTabs.take(2), _adminTab, ..._baseTabs.skip(2)]
        : _baseTabs;
    final location = GoRouterState.of(context).uri.toString();
    final selectedIndex = tabs.indexWhere(
      (tab) => tab.path != null && location.startsWith(tab.path!),
    );

    return Scaffold(
      body: widget.child,
      bottomNavigationBar: NavigationBar(
        selectedIndex: selectedIndex < 0 ? 0 : selectedIndex,
        backgroundColor: AppColors.surface,
        indicatorColor: AppColors.secondarySoft,
        onDestinationSelected: (index) {
          final tab = tabs[index];
          if (tab.path == null) {
            _showManagementMenu(context);
            return;
          }
          context.go(tab.path!);
        },
        destinations: [
          for (final tab in tabs)
            NavigationDestination(icon: Icon(tab.icon), label: tab.label),
        ],
      ),
    );
  }

  void _showManagementMenu(BuildContext context) {
    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (sheetContext) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Administration',
                style: Theme.of(context).textTheme.titleLarge,
              ),
              const SizedBox(height: 8),
              for (final tab in _managementTabs)
                ListTile(
                  leading: Icon(tab.icon),
                  title: Text(tab.label),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () {
                    Navigator.of(sheetContext).pop();
                    context.go(tab.path!);
                  },
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class _ShellTab {
  const _ShellTab(this.label, this.icon, this.path);

  final String label;
  final IconData icon;
  final String? path;
}
