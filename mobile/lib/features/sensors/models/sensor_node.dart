class SensorNode {
  const SensorNode({
    required this.id,
    required this.nodeCode,
    required this.location,
    required this.smokeThreshold,
    required this.temperatureThreshold,
    required this.flameThreshold,
    required this.nodeStatus,
  });

  final int id;
  final String nodeCode;
  final String location;
  final int smokeThreshold;
  final double temperatureThreshold;
  final bool flameThreshold;
  final String nodeStatus;
}
