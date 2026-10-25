import '../../../core/time/operational_time.dart';

/// What the web alert page shows beside an alert: how far the response has
/// got, how sure the alarm is, how to fight the fire, who is in the room and
/// any hot work going on there.
class AlertBriefing {
  const AlertBriefing({
    this.room,
    this.building,
    this.steps = const [],
    this.escalation,
    this.confidence,
    this.trend,
    this.advice,
    this.peopleInside = const [],
    this.responders = const [],
    this.hotWork,
    this.atRiskTotal = 0,
    this.atRisk = const [],
    this.canClose = false,
  });

  final String? room;
  final String? building;
  final List<BriefingStep> steps;
  final Escalation? escalation;
  final AlertConfidence? confidence;
  final String? trend;
  final FireAdvice? advice;
  final List<PersonInside> peopleInside;

  /// People who said they are handling the alert, first one first.
  final List<Responder> responders;
  final HotWorkNote? hotWork;
  final double atRiskTotal;
  final List<AtRiskItem> atRisk;
  final bool canClose;

  factory AlertBriefing.fromJson(Map<String, dynamic> json) {
    final escalation = json['escalation'] as Map<String, dynamic>?;
    final confidence = json['confidence'] as Map<String, dynamic>?;
    final advice = json['advice'] as Map<String, dynamic>?;
    final hotWork = json['hot_work'] as Map<String, dynamic>?;
    final atRisk = json['at_risk'] as Map<String, dynamic>? ?? const {};

    return AlertBriefing(
      room: json['room'] as String?,
      building: json['building'] as String?,
      steps: _list(json['steps']).map(BriefingStep.fromJson).toList(),
      escalation: escalation == null ? null : Escalation.fromJson(escalation),
      confidence: confidence == null
          ? null
          : AlertConfidence.fromJson(confidence),
      trend: json['trend'] as String?,
      advice: advice == null ? null : FireAdvice.fromJson(advice),
      peopleInside: _list(
        json['people_inside'],
      ).map(PersonInside.fromJson).toList(),
      responders: _list(json['responders']).map(Responder.fromJson).toList(),
      hotWork: hotWork == null ? null : HotWorkNote.fromJson(hotWork),
      atRiskTotal: _number(atRisk['total']),
      atRisk: _list(atRisk['items']).map(AtRiskItem.fromJson).toList(),
      canClose: json['can_close'] as bool? ?? false,
    );
  }
}

class BriefingStep {
  const BriefingStep({
    required this.key,
    required this.label,
    required this.done,
    this.at,
  });

  final String key;
  final String label;
  final bool done;
  final DateTime? at;

  factory BriefingStep.fromJson(Map<String, dynamic> json) => BriefingStep(
    key: json['key'] as String,
    label: json['label'] as String,
    done: json['done'] as bool? ?? false,
    at: _time(json['at']),
  );
}

/// Whether the alert will go out again to everyone if nobody answers it.
class Escalation {
  const Escalation({required this.state, required this.minutes, this.at});

  /// waiting, escalated, answered or off.
  final String state;
  final int minutes;
  final DateTime? at;

  factory Escalation.fromJson(Map<String, dynamic> json) => Escalation(
    state: json['state'] as String,
    minutes: json['minutes'] as int? ?? 0,
    at: _time(json['at']),
  );
}

class AlertConfidence {
  const AlertConfidence({
    required this.level,
    required this.label,
    this.reasonsFor = const [],
    this.reasonsAgainst = const [],
  });

  /// likely, check or doubtful.
  final String level;
  final String label;
  final List<String> reasonsFor;
  final List<String> reasonsAgainst;

  factory AlertConfidence.fromJson(Map<String, dynamic> json) =>
      AlertConfidence(
        level: json['level'] as String,
        label: json['label'] as String,
        reasonsFor: _strings(json['for']),
        reasonsAgainst: _strings(json['against']),
      );
}

class FireAdvice {
  const FireAdvice({
    required this.headline,
    required this.extinguisher,
    required this.water,
    required this.leave,
    this.hazards = const [],
    this.equipment = const [],
  });

  final String headline;
  final String extinguisher;
  final bool water;
  final String leave;
  final List<FireHazard> hazards;
  final List<String> equipment;

  factory FireAdvice.fromJson(Map<String, dynamic> json) => FireAdvice(
    headline: json['headline'] as String? ?? '',
    extinguisher: json['extinguisher'] as String? ?? '',
    water: json['water'] as bool? ?? false,
    leave: json['leave'] as String? ?? '',
    hazards: _list(json['hazards']).map(FireHazard.fromJson).toList(),
    equipment: _list(json['equipment']).map((item) {
      final metres = item['metres'];
      return metres == null
          ? item['name'] as String
          : '${item['name']} (${_number(metres).toStringAsFixed(1)} m from the sensor)';
    }).toList(),
  );
}

class FireHazard {
  const FireHazard({
    required this.label,
    required this.advice,
    this.items = const [],
  });

  final String label;
  final String advice;
  final List<String> items;

  factory FireHazard.fromJson(Map<String, dynamic> json) => FireHazard(
    label: json['label'] as String? ?? '',
    advice: json['advice'] as String? ?? '',
    items: _strings(json['items']),
  );
}

class PersonInside {
  const PersonInside({
    required this.name,
    this.since,
    this.left,
    this.cameLater = false,
  });

  final String name;
  final DateTime? since;
  final DateTime? left;
  final bool cameLater;

  factory PersonInside.fromJson(Map<String, dynamic> json) => PersonInside(
    name: json['name'] as String? ?? 'Someone',
    since: _time(json['since']),
    left: _time(json['left']),
    cameLater: json['came_later'] as bool? ?? false,
  );
}

class Responder {
  const Responder({required this.name, this.at});

  final String name;
  final DateTime? at;

  factory Responder.fromJson(Map<String, dynamic> json) => Responder(
    name: json['name'] as String? ?? 'Someone',
    at: _time(json['at']),
  );
}

class HotWorkNote {
  const HotWorkNote({
    required this.work,
    this.doneBy,
    this.startsAt,
    this.endsAt,
  });

  final String work;
  final String? doneBy;
  final DateTime? startsAt;
  final DateTime? endsAt;

  factory HotWorkNote.fromJson(Map<String, dynamic> json) => HotWorkNote(
    work: json['work'] as String? ?? '',
    doneBy: json['done_by'] as String?,
    startsAt: _time(json['starts_at']),
    endsAt: _time(json['ends_at']),
  );
}

class AtRiskItem {
  const AtRiskItem({required this.name, this.type, this.value, this.metres});

  final String name;
  final String? type;
  final double? value;
  final double? metres;

  factory AtRiskItem.fromJson(Map<String, dynamic> json) => AtRiskItem(
    name: json['name'] as String? ?? '',
    type: json['type'] as String?,
    value: json['value'] == null ? null : _number(json['value']),
    metres: json['metres'] == null ? null : _number(json['metres']),
  );
}

List<Map<String, dynamic>> _list(Object? value) =>
    (value as List<dynamic>? ?? const [])
        .whereType<Map<String, dynamic>>()
        .toList();

List<String> _strings(Object? value) =>
    (value as List<dynamic>? ?? const []).whereType<String>().toList();

double _number(Object? value) => switch (value) {
  num number => number.toDouble(),
  String text => double.tryParse(text) ?? 0,
  _ => 0,
};

DateTime? _time(Object? value) =>
    value is String ? OperationalTime.parse(value) : null;
