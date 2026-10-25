import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/ios_components.dart';
import '../../../core/widgets/status_badge.dart';
import '../../dashboard/models/sensor_reading.dart';
import '../../sensors/models/sensor_node.dart';
import '../../sensors/services/sensor_node_service.dart';
import '../services/report_service.dart';

class ReportsScreen extends StatefulWidget {
  const ReportsScreen({super.key, this.reportService, this.sensorNodeService});

  final ReportService? reportService;
  final SensorNodeService? sensorNodeService;
  @override
  State<ReportsScreen> createState() => _ReportsScreenState();
}

class _ReportsScreenState extends State<ReportsScreen> {
  int _tab = 0;
  int? _nodeId;
  ReportSummary _summary = const ReportSummary(
    totalAlerts: 0,
    openAlerts: 0,
    mostFrequentAlertType: null,
    assetsAtRisk: 0,
  );
  List<SensorReading> _readings = const [];
  List<SensorNode> _nodes = const [];
  late final ReportService _reportService;
  late final SensorNodeService _sensorNodeService;
  String? _loadError;
  int _readingPage = 1;
  int _readingTotal = 0;
  bool _hasMoreReadings = false;

  @override
  void initState() {
    super.initState();
    _reportService = widget.reportService ?? LaravelReportService();
    _sensorNodeService = widget.sensorNodeService ?? LaravelSensorNodeService();
    _loadSummary();
    _loadReadings();
    _loadNodes();
  }

  Future<void> _loadSummary() async {
    try {
      final summary = await _reportService.fetchSummary();
      if (mounted) setState(() => _summary = summary);
    } on ReportException catch (error) {
      if (mounted) setState(() => _loadError = error.message);
    }
  }

  Future<void> _loadReadings({bool append = false}) async {
    final requestedNodeId = _nodeId;
    try {
      final requestedPage = append ? _readingPage + 1 : 1;
      final result = _reportService is PaginatedReportService
          ? await (_reportService as PaginatedReportService).fetchReadingPage(
              nodeId: requestedNodeId,
              page: requestedPage,
            )
          : await _legacyReadingPage(requestedNodeId, requestedPage);
      if (mounted && _nodeId == requestedNodeId) {
        setState(() {
          _readings = append ? [..._readings, ...result.items] : result.items;
          _readingPage = requestedPage;
          _readingTotal = result.total;
          _hasMoreReadings = result.hasMore;
        });
      }
    } on ReportException catch (error) {
      if (mounted && _nodeId == requestedNodeId) {
        setState(() => _loadError = error.message);
      }
    }
  }

  Future<ReadingPage> _legacyReadingPage(int? nodeId, int page) async {
    final items = await _reportService.fetchReadings(nodeId: nodeId);
    final hasMore = items.length == 50;
    return ReadingPage(
      items: items,
      total: hasMore ? (page * 50) + 1 : ((page - 1) * 50) + items.length,
      hasMore: hasMore,
    );
  }

  Future<void> _loadNodes() async {
    try {
      final nodes = await _sensorNodeService.fetchNodes();
      if (mounted) setState(() => _nodes = nodes);
    } on SensorNodeException catch (error) {
      if (mounted) setState(() => _loadError ??= error.message);
    }
  }

  void _selectNode(int? nodeId) {
    setState(() {
      _nodeId = nodeId;
      _readings = const [];
    });
    _loadReadings();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('SafeLab Monitor')),
    body: ListView(
      padding: const EdgeInsets.fromLTRB(20, 24, 20, 104),
      children: [
        Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'Analytics',
                    style: Theme.of(context).textTheme.headlineMedium,
                  ),
                  const SizedBox(height: 4),
                  Text(
                    'System performance and alert trends',
                    style: Theme.of(
                      context,
                    ).textTheme.bodyLarge?.copyWith(color: AppColors.textMuted),
                  ),
                ],
              ),
            ),
          ],
        ),
        const SizedBox(height: 28),
        SegmentedButton<int>(
          showSelectedIcon: false,
          segments: const [
            ButtonSegment(value: 0, label: Text('Logs')),
            ButtonSegment(value: 1, label: Text('Analytics')),
          ],
          selected: {_tab},
          onSelectionChanged: (value) => setState(() => _tab = value.first),
        ),
        const SizedBox(height: 20),
        if (_loadError != null) ...[
          Text(_loadError!, style: TextStyle(color: AppColors.danger)),
          const SizedBox(height: 12),
        ],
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
              for (final node in _nodes)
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
        if (readings.isNotEmpty)
          IosGroupedCard(
            children: [
              for (final reading in readings)
                IosRow(
                  icon: Icons.sensors_outlined,
                  iconColor: reading.flameDetected
                      ? AppColors.danger
                      : AppColors.primary,
                  title:
                      '${reading.temperature.toStringAsFixed(1)} C   |   ${reading.humidity.toStringAsFixed(1)}%',
                  subtitle:
                      'Smoke ${reading.smokeLevel} ppm - ${DateFormat('d MMM, HH:mm').format(reading.recordedAt)}',
                  trailing: StatusBadge(
                    label: reading.flameDetected ? 'Flame' : 'Normal',
                    severity: reading.flameDetected
                        ? StatusSeverity.danger
                        : StatusSeverity.success,
                  ),
                ),
            ],
          ),
        if (readings.isNotEmpty) ...[
          const SizedBox(height: 8),
          Center(child: Text('${readings.length} of $_readingTotal readings')),
          if (_hasMoreReadings)
            TextButton.icon(
              onPressed: () => _loadReadings(append: true),
              icon: const Icon(Icons.expand_more),
              label: const Text('Load more'),
            ),
        ],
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
        Card(
          child: Padding(
            padding: const EdgeInsets.all(22),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  'TOTAL ALERTS',
                  style: Theme.of(
                    context,
                  ).textTheme.labelLarge?.copyWith(color: AppColors.textMuted),
                ),
                const SizedBox(height: 12),
                Text(
                  '${_summary.totalAlerts}',
                  style: Theme.of(context).textTheme.displayLarge?.copyWith(
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  '${_summary.openAlerts} open alert(s)',
                  style: Theme.of(
                    context,
                  ).textTheme.bodyMedium?.copyWith(color: AppColors.danger),
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 14),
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
                'Equipment at risk',
                '${_summary.assetsAtRisk}',
                Icons.inventory_2_outlined,
              ),
            ),
          ],
        ),
        const SizedBox(height: 20),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(22),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Alert Trends',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                const SizedBox(height: 8),
                Text(_summary.mostFrequentAlertType ?? 'No alerts recorded'),
                const SizedBox(height: 16),
                Text(
                  'Sensor Stability',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                const SizedBox(height: 8),
                Text(
                  _readings.isEmpty
                      ? 'No historical readings are available for the selected sensor.'
                      : '${_readings.length} recorded reading(s) are available in Historical Data Logs.',
                ),
              ],
            ),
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
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          IosIconTile(icon: icon, size: 34),
          const SizedBox(height: 14),
          Text(
            label,
            style: Theme.of(context).textTheme.bodyMedium?.copyWith(
              color: AppColors.textMuted,
              fontSize: 15,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            value,
            style: Theme.of(context).textTheme.headlineMedium?.copyWith(
              color: AppColors.text,
              fontSize: 30,
              fontWeight: FontWeight.w700,
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
          ),
        ],
      ),
    ),
  );
}
