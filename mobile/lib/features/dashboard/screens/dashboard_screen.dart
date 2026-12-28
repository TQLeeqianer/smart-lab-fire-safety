import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/auth/session_controller.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/control_deck.dart';
import '../../../core/widgets/status_badge.dart';
import '../../sensors/models/sensor_node.dart';
import '../../response/screens/hot_work_screen.dart';
import '../../response/screens/shift_handover_screen.dart';
import '../models/sensor_reading.dart';
import '../services/monitoring_service.dart';
import '../widgets/today_classes.dart';

class DashboardScreen extends StatefulWidget {
  const DashboardScreen({super.key, this.monitoringService, this.userName});
  final MonitoringService? monitoringService;

  /// Who is signed in; read from the phone when not given.
  final String? userName;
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
  List<SensorNode> _nodes = const [];
  List<SensorReading> _readings = const [];
  String? _userName;
  String? _role;
  bool _managesSensors = true;
  List<TodayClass> _classes = const [];
  bool _isLoading = true;
  String? _loadError;
  late final MonitoringService _monitoringService;
  Timer? _refreshTimer;
  bool _isRefreshing = false;

  @override
  void initState() {
    super.initState();
    _monitoringService = widget.monitoringService ?? LaravelMonitoringService();
    _userName = widget.userName;
    if (_userName == null) _loadUserName();
    _loadDashboard();
    _refreshTimer = Timer.periodic(
      const Duration(seconds: 15),
      (_) => _loadDashboard(showLoading: false),
    );
  }

  Future<void> _loadUserName() async {
    try {
      final name = await const FlutterSecureStorage().read(
        key: 'auth_full_name',
      );
      if (mounted && name != null && name.isNotEmpty) {
        setState(() => _userName = name);
      }
    } catch (_) {
      // No stored name: the greeting just says hello.
    }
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
        _readings = readings;
        _hasWarning = dashboard.openAlerts > 0;
        _openAlerts = dashboard.openAlerts;
        _practiceAlerts = dashboard.practiceOpenAlerts;
        _hotWork = dashboard.hotWork;
        _rollCalls = dashboard.rollCalls;
        _nodes = dashboard.nodes;
        _role = dashboard.role;
        _managesSensors = dashboard.managesSensors;
        _classes = dashboard.classes;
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
    if (reading == null && _managesSensors) {
      return Scaffold(
        appBar: AppBar(title: const Text('SafeLab Monitor')),
        body: const Center(child: Text('No live sensor readings available.')),
      );
    }
    final rooms = [
      for (final node in _nodes)
        _RoomStatus(
          node: node,
          reading: _readings.where((r) => r.nodeId == node.id).firstOrNull,
        ),
    ];
    return Scaffold(
      body: SafeArea(
        bottom: false,
        child: RefreshIndicator(
          onRefresh: _loadDashboard,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(18, 8, 18, 120),
            children: [
              _Greeting(name: _userName, role: _role),
              const SizedBox(height: 14),
              for (final call in _rollCalls) ...[
                _RollCallCard(call: call),
                const SizedBox(height: 12),
              ],
              // A lecturer's class comes first, unless there is a fire.
              if (!_managesSensors && !_hasWarning) ...[
                TodayClassesCard(classes: _classes),
                const SizedBox(height: 12),
              ],
              _SystemStatusBanner(
                hasWarning: _hasWarning,
                openAlerts: _openAlerts,
                roomCount: rooms.length,
                notReporting: _nodes
                    .where((node) => node.healthStatus != 'Online')
                    .length,
              ),
              const SizedBox(height: 12),
              if (_managesSensors)
                _SafetySummary(
                  activeAlerts: _openAlerts,
                  practiceAlerts: _practiceAlerts,
                  hotWork: _hotWork,
                  nodes: _nodes,
                )
              else ...[
                if (_hasWarning) ...[
                  TodayClassesCard(classes: _classes),
                  const SizedBox(height: 12),
                ],
                const _LecturerLinks(),
              ],
              if (rooms.isNotEmpty) ...[
                const _SectionTitle(
                  'Rooms',
                  action: 'See map',
                  path: '/digital-twin',
                ),
                _RoomStrip(rooms: rooms),
              ],
              // The technical part is the lab manager's work.
              if (_managesSensors && reading != null) ...[
                const _SectionTitle('Recent sensor activity'),
                _RecentSensorActivity(reading: reading),
                const SizedBox(height: 12),
                const _ShiftLinks(),
                const _SectionTitle('Sensors'),
                _SensorNodeList(nodes: _nodes),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

/// The time the greeting reads. Tests pin it so screenshots do not change with the hour.
@visibleForTesting
DateTime Function() greetingClock = DateTime.now;

/// "Good afternoon" and who is signed in, with alerts and profile on the right.
class _Greeting extends StatelessWidget {
  const _Greeting({this.name, this.role});

  final String? name;
  final String? role;

  @override
  Widget build(BuildContext context) {
    final hour = greetingClock().hour;
    final hello = hour < 12
        ? 'Good morning'
        : hour < 18
        ? 'Good afternoon'
        : 'Good evening';
    final first = name?.trim().split(RegExp(r'\s+')).first;
    return Row(
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                role == null ? hello : '$hello · $role',
                style: TextStyle(
                  color: AppColors.textMuted,
                  fontSize: 14,
                  fontWeight: FontWeight.w600,
                ),
              ),
              Text(
                first ?? 'SafeLab',
                style: const TextStyle(
                  fontSize: 28,
                  fontWeight: FontWeight.w800,
                  letterSpacing: -0.9,
                ),
              ),
            ],
          ),
        ),
        IconButton(
          tooltip: 'Notifications',
          onPressed: () => context.go('/alerts'),
          icon: const Icon(Icons.notifications_none_rounded),
        ),
        const SizedBox(width: 4),
        Material(
          color: AppColors.primary,
          shape: const CircleBorder(),
          child: IconButton(
            tooltip: 'Open profile',
            onPressed: () => context.go('/profile'),
            icon: first == null || first.isEmpty
                ? Icon(Icons.person_outline, color: AppColors.onPrimary)
                : Text(
                    first.characters.first.toUpperCase(),
                    style: TextStyle(
                      color: AppColors.onPrimary,
                      fontWeight: FontWeight.w800,
                      fontSize: 17,
                    ),
                  ),
          ),
        ),
      ],
    );
  }
}

/// Shown instead of "Safe." when a sensor is offline or silent: no alert is not the same as safe.
class _UnknownBanner extends StatelessWidget {
  const _UnknownBanner({required this.notReporting, required this.roomCount});

  final int notReporting;
  final int roomCount;

  @override
  Widget build(BuildContext context) {
    const ink = Color(0xFF2B1D00);
    final muted = ink.withValues(alpha: 0.75);
    return Container(
      key: const Key('status-unknown'),
      decoration: BoxDecoration(
        color: const Color(0xFFF5B83D),
        borderRadius: BorderRadius.circular(14),
      ),
      padding: const EdgeInsets.fromLTRB(22, 18, 22, 22),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            roomCount == 0
                ? 'No sensors'
                : 'All $roomCount room${roomCount == 1 ? '' : 's'}',
            style: TextStyle(
              color: muted,
              fontSize: 13,
              fontWeight: FontWeight.w600,
            ),
          ),
          const SizedBox(height: 34),
          OneLineWord(
            child: Text(
              'Unknown.',
              style: TextStyle(
                color: ink,
                fontSize: 72,
                height: 0.9,
                fontWeight: FontWeight.w700,
                letterSpacing: -3.5,
              ),
            ),
          ),
          const SizedBox(height: 14),
          Text(
            notReporting == 0
                ? 'No sensor is set up yet'
                : '$notReporting sensor${notReporting == 1 ? ' is' : 's are'} not reporting',
            style: const TextStyle(
              color: ink,
              fontSize: 17,
              fontWeight: FontWeight.w600,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            'No alarm does not mean safe: these rooms are not being watched until the sensor is back.',
            style: TextStyle(color: muted, fontSize: 14),
          ),
        ],
      ),
    );
  }
}

/// The big status tile: black "Safe." when all is well, red when alerts need a response.
class _SystemStatusBanner extends StatelessWidget {
  const _SystemStatusBanner({
    required this.hasWarning,
    required this.openAlerts,
    required this.roomCount,
    this.notReporting = 0,
  });

  final bool hasWarning;
  final int openAlerts;
  final int roomCount;

  /// Sensors that are offline or have never reported: their rooms cannot be called safe.
  final int notReporting;

  @override
  Widget build(BuildContext context) {
    if (!hasWarning && (notReporting > 0 || roomCount == 0)) {
      return _UnknownBanner(notReporting: notReporting, roomCount: roomCount);
    }
    // Red only when there is a fire to deal with; otherwise a plain card.
    // Mint "Safe." like the web's all-rooms tile; deep red when there is a fire.
    final ink = hasWarning ? Colors.white : AppColors.onAccent;
    final muted = hasWarning
        ? const Color(0xFFF2D4D6)
        : AppColors.onAccent.withValues(alpha: 0.7);
    return AnimatedContainer(
      duration: const Duration(milliseconds: 350),
      curve: Curves.easeOutCubic,
      decoration: BoxDecoration(
        color: hasWarning ? DeckColors.alarm : AppColors.accentFill,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(
          color: hasWarning
              ? Colors.transparent
              : AppColors.outlineVariant.withValues(alpha: 0.6),
          width: 0.5,
        ),
      ),
      child: Material(
        type: MaterialType.transparency,
        child: InkWell(
          borderRadius: BorderRadius.circular(14),
          onTap: hasWarning ? () => context.push('/current-alert') : null,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(22, 18, 22, 22),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        hasWarning
                            ? '$openAlerts open alert${openAlerts == 1 ? '' : 's'}'
                            : roomCount == 0
                            ? 'Monitoring active'
                            : 'All $roomCount room${roomCount == 1 ? '' : 's'}',
                        style: TextStyle(
                          color: muted,
                          fontSize: 13,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ),
                    _LiveDot(
                      color: hasWarning ? Colors.white : AppColors.onAccent,
                    ),
                    const SizedBox(width: 6),
                    Text(
                      hasWarning ? 'Action required' : 'Live',
                      style: TextStyle(
                        color: muted,
                        fontSize: 13,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 34),
                OneLineWord(
                  child: Text(
                    hasWarning ? 'Alert.' : 'Safe.',
                    style: TextStyle(
                      color: ink,
                      fontSize: 88,
                      height: 0.9,
                      fontWeight: FontWeight.w700,
                      letterSpacing: -4.5,
                    ),
                  ),
                ),
                const SizedBox(height: 14),
                Text(
                  hasWarning
                      ? 'Safety Attention Required'
                      : 'Global System Integrity',
                  style: TextStyle(
                    color: ink,
                    fontSize: 17,
                    fontWeight: FontWeight.w600,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  hasWarning
                      ? 'One or more active alerts need a response.'
                      : 'Nothing needs you right now.',
                  style: TextStyle(color: muted, fontSize: 14),
                ),
                if (hasWarning) ...[
                  const SizedBox(height: 16),
                  Container(
                    height: 46,
                    padding: const EdgeInsets.symmetric(horizontal: 18),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(23),
                    ),
                    child: const Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Flexible(
                          child: Text(
                            'Open current alert',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              color: DeckColors.alarm,
                              fontWeight: FontWeight.w700,
                              fontSize: 15,
                            ),
                          ),
                        ),
                        SizedBox(width: 6),
                        Icon(
                          Icons.arrow_forward_rounded,
                          color: DeckColors.alarm,
                          size: 20,
                        ),
                      ],
                    ),
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// A small dot beside "Live": green when all is well.
class _LiveDot extends StatelessWidget {
  const _LiveDot({required this.color});

  final Color color;

  @override
  Widget build(BuildContext context) => Container(
    width: 8,
    height: 8,
    decoration: BoxDecoration(color: color, shape: BoxShape.circle),
  );
}

/// Three small tiles: alerts, sensors online and hot work.
class _SafetySummary extends StatelessWidget {
  const _SafetySummary({
    required this.activeAlerts,
    required this.practiceAlerts,
    required this.hotWork,
    required this.nodes,
  });

  final int activeAlerts;
  final int practiceAlerts;
  final int hotWork;
  final List<SensorNode> nodes;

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
            color: activeAlerts > 0 ? DeckColors.alarm : null,
            onTap: () => context.go('/alerts'),
          ),
        ),
        const SizedBox(width: 10),
        Expanded(
          child: _SummaryCell(
            label: 'Sensors online',
            value: '$online',
            suffix: '/${nodes.length}',
            color: online < nodes.length ? _watchTint : null,
            foreground: online < nodes.length ? AppColors.warning : null,
          ),
        ),
        const SizedBox(width: 10),
        Expanded(
          child: _SummaryCell(
            label: 'Hot work now',
            value: '$hotWork',
            onTap: () => context.push('/hot-work'),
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
    this.suffix,
    this.color,
    this.foreground,
    this.onTap,
  });

  final String label;
  final String value;
  final String? suffix;

  /// A colour when the number needs attention; plain otherwise.
  /// Red is filled (it is the fire); other states are a soft tint.
  final Color? color;

  /// Text colour on a tinted tile; white on a filled one when left out.
  final Color? foreground;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final fg = color == null ? AppColors.text : (foreground ?? Colors.white);
    return DeckTile(
      height: 104 * textGrowth(context),
      color: color,
      foreground: fg,
      onTap: onTap,
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(
            label,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              fontSize: 12,
              height: 1.2,
              fontWeight: FontWeight.w600,
              color: color == null ? AppColors.textMuted : fg,
            ),
          ),
          Text.rich(
            TextSpan(
              text: value,
              children: [
                if (suffix != null)
                  TextSpan(
                    text: suffix,
                    style: TextStyle(
                      fontSize: 20,
                      color: fg.withValues(alpha: 0.45),
                    ),
                  ),
              ],
            ),
            style: const TextStyle(
              fontSize: 34,
              fontWeight: FontWeight.w800,
              letterSpacing: -1.4,
              fontFeatures: [FontFeature.tabularFigures()],
            ),
          ),
        ],
      ),
    );
  }
}

class _SectionTitle extends StatelessWidget {
  const _SectionTitle(this.title, {this.action, this.path});

  final String title;
  final String? action;
  final String? path;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(4, 22, 4, 10),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          Expanded(
            child: Text(
              title,
              style: const TextStyle(
                fontSize: 18,
                fontWeight: FontWeight.w800,
                letterSpacing: -0.3,
              ),
            ),
          ),
          if (action != null)
            GestureDetector(
              onTap: () => context.go(path!),
              child: Text(
                action!,
                style: TextStyle(
                  color: AppColors.textMuted,
                  fontSize: 14,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ),
        ],
      ),
    );
  }
}

/// A room with the newest reading from its sensor.
class _RoomStatus {
  const _RoomStatus({required this.node, this.reading});

  final SensorNode node;
  final SensorReading? reading;

  bool get offline => (node.healthStatus ?? node.nodeStatus) == 'Offline';

  /// Over a limit, or within a fifth of it.
  ({bool over, bool near}) get level {
    final r = reading;
    if (r == null) return (over: false, near: false);
    final over =
        r.flameDetected ||
        r.smokeLevel >= node.smokeThreshold ||
        r.temperature >= node.temperatureThreshold;
    final near =
        r.smokeLevel >= node.smokeThreshold * 0.8 ||
        r.temperature >= node.temperatureThreshold * 0.8;
    return (over: over, near: near);
  }
}

/// Rooms side by side; swipe sideways to see the rest.
class _RoomStrip extends StatelessWidget {
  const _RoomStrip({required this.rooms});

  final List<_RoomStatus> rooms;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 124,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        clipBehavior: Clip.none,
        itemCount: rooms.length,
        separatorBuilder: (_, _) => const SizedBox(width: 10),
        itemBuilder: (context, index) {
          final room = rooms[index];
          final level = room.level;
          final color = room.offline
              ? AppColors.surfaceContainer
              : level.over
              ? AppColors.dangerSoft
              : level.near
              ? _watchTint
              : null;
          final fg = room.offline
              ? AppColors.text
              : level.over
              ? AppColors.danger
              : level.near
              ? AppColors.warning
              : AppColors.text;
          final reading = room.reading;
          return SizedBox(
            width: 140,
            child: DeckTile(
              color: color,
              foreground: fg,
              radius: 14,
              padding: const EdgeInsets.all(14),
              onTap: () => context.push('/sensors/${room.node.id}/history'),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    room.node.location,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                      fontSize: 13,
                      height: 1.2,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        room.offline || reading == null
                            ? '--'
                            : '${reading.temperature.round()}°',
                        style: const TextStyle(
                          fontSize: 32,
                          fontWeight: FontWeight.w800,
                          letterSpacing: -1.4,
                          height: 1,
                        ),
                      ),
                      Text(
                        room.offline
                            ? 'Sensor offline'
                            : reading == null
                            ? 'No reading yet'
                            : 'smoke ${reading.smokeLevel}',
                        style: TextStyle(
                          fontSize: 12,
                          color: fg.withValues(alpha: 0.7),
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}

class _RecentSensorActivity extends StatelessWidget {
  const _RecentSensorActivity({required this.reading});
  final SensorReading reading;
  @override
  Widget build(BuildContext context) => DeckTile(
    padding: const EdgeInsets.fromLTRB(18, 16, 18, 18),
    child: Column(
      children: [
        Row(
          children: [
            Expanded(
              child: _ReadingCell(
                icon: Icons.thermostat,
                label: 'Temperature',
                value: '${reading.temperature.toStringAsFixed(1)} C',
              ),
            ),
            Expanded(
              child: _ReadingCell(
                icon: Icons.water_drop_outlined,
                label: 'Humidity',
                value: '${reading.humidity.toStringAsFixed(0)}%',
              ),
            ),
          ],
        ),
        const SizedBox(height: 16),
        Row(
          children: [
            Expanded(
              child: _ReadingCell(
                icon: Icons.air,
                label: 'Smoke level',
                value: '${reading.smokeLevel}',
              ),
            ),
            Expanded(
              child: _ReadingCell(
                icon: Icons.local_fire_department_outlined,
                label: 'Flame',
                value: reading.flameDetected ? 'Detected' : 'Clear',
                alert: reading.flameDetected,
              ),
            ),
          ],
        ),
      ],
    ),
  );
}

class _ReadingCell extends StatelessWidget {
  const _ReadingCell({
    required this.icon,
    required this.label,
    required this.value,
    this.alert = false,
  });
  final IconData icon;
  final String label;
  final String value;
  final bool alert;
  @override
  Widget build(BuildContext context) => Row(
    children: [
      Container(
        width: 38,
        height: 38,
        decoration: BoxDecoration(
          color: alert ? DeckColors.alarm : AppColors.surfaceLow,
          borderRadius: BorderRadius.circular(12),
        ),
        child: Icon(
          icon,
          size: 20,
          color: alert ? Colors.white : AppColors.text,
        ),
      ),
      const SizedBox(width: 10),
      Expanded(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              label,
              style: TextStyle(fontSize: 12, color: AppColors.textMuted),
            ),
            Text(
              value,
              style: TextStyle(
                fontSize: 19,
                fontWeight: FontWeight.w800,
                color: alert ? DeckColors.alarm : AppColors.text,
                fontFeatures: const [FontFeature.tabularFigures()],
              ),
            ),
          ],
        ),
      ),
    ],
  );
}

/// What a lecturer does besides teaching: their own shifts and the drills.
/// Roll call has its own place in the dock.
class _LecturerLinks extends StatelessWidget {
  const _LecturerLinks();

  @override
  Widget build(BuildContext context) {
    Widget link(IconData icon, String title, String subtitle, String path) =>
        Expanded(
          child: DeckTile(
            padding: const EdgeInsets.all(14),
            onTap: () => context.push(path),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Icon(icon, size: 22),
                const SizedBox(height: 18),
                Text(
                  title,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontSize: 15,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                Text(
                  subtitle,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(fontSize: 12, color: AppColors.textMuted),
                ),
              ],
            ),
          ),
        );
    return Row(
      children: [
        link(
          Icons.calendar_month_outlined,
          'Duty roster',
          'Your shifts',
          '/roster',
        ),
        if (appSession.permissions?.contains('drill.respond') ?? true) ...[
          const SizedBox(width: 10),
          link(
            Icons.directions_run,
            'Drills',
            'Fire practice',
            '/operations/drills',
          ),
        ],
      ],
    );
  }
}

/// Hot work and the shift handover, the duty officer's other day-to-day records.
class _ShiftLinks extends StatelessWidget {
  const _ShiftLinks();

  @override
  Widget build(BuildContext context) {
    Widget link(
      IconData icon,
      String title,
      String subtitle,
      Widget page,
    ) => Expanded(
      child: DeckTile(
        padding: const EdgeInsets.all(14),
        onTap: () =>
            Navigator.of(context).push(MaterialPageRoute(builder: (_) => page)),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(icon, size: 22),
            const SizedBox(height: 18),
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  title,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontSize: 15,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                Text(
                  subtitle,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(fontSize: 12, color: AppColors.textMuted),
                ),
              ],
            ),
          ],
        ),
      ),
    );
    return Row(
      children: [
        link(
          Icons.local_fire_department_outlined,
          'Hot work',
          'Permits today',
          const HotWorkScreen(),
        ),
        const SizedBox(width: 10),
        link(
          Icons.swap_horiz_rounded,
          'Shift handover',
          'Read and leave notes',
          const ShiftHandoverScreen(),
        ),
      ],
    );
  }
}

class _SensorNodeList extends StatelessWidget {
  const _SensorNodeList({required this.nodes});
  final List<SensorNode> nodes;
  @override
  Widget build(BuildContext context) {
    return DeckTile(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Column(
        children: [
          for (final (index, node) in nodes.indexed) ...[
            if (index > 0)
              Divider(height: 1, indent: 64, color: AppColors.outlineVariant),
            ListTile(
              contentPadding: const EdgeInsets.symmetric(
                horizontal: 16,
                vertical: 2,
              ),
              leading: Container(
                width: 38,
                height: 38,
                decoration: BoxDecoration(
                  color: AppColors.surfaceLow,
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Icon(
                  Icons.sensors_outlined,
                  size: 20,
                  color: AppColors.text,
                ),
              ),
              title: Text(
                node.nodeCode,
                style: const TextStyle(fontWeight: FontWeight.w700),
              ),
              subtitle: Text(node.location),
              onTap: () => context.push('/sensors/${node.id}/history'),
              trailing: StatusBadge(
                label: '${node.healthStatus ?? 'Unknown'} · ${node.nodeStatus}',
                severity: (node.healthStatus ?? node.nodeStatus) == 'Online'
                    ? StatusSeverity.success
                    : ((node.healthStatus ?? node.nodeStatus) == 'Offline'
                          ? StatusSeverity.danger
                          : StatusSeverity.warning),
              ),
            ),
          ],
        ],
      ),
    );
  }
}

/// While a roll call runs: how many are safe, who needs help and who has not been heard from.
class _RollCallCard extends StatelessWidget {
  const _RollCallCard({required this.call});

  final RollCallStatus call;

  @override
  Widget build(BuildContext context) {
    // A plain card (orange tint for a practice); the check-in button is the blue.
    final fg = call.practice ? AppColors.warning : AppColors.text;
    final soft = call.practice
        ? AppColors.warning.withValues(alpha: 0.85)
        : AppColors.textMuted;
    return DeckTile(
      color: call.practice ? _watchTint : AppColors.surface,
      foreground: fg,
      radius: 14,
      padding: const EdgeInsets.fromLTRB(20, 18, 20, 20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(Icons.groups_outlined, size: 22),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  '${call.practice ? 'Practice roll call' : 'Roll call'} at ${call.point}',
                  style: const TextStyle(
                    fontSize: 15,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
            ],
          ),
          if (call.alertType != null) ...[
            const SizedBox(height: 4),
            Text(
              'Started by ${call.alertType}${call.alertRoom == null ? '' : ' in ${call.alertRoom}'}.',
              style: TextStyle(color: soft, fontSize: 13),
            ),
          ],
          const SizedBox(height: 14),
          Text.rich(
            TextSpan(
              text: '${call.safe}',
              children: [
                TextSpan(
                  text: ' safe',
                  style: TextStyle(fontSize: 20, color: soft, letterSpacing: 0),
                ),
              ],
            ),
            style: const TextStyle(
              fontSize: 52,
              fontWeight: FontWeight.w800,
              letterSpacing: -2,
              height: 1,
            ),
          ),
          const SizedBox(height: 6),
          Text(
            '${call.safe} safe, ${call.needsHelp.length} need help, ${call.missing.length} on duty not heard from.',
            style: TextStyle(color: soft, fontSize: 14),
          ),
          if (call.needsHelp.isNotEmpty)
            Text(
              'Need help: ${call.needsHelp.join(', ')}',
              style: const TextStyle(fontWeight: FontWeight.w700),
            ),
          if (call.inside.isNotEmpty)
            Text(
              'Signed in at a lab door, not checked in: ${call.inside.join(', ')}',
              style: const TextStyle(fontWeight: FontWeight.w700),
            ),
          if (call.missing.isNotEmpty)
            Text('Not heard from: ${call.missing.join(', ')}'),
          const SizedBox(height: 14),
          SizedBox(
            height: 50,
            child: FilledButton.icon(
              onPressed: call.checkInUrl.isEmpty
                  ? null
                  : () => launchUrl(
                      Uri.parse(call.checkInUrl),
                      mode: LaunchMode.externalApplication,
                    ),
              icon: const Icon(Icons.how_to_reg_outlined),
              label: const Text('Say I am safe'),
            ),
          ),
        ],
      ),
    );
  }
}

/// Soft orange behind a number or room that needs watching (not danger).
Color get _watchTint => DeckColors.watch.withValues(alpha: 0.16);
