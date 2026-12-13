import 'dart:math' as math;

import 'package:fl_chart/fl_chart.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_colors.dart';
import '../../sensors/widgets/node_sensors_panel.dart';
import '../models/safety_pages.dart';
import '../services/safety_pages_service.dart';

/// One sensor's temperature and smoke over the last hour, 6 hours, day or week, with the alarm levels and its alerts.
class SensorHistoryScreen extends StatefulWidget {
  const SensorHistoryScreen({super.key, required this.nodeId, this.service});

  final int nodeId;
  final SafetyPagesService? service;

  @override
  State<SensorHistoryScreen> createState() => _SensorHistoryScreenState();
}

class _SensorHistoryScreenState extends State<SensorHistoryScreen> {
  late final SafetyPagesService _service;
  SensorHistory? _history;
  String? _range;
  String? _error;

  @override
  void initState() {
    super.initState();
    _service = widget.service ?? LaravelSafetyPagesService();
    _load();
  }

  Future<void> _load() async {
    try {
      final history = await _service.fetchSensorHistory(
        widget.nodeId,
        range: _range,
      );
      if (mounted) {
        setState(() {
          _history = history;
          _range = history.range;
          _error = null;
        });
      }
    } on SafetyPagesException catch (error) {
      if (mounted) setState(() => _error = error.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    final history = _history;
    final text = Theme.of(context).textTheme;
    return Scaffold(
      appBar: AppBar(title: Text(history?.code ?? 'Sensor readings')),
      body: history == null
          ? Center(
              child: _error == null
                  ? const CircularProgressIndicator()
                  : Padding(
                      padding: const EdgeInsets.all(24),
                      child: Text(_error!, textAlign: TextAlign.center),
                    ),
            )
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 108),
                children: [
                  Text('Reading history', style: text.headlineSmall),
                  if (history.room != null)
                    Text(
                      history.room!,
                      style: text.bodyMedium?.copyWith(
                        color: AppColors.textMuted,
                      ),
                    ),
                  const SizedBox(height: 12),
                  // Six periods do not fit across a phone, so they scroll sideways.
                  SingleChildScrollView(
                    scrollDirection: Axis.horizontal,
                    child: SegmentedButton<String>(
                      showSelectedIcon: false,
                      segments: [
                        for (final option in history.ranges)
                          ButtonSegment(value: option.$1, label: Text(option.$2)),
                      ],
                      selected: {history.range},
                      onSelectionChanged: (value) {
                        setState(() => _range = value.first);
                        _load();
                      },
                    ),
                  ),
                  const SizedBox(height: 16),
                  Text('Its three sensors now', style: text.titleMedium),
                  Text(
                    history.latest == null
                        ? 'No reading yet.'
                        : 'Latest reading ${DateFormat('d MMM, HH:mm:ss').format(history.latest!.at.toLocal())}.',
                    style: text.bodySmall?.copyWith(color: AppColors.textMuted),
                  ),
                  const SizedBox(height: 8),
                  NodeSensorsPanel(
                    temperature: history.latest?.temperature,
                    humidity: history.latest?.humidity,
                    smoke: history.latest?.smoke,
                    flame: history.latest?.flame,
                    temperatureLimit: history.temperatureLimit,
                    smokeLimit: history.smokeLimit.round(),
                    flameAlarm: history.flameAlarm,
                    stale:
                        history.latest != null &&
                        DateTime.now().difference(history.latest!.at) >
                            const Duration(minutes: 2),
                  ),
                  const SizedBox(height: 16),
                  Row(
                    children: [
                      _Stat('Readings', '${history.readingCount}'),
                      _Stat(
                        'Highest temperature',
                        history.peakTemperature == null
                            ? '-'
                            : '${history.peakTemperature!.toStringAsFixed(1)} °C',
                      ),
                      _Stat(
                        'Highest smoke / gas (MQ-2)',
                        history.peakSmoke == null
                            ? '-'
                            : '${history.peakSmoke}',
                      ),
                    ],
                  ),
                  const SizedBox(height: 20),
                  if (history.points.isEmpty)
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 32),
                      child: Text(
                        'No readings in this period. The sensor may be off or not connected.',
                        textAlign: TextAlign.center,
                        style: text.bodyMedium?.copyWith(
                          color: AppColors.textMuted,
                        ),
                      ),
                    )
                  else ...[
                    _HistoryChart(
                      key: const Key('temperature-chart'),
                      title: 'Temperature (DHT22)',
                      unit: ' °C',
                      history: history,
                      value: (point) => point.temperature,
                      limit: history.temperatureLimit,
                      color: AppColors.danger,
                    ),
                    const SizedBox(height: 20),
                    _HistoryChart(
                      key: const Key('smoke-chart'),
                      title: 'Smoke and gas (MQ-2)',
                      unit: '',
                      history: history,
                      value: (point) => point.smoke,
                      limit: history.smokeLimit,
                      color: AppColors.secondary,
                    ),
                  ],
                  const SizedBox(height: 20),
                  Text('Alerts in this period', style: text.titleMedium),
                  const SizedBox(height: 6),
                  if (history.alerts.isEmpty)
                    const Text('None.')
                  else
                    for (final alert in history.alerts)
                      Padding(
                        padding: const EdgeInsets.only(bottom: 4),
                        child: Row(
                          children: [
                            Icon(
                              alert.earlyWarning
                                  ? Icons.trending_up
                                  : Icons.warning_amber_rounded,
                              size: 18,
                              color: alert.earlyWarning
                                  ? AppColors.warning
                                  : AppColors.danger,
                            ),
                            const SizedBox(width: 8),
                            Expanded(
                              child: Text(
                                '${DateFormat(_long(history) ? 'd MMM HH:mm' : 'HH:mm').format(alert.at)}  ${alert.type}',
                              ),
                            ),
                          ],
                        ),
                      ),
                ],
              ),
            ),
    );
  }
}

bool _long(SensorHistory history) =>
    history.to.difference(history.from) > const Duration(days: 2);

class _Stat extends StatelessWidget {
  const _Stat(this.label, this.value);

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Expanded(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            value,
            style: text.titleLarge?.copyWith(fontWeight: FontWeight.w700),
          ),
          Text(
            label,
            style: text.bodySmall?.copyWith(color: AppColors.textMuted),
          ),
        ],
      ),
    );
  }
}

/// One measure per chart, with the alarm level as a dashed line and alerts as thin markers.
class _HistoryChart extends StatelessWidget {
  const _HistoryChart({
    super.key,
    required this.title,
    required this.unit,
    required this.history,
    required this.value,
    required this.limit,
    required this.color,
  });

  final String title;
  final String unit;
  final SensorHistory history;
  final double Function(HistoryPoint) value;
  final double limit;
  final Color color;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final from = history.from;
    final span = math.max(history.to.difference(from).inSeconds, 1).toDouble();
    double x(DateTime at) => at.difference(from).inSeconds.toDouble();
    // A break in the line means no reading came in for a while, as on the web chart.
    final gap = math.max(span / 120 * 3, 120);
    final spots = <FlSpot>[];
    DateTime? previous;
    for (final point in history.points) {
      if (previous != null && point.at.difference(previous).inSeconds > gap) {
        spots.add(FlSpot.nullSpot);
      }
      spots.add(FlSpot(x(point.at), value(point)));
      previous = point.at;
    }
    final values = history.points.map(value);
    final high = math.max(values.reduce(math.max), limit) * 1.1;
    final low = unit.isEmpty
        ? 0.0
        : math.max(0.0, math.min(values.reduce(math.min), limit) - 5);
    final format = DateFormat(_long(history) ? 'd MMM' : 'HH:mm');
    final muted = AppColors.textMuted;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(title, style: text.titleMedium),
        Text(
          'Alarm level ${limit.toStringAsFixed(unit.isEmpty ? 0 : 1)}$unit',
          style: text.bodySmall?.copyWith(color: muted),
        ),
        const SizedBox(height: 8),
        SizedBox(
          height: 180,
          child: LineChart(
            LineChartData(
              minX: 0,
              maxX: span,
              minY: low,
              maxY: high,
              lineBarsData: [
                LineChartBarData(
                  spots: spots,
                  color: color,
                  barWidth: 2,
                  isCurved: false,
                  dotData: const FlDotData(show: false),
                ),
              ],
              extraLinesData: ExtraLinesData(
                horizontalLines: [
                  HorizontalLine(
                    y: limit,
                    color: AppColors.danger.withValues(alpha: 0.7),
                    strokeWidth: 1,
                    dashArray: [6, 4],
                  ),
                ],
                verticalLines: [
                  for (final alert in history.alerts)
                    VerticalLine(
                      x: x(alert.at),
                      color:
                          (alert.earlyWarning
                                  ? AppColors.warning
                                  : AppColors.danger)
                              .withValues(alpha: 0.6),
                      strokeWidth: 1,
                    ),
                ],
              ),
              gridData: FlGridData(
                drawVerticalLine: false,
                getDrawingHorizontalLine: (_) => FlLine(
                  color: AppColors.outlineVariant.withValues(alpha: 0.4),
                  strokeWidth: 1,
                ),
              ),
              borderData: FlBorderData(show: false),
              titlesData: FlTitlesData(
                topTitles: const AxisTitles(),
                rightTitles: const AxisTitles(),
                leftTitles: AxisTitles(
                  sideTitles: SideTitles(
                    showTitles: true,
                    reservedSize: 40,
                    getTitlesWidget: (value, meta) => Text(
                      value.toStringAsFixed(0),
                      style: text.labelSmall?.copyWith(color: muted),
                    ),
                  ),
                ),
                bottomTitles: AxisTitles(
                  sideTitles: SideTitles(
                    showTitles: true,
                    interval: span / 4,
                    reservedSize: 24,
                    getTitlesWidget: (value, meta) => Text(
                      format.format(from.add(Duration(seconds: value.round()))),
                      style: text.labelSmall?.copyWith(color: muted),
                    ),
                  ),
                ),
              ),
              lineTouchData: LineTouchData(
                touchTooltipData: LineTouchTooltipData(
                  getTooltipItems: (spots) => [
                    for (final spot in spots)
                      LineTooltipItem(
                        '${DateFormat(_long(history) ? 'd MMM HH:mm' : 'HH:mm').format(from.add(Duration(seconds: spot.x.round())))}\n'
                        '${spot.y.toStringAsFixed(unit.isEmpty ? 0 : 1)}$unit',
                        const TextStyle(color: Colors.white, fontSize: 12),
                      ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ],
    );
  }
}
