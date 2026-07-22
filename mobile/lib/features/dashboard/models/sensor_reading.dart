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
    temperature: (json['temperature'] as num).toDouble(),
    humidity: (json['humidity'] as num).toDouble(),
    smokeLevel: (json['smoke_level'] as num).toInt(),
    flameDetected:
        json['flame_detected'] == true || json['flame_detected'] == 1,
    recordedAt: DateTime.parse(json['recorded_at'] as String),
  );
}
