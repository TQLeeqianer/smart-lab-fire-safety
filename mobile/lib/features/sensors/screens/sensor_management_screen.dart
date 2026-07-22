import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/status_badge.dart';
import '../../../mock/mock_data.dart';
import '../models/sensor_node.dart';
import '../services/sensor_node_service.dart';
import 'threshold_configuration_screen.dart';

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
    _nodes = List.of(mockSensorNodes);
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
        padding: const EdgeInsets.fromLTRB(16, 18, 16, 32),
        children: [
          Text(
            'Sensor Management',
            style: Theme.of(context).textTheme.headlineMedium,
          ),
          const SizedBox(height: 6),
          Text(
            'Review sensor node status and configure safety thresholds.',
            style: Theme.of(
              context,
            ).textTheme.bodyLarge?.copyWith(color: AppColors.textMuted),
          ),
          const SizedBox(height: 20),
          TextField(
            key: const Key('sensor-search'),
            controller: _searchController,
            decoration: const InputDecoration(
              hintText: 'Search sensors by node or location...',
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
  const _SensorCard({required this.node, required this.onTap});

  final SensorNode node;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final latestReading = mockSensorReadings
        .where((reading) => reading.nodeId == node.id)
        .firstOrNull;
    final severity = switch (node.nodeStatus) {
      'Active' => StatusSeverity.success,
      'Warning' => StatusSeverity.warning,
      _ => StatusSeverity.danger,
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
                  Container(
                    width: 48,
                    height: 48,
                    decoration: BoxDecoration(
                      color: AppColors.secondarySoft,
                      borderRadius: BorderRadius.circular(8),
                    ),
                    child: const Icon(
                      Icons.sensors_outlined,
                      color: AppColors.secondary,
                    ),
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
                  StatusBadge(label: node.nodeStatus, severity: severity),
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
                    tooltip: 'Configure thresholds',
                    onPressed: onTap,
                    icon: const Icon(Icons.tune),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              Align(
                alignment: Alignment.centerLeft,
                child: Text(
                  'Temp threshold: ${node.temperatureThreshold.toStringAsFixed(0)} C',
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
          const Icon(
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
