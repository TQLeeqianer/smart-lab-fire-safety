import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_colors.dart';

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
    return Scaffold(
      appBar: AppBar(title: const Text('Operations')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 108),
        children: [
          Text(
            'Safety tools',
            style: Theme.of(
              context,
            ).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: 4),
          Text(
            'Open a workspace to review or complete an operational task.',
            style: Theme.of(
              context,
            ).textTheme.bodyMedium?.copyWith(color: AppColors.textMuted),
          ),
          const SizedBox(height: 24),
          if (_can('alert.view'))
            const _OperationsGroup(
              title: 'RESPONSE',
              items: [
                _OperationItem(
                  label: 'Incident workspace',
                  description: 'Coordinate an active safety response',
                  icon: Icons.hub_outlined,
                  path: '/incident-workspace',
                ),
              ],
            ),
          if (_can('drill.view') || _can('drill.respond'))
            const _OperationsGroup(
              title: 'TRAINING',
              items: [
                _OperationItem(
                  label: 'Safety Drills',
                  description: 'Review assigned drills and response tasks',
                  icon: Icons.assignment_turned_in_outlined,
                  path: '/operations/drills',
                ),
              ],
            ),
          if (_can('sensor.manage'))
            const _OperationsGroup(
              title: 'MONITORING',
              items: [
                _OperationItem(
                  label: 'Sensor nodes',
                  description: 'Review node health and configuration',
                  icon: Icons.sensors_outlined,
                  path: '/sensors',
                ),
              ],
            ),
          if (_can('dashboard.view')) ...[
            const _OperationsGroup(
              title: 'RESOURCES',
              items: [
                _OperationItem(
                  label: 'Digital Twin',
                  description: 'View live lab zones, sensors, and assets',
                  icon: Icons.map_outlined,
                  path: '/digital-twin',
                ),
                _OperationItem(
                  label: 'Assets',
                  description: 'View protected equipment and materials',
                  icon: Icons.inventory_2_outlined,
                  path: '/assets',
                ),
              ],
            ),
            const _OperationsGroup(
              title: 'WORKFORCE',
              items: [
                _OperationItem(
                  label: 'Duty roster',
                  description: 'Clock in, hand over, and review today\'s shift',
                  icon: Icons.calendar_month_outlined,
                  path: '/roster',
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

class _OperationsGroup extends StatelessWidget {
  const _OperationsGroup({required this.title, required this.items});

  final String title;
  final List<_OperationItem> items;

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
          Container(
            decoration: BoxDecoration(
              color: AppColors.surface,
              borderRadius: BorderRadius.circular(8),
              border: Border.all(color: AppColors.outlineVariant),
            ),
            child: Column(
              children: [
                for (var index = 0; index < items.length; index++) ...[
                  ListTile(
                    minTileHeight: 68,
                    leading: Icon(items[index].icon, color: AppColors.primary),
                    title: Text(items[index].label),
                    subtitle: Text(items[index].description),
                    trailing: const Icon(Icons.chevron_right),
                    onTap: () => context.go(items[index].path),
                  ),
                  if (index != items.length - 1)
                    const Divider(height: 1, indent: 56),
                ],
              ],
            ),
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
