import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:go_router/go_router.dart';

import '../theme/app_colors.dart';

class AppShell extends StatefulWidget {
  const AppShell({
    super.key,
    required this.child,
    this.roleName,
    this.permissions,
  });

  final Widget child;
  final String? roleName;
  final Set<String>? permissions;

  @override
  State<AppShell> createState() => _AppShellState();
}

class _AppShellState extends State<AppShell> {
  String? _roleName;
  Set<String>? _permissions;

  static const _baseTabs = [
    _ShellTab('Dashboard', Icons.dashboard_outlined, '/dashboard'),
    _ShellTab('Alerts', Icons.warning_amber_outlined, '/alerts'),
    _ShellTab('Reports', Icons.assessment_outlined, '/reports'),
    _ShellTab('Profile', Icons.person_outline, '/profile'),
  ];

  static const _operationsTab = _ShellTab(
    'More',
    Icons.apps_outlined,
    '/operations',
  );

  @override
  void initState() {
    super.initState();
    _roleName = widget.roleName;
    _permissions = widget.permissions;
    if (_roleName == null || _permissions == null) _loadAccess();
  }

  Future<void> _loadAccess() async {
    const storage = FlutterSecureStorage();
    final role = await storage.read(key: 'auth_role_name');
    final encoded = await storage.read(key: 'auth_permissions');
    final permissions = encoded == null
        ? null
        : (jsonDecode(encoded) as List<dynamic>).cast<String>().toSet();
    if (mounted) {
      setState(() {
        _roleName = role;
        _permissions = permissions;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final tabs = [
      if (_can('dashboard.view')) _baseTabs[0],
      if (_can('alert.view')) _baseTabs[1],
      _operationsTab,
      if (_can('report.export')) _baseTabs[2],
      _baseTabs[3],
    ];
    final location = GoRouterState.of(context).uri.toString();
    final selectedIndex = tabs.indexWhere(
      (tab) => tab.path != null && location.startsWith(tab.path!),
    );
    final operationsSelected =
        location.startsWith('/operations') ||
        [
          '/current-alert',
          '/roll-call',
          '/hot-work',
          '/shift-handover',
          '/fire-safety',
          '/room-risk',
          '/digital-twin',
          '/assets',
          '/roster',
        ].any(location.startsWith) ||
        location.startsWith('/sensors');

    return Scaffold(
      body: widget.child,
      bottomNavigationBar: DecoratedBox(
        decoration: BoxDecoration(
          color: AppColors.surface,
          border: Border(
            top: BorderSide(
              color: AppColors.outlineVariant.withValues(alpha: 0.45),
            ),
          ),
          borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
        ),
        child: ClipRRect(
          borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
          child: NavigationBar(
            selectedIndex: operationsSelected
                ? tabs.indexOf(_operationsTab)
                : (selectedIndex < 0 ? 0 : selectedIndex),
            onDestinationSelected: (index) {
              final tab = tabs[index];
              context.go(tab.path!);
            },
            destinations: [
              for (final tab in tabs)
                NavigationDestination(icon: Icon(tab.icon), label: tab.label),
            ],
          ),
        ),
      ),
    );
  }

  bool _can(String permission) {
    if (_roleName == 'Super Administrator') return true;
    return _permissions?.contains(permission) ?? true;
  }
}

class _ShellTab {
  const _ShellTab(this.label, this.icon, this.path);

  final String label;
  final IconData icon;
  final String? path;
}
