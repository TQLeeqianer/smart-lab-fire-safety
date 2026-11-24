import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/ios_components.dart';
import '../../../core/widgets/status_badge.dart';
import '../models/sensor_node.dart';
import '../services/sensor_node_service.dart';
import 'threshold_configuration_screen.dart';

/// Online and Offline come from the node's heartbeat (health status), not from its
/// Active/Inactive setting: an Active node whose board is unplugged is Offline.
/// A removed (Inactive) node is shown as Inactive and not counted as either.
String sensorConnection(SensorNode node) {
  if (node.nodeStatus == 'Inactive') return 'Inactive';
  return switch (node.healthStatus) {
    'Online' => 'Online',
    'Offline' => 'Offline',
    _ => 'No data',
  };
}

class SensorManagementScreen extends StatefulWidget {
  const SensorManagementScreen({super.key, this.sensorNodeService});

  final SensorNodeService? sensorNodeService;

  @override
  State<SensorManagementScreen> createState() => _SensorManagementScreenState();
}

class _SensorManagementScreenState extends State<SensorManagementScreen> {
  final _searchController = TextEditingController();
  late List<SensorNode> _nodes;
  late final SensorNodeService _sensorNodeService;
  bool _isLoading = false;
  String? _loadError;

  @override
  void initState() {
    super.initState();
    _nodes = const [];
    _sensorNodeService = widget.sensorNodeService ?? LaravelSensorNodeService();
    _searchController.addListener(() => setState(() {}));
    _loadNodes();
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  List<SensorNode> get _visibleNodes {
    final query = _searchController.text.trim().toLowerCase();
    if (query.isEmpty) return _nodes;
    return _nodes.where((node) {
      return node.nodeCode.toLowerCase().contains(query) ||
          node.location.toLowerCase().contains(query) ||
          node.nodeStatus.toLowerCase().contains(query);
    }).toList();
  }

  Future<void> _loadNodes() async {
    setState(() {
      _isLoading = true;
      _loadError = null;
    });
    try {
      final nodes = await _sensorNodeService.fetchNodes();
      if (mounted) setState(() => _nodes = nodes);
    } on SensorNodeException catch (error) {
      if (mounted) setState(() => _loadError = error.message);
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('SafeLab Monitor')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(20, 24, 20, 104),
        children: [
          Text(
            'All sensors',
            style: Theme.of(context).textTheme.headlineMedium,
          ),
          const SizedBox(height: 6),
          Text(
            'Check each sensor, change its alarm levels and see its reading history.',
            style: Theme.of(
              context,
            ).textTheme.bodyLarge?.copyWith(color: AppColors.textMuted),
          ),
          const SizedBox(height: 28),
          GridView.count(
            crossAxisCount: 2,
            childAspectRatio: 1.35,
            crossAxisSpacing: 14,
            mainAxisSpacing: 14,
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            children: [
              _SensorMetric(
                'SENSORS',
                '${_nodes.length}',
                Icons.sensors_outlined,
              ),
              _SensorMetric(
                'ONLINE',
                '${_nodes.where((node) => sensorConnection(node) == 'Online').length}',
                Icons.verified_outlined,
                blue: true,
              ),
              _SensorMetric(
                'OFFLINE',
                '${_nodes.where((node) => sensorConnection(node) == 'Offline').length}',
                Icons.error_outline,
                danger: true,
              ),
              _SensorMetric(
                'WARNING',
                '${_nodes.where((node) => node.nodeStatus == 'Warning').length}',
                Icons.battery_alert_outlined,
              ),
            ],
          ),
          const SizedBox(height: 32),
          Text('Sensors', style: Theme.of(context).textTheme.headlineSmall),
          const SizedBox(height: 16),
          TextField(
            key: const Key('sensor-search'),
            controller: _searchController,
            decoration: const InputDecoration(
              hintText: 'Search by sensor name or room...',
              prefixIcon: Icon(Icons.search),
            ),
          ),
          const SizedBox(height: 18),
          if (_isLoading) const LinearProgressIndicator(),
          if (_loadError != null) ...[
            const SizedBox(height: 12),
            TextButton.icon(
              onPressed: _loadNodes,
              icon: const Icon(Icons.refresh),
              label: Text(_loadError!),
            ),
          ],
          if (_visibleNodes.isEmpty)
            const _EmptySensors()
          else
            ..._visibleNodes.map(
              (node) => Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: _SensorCard(
                  node: node,
                  onTap: () => _openThresholds(node),
                  onHistory: () => context.push('/sensors/${node.id}/history'),
                ),
              ),
            ),
        ],
      ),
    );
  }

  void _openThresholds(SensorNode node) {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => ThresholdConfigurationScreen(
          node: node,
          onSave: (updatedNode) async {
            final saved = await _sensorNodeService.update(updatedNode);
            if (mounted) {
              setState(() {
                final index = _nodes.indexWhere((item) => item.id == saved.id);
                _nodes[index] = saved;
              });
            }
            return saved;
          },
        ),
      ),
    );
  }
}

class _SensorCard extends StatelessWidget {
  const _SensorCard({
    required this.node,
    required this.onTap,
    required this.onHistory,
  });

  final SensorNode node;
  final VoidCallback onTap;
  final VoidCallback onHistory;

  @override
  Widget build(BuildContext context) {
    final latestReading = node.latestReading;
    final connection = sensorConnection(node);
    final severity = switch (connection) {
      'Online' => StatusSeverity.success,
      'Offline' => StatusSeverity.danger,
      'No data' => StatusSeverity.warning,
      _ => StatusSeverity.neutral,
    };

    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            children: [
              Row(
                children: [
                  IosIconTile(
                    icon: Icons.sensors_outlined,
                    color: AppColors.primary,
                    size: 44,
                  ),
                  const SizedBox(width: 14),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          node.nodeCode,
                          style: Theme.of(context).textTheme.titleLarge
                              ?.copyWith(fontWeight: FontWeight.w700),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          node.location,
                          style: Theme.of(context).textTheme.bodyMedium,
                        ),
                      ],
                    ),
                  ),
                  StatusBadge(label: connection, severity: severity),
                ],
              ),
              const SizedBox(height: 14),
              const Divider(height: 1),
              const SizedBox(height: 12),
              Row(
                children: [
                  Expanded(
                    child: _ReadingItem(
                      icon: Icons.thermostat,
                      label: latestReading == null
                          ? 'No reading'
                          : '${latestReading.temperature.toStringAsFixed(1)} C',
                    ),
                  ),
                  Expanded(
                    child: _ReadingItem(
                      icon: Icons.cloud_outlined,
                      label: latestReading == null
                          ? 'No reading'
                          : '${latestReading.smokeLevel} ppm',
                    ),
                  ),
                  IconButton(
                    key: Key('sensor-history-${node.id}'),
                    tooltip: 'Reading history',
                    onPressed: onHistory,
                    icon: const Icon(Icons.show_chart),
                  ),
                  IconButton(
                    tooltip: 'Change alarm levels',
                    onPressed: onTap,
                    icon: const Icon(Icons.tune),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              Align(
                alignment: Alignment.centerLeft,
                child: Text(
                  'Temperature alarm at: ${node.temperatureThreshold.toStringAsFixed(0)} C',
                  style: Theme.of(
                    context,
                  ).textTheme.labelMedium?.copyWith(color: AppColors.textMuted),
                ),
              ),
              if (latestReading != null) ...[
                const SizedBox(height: 4),
                Align(
                  alignment: Alignment.centerLeft,
                  child: Text(
                    'Updated ${DateFormat('d MMM, HH:mm').format(latestReading.recordedAt)}',
                    style: Theme.of(context).textTheme.labelSmall?.copyWith(
                      color: AppColors.textMuted,
                    ),
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

class _ReadingItem extends StatelessWidget {
  const _ReadingItem({required this.icon, required this.label});

  final IconData icon;
  final String label;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Icon(icon, size: 18, color: AppColors.secondary),
        const SizedBox(width: 6),
        Expanded(child: Text(label, overflow: TextOverflow.ellipsis)),
      ],
    );
  }
}

class _EmptySensors extends StatelessWidget {
  const _EmptySensors();

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 48),
      child: Column(
        children: [
          Icon(
            Icons.sensors_off_outlined,
            size: 44,
            color: AppColors.secondary,
          ),
          const SizedBox(height: 12),
          Text(
            'No matching sensor nodes found.',
            style: Theme.of(context).textTheme.titleMedium,
          ),
        ],
      ),
    );
  }
}

class _SensorMetric extends StatelessWidget {
  const _SensorMetric(
    this.label,
    this.value,
    this.icon, {
    this.danger = false,
    this.blue = false,
  });

  final String label;
  final String value;
  final IconData icon;
  final bool danger;
  final bool blue;

  @override
  Widget build(BuildContext context) {
    final color = danger
        ? AppColors.danger
        : blue
        ? AppColors.primary
        : AppColors.text;
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(18),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Row(
              children: [
                Icon(icon, color: color, size: 20),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    label,
                    style: Theme.of(context).textTheme.labelMedium,
                  ),
                ),
              ],
            ),
            Text(
              value,
              style: Theme.of(context).textTheme.displaySmall?.copyWith(
                color: color,
                fontWeight: FontWeight.w700,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
