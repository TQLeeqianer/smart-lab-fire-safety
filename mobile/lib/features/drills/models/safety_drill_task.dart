class SafetyDrillTask {
  const SafetyDrillTask({
    required this.id,
    required this.drillId,
    required this.sequence,
    required this.code,
    required this.title,
    required this.safetyNote,
    required this.required,
    required this.status,
    required this.lockVersion,
    required this.canUpdate,
    required this.permittedTransitions,
    this.assignedAt,
    this.startedAt,
    this.completedAt,
    this.outcomeNote,
    this.assignee,
  });

  final int id;
  final int drillId;
  final int sequence;
  final String code;
  final String title;
  final String safetyNote;
  final bool required;
  final String status;
  final int lockVersion;
  final bool canUpdate;
  final List<String> permittedTransitions;
  final DateTime? assignedAt;
  final DateTime? startedAt;
  final DateTime? completedAt;
  final String? outcomeNote;
  final String? assignee;

  factory SafetyDrillTask.fromJson(Map<String, dynamic> json) {
    final assignedTo = json['assigned_to'] as Map<String, dynamic>?;
    return SafetyDrillTask(
      id: _asInt(json['id']),
      drillId: _asInt(json['safety_drill_id']),
      sequence: _asInt(json['sequence']),
      code: json['code'] as String? ?? '',
      title: json['title'] as String? ?? 'Untitled task',
      safetyNote: json['safety_note'] as String? ?? '',
      required: json['required'] as bool? ?? false,
      status: json['status'] as String? ?? 'Pending',
      lockVersion: _asInt(json['lock_version']),
      canUpdate: json['can_update'] as bool? ?? false,
      permittedTransitions:
          (json['permitted_transitions'] as List<dynamic>? ?? const [])
              .cast<String>(),
      assignedAt: _asDate(json['assigned_at']),
      startedAt: _asDate(json['started_at']),
      completedAt: _asDate(json['completed_at']),
      outcomeNote: json['outcome_note'] as String?,
      assignee: assignedTo?['name'] as String?,
    );
  }

  SafetyDrillTask copyWith({
    String? status,
    int? lockVersion,
    bool? canUpdate,
    List<String>? permittedTransitions,
    DateTime? assignedAt,
    DateTime? startedAt,
    DateTime? completedAt,
    String? outcomeNote,
  }) => SafetyDrillTask(
    id: id,
    drillId: drillId,
    sequence: sequence,
    code: code,
    title: title,
    safetyNote: safetyNote,
    required: required,
    status: status ?? this.status,
    lockVersion: lockVersion ?? this.lockVersion,
    canUpdate: canUpdate ?? this.canUpdate,
    permittedTransitions: permittedTransitions ?? this.permittedTransitions,
    assignedAt: assignedAt ?? this.assignedAt,
    startedAt: startedAt ?? this.startedAt,
    completedAt: completedAt ?? this.completedAt,
    outcomeNote: outcomeNote ?? this.outcomeNote,
    assignee: assignee,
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
