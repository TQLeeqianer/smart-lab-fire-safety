import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_colors.dart';
import '../models/digital_twin.dart';
import '../services/digital_twin_service.dart';

enum TwinMode { live, assets, risk }

class DigitalTwinScreen extends StatefulWidget {
  const DigitalTwinScreen({super.key, this.service});

  final DigitalTwinService? service;

  @override
  State<DigitalTwinScreen> createState() => _DigitalTwinScreenState();
}

class _DigitalTwinScreenState extends State<DigitalTwinScreen> {
  late final DigitalTwinService _service;
  List<DigitalTwinArea> _areas = const [];
  DigitalTwinData? _data;
  int? _areaId;
  TwinMode _mode = TwinMode.live;
  String? _error;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _service = widget.service ?? LaravelDigitalTwinService();
    _loadAreas();
  }

  Future<void> _loadAreas() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final areas = await _service.fetchAreas();
      if (!mounted) return;
      if (areas.isEmpty) {
        setState(() {
          _areas = const [];
          _loading = false;
        });
        return;
      }
      _areas = areas;
      _areaId = areas.first.id;
      await _loadTwin(areas.first.id);
    } on DigitalTwinException catch (error) {
      if (mounted) {
        setState(() {
          _error = error.message;
          _loading = false;
        });
      }
    }
  }

  Future<void> _loadTwin(int areaId) async {
    setState(() {
      _loading = true;
      _error = null;
      _areaId = areaId;
    });
    try {
      final data = await _service.fetchTwin(areaId);
      if (mounted) {
        setState(() {
          _data = data;
          _loading = false;
        });
      }
    } on DigitalTwinException catch (error) {
      if (mounted) {
        setState(() {
          _error = error.message;
          _loading = false;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Digital Twin'),
        actions: [
          IconButton(
            tooltip: 'Refresh',
            onPressed: _areaId == null ? null : () => _loadTwin(_areaId!),
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: _body(),
    );
  }

  Widget _body() {
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_error != null) {
      return _MessageState(
        icon: Icons.cloud_off_outlined,
        title: _error!,
        action: TextButton.icon(
          onPressed: _loadAreas,
          icon: const Icon(Icons.refresh),
          label: const Text('Try again'),
        ),
      );
    }
    if (_areas.isEmpty || _data == null) {
      return const _MessageState(
        icon: Icons.map_outlined,
        title: 'No published Digital Twin is available.',
      );
    }

    final data = _data!;
    return RefreshIndicator(
      onRefresh: () => _loadTwin(_areaId!),
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 112),
        children: [
          DropdownButtonFormField<int>(
            initialValue: _areaId,
            isExpanded: true,
            decoration: const InputDecoration(
              labelText: 'Area',
              prefixIcon: Icon(Icons.location_on_outlined),
            ),
            items: _areas
                .map(
                  (area) => DropdownMenuItem(
                    value: area.id,
                    child: Text('${area.name} · ${area.code}'),
                  ),
                )
                .toList(),
            onChanged: (value) {
              if (value != null) _loadTwin(value);
            },
          ),
          const SizedBox(height: 12),
          SegmentedButton<TwinMode>(
            segments: const [
              ButtonSegment(value: TwinMode.live, label: Text('Live')),
              ButtonSegment(value: TwinMode.assets, label: Text('Assets')),
              ButtonSegment(value: TwinMode.risk, label: Text('Risk')),
            ],
            style: const ButtonStyle(
              visualDensity: VisualDensity.compact,
              padding: WidgetStatePropertyAll(
                EdgeInsets.symmetric(horizontal: 12),
              ),
            ),
            selected: {_mode},
            showSelectedIcon: false,
            onSelectionChanged: (value) => setState(() => _mode = value.first),
          ),
          const SizedBox(height: 14),
          if (data.presentation.state != 'normal') _EmergencyHeader(data: data),
          if (data.presentation.state != 'normal') const SizedBox(height: 12),
          _TwinStage(
            data: data,
            mode: _mode,
            onSensor: _showSensor,
            onAsset: _showAsset,
          ),
          const SizedBox(height: 16),
          _ModeSummary(data: data, mode: _mode),
        ],
      ),
    );
  }

  void _showSensor(TwinSensor sensor) {
    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (context) => _DetailSheet(
        title: sensor.code,
        subtitle: sensor.health,
        rows: {
          'Temperature': sensor.reading == null
              ? 'No recent data'
              : '${sensor.reading!.temperature.toStringAsFixed(1)} C',
          'Smoke': sensor.reading?.smoke.toString() ?? 'No recent data',
          'Flame': sensor.reading == null
              ? 'No recent data'
              : (sensor.reading!.flame ? 'Detected' : 'Not detected'),
        },
      ),
    );
  }

  void _showAsset(TwinAsset asset) {
    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (context) => _DetailSheet(
        title: asset.name,
        subtitle: '${asset.type} · ${asset.status}',
        rows: {
          'Category': asset.category,
          'Risk': asset.risk,
          'Estimated value': 'RM ${asset.value.toStringAsFixed(2)}',
        },
      ),
    );
  }
}

class _TwinStage extends StatelessWidget {
  const _TwinStage({
    required this.data,
    required this.mode,
    required this.onSensor,
    required this.onAsset,
  });

  final DigitalTwinData data;
  final TwinMode mode;
  final ValueChanged<TwinSensor> onSensor;
  final ValueChanged<TwinAsset> onAsset;

  @override
  Widget build(BuildContext context) {
    return AspectRatio(
      aspectRatio: 1.2,
      child: ClipRRect(
        borderRadius: BorderRadius.circular(8),
        child: LayoutBuilder(
          builder: (context, constraints) => Stack(
            fit: StackFit.expand,
            children: [
              ColoredBox(
                color: AppColors.surfaceContainer,
                child: data.plan.imageUrl == null
                    ? const Center(
                        child: Icon(
                          Icons.map_outlined,
                          size: 56,
                          color: AppColors.textMuted,
                        ),
                      )
                    : Image.network(
                        data.plan.imageUrl!,
                        fit: BoxFit.cover,
                        errorBuilder: (_, _, _) => const Center(
                          child: Icon(Icons.broken_image_outlined, size: 48),
                        ),
                      ),
              ),
              Semantics(
                label: _activeZoneSemantics(data),
                child: CustomPaint(
                  painter: _ZonePainter(
                    data.plan.zones,
                    mode,
                    data.presentation.incidentZoneId,
                    data.presentation.state,
                  ),
                ),
              ),
              if (mode != TwinMode.assets)
                for (final sensor in data.sensors.where(
                  (item) => item.x != null && item.y != null,
                ))
                  _Marker(
                    x: sensor.x!,
                    y: sensor.y!,
                    constraints: constraints,
                    color: sensor.health == 'Online'
                        ? AppColors.primary
                        : AppColors.warning,
                    icon: Icons.sensors,
                    label: sensor.code,
                    onTap: () => onSensor(sensor),
                  ),
              if (mode != TwinMode.live)
                for (final asset in data.assets.where(
                  (item) => item.x != null && item.y != null,
                ))
                  _Marker(
                    x: asset.x!,
                    y: asset.y!,
                    constraints: constraints,
                    color: mode == TwinMode.risk
                        ? _riskColor(asset.risk)
                        : AppColors.secondary,
                    icon: Icons.inventory_2,
                    label: asset.name,
                    onTap: () => onAsset(asset),
                  ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Marker extends StatelessWidget {
  const _Marker({
    required this.x,
    required this.y,
    required this.constraints,
    required this.color,
    required this.icon,
    required this.label,
    required this.onTap,
  });

  final double x;
  final double y;
  final BoxConstraints constraints;
  final Color color;
  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    const size = 36.0;
    return Positioned(
      left: (x * constraints.maxWidth - size / 2).clamp(
        0,
        constraints.maxWidth - size,
      ),
      top: (y * constraints.maxHeight - size / 2).clamp(
        0,
        constraints.maxHeight - size,
      ),
      width: size,
      height: size,
      child: IconButton.filled(
        tooltip: label,
        padding: EdgeInsets.zero,
        style: IconButton.styleFrom(
          backgroundColor: color,
          foregroundColor: Colors.white,
        ),
        onPressed: onTap,
        icon: Icon(icon, size: 18),
      ),
    );
  }
}

class _ZonePainter extends CustomPainter {
  _ZonePainter(this.zones, this.mode, this.incidentZoneId, this.state);

  final List<TwinZone> zones;
  final TwinMode mode;
  final int? incidentZoneId;
  final String state;

  @override
  void paint(Canvas canvas, Size size) {
    for (final zone in zones) {
      if (zone.polygon.length < 3) continue;
      final active = zone.id == incidentZoneId;
      final color = active
          ? _stateColor(state)
          : (mode == TwinMode.risk ? _riskColor(zone.risk) : AppColors.primary);
      final path = Path()
        ..moveTo(
          zone.polygon.first.x * size.width,
          zone.polygon.first.y * size.height,
        );
      for (final point in zone.polygon.skip(1)) {
        path.lineTo(point.x * size.width, point.y * size.height);
      }
      path.close();
      canvas.drawPath(
        path,
        Paint()
          ..color = color.withValues(
            alpha: mode == TwinMode.risk || active ? .24 : .10,
          ),
      );
      canvas.drawPath(
        path,
        Paint()
          ..color = color
          ..style = PaintingStyle.stroke
          ..strokeWidth = active ? 3 : 2,
      );
    }
  }

  @override
  bool shouldRepaint(covariant _ZonePainter oldDelegate) =>
      oldDelegate.mode != mode ||
      oldDelegate.incidentZoneId != incidentZoneId ||
      oldDelegate.state != state ||
      oldDelegate.zones != zones;
}

class _EmergencyHeader extends StatelessWidget {
  const _EmergencyHeader({required this.data});

  final DigitalTwinData data;

  @override
  Widget build(BuildContext context) {
    final incident = data.incident;
    final presentation = data.presentation;
    final stateLabel = _stateLabel(presentation.state);
    final color = _stateColor(presentation.state);
    final zone = data.plan.zones
        .where((item) => item.id == presentation.incidentZoneId)
        .firstOrNull;
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: color.withValues(alpha: .12),
        border: Border(left: BorderSide(color: color, width: 4)),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(Icons.local_fire_department, color: color),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  stateLabel,
                  style: TextStyle(
                    color: color,
                    fontWeight: FontWeight.w800,
                    fontSize: 17,
                  ),
                ),
              ),
              if ((presentation.source ?? incident?.source) == 'simulation')
                _SourceBadge(label: 'SIMULATION', color: color),
            ],
          ),
          const SizedBox(height: 8),
          Text(
            incident == null
                ? 'Approaching configured threshold'
                : '${incident.severity} · ${incident.type}',
            style: const TextStyle(fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: 4),
          Wrap(
            children: [
              Text(data.area.name),
              const Text(' · '),
              Text(
                zone?.name ?? 'Zone not configured',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
              ),
            ],
          ),
          if (presentation.evidence.isNotEmpty) ...[
            const SizedBox(height: 4),
            Text(
              presentation.evidence.first.message,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(color: AppColors.textMuted),
            ),
          ],
          if (incident?.affectedAssetNames.isNotEmpty == true) ...[
            const SizedBox(height: 4),
            Text(
              'Affected: ${incident!.affectedAssetNames.first}',
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
            ),
          ],
          if (incident != null) ...[
            const SizedBox(height: 10),
            Wrap(
              spacing: 6,
              runSpacing: 4,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Text(
                  'Incident #${incident.id}',
                  style: const TextStyle(fontWeight: FontWeight.w700),
                ),
                Text(incident.status),
                Text(
                  _elapsedLabel(incident.triggeredAt),
                  style: const TextStyle(
                    color: AppColors.textMuted,
                    fontFeatures: [FontFeature.tabularFigures()],
                  ),
                ),
                IconButton(
                  tooltip: 'Open alert details',
                  visualDensity: VisualDensity.compact,
                  onPressed: () => context.go('/alerts'),
                  icon: const Icon(Icons.chevron_right),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

class _SourceBadge extends StatelessWidget {
  const _SourceBadge({required this.label, required this.color});

  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
    decoration: BoxDecoration(
      color: color.withValues(alpha: .14),
      borderRadius: BorderRadius.circular(6),
    ),
    child: Text(
      label,
      style: TextStyle(color: color, fontSize: 10, fontWeight: FontWeight.w800),
    ),
  );
}

class _ModeSummary extends StatelessWidget {
  const _ModeSummary({required this.data, required this.mode});

  final DigitalTwinData data;
  final TwinMode mode;

  @override
  Widget build(BuildContext context) {
    final title = switch (mode) {
      TwinMode.live => 'Sensor health',
      TwinMode.assets => 'Protected inventory',
      TwinMode.risk => 'Zone risk profile',
    };
    final rows = switch (mode) {
      TwinMode.live => <String, String>{
        'Online':
            '${data.sensors.where((item) => item.health == 'Online').length}',
        'Offline / No Data':
            '${data.sensors.where((item) => item.health != 'Online').length}',
      },
      TwinMode.assets => <String, String>{
        'Assets': '${data.assets.length}',
        'Estimated value':
            'RM ${data.assets.fold<double>(0, (sum, item) => sum + item.value).toStringAsFixed(2)}',
      },
      TwinMode.risk => <String, String>{
        'High / Critical zones':
            '${data.plan.zones.where((item) => item.risk == 'High' || item.risk == 'Critical').length}',
        'Active incident': data.incident == null
            ? 'None'
            : data.incident!.severity,
      },
    };
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          title,
          style: Theme.of(
            context,
          ).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
        ),
        const SizedBox(height: 8),
        for (final row in rows.entries)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 5),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text(row.key),
                Text(
                  row.value,
                  style: const TextStyle(fontWeight: FontWeight.w600),
                ),
              ],
            ),
          ),
      ],
    );
  }
}

class _DetailSheet extends StatelessWidget {
  const _DetailSheet({
    required this.title,
    required this.subtitle,
    required this.rows,
  });

  final String title;
  final String subtitle;
  final Map<String, String> rows;

  @override
  Widget build(BuildContext context) => SafeArea(
    child: Padding(
      padding: const EdgeInsets.fromLTRB(24, 0, 24, 24),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            title,
            style: Theme.of(
              context,
            ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700),
          ),
          Text(subtitle, style: const TextStyle(color: AppColors.textMuted)),
          const SizedBox(height: 16),
          for (final row in rows.entries)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 5),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(row.key),
                  Flexible(
                    child: Text(
                      row.value,
                      textAlign: TextAlign.end,
                      style: const TextStyle(fontWeight: FontWeight.w600),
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

class _MessageState extends StatelessWidget {
  const _MessageState({required this.icon, required this.title, this.action});

  final IconData icon;
  final String title;
  final Widget? action;

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(32),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 48, color: AppColors.textMuted),
          const SizedBox(height: 12),
          Text(title, textAlign: TextAlign.center),
          ?action,
        ],
      ),
    ),
  );
}

Color _riskColor(String risk) => switch (risk) {
  'Critical' => AppColors.danger,
  'High' => const Color(0xFFE05A33),
  'Medium' => AppColors.warning,
  _ => AppColors.success,
};

String _stateLabel(String state) => switch (state) {
  'warning' => 'Warning',
  'critical' => 'Critical',
  'response' => 'Response in Progress',
  'resolved' => 'Resolved',
  _ => 'Normal',
};

Color _stateColor(String state) => switch (state) {
  'warning' => AppColors.warning,
  'critical' => AppColors.danger,
  'response' => AppColors.primary,
  'resolved' => AppColors.success,
  _ => AppColors.success,
};

String _activeZoneSemantics(DigitalTwinData data) {
  final zone = data.plan.zones
      .where((item) => item.id == data.presentation.incidentZoneId)
      .firstOrNull;
  if (zone == null) return 'Digital twin zones';
  return '${zone.name} zone ${_stateLabel(data.presentation.state)}';
}

String _elapsedLabel(DateTime? triggeredAt) {
  if (triggeredAt == null) return 'Response --:--';
  final elapsed = DateTime.now().toUtc().difference(triggeredAt.toUtc());
  final seconds = elapsed.isNegative ? 0 : elapsed.inSeconds;
  final minutes = (seconds ~/ 60).toString().padLeft(2, '0');
  final remainder = (seconds % 60).toString().padLeft(2, '0');
  return 'Response $minutes:$remainder';
}
