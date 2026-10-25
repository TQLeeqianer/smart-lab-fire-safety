import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/ios_components.dart';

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
        ),
      if (_can('alert.view'))
        const _OperationItem(
          label: 'Roll call',
          description: 'Who is safe at the assembly point',
          icon: Icons.how_to_reg_outlined,
          path: '/roll-call',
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
        ),
    ];
    final places = [
      if (_can('dashboard.view'))
        const _OperationItem(
          label: 'Buildings & rooms',
          description: 'Room map with sensors and equipment',
          icon: Icons.map_outlined,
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

    return Scaffold(
      appBar: AppBar(title: const Text('More')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 108),
        children: [
          if (response.isNotEmpty)
            _OperationsGroup(title: 'RESPONSE', items: response),
          if (places.isNotEmpty)
            _OperationsGroup(title: 'PLACES', items: places),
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
    );
  }
}

class _OperationsGroup extends StatelessWidget {
  const _OperationsGroup({required this.title, required this.items});

  final String title;
  final List<_OperationItem> items;

  Color get _tone => switch (title) {
    'RESPONSE' => AppColors.danger,
    _ => AppColors.primary,
  };

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 22),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.only(left: 12, bottom: 8),
            child: Text(
              title,
              style: Theme.of(context).textTheme.labelSmall?.copyWith(
                color: AppColors.textMuted,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
          IosGroupedCard(
            children: [
              for (final item in items)
                IosRow(
                  icon: item.icon,
                  iconColor: _tone,
                  title: item.label,
                  subtitle: item.description,
                  onTap: () => context.push(item.path),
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
  });

  final String label;
  final String description;
  final IconData icon;
  final String path;
}
