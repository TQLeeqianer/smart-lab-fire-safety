import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../models/command_station_state.dart';

class FireCommandStation extends StatefulWidget {
  const FireCommandStation({
    super.key,
    required this.state,
    required this.onZoneSelected,
    required this.onTaskSelected,
  });

  final CommandStationState state;
  final ValueChanged<CommandStationZone> onZoneSelected;
  final ValueChanged<ResponseTask> onTaskSelected;

  @override
  State<FireCommandStation> createState() => _FireCommandStationState();
}

class _FireCommandStationState extends State<FireCommandStation>
    with SingleTickerProviderStateMixin {
  late final AnimationController _controller;

  @override
  void initState() {
    super.initState();
    _controller = AnimationController(
      vsync: this,
      duration: const Duration(milliseconds: 1800),
    )..repeat();
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AspectRatio(
    key: const Key('command-station'),
    aspectRatio: 4 / 3,
    child: ClipRRect(
      key: const Key('fire-command-scene'),
      borderRadius: BorderRadius.circular(16),
      child: Stack(
        fit: StackFit.expand,
        children: [
          Image.asset(
            'assets/images/fire_command_station.png',
            fit: BoxFit.cover,
            semanticLabel: 'Fire Command Station',
          ),
          AnimatedBuilder(
            animation: _controller,
            builder: (context, _) => LayoutBuilder(
              builder: (context, constraints) => Stack(
                children: [
                  for (final zone in CommandStationZone.values)
                    _StationHotspot(
                      zone: zone,
                      bounds: _StationHotspot.fractionalBounds(
                        zone,
                        constraints,
                      ),
                      zoneState: widget.state.zone(zone),
                      onTap: () => widget.onZoneSelected(zone),
                    ),
                  for (final entry in widget.state.activeTasks.indexed)
                    _MovingResponder(
                      task: entry.$2,
                      appearance: entry.$1 % 6,
                      phase: _controller.value,
                      size: constraints.biggest,
                      onTap: () => widget.onTaskSelected(entry.$2),
                    ),
                  Positioned(
                    top: 12,
                    left: 12,
                    child: _ActiveTaskCount(
                      count: widget.state.activeTasks.length,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    ),
  );
}

class _MovingResponder extends StatelessWidget {
  const _MovingResponder({
    required this.task,
    required this.appearance,
    required this.phase,
    required this.size,
    required this.onTap,
  });

  final ResponseTask task;
  final int appearance;
  final double phase;
  final Size size;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final anchor = _anchors[task.zone]!;
    final wave = math.sin(phase * math.pi * 2);
    final isMoving = task.status != CommandStationStatus.completed;
    final pace = isMoving ? wave * 7 : wave * 1.5;
    final bob = task.status == CommandStationStatus.waiting
        ? wave * .8
        : wave * 2;
    return AnimatedPositioned(
      duration: const Duration(milliseconds: 700),
      curve: Curves.easeInOut,
      left: anchor.dx * size.width - 40,
      top: anchor.dy * size.height - 52,
      width: 80,
      height: 104,
      child: Transform.translate(
        offset: Offset(pace, bob),
        child: GestureDetector(
          key: Key('response-task-${task.id}'),
          behavior: HitTestBehavior.opaque,
          onTap: onTap,
          child: Tooltip(
            message: '${task.title}: ${task.detail}',
            child: Column(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                _TaskLabel(label: task.activityLabel, status: task.status),
                SizedBox(
                  width: 50,
                  height: 76,
                  child: Image.asset(
                    _assetPath(isMoving),
                    fit: BoxFit.contain,
                    filterQuality: FilterQuality.none,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  String _assetPath(bool isMoving) {
    final pose = isMoving && phase >= .5 ? '_walk' : '';
    return 'assets/images/agents/firefighter$pose'
        '_$appearance.png';
  }

  static const _anchors = <CommandStationZone, Offset>{
    CommandStationZone.incident: Offset(.23, .20),
    CommandStationZone.duty: Offset(.76, .21),
    CommandStationZone.asset: Offset(.23, .44),
    CommandStationZone.notification: Offset(.78, .44),
    CommandStationZone.sensor: Offset(.22, .70),
    CommandStationZone.report: Offset(.50, .70),
  };
}

class _ActiveTaskCount extends StatelessWidget {
  const _ActiveTaskCount({required this.count});

  final int count;

  @override
  Widget build(BuildContext context) => DecoratedBox(
    decoration: BoxDecoration(
      color: Colors.black87,
      borderRadius: BorderRadius.circular(4),
      border: Border.all(color: Colors.white38),
    ),
    child: Padding(
      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 4),
      child: Text(
        '$count active task${count == 1 ? '' : 's'}',
        style: const TextStyle(color: Colors.white, fontSize: 9),
      ),
    ),
  );
}

class _TaskLabel extends StatelessWidget {
  const _TaskLabel({required this.label, required this.status});

  final String label;
  final CommandStationStatus status;

  @override
  Widget build(BuildContext context) => DecoratedBox(
    decoration: BoxDecoration(
      color: status == CommandStationStatus.attention
          ? const Color(0xFFC51A23)
          : Colors.black87,
      borderRadius: BorderRadius.circular(3),
    ),
    child: Padding(
      padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 2),
      child: Text(
        label,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: const TextStyle(color: Colors.white, fontSize: 8),
      ),
    ),
  );
}

class _StationHotspot extends StatelessWidget {
  const _StationHotspot({
    required this.zone,
    required this.bounds,
    required this.zoneState,
    required this.onTap,
  });

  final CommandStationZone zone;
  final Rect bounds;
  final CommandStationZoneState zoneState;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Positioned(
      left: bounds.left,
      top: bounds.top,
      width: bounds.width,
      height: bounds.height,
      child: Semantics(
        button: true,
        label: zoneState.title,
        child: Tooltip(
          message: '${zoneState.title}: ${zoneState.detail}',
          child: Material(
            color: Colors.transparent,
            child: InkWell(
              key: Key('station-zone-${zone.name}'),
              onTap: onTap,
              splashColor: Colors.white24,
              highlightColor: Colors.transparent,
              child: Align(
                alignment: Alignment.topRight,
                child: Padding(
                  padding: const EdgeInsets.all(8),
                  child: _StatusMarker(status: zoneState.status),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  static const _fractions = <CommandStationZone, Rect>{
    CommandStationZone.incident: Rect.fromLTWH(.04, .03, .36, .29),
    CommandStationZone.duty: Rect.fromLTWH(.58, .03, .38, .29),
    CommandStationZone.asset: Rect.fromLTWH(.04, .33, .36, .23),
    CommandStationZone.notification: Rect.fromLTWH(.61, .33, .35, .23),
    CommandStationZone.sensor: Rect.fromLTWH(.04, .57, .34, .28),
    CommandStationZone.report: Rect.fromLTWH(.39, .57, .23, .28),
  };

  static Rect fractionalBounds(
    CommandStationZone zone,
    BoxConstraints constraints,
  ) {
    final fraction = _fractions[zone]!;
    return Rect.fromLTWH(
      fraction.left * constraints.maxWidth,
      fraction.top * constraints.maxHeight,
      fraction.width * constraints.maxWidth,
      fraction.height * constraints.maxHeight,
    );
  }
}

class _StatusMarker extends StatelessWidget {
  const _StatusMarker({required this.status});

  final CommandStationStatus status;

  @override
  Widget build(BuildContext context) => Container(
    width: 18,
    height: 18,
    decoration: BoxDecoration(
      color: Colors.black54,
      shape: BoxShape.circle,
      border: Border.all(color: Colors.white70),
    ),
    padding: const EdgeInsets.all(4),
    child: DecoratedBox(
      decoration: BoxDecoration(color: _color, shape: BoxShape.circle),
    ),
  );

  Color get _color => switch (status) {
    CommandStationStatus.attention => const Color(0xFFC51A23),
    CommandStationStatus.processing => const Color(0xFFF1B82D),
    CommandStationStatus.completed => const Color(0xFF379967),
    CommandStationStatus.waiting => const Color(0xFF808891),
  };
}
