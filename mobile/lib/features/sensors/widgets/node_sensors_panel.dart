import 'package:flutter/material.dart';

import '../../../core/theme/app_colors.dart';

enum _Level { idle, ok, warn, alarm }

/// One sensor node carries three sensors. Each row says what it watches in plain words (temperature, smoke or gas,
/// flame) and what it sees now, so a lab manager can tell a gas leak from a fire. Part names stay in small print.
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
    final hot = t != null && t >= temperatureLimit;
    final smoky = s != null && s >= smokeLimit;
    // What the person looking should do, from the three together. Only for a live reading.
    final advice = stale
        ? null
        : f == true
        ? 'Flame seen: get everyone out now and call 999 (Bomba).'
        : smoky
        ? 'Smoke or gas but no flame: it may be a leak. Open the windows, shut the gas valve, do not switch electrical equipment on or off, and keep people out.'
        : hot
        ? 'Too hot but no smoke or flame: check the room for equipment that is overheating.'
        : null;
    final text = Theme.of(context).textTheme;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (advice != null) ...[
          Container(
            key: const Key('sensor-advice'),
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: AppColors.danger.withValues(alpha: 0.14),
              borderRadius: BorderRadius.circular(12),
            ),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Icon(
                  Icons.warning_amber_rounded,
                  size: 18,
                  color: AppColors.danger,
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    advice,
                    style: text.bodySmall?.copyWith(
                      color: AppColors.danger,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 8),
        ],
        _SensorRow(
          key: const Key('sensor-temperature'),
          icon: Icons.thermostat,
          name: 'Temperature',
          value: t == null ? '--' : '${_fmt(t)} °C',
          level: t == null
              ? _Level.idle
              : hot
              ? _Level.alarm
              : t >= temperatureLimit * 0.85
              ? _Level.warn
              : _Level.ok,
          state: t == null
              ? 'No reading'
              : hot
              ? 'Too hot'
              : t >= temperatureLimit * 0.85
              ? 'Getting warm'
              : 'Normal',
          note:
              'Alarm at ${_fmt(temperatureLimit)} °C${humidity == null ? '' : ' · humidity ${_fmt(humidity!)}%'} · DHT22 sensor',
          bar: t == null ? null : (t / temperatureLimit).clamp(0.0, 1.0),
          stale: stale,
        ),
        const SizedBox(height: 8),
        _SensorRow(
          key: const Key('sensor-smoke'),
          icon: Icons.cloud_outlined,
          name: 'Smoke or gas',
          value: s == null
              ? '--'
              : smoky
              ? 'Detected'
              : s >= smokeLimit * 0.7
              ? 'Rising'
              : 'Clear',
          level: s == null
              ? _Level.idle
              : smoky
              ? _Level.alarm
              : s >= smokeLimit * 0.7
              ? _Level.warn
              : _Level.ok,
          state: s == null
              ? 'No reading'
              : smoky
              ? 'Above alarm level'
              : s >= smokeLimit * 0.7
              ? 'Near alarm level'
              : 'Normal',
          note:
              '${s == null ? 'Alarm' : 'Reading $s, alarm'} at $smokeLimit · MQ-2 sensor',
          bar: s == null ? null : (s / smokeLimit).clamp(0.0, 1.0),
          stale: stale,
        ),
        const SizedBox(height: 8),
        _SensorRow(
          key: const Key('sensor-flame'),
          icon: Icons.local_fire_department_outlined,
          name: 'Flame',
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
              : 'Normal',
          note:
              '${flameAlarm ? 'Any flame raises the alarm' : 'Flame alarm is off'} · flame sensor',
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
    required this.value,
    required this.level,
    required this.state,
    required this.note,
    required this.stale,
    this.bar,
  });

  final IconData icon;
  final String name;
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
