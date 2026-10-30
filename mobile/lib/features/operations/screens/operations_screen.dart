import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/control_deck.dart';

class OperationsScreen extends StatefulWidget {
  const OperationsScreen({super.key, this.permissions});

  final Set<String>? permissions;

  @override
  State<OperationsScreen> createState() => _OperationsScreenState();
}

class _OperationsScreenState extends State<OperationsScreen> {
  Set<String>? _permissions;

  @override
  void initState() {
    super.initState();
    _permissions = widget.permissions;
    if (_permissions == null) _loadPermissions();
  }

  Future<void> _loadPermissions() async {
    final value = await const FlutterSecureStorage().read(
      key: 'auth_permissions',
    );
    if (!mounted) return;
    setState(() {
      _permissions = value == null
          ? <String>{}
          : (jsonDecode(value) as List<dynamic>).cast<String>().toSet();
    });
  }

  bool _can(String permission) =>
      widget.permissions == null && _permissions == null ||
      (_permissions?.contains(permission) ?? false);

  @override
  Widget build(BuildContext context) {
    // Same groups, names and permissions as the web sidebar.
    final response = [
      if (_can('alert.view'))
        const _OperationItem(
          label: 'Current alert',
          description: 'What is happening now and what to do',
          icon: Icons.notification_important_outlined,
          path: '/current-alert',
          span: 2,
          tone: _Tone.ink,
        ),
      if (_can('alert.view'))
        const _OperationItem(
          label: 'Roll call',
          description: 'Who is safe at the assembly point',
          icon: Icons.how_to_reg_outlined,
          path: '/roll-call',
          tone: _Tone.ink,
        ),
      if (_can('dashboard.view'))
        const _OperationItem(
          label: 'Duty roster',
          description: 'Clock in and see today\'s shift',
          icon: Icons.calendar_month_outlined,
          path: '/roster',
        ),
      if (_can('drill.respond'))
        const _OperationItem(
          label: 'Drills',
          description: 'Practice runs you are part of',
          icon: Icons.assignment_turned_in_outlined,
          path: '/operations/drills',
        ),
      if (_can('alert.view'))
        const _OperationItem(
          label: 'Hot work permits',
          description: 'Welding or cutting going on today',
          icon: Icons.local_fire_department_outlined,
          path: '/hot-work',
        ),
      if (_can('alert.view'))
        const _OperationItem(
          label: 'Shift handover',
          description: 'Notes from the last shift',
          icon: Icons.assignment_outlined,
          path: '/shift-handover',
        ),
      if (_can('asset.manage'))
        const _OperationItem(
          label: 'Fire safety checks',
          description: 'Monthly look at extinguishers and blankets',
          icon: Icons.fact_check_outlined,
          path: '/fire-safety',
          span: 2,
          tone: _Tone.indigo,
        ),
    ];
    final places = [
      if (_can('dashboard.view'))
        const _OperationItem(
          label: 'Buildings & rooms',
          description: 'Room map with sensors and equipment',
          icon: Icons.view_in_ar_outlined,
          path: '/digital-twin',
        ),
      if (_can('dashboard.view'))
        const _OperationItem(
          label: 'All equipment',
          description: 'What is in each room',
          icon: Icons.inventory_2_outlined,
          path: '/assets',
        ),
      if (_can('sensor.manage'))
        const _OperationItem(
          label: 'All sensors',
          description: 'Sensor status, alarm levels and reading history',
          icon: Icons.sensors_outlined,
          path: '/sensors',
        ),
      if (_can('asset.manage'))
        const _OperationItem(
          label: 'Room risk',
          description: 'Which rooms need attention first',
          icon: Icons.speed_outlined,
          path: '/room-risk',
        ),
    ];

    final you = [
      if (_can('report.export'))
        const _OperationItem(
          label: 'Reports',
          description: 'Export alerts and sensor health',
          icon: Icons.assessment_outlined,
          path: '/reports',
        ),
      const _OperationItem(
        label: 'Profile',
        description: 'Your details and sign out',
        icon: Icons.person_outline,
        path: '/profile',
      ),
    ];

    return Scaffold(
      body: SafeArea(
        bottom: false,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(18, 8, 18, 120),
          children: [
            const Padding(
              padding: EdgeInsets.fromLTRB(4, 6, 4, 14),
              child: Text(
                'More',
                style: TextStyle(
                  fontSize: 36,
                  fontWeight: FontWeight.w800,
                  letterSpacing: -1.4,
                ),
              ),
            ),
            if (response.isNotEmpty)
              _OperationsGroup(title: 'RESPONSE', items: response, columns: 3),
            if (places.isNotEmpty)
              _OperationsGroup(title: 'PLACES', items: places, columns: 2),
            _OperationsGroup(title: 'YOU', items: you, columns: 2),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 12),
              child: Text(
                'Setting up buildings, people and notifications is done on the web.',
                style: Theme.of(
                  context,
                ).textTheme.bodySmall?.copyWith(color: AppColors.textMuted),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

enum _Tone { plain, ink, indigo }

/// A group of square tiles, like the iPhone control centre; wide tiles also say what they are for.
class _OperationsGroup extends StatelessWidget {
  const _OperationsGroup({
    required this.title,
    required this.items,
    required this.columns,
  });

  final String title;
  final List<_OperationItem> items;
  final int columns;

  @override
  Widget build(BuildContext context) {
    const gap = 10.0;
    return Padding(
      padding: const EdgeInsets.only(bottom: 22),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.only(left: 4, bottom: 10),
            child: Text(
              title,
              style: Theme.of(context).textTheme.labelSmall?.copyWith(
                color: AppColors.textMuted,
                fontWeight: FontWeight.w700,
                letterSpacing: 0.8,
              ),
            ),
          ),
          LayoutBuilder(
            builder: (context, constraints) {
              final cell =
                  (constraints.maxWidth - gap * (columns - 1)) / columns;
              return Wrap(
                spacing: gap,
                runSpacing: gap,
                children: [
                  for (final item in items)
                    SizedBox(
                      width:
                          cell * item.span.clamp(1, columns) +
                          gap * (item.span.clamp(1, columns) - 1),
                      child: _OperationTile(
                        item: item,
                        wide: item.span > 1 || columns < 3,
                      ),
                    ),
                ],
              );
            },
          ),
        ],
      ),
    );
  }
}

class _OperationTile extends StatelessWidget {
  const _OperationTile({required this.item, required this.wide});

  final _OperationItem item;
  final bool wide;

  @override
  Widget build(BuildContext context) {
    final (bg, fg) = switch (item.tone) {
      _Tone.ink => (
        AppColors.current.brightness == Brightness.dark
            ? const Color(0xFF2C2C30)
            : DeckColors.ink,
        Colors.white,
      ),
      _Tone.indigo => (DeckColors.indigo, Colors.white),
      _Tone.plain => (AppColors.surface, AppColors.text),
    };
    return DeckTile(
      height: 108,
      color: bg,
      foreground: fg,
      radius: 24,
      padding: const EdgeInsets.all(14),
      onTap: () => context.push(item.path),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Icon(item.icon, size: 24),
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                item.label,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  fontSize: 14,
                  height: 1.15,
                  fontWeight: FontWeight.w700,
                ),
              ),
              if (wide)
                Text(
                  item.description,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontSize: 12,
                    color: item.tone == _Tone.plain
                        ? AppColors.textMuted
                        : fg.withValues(alpha: 0.75),
                  ),
                ),
            ],
          ),
        ],
      ),
    );
  }
}

class _OperationItem {
  const _OperationItem({
    required this.label,
    required this.description,
    required this.icon,
    required this.path,
    this.span = 1,
    this.tone = _Tone.plain,
  });

  final String label;
  final String description;
  final IconData icon;
  final String path;
  final int span;
  final _Tone tone;
}
