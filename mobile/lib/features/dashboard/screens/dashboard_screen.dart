import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/ios_components.dart';
import '../../../core/widgets/status_badge.dart';
import '../models/sensor_reading.dart';
import '../services/monitoring_service.dart';

class DashboardScreen extends StatefulWidget {
  const DashboardScreen({super.key, this.monitoringService});
  final MonitoringService? monitoringService;
  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  SensorReading? _latestReading;
  bool _hasWarning = false;
  int _openAlerts = 0;
  List _nodes = const [];
  bool _isLoading = true;
  String? _loadError;
  late final MonitoringService _monitoringService;
  Timer? _refreshTimer;
  bool _isRefreshing = false;

  @override
  void initState() {
    super.initState();
    _monitoringService = widget.monitoringService ?? LaravelMonitoringService();
    _loadDashboard();
    _refreshTimer = Timer.periodic(
      const Duration(seconds: 15),
      (_) => _loadDashboard(showLoading: false),
    );
  }

  Future<void> _loadDashboard({bool showLoading = true}) async {
    if (_isRefreshing) return;
    _isRefreshing = true;
    try {
      final dashboard = await _monitoringService.fetchDashboard();
      if (!mounted) return;
      setState(() {
        final readings = [...dashboard.latestReadings]
          ..sort((a, b) => b.recordedAt.compareTo(a.recordedAt));
        _latestReading = readings.firstOrNull;
        _hasWarning = dashboard.openAlerts > 0;
        _openAlerts = dashboard.openAlerts;
        _nodes = dashboard.nodes;
        _isLoading = false;
      });
    } on DioException catch (_) {
      if (mounted) {
        setState(() {
          _loadError = 'Unable to load live dashboard data.';
          _isLoading = false;
        });
      }
    } finally {
      _isRefreshing = false;
    }
  }

  @override
  void dispose() {
    _refreshTimer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (_isLoading) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }
    if (_loadError != null) {
      return Scaffold(
        appBar: AppBar(title: const Text('SafeLab Monitor')),
        body: Center(
          child: FilledButton.icon(
            onPressed: _loadDashboard,
            icon: const Icon(Icons.refresh),
            label: const Text('Retry live dashboard'),
          ),
        ),
      );
    }
    final reading = _latestReading;
    if (reading == null) {
      return Scaffold(
        appBar: AppBar(title: const Text('SafeLab Monitor')),
        body: const Center(child: Text('No live sensor readings available.')),
      );
    }
    return Scaffold(
      appBar: AppBar(
        title: const Text('SafeLab Monitor'),
        leading: IconButton(
          tooltip: 'Notifications',
          onPressed: () => context.go('/alerts'),
          icon: const Icon(Icons.notifications_none_rounded),
        ),
        actions: [
          Padding(
            padding: EdgeInsets.only(right: 16),
            child: IconButton(
              tooltip: 'Open profile',
              onPressed: () => context.go('/profile'),
              style: IconButton.styleFrom(
                backgroundColor: AppColors.secondarySoft,
                foregroundColor: AppColors.primary,
              ),
              icon: const Icon(Icons.person_outline),
            ),
          ),
        ],
      ),
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: _loadDashboard,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
            children: [
              _SystemStatusBanner(hasWarning: _hasWarning),
              const SizedBox(height: 16),
              _SafetySummary(activeAlerts: _openAlerts, nodes: _nodes),
              const SizedBox(height: 16),
              _RecentSensorActivity(reading: reading),
              const SizedBox(height: 16),
              _SensorNodeList(nodes: _nodes),
            ],
          ),
        ),
      ),
    );
  }
}

class _SystemStatusBanner extends StatelessWidget {
  const _SystemStatusBanner({required this.hasWarning});

  final bool hasWarning;

  @override
  Widget build(BuildContext context) {
    final color = hasWarning ? AppColors.warning : AppColors.success;
    final textTheme = Theme.of(context).textTheme;
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(18),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                IosIconTile(
                  icon: hasWarning
                      ? Icons.warning_amber_rounded
                      : Icons.verified_user_outlined,
                  color: color,
                  size: 44,
                ),
                const Spacer(),
                StatusBadge(
                  label: hasWarning ? 'Action required' : 'Monitoring active',
                  severity: hasWarning
                      ? StatusSeverity.warning
                      : StatusSeverity.success,
                ),
              ],
            ),
            const SizedBox(height: 16),
            Text(
              'SYSTEM STATUS',
              style: textTheme.labelSmall?.copyWith(
                color: AppColors.textMuted,
                fontWeight: FontWeight.w600,
                letterSpacing: 0.6,
              ),
            ),
            const SizedBox(height: 4),
            Text(
              hasWarning
                  ? 'Safety Attention Required'
                  : 'Global System Integrity',
              style: textTheme.headlineSmall?.copyWith(
                color: AppColors.text,
                fontSize: 26,
                fontWeight: FontWeight.w700,
                letterSpacing: -0.4,
              ),
            ),
            const SizedBox(height: 6),
            Text(
              hasWarning
                  ? 'One or more active alerts need a response.'
                  : 'All sensor nodes are operational. Continuous monitoring is active.',
              style: textTheme.bodyLarge?.copyWith(
                color: AppColors.textMuted,
                fontSize: 15,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _SafetySummary extends StatelessWidget {
  const _SafetySummary({required this.activeAlerts, required this.nodes});

  final int activeAlerts;
  final List nodes;

  @override
  Widget build(BuildContext context) {
    final online = nodes.where((node) => node.healthStatus == 'Online').length;
    return Row(
      children: [
        Expanded(
          child: _SummaryCell(
            label: 'Active alerts',
            value: '$activeAlerts',
            icon: Icons.notifications_active_outlined,
            color: activeAlerts > 0 ? AppColors.danger : AppColors.success,
          ),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: _SummaryCell(
            label: 'Node health',
            value: '$online/${nodes.length}',
            icon: Icons.sensors_outlined,
            color: online == nodes.length
                ? AppColors.success
                : AppColors.warning,
          ),
        ),
      ],
    );
  }
}

class _SummaryCell extends StatelessWidget {
  const _SummaryCell({
    required this.label,
    required this.value,
    required this.icon,
    required this.color,
  });
  final String label;
  final String value;
  final IconData icon;
  final Color color;
  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          IosIconTile(icon: icon, color: color, size: 34),
          const SizedBox(height: 14),
          Text(
            value,
            style: Theme.of(context).textTheme.headlineMedium?.copyWith(
              color: AppColors.text,
              fontSize: 30,
              fontWeight: FontWeight.w700,
              letterSpacing: -0.5,
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
          ),
          Text(
            label,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: Theme.of(context).textTheme.bodyMedium?.copyWith(
              color: AppColors.textMuted,
              fontSize: 15,
            ),
          ),
        ],
      ),
    ),
  );
}

class _RecentSensorActivity extends StatelessWidget {
  const _RecentSensorActivity({required this.reading});
  final SensorReading reading;
  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      const IosSectionHeader('Recent sensor activity'),
      IosGroupedCard(
        children: [
          _ReadingRow(
            icon: Icons.thermostat,
            color: AppColors.warning,
            label: 'Temperature',
            value: '${reading.temperature.toStringAsFixed(1)} C',
          ),
          _ReadingRow(
            icon: Icons.water_drop_outlined,
            color: AppColors.live,
            label: 'Humidity',
            value: '${reading.humidity.toStringAsFixed(0)}%',
          ),
          _ReadingRow(
            icon: Icons.air,
            color: AppColors.secondary,
            label: 'Smoke level',
            value: '${reading.smokeLevel}',
          ),
          _ReadingRow(
            icon: Icons.local_fire_department_outlined,
            color: reading.flameDetected ? AppColors.danger : AppColors.success,
            label: 'Flame',
            value: reading.flameDetected ? 'Detected' : 'Clear',
          ),
        ],
      ),
    ],
  );
}

class _ReadingRow extends StatelessWidget {
  const _ReadingRow({
    required this.icon,
    required this.color,
    required this.label,
    required this.value,
  });
  final IconData icon;
  final Color color;
  final String label;
  final String value;
  @override
  Widget build(BuildContext context) => IosRow(
    icon: icon,
    iconColor: color,
    title: label,
    trailing: Text(
      value,
      style: TextStyle(
        color: AppColors.textMuted,
        fontSize: 17,
        fontFeatures: const [FontFeature.tabularFigures()],
      ),
    ),
  );
}

class _SensorNodeList extends StatelessWidget {
  const _SensorNodeList({required this.nodes});
  final List nodes;
  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const IosSectionHeader('Sensor Nodes'),
        IosGroupedCard(
          children: [
            for (final node in nodes)
              IosRow(
                icon: Icons.sensors_outlined,
                iconColor: AppColors.primary,
                title: node.nodeCode,
                subtitle: node.location,
                trailing: StatusBadge(
                  label:
                      '${node.healthStatus ?? 'Unknown'} · ${node.nodeStatus}',
                  severity: (node.healthStatus ?? node.nodeStatus) == 'Online'
                      ? StatusSeverity.success
                      : ((node.healthStatus ?? node.nodeStatus) == 'Offline'
                            ? StatusSeverity.danger
                            : StatusSeverity.warning),
                ),
              ),
          ],
        ),
      ],
    );
  }
}
