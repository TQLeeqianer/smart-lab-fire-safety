import 'package:dio/dio.dart';
import 'package:flutter/material.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/metric_card.dart';
import '../../../core/widgets/status_badge.dart';
import '../../../mock/mock_data.dart';
import '../models/sensor_reading.dart';
import '../services/monitoring_service.dart';

class DashboardScreen extends StatefulWidget {
  const DashboardScreen({super.key, this.monitoringService});
  final MonitoringService? monitoringService;
  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  late SensorReading _latestReading;
  late bool _hasWarning;
  late List _nodes;
  late final MonitoringService _monitoringService;

  @override
  void initState() {
    super.initState();
    _latestReading = mockSensorReadings.last;
    _hasWarning = mockAlerts.any((alert) => alert.isOpen);
    _nodes = mockSensorNodes;
    _monitoringService = widget.monitoringService ?? LaravelMonitoringService();
    _loadDashboard();
  }

  Future<void> _loadDashboard() async {
    try {
      final dashboard = await _monitoringService.fetchDashboard();
      if (!mounted || dashboard.latestReadings.isEmpty) return;
      setState(() {
        _latestReading = dashboard.latestReadings.first;
        _hasWarning = dashboard.openAlerts > 0;
        _nodes = dashboard.nodes;
      });
    } on DioException catch (_) {}
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: const Text('SafeLab Monitor'),
      actions: [
        IconButton(
          tooltip: 'Notifications',
          onPressed: () {},
          icon: const Icon(Icons.notifications_outlined),
        ),
      ],
    ),
    body: SafeArea(
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
        children: [
          _SystemStatusBanner(hasWarning: _hasWarning),
          const SizedBox(height: 16),
          GridView.count(
            crossAxisCount: 2,
            childAspectRatio: 0.95,
            mainAxisSpacing: 12,
            crossAxisSpacing: 12,
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            children: [
              MetricCard(
                icon: Icons.thermostat,
                label: 'Temperature',
                value: '${_latestReading.temperature.toStringAsFixed(1)} C',
                status: _hasWarning ? 'High' : 'Normal',
                severity: _hasWarning
                    ? StatusSeverity.warning
                    : StatusSeverity.success,
              ),
              MetricCard(
                icon: Icons.water_drop_outlined,
                label: 'Humidity',
                value: '${_latestReading.humidity.toStringAsFixed(0)}%',
                status: 'Stable',
                severity: StatusSeverity.success,
              ),
              MetricCard(
                icon: Icons.air,
                label: 'Smoke level',
                value: '${_latestReading.smokeLevel}',
                status: _latestReading.smokeLevel > 380 ? 'Elevated' : 'Clear',
                severity: _latestReading.smokeLevel > 380
                    ? StatusSeverity.warning
                    : StatusSeverity.success,
              ),
              MetricCard(
                icon: Icons.local_fire_department_outlined,
                label: 'Flame',
                value: _latestReading.flameDetected ? 'Yes' : 'No',
                status: _latestReading.flameDetected ? 'Detected' : 'Clear',
                severity: _latestReading.flameDetected
                    ? StatusSeverity.danger
                    : StatusSeverity.success,
              ),
            ],
          ),
          const SizedBox(height: 16),
          _TrendCard(),
          const SizedBox(height: 16),
          _QuickActions(),
          const SizedBox(height: 16),
          _SensorNodeList(nodes: _nodes),
        ],
      ),
    ),
  );
}

class _SystemStatusBanner extends StatelessWidget {
  const _SystemStatusBanner({required this.hasWarning});

  final bool hasWarning;

  @override
  Widget build(BuildContext context) {
    final color = hasWarning ? AppColors.warning : AppColors.success;
    final label = hasWarning
        ? 'System Status: Attention Needed'
        : 'System Status: Secure';

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 14),
      decoration: BoxDecoration(
        color: AppColors.surface,
        border: Border.all(color: color),
        borderRadius: BorderRadius.circular(999),
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Container(
            width: 12,
            height: 12,
            decoration: BoxDecoration(color: color, shape: BoxShape.circle),
          ),
          const SizedBox(width: 10),
          Flexible(
            child: Text(
              label,
              textAlign: TextAlign.center,
              style: Theme.of(context).textTheme.titleMedium?.copyWith(
                color: color,
                fontWeight: FontWeight.w800,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _TrendCard extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              '24H Sensor Trend',
              style: Theme.of(context).textTheme.labelLarge?.copyWith(
                color: AppColors.secondary,
                fontWeight: FontWeight.w800,
              ),
            ),
            const SizedBox(height: 18),
            SizedBox(
              height: 150,
              child: CustomPaint(
                painter: _TrendPainter(),
                child: const SizedBox.expand(),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _TrendPainter extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    final gridPaint = Paint()
      ..color = AppColors.outlineVariant.withValues(alpha: 0.45)
      ..strokeWidth = 1;
    final linePaint = Paint()
      ..color = AppColors.primary
      ..strokeWidth = 3
      ..style = PaintingStyle.stroke;

    for (var i = 1; i <= 3; i++) {
      final y = size.height * i / 4;
      canvas.drawLine(Offset(0, y), Offset(size.width, y), gridPaint);
    }

    final path = Path()
      ..moveTo(0, size.height * 0.72)
      ..cubicTo(
        size.width * 0.18,
        size.height * 0.60,
        size.width * 0.26,
        size.height * 0.30,
        size.width * 0.45,
        size.height * 0.42,
      )
      ..cubicTo(
        size.width * 0.62,
        size.height * 0.55,
        size.width * 0.76,
        size.height * 0.24,
        size.width,
        size.height * 0.34,
      );

    canvas.drawPath(path, linePaint);
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

class _QuickActions extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(
              'Quick Actions',
              style: Theme.of(
                context,
              ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
            ),
            const SizedBox(height: 12),
            OutlinedButton.icon(
              onPressed: () {},
              icon: const Icon(Icons.science_outlined),
              label: const Text('Test System'),
            ),
            const SizedBox(height: 10),
            FilledButton.icon(
              onPressed: () {},
              icon: const Icon(Icons.emergency_outlined),
              label: const Text('Emergency Call'),
            ),
          ],
        ),
      ),
    );
  }
}

class _SensorNodeList extends StatelessWidget {
  const _SensorNodeList({required this.nodes});
  final List nodes;
  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Sensor Nodes',
              style: Theme.of(
                context,
              ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
            ),
            const SizedBox(height: 12),
            for (final node in nodes) ...[
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: const Icon(
                  Icons.sensors_outlined,
                  color: AppColors.secondary,
                ),
                title: Text(node.nodeCode),
                subtitle: Text(node.location),
                trailing: StatusBadge(
                  label: node.nodeStatus,
                  severity: node.nodeStatus == 'Active'
                      ? StatusSeverity.success
                      : StatusSeverity.warning,
                ),
              ),
              if (node != nodes.last)
                const Divider(color: AppColors.outlineVariant),
            ],
          ],
        ),
      ),
    );
  }
}
