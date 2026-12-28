import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/control_deck.dart';
import '../../../core/widgets/ios_components.dart';
import '../models/digital_twin.dart';
import '../services/digital_twin_service.dart';
import 'room_three_d_screen.dart';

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
  bool _refreshing = false;
  Timer? _refreshTimer;

  @override
  void initState() {
    super.initState();
    _service = widget.service ?? LaravelDigitalTwinService();
    _loadAreas();
    _refreshTimer = Timer.periodic(
      const Duration(seconds: 15),
      (_) => _refreshSilently(),
    );
  }

  @override
  void dispose() {
    _refreshTimer?.cancel();
    super.dispose();
  }

  Future<void> _refreshSilently() async {
    final areaId = _areaId;
    if (areaId == null || _loading || _refreshing || _data == null) return;
    _refreshing = true;
    try {
      final data = await _service.fetchTwin(areaId);
      if (mounted && _areaId == areaId) setState(() => _data = data);
    } on DigitalTwinException {
      // Keep showing the last map; the next refresh tries again.
    } finally {
      _refreshing = false;
    }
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
        title: const Text('Buildings & rooms'),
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
        title: 'No room map has been published yet.',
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
            borderRadius: BorderRadius.circular(14),
            icon: const Icon(Icons.keyboard_arrow_down_rounded),
            decoration: const InputDecoration(
              labelText: 'Room',
              prefixIcon: Icon(Icons.location_on_outlined),
            ),
            items: _areas
                .map(
                  (area) =>
                      DropdownMenuItem(value: area.id, child: Text(area.label)),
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
              ButtonSegment(value: TwinMode.assets, label: Text('Equipment')),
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
            onExpand: () => _openFullMap(data),
          ),
          const SizedBox(height: 8),
          _MapLegend(mode: _mode),
          if (data.threeDUrl != null) ...[
            const SizedBox(height: 12),
            FilledButton.tonalIcon(
              onPressed: () => _openThreeD(data.threeDUrl!),
              icon: const Icon(Icons.view_in_ar),
              label: const Text('View this room in 3D'),
            ),
          ],
          const SizedBox(height: 16),
          _ModeSummary(data: data, mode: _mode),
        ],
      ),
    );
  }

  // The 3D room is the server's read-only 3D view, shown inside the app; a browser is the fallback on web builds.
  Future<void> _openThreeD(String url) async {
    if (kIsWeb) {
      await launchUrl(Uri.parse(url));
      return;
    }
    await Navigator.of(context, rootNavigator: true).push(
      MaterialPageRoute<void>(
        builder: (_) =>
            RoomThreeDScreen(title: _data?.area.name ?? 'Room', url: url),
      ),
    );
  }

  void _openFullMap(DigitalTwinData data) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        fullscreenDialog: true,
        builder: (context) => Scaffold(
          backgroundColor: const Color(0xFF0B1220),
          appBar: AppBar(
            title: Text(data.area.name),
            backgroundColor: const Color(0xFF0B1220),
            foregroundColor: Colors.white,
          ),
          body: SafeArea(
            child: Column(
              children: [
                Expanded(
                  child: InteractiveViewer(
                    maxScale: 5,
                    child: Center(
                      child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: _TwinStage(
                          data: data,
                          mode: _mode,
                          onSensor: _showSensor,
                          onAsset: _showAsset,
                        ),
                      ),
                    ),
                  ),
                ),
                const Padding(
                  padding: EdgeInsets.fromLTRB(16, 0, 16, 12),
                  child: Text(
                    'Pinch to zoom. Tap a marker for details.',
                    style: TextStyle(color: Colors.white70),
                  ),
                ),
              ],
            ),
          ),
        ),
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

class _TwinStage extends StatefulWidget {
  const _TwinStage({
    required this.data,
    required this.mode,
    required this.onSensor,
    required this.onAsset,
    this.onExpand,
  });

  final DigitalTwinData data;
  final TwinMode mode;
  final ValueChanged<TwinSensor> onSensor;
  final ValueChanged<TwinAsset> onAsset;
  final VoidCallback? onExpand;

  @override
  State<_TwinStage> createState() => _TwinStageState();
}

class _TwinStageState extends State<_TwinStage> {
  static const _fallbackAspect = 1.2;
  double _aspect = _fallbackAspect;
  bool _wholeFloor = false;
  int _imageRetries = 0;
  Timer? _retryTimer;

  // A first load over a slow tunnel or a busy local server can fail once; try again a few
  // times before leaving the broken-image icon, so the map is not left without its drawing.
  void _retryPlanImage(String url) {
    if (_retryTimer != null || _imageRetries >= 3) return;
    _retryTimer = Timer(Duration(milliseconds: 800 * (_imageRetries + 1)), () {
      _retryTimer = null;
      if (!mounted || widget.data.plan.imageUrl != url) return;
      PaintingBinding.instance.imageCache.evict(NetworkImage(url));
      setState(() => _imageRetries++);
    });
  }

  ImageStream? _stream;
  ImageStreamListener? _listener;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _resolvePlanSize();
  }

  @override
  void didUpdateWidget(covariant _TwinStage oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.data.plan.imageUrl != widget.data.plan.imageUrl) {
      _imageRetries = 0;
      _retryTimer?.cancel();
      _retryTimer = null;
    }
    if (oldWidget.data.plan.imageUrl != widget.data.plan.imageUrl ||
        oldWidget.data.plan.imageAspect != widget.data.plan.imageAspect) {
      _resolvePlanSize();
    }
  }

  // Zones and markers are stored as 0-1 positions on the floor plan image,
  // so the map box must keep the image's own shape for them to line up.
  void _resolvePlanSize() {
    final url = widget.data.plan.imageUrl;
    _stopListening();
    final known = widget.data.plan.imageAspect;
    if (known != null && known > 0) {
      _aspect = known.clamp(0.6, 2.4).toDouble();
      return;
    }
    if (url == null) {
      _aspect = _fallbackAspect;
      return;
    }
    final stream = NetworkImage(
      url,
    ).resolve(createLocalImageConfiguration(context));
    final listener = ImageStreamListener((info, _) {
      final width = info.image.width;
      final height = info.image.height;
      if (!mounted || width <= 0 || height <= 0) return;
      final aspect = (width / height).clamp(0.6, 2.4).toDouble();
      if ((aspect - _aspect).abs() > 0.001) setState(() => _aspect = aspect);
    }, onError: (_, _) {});
    stream.addListener(listener);
    _stream = stream;
    _listener = listener;
  }

  void _stopListening() {
    final listener = _listener;
    if (listener != null) _stream?.removeListener(listener);
    _stream = null;
    _listener = null;
  }

  @override
  void dispose() {
    _retryTimer?.cancel();
    _stopListening();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final data = widget.data;
    final mode = widget.mode;
    final state = data.presentation.state;
    final device = data.isDeviceAlert;
    final alarm = !device && (state == 'critical' || state == 'response');
    final guidance = mode == TwinMode.assets
        ? null
        : data.presentation.exitGuidance;
    final viewport = data.plan.viewport;
    final canZoom = viewport != null && viewport.isUsable;
    // Open on the room itself; the whole floor is one tap away.
    final crop = canZoom && !_wholeFloor ? viewport : null;
    final aspect = crop == null
        ? _aspect
        : (_aspect * crop.w / crop.h).clamp(0.6, 2.4).toDouble();
    final plan = LayoutBuilder(
      builder: (context, constraints) => Stack(
        fit: StackFit.expand,
        children: [
          ColoredBox(
            color: const Color(0xFF0F1A2B),
            child: data.plan.imageUrl == null
                ? data.plan.zones.isNotEmpty
                      ? const SizedBox.expand()
                      : const Center(
                          child: Icon(
                            Icons.map_outlined,
                            size: 56,
                            color: Colors.white38,
                          ),
                        )
                : Opacity(
                    opacity: .85,
                    child: Image.network(
                      data.plan.imageUrl!,
                      key: ValueKey('${data.plan.imageUrl}#$_imageRetries'),
                      fit: BoxFit.fill,
                      // The plan comes from the web server on another port; in the browser show it
                      // as a plain image when that server does not let the app read it directly.
                      webHtmlElementStrategy: WebHtmlElementStrategy.fallback,
                      errorBuilder: (_, _, _) {
                        _retryPlanImage(data.plan.imageUrl!);
                        return const Center(
                          child: Icon(
                            Icons.broken_image_outlined,
                            size: 48,
                            color: Colors.white38,
                          ),
                        );
                      },
                    ),
                  ),
          ),
          Semantics(
            container: true,
            label: _activeZoneSemantics(data),
            child: CustomPaint(
              painter: _ZonePainter(
                data.plan.zones,
                mode,
                device ? null : data.presentation.incidentZoneId,
                state,
                guidance,
                DefaultTextStyle.of(context).style.fontFamily,
                data.area.id,
                [
                  if (mode != TwinMode.assets)
                    for (final sensor in data.sensors)
                      if (sensor.x != null && sensor.y != null)
                        Offset(sensor.x!, sensor.y!),
                  if (mode != TwinMode.live)
                    for (final asset in data.assets)
                      if (asset.x != null && asset.y != null)
                        Offset(asset.x!, asset.y!),
                ],
                guidance != null ||
                    (alarm &&
                        data.presentation.exitGuidanceStatus ==
                            'not_configured'),
                canZoom ? Offset(crop?.x ?? 0, crop?.y ?? 0) : null,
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
                color:
                    alarm &&
                        sensor.zoneId != null &&
                        sensor.zoneId == data.presentation.incidentZoneId
                    ? AppColors.danger
                    : _healthColor(sensor.health),
                alarm:
                    alarm &&
                    sensor.zoneId != null &&
                    sensor.zoneId == data.presentation.incidentZoneId,
                icon: Icons.sensors,
                label: sensor.code,
                caption: _sensorLabel(sensor),
                onTap: () => widget.onSensor(sensor),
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
                    : const Color(0xFF8A6A1C),
                icon: Icons.inventory_2,
                label: asset.name,
                onTap: () => widget.onAsset(asset),
              ),
        ],
      ),
    );
    return AspectRatio(
      aspectRatio: aspect,
      child: ClipRRect(
        borderRadius: BorderRadius.circular(14),
        child: LayoutBuilder(
          builder: (context, box) {
            final fullWidth = crop == null
                ? box.maxWidth
                : box.maxWidth / crop.w;
            final fullHeight = crop == null
                ? box.maxHeight
                : box.maxHeight / crop.h;
            return Stack(
              children: [
                const Positioned.fill(
                  child: ColoredBox(color: Color(0xFF0F1A2B)),
                ),
                Positioned(
                  left: crop == null ? 0 : -crop.x * fullWidth,
                  top: crop == null ? 0 : -crop.y * fullHeight,
                  width: fullWidth,
                  height: fullHeight,
                  child: plan,
                ),
                if (guidance != null)
                  const Positioned(
                    left: 8,
                    bottom: 8,
                    child: _MapChip(
                      icon: Icons.directions_run,
                      label: 'Exit route',
                      color: Color(0xFF2FBF71),
                    ),
                  )
                else if (alarm &&
                    data.presentation.exitGuidanceStatus == 'not_configured')
                  const Positioned(
                    left: 8,
                    bottom: 8,
                    child: _MapChip(
                      icon: Icons.warning_amber_rounded,
                      label: 'No exit set for this room',
                      color: Color(0xFFE0A030),
                    ),
                  ),
                if (widget.onExpand != null)
                  Positioned(
                    right: 6,
                    top: 6,
                    child: IconButton.filledTonal(
                      tooltip: 'Open full map',
                      visualDensity: VisualDensity.compact,
                      onPressed: widget.onExpand,
                      icon: const Icon(Icons.open_in_full, size: 18),
                    ),
                  ),
                if (canZoom)
                  Positioned(
                    left: 6,
                    top: 6,
                    child: Material(
                      color: const Color(0xE6071220),
                      borderRadius: BorderRadius.circular(8),
                      child: InkWell(
                        borderRadius: BorderRadius.circular(8),
                        onTap: () => setState(() => _wholeFloor = !_wholeFloor),
                        child: Padding(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 10,
                            vertical: 6,
                          ),
                          child: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Icon(
                                _wholeFloor
                                    ? Icons.center_focus_strong
                                    : Icons.layers_outlined,
                                size: 15,
                                color: Colors.white,
                              ),
                              const SizedBox(width: 6),
                              Text(
                                _wholeFloor ? 'Show this room' : 'Whole floor',
                                style: const TextStyle(
                                  color: Colors.white,
                                  fontSize: 12,
                                  fontWeight: FontWeight.w700,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ),
                  ),
              ],
            );
          },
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
    this.alarm = false,
    this.caption,
  });

  final double x;
  final double y;
  final BoxConstraints constraints;
  final Color color;
  final IconData icon;
  final String label;
  final VoidCallback onTap;
  final bool alarm;

  /// Text under the marker when it should say more than the name, e.g. the latest temperature.
  final String? caption;

  @override
  Widget build(BuildContext context) {
    const size = 30.0;
    final labelWidth = caption == null ? 84.0 : 120.0;
    final boxWidth = labelWidth;
    final boxHeight = size + 18 * textGrowth(context);
    final left = (x * constraints.maxWidth - boxWidth / 2)
        .clamp(0.0, math.max(0.0, constraints.maxWidth - boxWidth))
        .toDouble();
    final top = (y * constraints.maxHeight - size / 2)
        .clamp(0.0, math.max(0.0, constraints.maxHeight - boxHeight))
        .toDouble();
    return Positioned(
      left: left,
      top: top,
      width: boxWidth,
      height: boxHeight,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: size,
            height: size,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              boxShadow: [
                BoxShadow(
                  color: color.withValues(alpha: alarm ? .55 : .30),
                  blurRadius: alarm ? 14 : 6,
                  spreadRadius: alarm ? 5 : 1,
                ),
              ],
            ),
            child: IconButton.filled(
              tooltip: label,
              padding: EdgeInsets.zero,
              style: IconButton.styleFrom(
                backgroundColor: color,
                foregroundColor: Colors.white,
                side: const BorderSide(color: Colors.white70),
              ),
              onPressed: onTap,
              icon: Icon(icon, size: 16),
            ),
          ),
          const SizedBox(height: 2),
          Container(
            constraints: BoxConstraints(maxWidth: labelWidth),
            padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 1),
            decoration: BoxDecoration(
              color: const Color(0xE6071220),
              borderRadius: BorderRadius.circular(4),
            ),
            child: Text(
              caption ?? label,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                color: Colors.white,
                fontSize: 9,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _MapChip extends StatelessWidget {
  const _MapChip({
    required this.icon,
    required this.label,
    required this.color,
  });

  final IconData icon;
  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
    decoration: BoxDecoration(
      color: const Color(0xE6071220),
      border: Border.all(color: color),
      borderRadius: BorderRadius.circular(6),
    ),
    child: Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 14, color: color),
        const SizedBox(width: 4),
        Text(
          label,
          style: TextStyle(
            color: color,
            fontSize: 11,
            fontWeight: FontWeight.w700,
          ),
        ),
      ],
    ),
  );
}

class _MapLegend extends StatelessWidget {
  const _MapLegend({required this.mode});

  final TwinMode mode;

  @override
  Widget build(BuildContext context) {
    final items = switch (mode) {
      TwinMode.live => [
        (const Color(0xFF2FBF71), 'Online'),
        (const Color(0xFFE0A030), 'No data'),
        (_offlineColor, 'Offline'),
        (AppColors.danger, 'Fire alarm'),
      ],
      TwinMode.assets => [(const Color(0xFF8A6A1C), 'Equipment')],
      TwinMode.risk => [
        (AppColors.success, 'Low'),
        (AppColors.warning, 'Medium'),
        (const Color(0xFFE05A33), 'High'),
        (AppColors.danger, 'Critical'),
      ],
    };
    return Wrap(
      spacing: 12,
      runSpacing: 4,
      children: [
        for (final (color, label) in items)
          Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 10,
                height: 10,
                decoration: BoxDecoration(color: color, shape: BoxShape.circle),
              ),
              const SizedBox(width: 4),
              Text(
                label,
                style: TextStyle(color: AppColors.textMuted, fontSize: 12),
              ),
            ],
          ),
      ],
    );
  }
}

class _ZonePainter extends CustomPainter {
  _ZonePainter(
    this.zones,
    this.mode,
    this.incidentZoneId,
    this.state,
    this.guidance,
    this.fontFamily,
    this.areaId,
    this.markers,
    this.reserveBottomLeft,
    this.reserveTopLeftAt,
  );

  /// Where the "Whole floor" button sits, as a fraction of the plan; zone names keep clear of it.
  final Offset? reserveTopLeftAt;

  final String? fontFamily;
  final int areaId;

  /// Marker positions (0-1) so zone names can be placed where no marker covers them.
  final List<Offset> markers;

  /// The exit route chip sits in the bottom-left corner of the map.
  final bool reserveBottomLeft;
  final List<TwinZone> zones;
  final TwinMode mode;
  final int? incidentZoneId;
  final String state;
  final TwinExitGuidance? guidance;

  static const _cyan = Color(0xFF38C7D4);

  @override
  void paint(Canvas canvas, Size size) {
    for (final zone in zones) {
      if (zone.polygon.length < 3) continue;
      final otherRoom = zone.areaId != null && zone.areaId != areaId;
      final active =
          !otherRoom && zone.id == incidentZoneId && state != 'normal';
      // A building floor plan also shows the other rooms on that floor: draw them quietly.
      final thisRoom = zone.isRoomBoundary && zone.areaId == areaId;
      final color = otherRoom
          ? const Color(0xFF7B8794)
          : active
          ? _mapStateColor(state)
          : (mode == TwinMode.risk ? _riskColor(zone.risk) : _cyan);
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
            alpha: otherRoom
                ? .04
                : active
                ? .32
                : (mode == TwinMode.risk ? .24 : (thisRoom ? .16 : .10)),
          ),
      );
      canvas.drawPath(
        path,
        Paint()
          ..color = color
          ..style = PaintingStyle.stroke
          ..strokeWidth = active ? 3 : (thisRoom ? 2.5 : 1.5),
      );
    }
    final route = guidance;
    if (route != null) _route(canvas, size, route);
    _labels(canvas, size);
  }

  // Each zone name goes in a corner of its zone where it does not cover a marker,
  // another name, the exit chip or the full-map button. Room outlines are placed
  // first so a room's name keeps its top-left corner.
  void _labels(Canvas canvas, Size size) {
    final taken = <Rect>[
      for (final marker in markers)
        Rect.fromLTWH(
          marker.dx * size.width - 42,
          marker.dy * size.height - 17,
          84,
          50,
        ),
      Rect.fromLTWH(size.width - 52, 0, 52, 52),
      if (reserveBottomLeft) Rect.fromLTWH(0, size.height - 42, 220, 42),
      if (reserveTopLeftAt != null)
        Rect.fromLTWH(
          reserveTopLeftAt!.dx * size.width,
          reserveTopLeftAt!.dy * size.height,
          170,
          46,
        ),
    ];
    final ordered = [
      ...zones.where((zone) => zone.isRoomBoundary),
      ...zones.where((zone) => !zone.isRoomBoundary),
    ];
    for (final zone in ordered) {
      if (zone.polygon.length < 3) continue;
      final placed = _label(canvas, size, zone, taken);
      if (placed != null) taken.add(placed);
    }
  }

  Rect? _label(Canvas canvas, Size size, TwinZone zone, List<Rect> taken) {
    final xs = zone.polygon.map((p) => p.x * size.width);
    final ys = zone.polygon.map((p) => p.y * size.height);
    final left = xs.reduce(math.min);
    final right = xs.reduce(math.max);
    final top = ys.reduce(math.min);
    final bottom = ys.reduce(math.max);
    final painter = TextPainter(
      text: TextSpan(
        text: zone.name,
        style: TextStyle(
          fontFamily: fontFamily,
          color: const Color(0xFFE3FAFC),
          fontSize: 10,
          fontWeight: FontWeight.w700,
          shadows: const [Shadow(color: Colors.black, blurRadius: 3)],
        ),
      ),
      textDirection: TextDirection.ltr,
      maxLines: 1,
      ellipsis: '…',
    )..layout(maxWidth: math.max(24, right - left - 10));
    final w = painter.width;
    final h = painter.height;
    final candidates = [
      Offset(left + 5, top + 4),
      Offset(right - w - 5, top + 4),
      Offset(left + 5, bottom - h - 4),
      Offset(right - w - 5, bottom - h - 4),
      Offset(left + 5, top + h + 8),
    ].map((origin) => Rect.fromLTWH(origin.dx, origin.dy, w, h)).toList();
    double overlap(Rect rect) => taken.fold(0, (sum, other) {
      final hit = rect.intersect(other);
      return hit.width > 0 && hit.height > 0
          ? sum + hit.width * hit.height
          : sum;
    });
    var best = candidates.first;
    var bestOverlap = overlap(best);
    for (final rect in candidates.skip(1)) {
      if (bestOverlap == 0) break;
      final value = overlap(rect);
      if (value < bestOverlap) {
        best = rect;
        bestOverlap = value;
      }
    }
    // A dark tag behind the name keeps it readable on a light floor plan drawing.
    canvas.drawRRect(
      RRect.fromRectAndRadius(best.inflate(3), const Radius.circular(4)),
      Paint()..color = const Color(0xCC071220),
    );
    painter.paint(canvas, best.topLeft);
    return best;
  }

  void _route(Canvas canvas, Size size, TwinExitGuidance route) {
    final from = Offset(route.from.x * size.width, route.from.y * size.height);
    final to = Offset(route.to.x * size.width, route.to.y * size.height);
    final distance = (to - from).distance;
    if (distance < 1) return;
    final direction = (to - from) / distance;
    final paint = Paint()
      ..color = const Color(0xFF2FBF71)
      ..strokeWidth = 3
      ..strokeCap = StrokeCap.round;
    const dash = 8.0;
    const gap = 5.0;
    for (var start = 0.0; start < distance; start += dash + gap) {
      final end = math.min(start + dash, distance);
      canvas.drawLine(from + direction * start, from + direction * end, paint);
    }
    final normal = Offset(-direction.dy, direction.dx);
    final head = Path()
      ..moveTo(to.dx, to.dy)
      ..lineTo(
        (to - direction * 12 + normal * 6).dx,
        (to - direction * 12 + normal * 6).dy,
      )
      ..lineTo(
        (to - direction * 12 - normal * 6).dx,
        (to - direction * 12 - normal * 6).dy,
      )
      ..close();
    canvas.drawPath(head, Paint()..color = const Color(0xFF2FBF71));
  }

  @override
  bool shouldRepaint(covariant _ZonePainter oldDelegate) =>
      oldDelegate.mode != mode ||
      oldDelegate.incidentZoneId != incidentZoneId ||
      oldDelegate.state != state ||
      oldDelegate.zones != zones ||
      oldDelegate.guidance != guidance ||
      oldDelegate.fontFamily != fontFamily ||
      oldDelegate.areaId != areaId ||
      oldDelegate.reserveBottomLeft != reserveBottomLeft ||
      oldDelegate.reserveTopLeftAt != reserveTopLeftAt ||
      oldDelegate.markers.length != markers.length;
}

Color _mapStateColor(String state) => switch (state) {
  'warning' => const Color(0xFFE0A030),
  'critical' || 'response' => const Color(0xFFFF5B61),
  _ => const Color(0xFF2FBF71),
};

// Grey, not red: an offline board is a device problem, not a fire.
const _offlineColor = Color(0xFF8A8F98);

Color _healthColor(String health) => switch (health) {
  'Online' => const Color(0xFF2FBF71),
  'Offline' => _offlineColor,
  _ => const Color(0xFFE0A030),
};

class _EmergencyHeader extends StatelessWidget {
  const _EmergencyHeader({required this.data});

  final DigitalTwinData data;

  @override
  Widget build(BuildContext context) {
    final incident = data.incident;
    final presentation = data.presentation;
    final device = data.isDeviceAlert;
    final state = presentation.state;
    final color = device ? const Color(0xFFB7791F) : _stateColor(state);
    final zone = data.plan.zones
        .where((item) => item.id == presentation.incidentZoneId)
        .firstOrNull;
    final where = [
      data.area.name,
      if (zone != null && zone.name != data.area.name) zone.name,
    ].join(' · ');
    final title = device
        ? (state == 'resolved' ? 'Sensor back online' : 'Sensor offline')
        : _stateLabel(state);
    final happened = device
        ? (presentation.evidence.isNotEmpty
              ? presentation.evidence.first.message
              : 'A sensor in this room stopped reporting.')
        : incident == null
        ? (presentation.evidence.isNotEmpty
              ? presentation.evidence.first.message
              : 'A reading is close to its alarm level.')
        : '${incident.type} · ${incident.severity}';
    final detail = device
        ? 'This room is not being watched until the sensor reconnects.'
        : incident != null && presentation.evidence.isNotEmpty
        ? presentation.evidence.first.message
        : null;
    final todo = _whatToDo(device, state, presentation.exitGuidance != null);
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: color.withValues(alpha: .12),
        borderRadius: BorderRadius.circular(14),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              IosIconTile(
                icon: device ? Icons.wifi_off : Icons.local_fire_department,
                color: color,
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  title,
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
          Text(happened, style: const TextStyle(fontWeight: FontWeight.w700)),
          const SizedBox(height: 4),
          Text(
            zone == null && !device ? '$where · Zone not configured' : where,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
          ),
          if (detail != null) ...[
            const SizedBox(height: 4),
            Text(
              detail,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(color: AppColors.textMuted),
            ),
          ],
          if (!device && incident?.affectedAssetNames.isNotEmpty == true) ...[
            const SizedBox(height: 4),
            Text(
              'Affected: ${incident!.affectedAssetNames.first}',
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
            ),
          ],
          if (todo != null) ...[
            const SizedBox(height: 10),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(
                color: color.withValues(alpha: .10),
                borderRadius: BorderRadius.circular(10),
              ),
              child: Text.rich(
                TextSpan(
                  children: [
                    const TextSpan(
                      text: 'What to do: ',
                      style: TextStyle(fontWeight: FontWeight.w800),
                    ),
                    TextSpan(text: todo),
                  ],
                ),
              ),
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
                  'Alert #${incident.id}',
                  style: const TextStyle(fontWeight: FontWeight.w700),
                ),
                Text(incident.status),
                Text(
                  _elapsedLabel(incident.triggeredAt),
                  style: TextStyle(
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

String? _whatToDo(bool device, String state, bool hasExitRoute) {
  if (state == 'resolved') return null;
  if (device) {
    return "Check the sensor board's power and Wi-Fi. The alert closes by itself once it reports again.";
  }
  return switch (state) {
    'critical' =>
      hasExitRoute
          ? 'Leave by the green exit route on the map, then open the alert and press I\'m responding.'
          : 'Leave the room, then open the alert and press I\'m responding.',
    'response' =>
      'Someone is handling it. Stay out of the room and follow the exit route if you are inside.',
    'warning' => 'Check the room before the reading reaches its alarm level.',
    _ => null,
  };
}

class _SourceBadge extends StatelessWidget {
  const _SourceBadge({required this.label, required this.color});

  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
    decoration: BoxDecoration(
      color: color.withValues(alpha: .15),
      borderRadius: BorderRadius.circular(999),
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
        'Equipment': '${data.assets.length}',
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
        IosSectionHeader(title),
        IosGroupedCard(
          dividerIndent: 16,
          children: [
            for (final row in rows.entries)
              IosRow(
                title: row.key,
                trailing: Text(
                  row.value,
                  style: TextStyle(
                    color: AppColors.textMuted,
                    fontSize: 17,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
          ],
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
          Text(subtitle, style: TextStyle(color: AppColors.textMuted)),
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
  if (triggeredAt == null) return '';
  final elapsed = DateTime.now().toUtc().difference(triggeredAt.toUtc());
  final seconds = elapsed.isNegative ? 0 : elapsed.inSeconds;
  if (seconds >= 86400) {
    return 'Open for ${seconds ~/ 86400}d ${(seconds % 86400) ~/ 3600}h';
  }
  if (seconds >= 3600) {
    return 'Open for ${seconds ~/ 3600}h ${(seconds % 3600) ~/ 60}m';
  }
  if (seconds < 60) return 'Just now';
  return 'Open for ${seconds ~/ 60} min';
}

/// A sensor's name with its latest temperature, so the map itself shows how the room is.
String _sensorLabel(TwinSensor sensor) {
  final reading = sensor.reading;
  if (reading == null) return sensor.code;
  if (reading.flame) return '${sensor.code} · FLAME';
  return '${sensor.code} · ${reading.temperature.toStringAsFixed(1)}°C';
}
