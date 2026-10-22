import '../../dashboard/models/sensor_reading.dart';

class SensorNode {
  const SensorNode({
    required this.id,
    required this.nodeCode,
    required this.location,
    required this.smokeThreshold,
    required this.temperatureThreshold,
    required this.flameThreshold,
    required this.nodeStatus,
    this.healthStatus,
    this.latestReading,
  });

  final int id;
  final String nodeCode;
  final String location;
  final int smokeThreshold;
  final double temperatureThreshold;
  final bool flameThreshold;
  final String nodeStatus;
  final String? healthStatus;
  final SensorReading? latestReading;

  factory SensorNode.fromJson(Map<String, dynamic> json) {
    return SensorNode(
      id: json['id'] as int,
      nodeCode: json['node_code'] as String,
      location: json['location'] as String,
      smokeThreshold: (json['smoke_threshold'] as num).toInt(),
      temperatureThreshold: double.parse(
        json['temperature_threshold'].toString(),
      ),
      flameThreshold: json['flame_threshold'] as bool,
      nodeStatus: json['node_status'] as String,
      healthStatus: json['health_status'] as String?,
      latestReading: json['latest_reading'] is Map<String, dynamic>
          ? SensorReading.fromJson(
              json['latest_reading'] as Map<String, dynamic>,
            )
          : null,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'node_code': nodeCode,
      'location': location,
      'smoke_threshold': smokeThreshold,
      'temperature_threshold': temperatureThreshold,
      'flame_threshold': flameThreshold,
      'node_status': nodeStatus,
    };
  }
}
