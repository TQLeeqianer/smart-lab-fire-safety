import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/status_badge.dart';
import '../../../mock/mock_data.dart';
import '../../dashboard/models/sensor_reading.dart';
import '../services/report_service.dart';

class ReportsScreen extends StatefulWidget {
  const ReportsScreen({super.key, this.reportService});

  final ReportService? reportService;
  @override
  State<ReportsScreen> createState() => _ReportsScreenState();
}

class _ReportsScreenState extends State<ReportsScreen> {
  int _tab = 0;
  int? _nodeId;
  late ReportSummary _summary;
  late List<SensorReading> _readings;
  late final ReportService _reportService;

  @override
  void initState() {
    super.initState();
    _summary = ReportSummary(
      totalAlerts: mockAlerts.length,
      openAlerts: mockAlerts.where((alert) => alert.isOpen).length,
      mostFrequentAlertType: mockAlerts.first.alertType,
      assetsAtRisk: mockAssets
          .where((asset) => asset.assetStatus == 'High Risk')
          .length,
    );
    _reportService = widget.reportService ?? LaravelReportService();
    _loadSummary();
    _readings = List.of(mockSensorReadings);
    _loadReadings();
  }

  Future<void> _loadSummary() async {
    try {
      final summary = await _reportService.fetchSummary();
      if (mounted) setState(() => _summary = summary);
    } on ReportException {
      // Mock data remains visible while the API is unavailable.
    }
  }

  Future<void> _loadReadings() async {
    final requestedNodeId = _nodeId;
    try {
      final readings = await _reportService.fetchReadings(
        nodeId: requestedNodeId,
      );
      if (mounted && _nodeId == requestedNodeId) {
        setState(() => _readings = readings);
      }
    } on ReportException {
      // Mock data remains visible while the API is unavailable.
      if (mounted && _nodeId == requestedNodeId) {
        setState(() {
          _readings = requestedNodeId == null
              ? List.of(mockSensorReadings)
              : mockSensorReadings
                    .where((reading) => reading.nodeId == requestedNodeId)
                    .toList();
        });
      }
    }
  }

  void _selectNode(int? nodeId) {
    setState(() {
      _nodeId = nodeId;
      _readings = nodeId == null
          ? List.of(mockSensorReadings)
          : mockSensorReadings
                .where((reading) => reading.nodeId == nodeId)
                .toList();
    });
    _loadReadings();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('SafeLab Monitor')),
    body: ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Text('Reports', style: Theme.of(context).textTheme.headlineMedium),
        const SizedBox(height: 16),
        SegmentedButton<int>(
          segments: const [
            ButtonSegment(value: 0, label: Text('Logs')),
            ButtonSegment(value: 1, label: Text('Analytics')),
          ],
          selected: {_tab},
          onSelectionChanged: (value) => setState(() => _tab = value.first),
        ),
        const SizedBox(height: 20),
        if (_tab == 0) _logs(context) else _analytics(context),
      ],
    ),
  );

  Widget _logs(BuildContext context) {
    final readings = _readings;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          'Historical Data Logs',
          style: Theme.of(context).textTheme.titleLarge,
        ),
        const SizedBox(height: 12),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: Row(
            children: [
              ChoiceChip(
                label: const Text('All nodes'),
                selected: _nodeId == null,
                onSelected: (_) => _selectNode(null),
              ),
              const SizedBox(width: 8),
              for (final node in mockSensorNodes)
                Padding(
                  padding: const EdgeInsets.only(right: 8),
                  child: ChoiceChip(
                    label: Text(node.nodeCode),
                    selected: _nodeId == node.id,
                    onSelected: (_) => _selectNode(node.id),
                  ),
                ),
            ],
          ),
        ),
        const SizedBox(height: 16),
        ...readings.map(
          (reading) => Card(
            child: ListTile(
              leading: const Icon(
                Icons.sensors_outlined,
                color: AppColors.secondary,
              ),
              title: Text(
                '${reading.temperature.toStringAsFixed(1)} C   |   ${reading.humidity.toStringAsFixed(1)}%',
              ),
              subtitle: Text(
                'Smoke ${reading.smokeLevel} ppm - ${DateFormat('d MMM, HH:mm').format(reading.recordedAt)}',
              ),
              trailing: StatusBadge(
                label: reading.flameDetected ? 'Flame' : 'Normal',
                severity: reading.flameDetected
                    ? StatusSeverity.danger
                    : StatusSeverity.success,
              ),
            ),
          ),
        ),
      ],
    );
  }

  Widget _analytics(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          'Analytics Summary',
          style: Theme.of(context).textTheme.titleLarge,
        ),
        const SizedBox(height: 12),
        Row(
          children: [
            Expanded(
              child: _metric(
                context,
                'Total alerts',
                '${_summary.totalAlerts}',
                Icons.warning_amber_outlined,
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: _metric(
                context,
                'Assets at risk',
                '${_summary.assetsAtRisk}',
                Icons.inventory_2_outlined,
              ),
            ),
          ],
        ),
        const SizedBox(height: 16),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Most recent alert',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                const SizedBox(height: 8),
                Text(_summary.mostFrequentAlertType ?? 'No alerts recorded'),
                const SizedBox(height: 16),
                Text(
                  'Sensor reading trend',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                const SizedBox(height: 10),
                SizedBox(
                  height: 72,
                  child: CustomPaint(painter: _TrendPainter()),
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 20),
        SizedBox(
          height: 56,
          width: double.infinity,
          child: FilledButton.icon(
            onPressed: () => _export(context, ReportExportFormat.pdf),
            icon: const Icon(Icons.picture_as_pdf_outlined),
            label: const Text('Export PDF'),
          ),
        ),
        const SizedBox(height: 12),
        SizedBox(
          height: 56,
          width: double.infinity,
          child: OutlinedButton.icon(
            onPressed: () => _export(context, ReportExportFormat.excel),
            icon: const Icon(Icons.table_chart_outlined),
            label: const Text('Export Excel'),
          ),
        ),
      ],
    );
  }

  Widget _metric(
    BuildContext context,
    String label,
    String value,
    IconData icon,
  ) => Card(
    child: Padding(
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, color: AppColors.primary),
          const SizedBox(height: 12),
          Text(value, style: Theme.of(context).textTheme.headlineMedium),
          Text(label, style: Theme.of(context).textTheme.labelMedium),
        ],
      ),
    ),
  );
  Future<void> _export(BuildContext context, ReportExportFormat format) async {
    try {
      final path = await _reportService.downloadExport(format);
      if (!context.mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('${format.name.toUpperCase()} saved to $path')),
      );
    } on ReportException catch (error) {
      if (!context.mounted) return;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(error.message)));
    }
  }
}

class _TrendPainter extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()
      ..color = AppColors.primary
      ..strokeWidth = 3
      ..style = PaintingStyle.stroke;
    final path = Path()
      ..moveTo(0, size.height * .75)
      ..lineTo(size.width * .25, size.height * .55)
      ..lineTo(size.width * .5, size.height * .65)
      ..lineTo(size.width * .75, size.height * .25)
      ..lineTo(size.width, size.height * .4);
    canvas.drawPath(path, paint);
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}
