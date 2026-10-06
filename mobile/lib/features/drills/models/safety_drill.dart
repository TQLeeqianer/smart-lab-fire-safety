import 'safety_drill_task.dart';

class SafetyDrill {
  const SafetyDrill({
    required this.id,
    required this.reference,
    required this.areaId,
    required this.alertEventId,
    required this.scenario,
    required this.status,
    required this.source,
    required this.isSimulation,
    required this.areaName,
    required this.areaCode,
    required this.tasks,
    this.startedAt,
    this.completedAt,
    this.resolutionOutcome,
    this.resolutionRemarks,
  });

  final int id;
  final String reference;
  final int areaId;
  final int? alertEventId;
  final String scenario;
  final String status;
  final String source;
  final bool isSimulation;
  final String areaName;
  final String areaCode;
  final List<SafetyDrillTask> tasks;
  final DateTime? startedAt;
  final DateTime? completedAt;
  final String? resolutionOutcome;
  final String? resolutionRemarks;

  factory SafetyDrill.fromJson(Map<String, dynamic> json) {
    final area = json['area'] as Map<String, dynamic>? ?? const {};
    return SafetyDrill(
      id: _asInt(json['id']),
      reference: json['reference'] as String? ?? 'Reference unavailable',
      areaId: _asInt(json['area_id']),
      alertEventId: json['alert_event_id'] == null
          ? null
          : _asInt(json['alert_event_id']),
      scenario: json['scenario'] as String? ?? 'Scenario unavailable',
      status: json['status'] as String? ?? 'Unknown',
      source: json['source'] as String? ?? 'unknown',
      isSimulation:
          json['is_simulation'] as bool? ?? json['source'] == 'simulation',
      areaName: area['name'] as String? ?? 'Area unavailable',
      areaCode: area['code'] as String? ?? '',
      tasks: (json['tasks'] as List<dynamic>? ?? const [])
          .map((item) => SafetyDrillTask.fromJson(item as Map<String, dynamic>))
          .toList(),
      startedAt: _asDate(json['started_at']),
      completedAt: _asDate(json['completed_at']),
      resolutionOutcome: json['resolution_outcome'] as String?,
      resolutionRemarks: json['resolution_remarks'] as String?,
    );
  }

  SafetyDrill copyWith({List<SafetyDrillTask>? tasks}) => SafetyDrill(
    id: id,
    reference: reference,
    areaId: areaId,
    alertEventId: alertEventId,
    scenario: scenario,
    status: status,
    source: source,
    isSimulation: isSimulation,
    areaName: areaName,
    areaCode: areaCode,
    tasks: tasks ?? this.tasks,
    startedAt: startedAt,
    completedAt: completedAt,
    resolutionOutcome: resolutionOutcome,
    resolutionRemarks: resolutionRemarks,
  );
}

int _asInt(dynamic value) => switch (value) {
  int number => number,
  num number => number.toInt(),
  String text => int.parse(text),
  _ => 0,
};

DateTime? _asDate(dynamic value) =>
    value is String ? DateTime.tryParse(value) : null;
