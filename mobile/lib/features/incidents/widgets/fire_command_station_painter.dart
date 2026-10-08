import 'package:flutter/material.dart';

import '../models/command_station_state.dart';

class FireCommandStationPainter extends CustomPainter {
  const FireCommandStationPainter({
    required this.zone,
    required this.status,
    required this.phase,
  });

  final CommandStationZone zone;
  final CommandStationStatus status;
  final double phase;

  static const _ink = Color(0xFF20242B);
  static const _wall = Color(0xFFB7A99A);
  static const _floor = Color(0xFF60584F);
  static const _floorLight = Color(0xFF7A7065);
  static const _red = Color(0xFFC51A23);
  static const _gold = Color(0xFFF1B82D);
  static const _navy = Color(0xFF1D3045);

  @override
  void paint(Canvas canvas, Size size) {
    final scale = size.width / 320;
    canvas.save();
    canvas.scale(scale);
    const scene = Size(320, 180);

    _rect(canvas, Offset.zero & scene, _ink);
    _rect(canvas, const Rect.fromLTWH(12, 14, 296, 75), _wall);
    _rect(
      canvas,
      const Rect.fromLTWH(18, 22, 284, 58),
      const Color(0xFFD3C8B8),
    );
    _diamond(canvas, const Offset(160, 128), 150, 62, _floor);
    _diamond(canvas, const Offset(160, 120), 138, 55, _floorLight);
    _backWallDetails(canvas);
    _stationEquipment(canvas);
    _firefighter(canvas, const Offset(160, 125));
    _signal(canvas, const Offset(282, 30));
    canvas.restore();
  }

  void _backWallDetails(Canvas canvas) {
    if (zone == CommandStationZone.incident) {
      _rect(
        canvas,
        const Rect.fromLTWH(80, 30, 160, 38),
        const Color(0xFF35536D),
      );
      _rect(
        canvas,
        const Rect.fromLTWH(87, 36, 146, 26),
        const Color(0xFF89BFD1),
      );
      _rect(
        canvas,
        const Rect.fromLTWH(95, 42, 52, 4),
        const Color(0xFFF3E6B4),
      );
      _rect(
        canvas,
        const Rect.fromLTWH(155, 49, 60, 4),
        const Color(0xFFC51A23),
      );
    } else if (zone == CommandStationZone.sensor) {
      for (var x = 76; x <= 206; x += 52) {
        _rect(canvas, Rect.fromLTWH(x.toDouble(), 30, 38, 34), _ink);
        _rect(
          canvas,
          Rect.fromLTWH(x + 5.0, 35, 28, 19),
          const Color(0xFF7BC7D5),
        );
      }
    } else if (zone == CommandStationZone.asset) {
      _locker(canvas, 62, 27);
      _locker(canvas, 105, 27);
      _locker(canvas, 148, 27);
      _locker(canvas, 191, 27);
    } else if (zone == CommandStationZone.duty) {
      _rect(
        canvas,
        const Rect.fromLTWH(72, 31, 176, 40),
        const Color(0xFF6E4026),
      );
      for (var x = 80; x <= 210; x += 64) {
        _rect(
          canvas,
          Rect.fromLTWH(x.toDouble(), 36, 48, 24),
          const Color(0xFF263F58),
        );
        _rect(
          canvas,
          Rect.fromLTWH(x + 4.0, 37, 40, 8),
          const Color(0xFFE7E1D7),
        );
      }
    } else if (zone == CommandStationZone.notification) {
      _rect(canvas, const Rect.fromLTWH(100, 28, 120, 42), _ink);
      _rect(
        canvas,
        const Rect.fromLTWH(108, 35, 104, 26),
        const Color(0xFF3C6E84),
      );
      _rect(
        canvas,
        const Rect.fromLTWH(122, 43, 54, 4),
        const Color(0xFF9EE0D8),
      );
    } else {
      _rect(
        canvas,
        const Rect.fromLTWH(82, 28, 156, 42),
        const Color(0xFF74452B),
      );
      for (var x = 92; x <= 202; x += 34) {
        _rect(
          canvas,
          Rect.fromLTWH(x.toDouble(), 35, 22, 27),
          const Color(0xFFC5A66A),
        );
      }
    }
  }

  void _stationEquipment(Canvas canvas) {
    switch (zone) {
      case CommandStationZone.incident:
        _table(canvas, const Offset(160, 119), 94, 38);
      case CommandStationZone.sensor:
        _console(canvas, const Offset(160, 117));
      case CommandStationZone.asset:
        _equipmentRack(canvas, const Offset(160, 118));
      case CommandStationZone.duty:
        _table(canvas, const Offset(160, 120), 72, 30);
      case CommandStationZone.notification:
        _console(canvas, const Offset(160, 117));
      case CommandStationZone.report:
        _desk(canvas, const Offset(160, 117));
    }
  }

  void _firefighter(Canvas canvas, Offset point) {
    final bob = status == CommandStationStatus.waiting
        ? 0.0
        : (phase < .5 ? -2.5 : 0.0);
    final center = point.translate(0, bob);
    canvas.drawCircle(
      center.translate(0, -24),
      11,
      Paint()..color = const Color(0xFFF0C19E),
    );
    _rect(
      canvas,
      Rect.fromCenter(center: center.translate(0, -37), width: 28, height: 11),
      _red,
    );
    _rect(
      canvas,
      Rect.fromCenter(center: center.translate(0, -2), width: 27, height: 28),
      _navy,
    );
    _rect(
      canvas,
      Rect.fromCenter(center: center.translate(-7, 17), width: 8, height: 16),
      _navy,
    );
    _rect(
      canvas,
      Rect.fromCenter(center: center.translate(7, 17), width: 8, height: 16),
      _navy,
    );
    _rect(
      canvas,
      Rect.fromCenter(center: center.translate(0, 0), width: 27, height: 4),
      _gold,
    );
  }

  void _signal(Canvas canvas, Offset point) {
    final color = switch (status) {
      CommandStationStatus.attention => _red,
      CommandStationStatus.processing => _gold,
      CommandStationStatus.completed => const Color(0xFF379967),
      CommandStationStatus.waiting => const Color(0xFF808891),
    };
    canvas.drawCircle(point, 11, Paint()..color = _ink);
    canvas.drawCircle(point, 7, Paint()..color = color);
  }

  void _table(Canvas canvas, Offset center, double width, double height) {
    _rect(
      canvas,
      Rect.fromCenter(center: center, width: width, height: height),
      const Color(0xFF643B24),
    );
    _rect(
      canvas,
      Rect.fromCenter(
        center: center.translate(0, -4),
        width: width - 10,
        height: height - 10,
      ),
      const Color(0xFF925B32),
    );
  }

  void _console(Canvas canvas, Offset center) {
    _desk(canvas, center);
    _rect(
      canvas,
      Rect.fromCenter(center: center.translate(0, -25), width: 56, height: 26),
      _ink,
    );
    _rect(
      canvas,
      Rect.fromCenter(center: center.translate(0, -25), width: 44, height: 16),
      const Color(0xFF7BC7D5),
    );
  }

  void _desk(Canvas canvas, Offset center) => _table(canvas, center, 82, 34);

  void _equipmentRack(Canvas canvas, Offset center) {
    _rect(
      canvas,
      Rect.fromCenter(center: center, width: 96, height: 46),
      const Color(0xFF492D29),
    );
    for (var x = -34; x <= 34; x += 34) {
      _rect(
        canvas,
        Rect.fromCenter(
          center: center.translate(x.toDouble(), -5),
          width: 20,
          height: 26,
        ),
        _red,
      );
    }
  }

  void _locker(Canvas canvas, double x, double y) {
    _rect(canvas, Rect.fromLTWH(x, y, 34, 43), const Color(0xFF8B1D21));
    _rect(canvas, Rect.fromLTWH(x + 5, y + 7, 24, 3), const Color(0xFFF0B82E));
  }

  void _diamond(
    Canvas canvas,
    Offset center,
    double width,
    double height,
    Color color,
  ) {
    final path = Path()
      ..moveTo(center.dx, center.dy - height / 2)
      ..lineTo(center.dx + width / 2, center.dy)
      ..lineTo(center.dx, center.dy + height / 2)
      ..lineTo(center.dx - width / 2, center.dy)
      ..close();
    canvas.drawPath(path, Paint()..color = color);
  }

  void _rect(Canvas canvas, Rect rect, Color color) =>
      canvas.drawRect(rect, Paint()..color = color);

  @override
  bool shouldRepaint(covariant FireCommandStationPainter oldDelegate) {
    return oldDelegate.status != status ||
        oldDelegate.phase != phase ||
        oldDelegate.zone != zone;
  }
}
