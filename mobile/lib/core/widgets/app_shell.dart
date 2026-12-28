import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:go_router/go_router.dart';

import '../auth/session_controller.dart';
import '../theme/app_colors.dart';
import '../theme/page_motion.dart';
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

  static const _rollCall = _ShellTab(
    'Roll call',
    Icons.how_to_reg_outlined,
    '/roll-call',
  );
  static const _profile = _ShellTab(
    'Profile',
    Icons.person_outline_rounded,
    '/profile',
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
    // Known before the first frame, so a lecturer never sees the other dock flash.
    _permissions = widget.permissions ?? appSession.permissions;
    if (_roleName == null || widget.permissions == null) _loadAccess();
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
    final lecturer =
        _roleName != 'Super Administrator' && isLecturerAccess(_permissions);
    final left = lecturer
        ? const [_home, _rollCall]
        : [
            if (_can('dashboard.view')) _home,
            if (_can('dashboard.view')) _map,
          ];
    final right = lecturer
        ? const [_alerts, _profile]
        : [if (_can('alert.view')) _alerts, _more];
    final location = GoRouterState.of(context).uri.toString();
    final selected = lecturer
        ? _lecturerTab(location)
        : _morePaths.any(location.startsWith)
        ? _more
        : [
            ...left,
            ...right,
          ].where((tab) => location.startsWith(tab.path)).firstOrNull;

    final tabs = [...left, ...right];
    final selectedIndex = selected == null ? -1 : tabs.indexOf(selected);
    final dark = AppColors.current.brightness == Brightness.dark;
    final still = MediaQuery.maybeDisableAnimationsOf(context) ?? false;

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
              // No blur behind the dock: a near-solid glass colour is cheaper on phones.
              color: AppColors.surfaceSolid.withValues(alpha: 0.9),
              borderRadius: BorderRadius.circular(36),
              border: Border.all(
                color: AppColors.glassEdge,
                width: 1,
              ),
              boxShadow: [
                BoxShadow(
                  color: dark
                      ? const Color(0x80000000)
                      : const Color(0x24000000),
                  blurRadius: 32,
                  offset: const Offset(0, 12),
                ),
              ],
            ),
            // The grey mark slides from the old item to the new one, and the
            // items make room for the open one's name as it goes.
            child: TweenAnimationBuilder<double>(
              key: ValueKey(selectedIndex < 0),
              tween: Tween(
                end: selectedIndex < 0 ? 0 : selectedIndex.toDouble(),
              ),
              duration: still ? Duration.zero : indicatorSlideDuration,
              curve: indicatorSlideCurve,
              builder: (context, position, _) => _DockLayout(
                tabs: tabs,
                leftCount: left.length,
                position: selectedIndex < 0 ? null : position,
                selectedIndex: selectedIndex,
                // The open item sits on a light pill, like the web sidebar.
                pillColor: AppColors.primary,
                onTap: (tab) => context.go(tab.path),
              ),
            ),
          ),
        ),
      ),
    );
  }

  /// A lecturer has no More: the roster, drills and the map open from Home.
  _ShellTab _lecturerTab(String location) {
    if (location.startsWith('/current-alert')) return _alerts;
    return const [
          _rollCall,
          _alerts,
          _profile,
        ].where((tab) => location.startsWith(tab.path)).firstOrNull ??
        _home;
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

/// Places the dock items and the red button, and draws the sliding mark.
///
/// [position] is the open item's index while it animates (2.4 is between the
/// third and fourth items). Each item is one share wide, the open one three,
/// so the open item has room for its name.
class _DockLayout extends StatelessWidget {
  const _DockLayout({
    required this.tabs,
    required this.leftCount,
    required this.position,
    required this.selectedIndex,
    required this.pillColor,
    required this.onTap,
  });

  final List<_ShellTab> tabs;
  final int leftCount;
  final double? position;
  final int selectedIndex;
  final Color pillColor;
  final ValueChanged<_ShellTab> onTap;

  static const _emergencySlot = 76.0;
  static const _emergencySize = 62.0;
  static const _pillHeight = 48.0;
  static const _pillInset = 3.0;

  double _weight(int index, double? at) {
    if (at == null) return 1;
    return 1 + 2 * (1 - (at - index).abs()).clamp(0.0, 1.0);
  }

  /// Where each item sits when the open item is at [at].
  _DockSlots _slots(double width, double? at) {
    final weights = [for (var i = 0; i < tabs.length; i++) _weight(i, at)];
    final shares = weights.fold<double>(0, (sum, w) => sum + w);
    final unit = shares == 0 ? 0.0 : (width - _emergencySlot) / shares;
    final lefts = <double>[];
    final widths = <double>[];
    var emergencyLeft = 0.0;
    var x = 0.0;
    for (var i = 0; i < tabs.length; i++) {
      if (i == leftCount) {
        emergencyLeft = x;
        x += _emergencySlot;
      }
      lefts.add(x);
      widths.add(weights[i] * unit);
      x += widths[i];
    }
    if (leftCount >= tabs.length) emergencyLeft = x;
    return _DockSlots(weights, lefts, widths, emergencyLeft);
  }

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        final width = constraints.maxWidth;
        final slots = _slots(width, position);
        final weights = slots.weights;
        final lefts = slots.lefts;
        final widths = slots.widths;
        final emergencyLeft = slots.emergencyLeft;

        Widget? pill;
        final at = position;
        if (at != null && tabs.isNotEmpty) {
          final from = at.floor().clamp(0, tabs.length - 1);
          final to = (from + 1).clamp(0, tabs.length - 1);
          final t = (at - from).clamp(0.0, 1.0);
          // Slide between where the mark rests on each item, so it moves
          // one way only while the items around it change size.
          final start = _slots(width, from.toDouble());
          final end = _slots(width, to.toDouble());
          final left =
              start.lefts[from] + (end.lefts[to] - start.lefts[from]) * t;
          final pillWidth =
              start.widths[from] + (end.widths[to] - start.widths[from]) * t;
          pill = Positioned(
            left: left + _pillInset,
            width: (pillWidth - _pillInset * 2).clamp(0.0, double.infinity),
            top: (constraints.maxHeight - _pillHeight) / 2,
            height: _pillHeight,
            child: IgnorePointer(
              child: DecoratedBox(
                key: const Key('dock-indicator'),
                decoration: BoxDecoration(
                  color: pillColor,
                  borderRadius: BorderRadius.circular(_pillHeight / 2),
                ),
              ),
            ),
          );
        }

        return Stack(
          clipBehavior: Clip.none,
          children: [
            ?pill,
            for (var i = 0; i < tabs.length; i++)
              Positioned(
                left: lefts[i],
                width: widths[i],
                top: 0,
                bottom: 0,
                child: Center(
                  child: AppDockItem(
                    key: Key('dock-${tabs[i].label}'),
                    label: tabs[i].label,
                    icon: tabs[i].icon,
                    selected: i == selectedIndex,
                    reveal: ((weights[i] - 1) / 2).clamp(0.0, 1.0),
                    onTap: () => onTap(tabs[i]),
                  ),
                ),
              ),
            Positioned(
              left: emergencyLeft + (_emergencySlot - _emergencySize) / 2,
              top: (constraints.maxHeight - _emergencySize) / 2 - 16,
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
                      width: _emergencySize,
                      height: _emergencySize,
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
          ],
        );
      },
    );
  }
}

class _DockSlots {
  const _DockSlots(this.weights, this.lefts, this.widths, this.emergencyLeft);

  final List<double> weights;
  final List<double> lefts;
  final List<double> widths;
  final double emergencyLeft;
}

/// One place in the dock: just the icon, or the icon and its name when it is
/// the open one. The grey mark behind it is drawn by the dock so it can slide.
class AppDockItem extends StatelessWidget {
  const AppDockItem({
    super.key,
    required this.label,
    required this.icon,
    required this.selected,
    required this.onTap,
    this.reveal,
  });

  final String label;
  final IconData icon;
  final bool selected;
  final VoidCallback onTap;

  /// How much of the name shows, 0 to 1, while the dock animates.
  /// Left out, the name shows only on the open item.
  final double? reveal;

  @override
  Widget build(BuildContext context) {
    final shown = reveal ?? (selected ? 1.0 : 0.0);
    final colour = Color.lerp(AppColors.textMuted, AppColors.onPrimary, shown)!;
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
          child: SizedBox(
            height: 48,
            child: Padding(
              // A closed item is only its icon: on a 360 wide phone its share of
              // the dock is 39, too little for the open item's side space.
              padding: EdgeInsets.symmetric(horizontal: 2 + 8 * shown),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(icon, size: 23, color: colour),
                  if (shown > 0.02) ...[
                    SizedBox(width: 7 * shown),
                    Flexible(
                      child: Opacity(
                        opacity: shown,
                        child: Text(
                          label,
                          maxLines: 1,
                          overflow: TextOverflow.clip,
                          softWrap: false,
                          // The dock has a fixed height and width.
                          textScaler: TextScaler.noScaling,
                          style: TextStyle(
                            color: colour,
                            fontWeight: FontWeight.w600,
                            fontSize: 14,
                          ),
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
