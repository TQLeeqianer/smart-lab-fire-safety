import 'package:flutter/material.dart';

import '../../../core/theme/app_colors.dart';

enum _Level { idle, ok, warn, alarm }

/// One sensor node carries three sensors. Each gets its own row with its latest value and what that value means,
/// so the gas sensor (MQ-2) and the flame sensor are seen on their own, not hidden inside one "sensor".
class NodeSensorsPanel extends StatelessWidget {
  const NodeSensorsPanel({
    super.key,
    required this.temperatureLimit,
    required this.smokeLimit,
    required this.flameAlarm,
    this.temperature,
    this.humidity,
    this.smoke,
    this.flame,
    this.stale = false,
  });

  final double? temperature;
  final double? humidity;
  final int? smoke;
  final bool? flame;
  final double temperatureLimit;
  final int smokeLimit;
  final bool flameAlarm;

  /// The node has gone quiet, so the values are its last ones, not live.
  final bool stale;

  static String _fmt(double value) {
    final text = value.toStringAsFixed(1);
    return text.endsWith('.0') ? text.substring(0, text.length - 2) : text;
  }

  @override
  Widget build(BuildContext context) {
    final t = temperature;
    final s = smoke;
    final f = flame;
    return Column(
      children: [
        _SensorRow(
          key: const Key('sensor-dht22'),
          icon: Icons.thermostat,
          name: 'DHT22',
          what: 'Temperature and humidity',
          value: t == null
              ? '--'
              : '${_fmt(t)} °C${humidity == null ? '' : ' · ${_fmt(humidity!)}%'}',
          level: t == null
              ? _Level.idle
              : t >= temperatureLimit
              ? _Level.alarm
              : _Level.ok,
          state: t == null
              ? 'No reading'
              : t >= temperatureLimit
              ? 'Above alarm level'
              : 'Normal',
          note: 'Alarm at ${_fmt(temperatureLimit)} °C',
          bar: t == null ? null : (t / temperatureLimit).clamp(0.0, 1.0),
          stale: stale,
        ),
        const SizedBox(height: 8),
        _SensorRow(
          key: const Key('sensor-mq2'),
          icon: Icons.cloud_outlined,
          name: 'MQ-2',
          what: 'Smoke and gas',
          value: s == null ? '--' : '$s',
          level: s == null
              ? _Level.idle
              : s >= smokeLimit
              ? _Level.alarm
              : s >= smokeLimit * 0.7
              ? _Level.warn
              : _Level.ok,
          state: s == null
              ? 'No reading'
              : s >= smokeLimit
              ? 'Smoke or gas found'
              : s >= smokeLimit * 0.7
              ? 'Rising'
              : 'Clear',
          note: 'Alarm at $smokeLimit (0 to 4095)',
          bar: s == null ? null : (s / smokeLimit).clamp(0.0, 1.0),
          stale: stale,
        ),
        const SizedBox(height: 8),
        _SensorRow(
          key: const Key('sensor-flame'),
          icon: Icons.local_fire_department_outlined,
          name: 'Flame sensor',
          what: 'Visible flame',
          value: f == null
              ? '--'
              : f
              ? 'Flame seen'
              : 'No flame',
          level: f == null
              ? _Level.idle
              : f
              ? _Level.alarm
              : _Level.ok,
          state: f == null
              ? 'No reading'
              : f
              ? (flameAlarm ? 'Fire' : 'Seen, alarm off')
              : 'Clear',
          note: flameAlarm
              ? 'Any flame raises the alarm'
              : 'Flame alarm is off',
          stale: stale,
        ),
      ],
    );
  }
}

class _SensorRow extends StatelessWidget {
  const _SensorRow({
    super.key,
    required this.icon,
    required this.name,
    required this.what,
    required this.value,
    required this.level,
    required this.state,
    required this.note,
    required this.stale,
    this.bar,
  });

  final IconData icon;
  final String name;
  final String what;
  final String value;
  final _Level level;
  final String state;
  final String note;
  final double? bar;
  final bool stale;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final color = switch (level) {
      _Level.ok => AppColors.success,
      _Level.warn => AppColors.warning,
      _Level.alarm => AppColors.danger,
      _Level.idle => AppColors.textMuted,
    };
    final edge = switch (level) {
      _Level.warn || _Level.alarm => color.withValues(alpha: 0.55),
      _ => Colors.transparent,
    };
    return Container(
      padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
      decoration: BoxDecoration(
        color: AppColors.surfaceContainer,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: edge),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(
                icon,
                size: 20,
                color: level == _Level.ok ? AppColors.textMuted : color,
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      name,
                      style: text.titleSmall?.copyWith(
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    Text(
                      what,
                      style: text.labelSmall?.copyWith(
                        color: AppColors.textMuted,
                      ),
                    ),
                  ],
                ),
              ),
              Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Text(
                    value,
                    style: text.titleMedium?.copyWith(
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  Text(
                    stale && level != _Level.idle ? 'Last reading' : state,
                    style: text.labelSmall?.copyWith(
                      color: stale ? AppColors.textMuted : color,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ],
              ),
            ],
          ),
          if (bar != null) ...[
            const SizedBox(height: 8),
            Padding(
              padding: const EdgeInsets.only(left: 30),
              child: ClipRRect(
                borderRadius: BorderRadius.circular(99),
                child: LinearProgressIndicator(
                  value: bar,
                  minHeight: 4,
                  color: color,
                  backgroundColor: AppColors.outlineVariant,
                ),
              ),
            ),
          ],
          const SizedBox(height: 4),
          Padding(
            padding: const EdgeInsets.only(left: 30),
            child: Text(
              note,
              style: text.labelSmall?.copyWith(color: AppColors.textMuted),
            ),
          ),
        ],
      ),
    );
  }
}
