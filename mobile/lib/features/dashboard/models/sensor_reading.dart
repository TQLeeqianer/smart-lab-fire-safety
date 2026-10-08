import '../../../core/time/operational_time.dart';

class SensorReading {
  const SensorReading({
    required this.id,
    required this.nodeId,
    required this.temperature,
    required this.humidity,
    required this.smokeLevel,
    required this.flameDetected,
    required this.recordedAt,
  });

  final int id;
  final int nodeId;
  final double temperature;
  final double humidity;
  final int smokeLevel;
  final bool flameDetected;
  final DateTime recordedAt;

  factory SensorReading.fromJson(Map<String, dynamic> json) => SensorReading(
    id: json['id'] as int,
    nodeId: json['node_id'] as int,
    temperature: _asDouble(json['temperature']),
    humidity: _asDouble(json['humidity']),
    smokeLevel: _asDouble(json['smoke_level']).toInt(),
    flameDetected:
        json['flame_detected'] == true || json['flame_detected'] == 1,
    recordedAt: OperationalTime.parse(json['recorded_at'] as String),
  );

  static double _asDouble(Object? value) => switch (value) {
    num() => value.toDouble(),
    String() => double.parse(value),
    _ => throw FormatException('Invalid numeric value: $value'),
  };
}
