import '../../../core/time/operational_time.dart';

class ReplayEvent {
  const ReplayEvent({
    required this.id,
    required this.type,
    required this.occurredAt,
    required this.label,
    required this.state,
    required this.payload,
  });

  final String id;
  final String type;
  final DateTime occurredAt;
  final String label;
  final String state;
  final Map<String, dynamic> payload;

  String? get actor => payload['actor'] as String?;
  String? get channel => payload['channel'] as String?;
  String? get deliveryStatus => payload['status'] as String?;
  String? get remarks => payload['remarks'] as String?;

  factory ReplayEvent.fromJson(Map<String, dynamic> json) => ReplayEvent(
    id: json['id'] as String,
    type: json['type'] as String,
    occurredAt: OperationalTime.parse(json['occurred_at'] as String),
    label: json['label'] as String,
    state: json['state'] as String,
    payload: Map<String, dynamic>.from(
      json['payload'] as Map<String, dynamic>? ?? const {},
    ),
  );
}

class IncidentReplay {
  const IncidentReplay({
    required this.alertId,
    required this.reference,
    required this.areaId,
    required this.areaName,
    required this.source,
    required this.events,
    required this.missingEvidence,
  });

  final int alertId;
  final String reference;
  final int areaId;
  final String areaName;
  final String source;
  final List<ReplayEvent> events;
  final List<String> missingEvidence;

  factory IncidentReplay.fromJson(Map<String, dynamic> json) {
    final alert = json['alert'] as Map<String, dynamic>;

    return IncidentReplay(
      alertId: alert['id'] as int,
      reference: alert['reference'] as String,
      areaId: alert['area_id'] as int,
      areaName: alert['area_name'] as String,
      source: alert['source'] as String,
      events: (json['events'] as List<dynamic>? ?? const [])
          .map((event) => ReplayEvent.fromJson(event as Map<String, dynamic>))
          .toList(growable: false),
      missingEvidence: (json['missing_evidence'] as List<dynamic>? ?? const [])
          .cast<String>(),
    );
  }
}
