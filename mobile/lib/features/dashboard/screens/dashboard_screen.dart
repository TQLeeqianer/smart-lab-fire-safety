import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/ios_components.dart';
import '../../../core/widgets/status_badge.dart';
import '../../response/screens/hot_work_screen.dart';
import '../../response/screens/shift_handover_screen.dart';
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
  int _practiceAlerts = 0;
  int _hotWork = 0;
  List<RollCallStatus> _rollCalls = const [];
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
        _practiceAlerts = dashboard.practiceOpenAlerts;
        _hotWork = dashboard.hotWork;
        _rollCalls = dashboard.rollCalls;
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
              for (final call in _rollCalls) ...[
                _RollCallCard(call: call),
                const SizedBox(height: 16),
              ],
              _SystemStatusBanner(hasWarning: _hasWarning),
              const SizedBox(height: 16),
              _SafetySummary(
                activeAlerts: _openAlerts,
                practiceAlerts: _practiceAlerts,
                nodes: _nodes,
              ),
              const SizedBox(height: 16),
              _ResponseLinks(hotWork: _hotWork),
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

/// The big status tile: black "Safe." when all is well, red when alerts need a response.
class _SystemStatusBanner extends StatelessWidget {
  const _SystemStatusBanner({required this.hasWarning});

  final bool hasWarning;

  @override
  Widget build(BuildContext context) {
    final textTheme = Theme.of(context).textTheme;
    final dark = Theme.of(context).brightness == Brightness.dark;
    final background = hasWarning
        ? const Color(0xFFC4000F)
        : (dark ? const Color(0xFF1C1C1F) : const Color(0xFF111111));
    const muted = Color(0xFFD4D4D8);
    return AnimatedContainer(
      duration: const Duration(milliseconds: 350),
      curve: Curves.easeOutCubic,
      padding: const EdgeInsets.fromLTRB(22, 20, 22, 22),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(28),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            padding: const EdgeInsets.fromLTRB(8, 5, 12, 5),
            decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: 0.12),
              borderRadius: BorderRadius.circular(999),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(
                  hasWarning
                      ? Icons.warning_amber_rounded
                      : Icons.verified_user_outlined,
                  size: 16,
                  color: hasWarning ? Colors.white : const Color(0xFF34C759),
                ),
                const SizedBox(width: 6),
                Text(
                  hasWarning ? 'Action required' : 'Monitoring active',
                  style: textTheme.labelMedium?.copyWith(
                    color: Colors.white,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 28),
          Text(
            hasWarning ? 'Alert.' : 'Safe.',
            style: textTheme.displayLarge?.copyWith(
              color: Colors.white,
              fontSize: 76,
              height: 0.9,
              fontWeight: FontWeight.w900,
              letterSpacing: -3.4,
            ),
          ),
          const SizedBox(height: 12),
          Text(
            hasWarning ? 'Safety Attention Required' : 'Global System Integrity',
            style: textTheme.titleLarge?.copyWith(
              color: Colors.white,
              fontWeight: FontWeight.w700,
            ),
          ),
          const SizedBox(height: 4),
          Text(
            hasWarning
                ? 'One or more active alerts need a response.'
                : 'All sensor nodes are operational. Continuous monitoring is active.',
            style: textTheme.bodyMedium?.copyWith(
              color: hasWarning ? const Color(0xFFFFE3E5) : muted,
              fontSize: 15,
            ),
          ),
        ],
      ),
    );
  }
}

class _SafetySummary extends StatelessWidget {
  const _SafetySummary({
    required this.activeAlerts,
    required this.nodes,
    this.practiceAlerts = 0,
  });

  final int activeAlerts;
  final int practiceAlerts;
  final List nodes;

  @override
  Widget build(BuildContext context) {
    final online = nodes.where((node) => node.healthStatus == 'Online').length;
    return Row(
      children: [
        Expanded(
          child: _SummaryCell(
            label: practiceAlerts > 0
                ? 'Active alerts (+$practiceAlerts practice)'
                : 'Active alerts',
            value: '$activeAlerts',
            icon: Icons.notifications_active_outlined,
            color: activeAlerts > 0 ? AppColors.danger : AppColors.success,
          ),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: _SummaryCell(
            label: 'Sensors online',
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

/// While a roll call runs: how many are safe, who needs help and who has not been heard from.
class _RollCallCard extends StatelessWidget {
  const _RollCallCard({required this.call});

  final RollCallStatus call;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final color = call.practice ? AppColors.warning : AppColors.danger;
    return Card(
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(16),
        side: BorderSide(color: color, width: 1.5),
      ),
      child: Padding(
        padding: const EdgeInsets.all(18),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                IosIconTile(
                  icon: Icons.groups_outlined,
                  color: color,
                  size: 40,
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Text(
                    '${call.practice ? 'Practice roll call' : 'Roll call'} at ${call.point}',
                    style: text.titleMedium,
                  ),
                ),
              ],
            ),
            if (call.alertType != null) ...[
              const SizedBox(height: 6),
              Text(
                'Started by ${call.alertType}${call.alertRoom == null ? '' : ' in ${call.alertRoom}'}.',
                style: TextStyle(color: AppColors.textMuted),
              ),
            ],
            const SizedBox(height: 10),
            Text(
              '${call.safe} safe, ${call.needsHelp.length} need help, ${call.missing.length} on duty not heard from.',
              style: text.bodyLarge,
            ),
            if (call.needsHelp.isNotEmpty)
              Text(
                'Need help: ${call.needsHelp.join(', ')}',
                style: TextStyle(color: AppColors.danger),
              ),
            if (call.inside.isNotEmpty)
              Text(
                'Signed in at a lab door, not checked in: ${call.inside.join(', ')}',
                style: TextStyle(color: AppColors.danger),
              ),
            if (call.missing.isNotEmpty)
              Text('Not heard from: ${call.missing.join(', ')}'),
            const SizedBox(height: 12),
            FilledButton.icon(
              onPressed: call.checkInUrl.isEmpty
                  ? null
                  : () => launchUrl(
                      Uri.parse(call.checkInUrl),
                      mode: LaunchMode.externalApplication,
                    ),
              icon: const Icon(Icons.how_to_reg_outlined),
              label: const Text('Say I am safe'),
            ),
          ],
        ),
      ),
    );
  }
}

/// Hot work and the shift handover, the duty officer's other day-to-day records.
class _ResponseLinks extends StatelessWidget {
  const _ResponseLinks({required this.hotWork});

  final int hotWork;

  @override
  Widget build(BuildContext context) {
    return IosGroupedCard(
      children: [
        IosRow(
          icon: Icons.local_fire_department_outlined,
          iconColor: hotWork > 0 ? AppColors.warning : AppColors.secondary,
          title: 'Hot work',
          subtitle: hotWork == 0
              ? 'Nothing going on now'
              : '$hotWork permit${hotWork == 1 ? '' : 's'} need attention',
          trailing: Icon(Icons.chevron_right, color: AppColors.outline),
          onTap: () => Navigator.of(
            context,
          ).push(MaterialPageRoute(builder: (_) => const HotWorkScreen())),
        ),
        IosRow(
          icon: Icons.assignment_outlined,
          iconColor: AppColors.primary,
          title: 'Shift handover',
          subtitle: 'Read the latest sheet and leave notes',
          trailing: Icon(Icons.chevron_right, color: AppColors.outline),
          onTap: () => Navigator.of(context).push(
            MaterialPageRoute(builder: (_) => const ShiftHandoverScreen()),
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
        const IosSectionHeader('Sensors'),
        IosGroupedCard(
          children: [
            for (final node in nodes)
              IosRow(
                icon: Icons.sensors_outlined,
                iconColor: AppColors.primary,
                title: node.nodeCode,
                subtitle: node.location,
                onTap: () => context.push('/sensors/${node.id}/history'),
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
