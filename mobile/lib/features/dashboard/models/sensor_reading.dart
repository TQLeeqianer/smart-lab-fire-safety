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
}
