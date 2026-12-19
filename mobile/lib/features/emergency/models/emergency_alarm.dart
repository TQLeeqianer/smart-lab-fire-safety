/// What the phone's alarm shows, from `GET /emergency/alarm`.
class EmergencyAlarm {
  const EmergencyAlarm({
    required this.active,
    required this.ringing,
    this.practice = false,
    this.rollCallId,
    this.type = '',
    this.room,
    this.floor,
    this.building,
    this.musterPoint,
    this.musterChanged,
    this.myStatus = 'waiting',
    this.myHelp,
    this.responder = false,
    this.helpRequests = const [],
    this.stayOut,
    this.beacons = const [],
    this.questions = const {},
    this.tips = const [],
    this.undoSeconds = 5,
    this.recheck,
    this.demoAssembly = false,
    this.typeLabel,
    this.steps = const [],
    this.musterNotice,
    this.language = 'en',
    this.languages = const {},
    this.labels = const {},
  });

  static const none = EmergencyAlarm(active: false, ringing: false);

  final bool active;

  /// True until this person says "I am safe" or "I need help". The alarm cannot be closed while it is.
  final bool ringing;
  final bool practice;
  final int? rollCallId;
  final String type;
  final String? room;
  final String? floor;
  final String? building;
  final String? musterPoint;

  /// Set when the main assembly point cannot be used and everyone was sent to the backup.
  final String? musterChanged;

  /// waiting, help, safe or confirmed (a lecturer saw them).
  final String myStatus;
  final HelpRequest? myHelp;
  final bool responder;
  final List<HelpRequest> helpRequests;
  final String? stayOut;
  final List<Beacon> beacons;
  final Map<String, String> questions;
  final List<String> tips;
  final int undoSeconds;

  /// Why the alarm came back after "I am safe": nothing could confirm the person is out.
  final String? recheck;

  /// Practice or presentation mode: offer "I am at the assembly point (demo)".
  final bool demoAssembly;

  /// The alert type in the person's language.
  final String? typeLabel;

  /// What to do now, each with its picture.
  final List<SafetyStep> steps;

  /// A changed assembly point, shown over the screen until the person taps it away.
  final MusterNotice? musterNotice;

  /// en, ms or zh: the person's own choice, or their phone's language.
  final String language;

  /// Code => name, for the language switch.
  final Map<String, String> languages;
  final Map<String, String> labels;

  /// A label in the person's language, or the English one when the server sent none.
  String t(String key, String fallback) => labels[key] ?? fallback;

  factory EmergencyAlarm.fromJson(Map<String, dynamic> json) {
    final language = json['language'] as String? ?? 'en';
    final languages = (json['languages'] as Map<String, dynamic>? ?? const {})
        .map((key, value) => MapEntry(key, value.toString()));
    final labels = (json['labels'] as Map<String, dynamic>? ?? const {}).map(
      (key, value) => MapEntry(key, value.toString()),
    );
    if (json['active'] != true) {
      return EmergencyAlarm(
        active: false,
        ringing: false,
        language: language,
        languages: languages,
        labels: labels,
      );
    }
    final situation = json['situation'] as Map<String, dynamic>? ?? const {};
    return EmergencyAlarm(
      active: true,
      ringing: json['ringing'] == true,
      practice: json['practice'] == true,
      recheck: json['recheck'] as String?,
      demoAssembly: json['demo_assembly'] == true,
      rollCallId: situation['roll_call_id'] as int?,
      type: situation['type'] as String? ?? 'Fire alarm',
      room: situation['room'] as String?,
      floor: situation['floor']?.toString(),
      building: situation['building'] as String?,
      musterPoint: situation['muster_point'] as String?,
      musterChanged: situation['muster_changed'] as String?,
      myStatus: json['my_status'] as String? ?? 'waiting',
      myHelp: json['my_help'] is Map<String, dynamic>
          ? HelpRequest.fromJson(json['my_help'] as Map<String, dynamic>)
          : null,
      responder: json['responder'] == true,
      helpRequests: (json['help_requests'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(HelpRequest.fromJson)
          .toList(),
      stayOut: json['stay_out'] as String?,
      beacons: (json['beacons'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(Beacon.fromJson)
          .toList(),
      questions: (json['questions'] as Map<String, dynamic>? ?? const {}).map(
        (key, value) => MapEntry(key, value.toString()),
      ),
      tips: (json['tips'] as List<dynamic>? ?? const [])
          .map((tip) => tip.toString())
          .toList(),
      undoSeconds: json['undo_seconds'] as int? ?? 5,
      typeLabel: situation['type_label'] as String?,
      steps: (json['steps'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(SafetyStep.fromJson)
          .toList(),
      musterNotice: situation['muster_notice'] is Map<String, dynamic>
          ? MusterNotice.fromJson(
              situation['muster_notice'] as Map<String, dynamic>,
            )
          : null,
      language: language,
      languages: languages,
      labels: labels,
    );
  }
}

class HelpRequest {
  const HelpRequest({
    required this.name,
    this.id,
    this.phone,
    this.room,
    this.floor,
    this.latitude,
    this.longitude,
    this.answers = const {},
    this.noReply = false,
  });

  final int? id;
  final String? name;
  final String? phone;
  final String? room;
  final String? floor;
  final double? latitude;
  final double? longitude;
  final Map<String, bool> answers;
  final bool noReply;

  String get where => [
    room ?? 'Room not known',
    if (floor != null && floor!.isNotEmpty) 'floor $floor',
  ].join(', ');

  factory HelpRequest.fromJson(Map<String, dynamic> json) => HelpRequest(
    id: json['id'] as int?,
    name: json['name'] as String?,
    phone: json['phone'] as String?,
    room: json['room'] as String?,
    floor: json['floor']?.toString(),
    latitude: (json['latitude'] as num?)?.toDouble(),
    longitude: (json['longitude'] as num?)?.toDouble(),
    answers: (json['answers'] is Map ? json['answers'] as Map : const {}).map(
      (key, value) => MapEntry(key.toString(), value == true),
    ),
    noReply: json['no_reply'] == true,
  );
}

/// A lab's sensor, which also sends a Bluetooth signal named after its code.
class Beacon {
  const Beacon({required this.code, required this.areaId, required this.room});

  final String code;
  final int areaId;
  final String room;

  factory Beacon.fromJson(Map<String, dynamic> json) => Beacon(
    code: json['code'] as String? ?? '',
    areaId: json['area_id'] as int? ?? 0,
    room: json['room'] as String? ?? '',
  );
}

/// One self-rescue step, with the picture bundled in the app under assets/safety/.
class SafetyStep {
  const SafetyStep({required this.icon, required this.text});

  final String icon;
  final String text;

  String get asset => 'assets/safety/$icon.png';

  factory SafetyStep.fromJson(Map<String, dynamic> json) => SafetyStep(
    icon: json['icon'] as String? ?? '',
    text: json['text'] as String? ?? '',
  );
}

/// "Assembly point changed", worded for the person.
class MusterNotice {
  const MusterNotice({
    required this.key,
    required this.title,
    required this.body,
    required this.button,
    this.map,
  });

  final String key;
  final String title;
  final String body;
  final String button;
  final String? map;

  factory MusterNotice.fromJson(Map<String, dynamic> json) => MusterNotice(
    key: json['key']?.toString() ?? '',
    title: json['title'] as String? ?? '',
    body: json['body'] as String? ?? '',
    button: json['button'] as String? ?? 'OK',
    map: json['map'] as String?,
  );
}
