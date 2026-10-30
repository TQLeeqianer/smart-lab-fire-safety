import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:go_router/go_router.dart';

import '../theme/app_colors.dart';
import 'control_deck.dart';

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

  static const _home = _ShellTab('Home', Icons.home_rounded, '/dashboard');
  static const _map = _ShellTab('Map', Icons.map_outlined, '/digital-twin');
  static const _alerts = _ShellTab(
    'Alerts',
    Icons.notifications_none_rounded,
    '/alerts',
  );
  static const _more = _ShellTab(
    'More',
    Icons.grid_view_rounded,
    '/operations',
  );

  /// Pages reached from More keep More lit in the dock.
  static const _morePaths = [
    '/operations',
    '/current-alert',
    '/roll-call',
    '/hot-work',
    '/shift-handover',
    '/fire-safety',
    '/room-risk',
    '/assets',
    '/roster',
    '/sensors',
    '/reports',
    '/profile',
  ];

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
    final left = [
      if (_can('dashboard.view')) _home,
      if (_can('dashboard.view')) _map,
    ];
    final right = [if (_can('alert.view')) _alerts, _more];
    final location = GoRouterState.of(context).uri.toString();
    final selected = _morePaths.any(location.startsWith)
        ? _more
        : [
            ...left,
            ...right,
          ].where((tab) => location.startsWith(tab.path)).firstOrNull;

    Widget item(_ShellTab tab) => Flexible(
      // The open item gets room for its name; the rest only need an icon.
      flex: identical(tab, selected) ? 3 : 1,
      child: AppDockItem(
        key: Key('dock-${tab.label}'),
        label: tab.label,
        icon: tab.icon,
        selected: identical(tab, selected),
        onTap: () => context.go(tab.path),
      ),
    );

    return Scaffold(
      extendBody: true,
      body: widget.child,
      bottomNavigationBar: SafeArea(
        top: false,
        minimum: const EdgeInsets.only(bottom: 12),
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 18, 16, 0),
          child: Container(
            height: 72,
            padding: const EdgeInsets.symmetric(horizontal: 8),
            decoration: BoxDecoration(
              color: AppColors.current.brightness == Brightness.dark
                  ? const Color(0xFF1C1C1F)
                  : DeckColors.ink,
              borderRadius: BorderRadius.circular(36),
              border: AppColors.current.brightness == Brightness.dark
                  ? Border.all(color: const Color(0xFF38383C))
                  : null,
              boxShadow: const [
                BoxShadow(
                  color: Color(0x40000000),
                  blurRadius: 30,
                  offset: Offset(0, 14),
                ),
              ],
            ),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceAround,
              children: [
                for (final tab in left) item(tab),
                Transform.translate(
                  offset: const Offset(0, -16),
                  child: Semantics(
                    button: true,
                    label: 'Emergency',
                    child: Material(
                      key: const Key('dock-emergency'),
                      color: DeckColors.alarm,
                      shape: CircleBorder(
                        side: BorderSide(color: AppColors.background, width: 6),
                      ),
                      child: InkWell(
                        customBorder: const CircleBorder(),
                        onTap: () => showEmergencySheet(context),
                        child: const SizedBox(
                          width: 62,
                          height: 62,
                          child: Icon(
                            Icons.local_fire_department_rounded,
                            color: Colors.white,
                            size: 28,
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
                for (final tab in right) item(tab),
              ],
            ),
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
  final String path;
}

/// One place in the dock: just the icon, or a pill with its name when it is the open one.
class AppDockItem extends StatelessWidget {
  const AppDockItem({
    super.key,
    required this.label,
    required this.icon,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final IconData icon;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      selected: selected,
      label: label,
      excludeSemantics: true,
      child: Tooltip(
        message: label,
        child: InkWell(
          borderRadius: BorderRadius.circular(24),
          onTap: onTap,
          child: AnimatedContainer(
            duration: const Duration(milliseconds: 250),
            curve: Curves.easeOutCubic,
            height: 48,
            decoration: BoxDecoration(
              color: selected ? DeckColors.dockPill : Colors.transparent,
              borderRadius: BorderRadius.circular(24),
            ),
            // Padding does not animate, so a shrinking item never overflows mid-change.
            padding: EdgeInsets.zero,
            child: Padding(
              padding: EdgeInsets.symmetric(horizontal: selected ? 14 : 8),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(
                    icon,
                    size: 23,
                    color: selected ? Colors.white : DeckColors.dockIdle,
                  ),
                  if (selected) ...[
                    const SizedBox(width: 7),
                    Flexible(
                      child: Text(
                        label,
                        maxLines: 1,
                        overflow: TextOverflow.clip,
                        softWrap: false,
                        style: const TextStyle(
                          color: Colors.white,
                          fontWeight: FontWeight.w700,
                          fontSize: 14,
                        ),
                      ),
                    ),
                  ],
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
