import '../../../core/time/operational_time.dart';

/// Each building's assembly point and, while a roll call runs, who is safe and who is missing.
class RollCallBoard {
  const RollCallBoard({required this.canRun, required this.buildings});

  /// Allowed to start and end a roll call.
  final bool canRun;
  final List<RollCallBuilding> buildings;

  bool get anyRunning => buildings.any((building) => building.running != null);

  factory RollCallBoard.fromJson(Map<String, dynamic> json) => RollCallBoard(
    canRun: json['can_run'] as bool? ?? false,
    buildings: _list(json['buildings']).map(RollCallBuilding.fromJson).toList(),
  );
}

class RollCallBuilding {
  const RollCallBuilding({
    required this.id,
    required this.name,
    this.pointId,
    this.pointName,
    this.mainPointName,
    this.backupPointName,
    this.moved = false,
    this.checkInUrl,
    this.running,
    this.labs = const [],
    this.recent = const [],
  });

  final int id;
  final String name;
  final int? pointId;

  /// Where people are sent now: the backup point once a roll call was moved.
  final String? pointName;
  final String? mainPointName;
  final String? backupPointName;
  final bool moved;
  final String? checkInUrl;
  final RunningRollCall? running;

  /// Every lab and who is in it, the same cards as the web page.
  final List<LabHeadcount> labs;
  final List<PastRollCall> recent;

  factory RollCallBuilding.fromJson(Map<String, dynamic> json) {
    final point = json['point'] as Map<String, dynamic>?;
    final running = json['running'] as Map<String, dynamic>?;
    return RollCallBuilding(
      id: json['id'] as int,
      name: json['name'] as String? ?? 'Building',
      pointId: point?['id'] as int?,
      pointName: point?['name'] as String?,
      mainPointName: point?['main_name'] as String?,
      backupPointName: point?['backup_name'] as String?,
      moved: point?['moved'] as bool? ?? false,
      checkInUrl: point?['check_in_url'] as String?,
      running: running == null ? null : RunningRollCall.fromJson(running),
      labs: _list(json['labs']).map(LabHeadcount.fromJson).toList(),
      recent: _list(json['recent']).map(PastRollCall.fromJson).toList(),
    );
  }
}

/// One lab and the people who scanned in at its door.
class LabHeadcount {
  const LabHeadcount({
    required this.name,
    this.code,
    this.stillIn = 0,
    this.people = const [],
  });

  final String name;
  final String? code;

  /// Not out yet. While no roll call runs that is everyone in the room.
  final int stillIn;
  final List<LabPerson> people;

  String get title => [?code, name].join(' ');

  /// Lecturers first, then by name.
  List<LabPerson> inState(Set<String> states) =>
      people.where((person) => states.contains(person.state)).toList();

  factory LabHeadcount.fromJson(Map<String, dynamic> json) => LabHeadcount(
    name: json['name'] as String? ?? 'Lab',
    code: json['code'] as String?,
    stillIn: json['in'] as int? ?? 0,
    people: _list(json['people']).map(LabPerson.fromJson).toList()
      ..sort(
        (a, b) => a.lecturer == b.lecturer
            ? a.name.toLowerCase().compareTo(b.name.toLowerCase())
            : (a.lecturer ? -1 : 1),
      ),
  );
}

class LabPerson {
  const LabPerson({
    required this.name,
    required this.state,
    this.since,
    this.lecturer = false,
    this.className,
  });

  final String name;
  final DateTime? since;
  final bool lecturer;
  final String? className;

  /// inside, help, safe or left.
  final String state;

  factory LabPerson.fromJson(Map<String, dynamic> json) => LabPerson(
    name: json['name'] as String? ?? 'Someone',
    since: _time(json['since']),
    lecturer: json['lecturer'] as bool? ?? false,
    className: json['class'] as String?,
    state: json['state'] as String? ?? 'inside',
  );
}

class RunningRollCall {
  const RunningRollCall({
    required this.id,
    required this.startedAt,
    this.practice = false,
    this.startedBy,
    this.safe = const [],
    this.help = const [],
    this.inside = const [],
    this.missing = const [],
    this.classes = const [],
    this.mismatch = const [],
  });

  final int id;
  final DateTime startedAt;
  final bool practice;
  final String? startedBy;
  final List<RollCallPerson> safe;
  final List<RollCallPerson> help;

  /// Signed in at a lab door and not out yet: the first people to look for.
  final List<RollCallPerson> inside;

  /// On duty and not checked in.
  final List<RollCallPerson> missing;

  /// Each class in session in this building, student by student, for its lecturer to tick off.
  final List<RollCallClass> classes;

  /// Said "I am safe" but the phone still hears a lab's beacon: check them by eye.
  final List<RollCallPerson> mismatch;

  factory RunningRollCall.fromJson(Map<String, dynamic> json) =>
      RunningRollCall(
        id: json['id'] as int,
        startedAt: _time(json['started_at']) ?? DateTime.now(),
        practice: json['practice'] as bool? ?? false,
        startedBy: json['started_by'] as String?,
        safe: _list(json['safe']).map(RollCallPerson.fromJson).toList(),
        help: _list(json['help']).map(RollCallPerson.fromJson).toList(),
        inside: _list(json['inside']).map(RollCallPerson.fromJson).toList(),
        missing: _list(json['missing']).map(RollCallPerson.fromJson).toList(),
        classes: _list(json['classes']).map(RollCallClass.fromJson).toList(),
        mismatch: _list(json['mismatch']).map(RollCallPerson.fromJson).toList(),
      );
}

class RollCallClass {
  const RollCallClass({
    required this.id,
    required this.name,
    this.room,
    this.lecturer,
    this.mine = false,
    this.students = const [],
  });

  final int id;
  final String name;
  final String? room;
  final String? lecturer;

  /// This lecturer's own class: shown first.
  final bool mine;
  final List<ClassStudent> students;

  int get seen => students.where((student) => student.seen).length;

  factory RollCallClass.fromJson(Map<String, dynamic> json) => RollCallClass(
    id: json['id'] as int,
    name: json['name'] as String? ?? 'Class',
    room: json['room'] as String?,
    lecturer: json['lecturer'] as String?,
    mine: json['mine'] as bool? ?? false,
    students: _list(json['students']).map(ClassStudent.fromJson).toList(),
  );
}

class ClassStudent {
  const ClassStudent({
    required this.userId,
    required this.name,
    required this.state,
    this.scannedIn = true,
  });

  final int userId;
  final String name;

  /// Scanned in at the lab door today.
  final bool scannedIn;

  /// confirmed, said_safe, phone_out, mismatch, maybe_here, help, inside or no_answer.
  final String state;

  bool get seen => state == 'confirmed';

  String get label => switch (state) {
    'confirmed' => 'Seen',
    'said_safe' => 'Says safe, not confirmed',
    'phone_out' => 'Out, phone agrees',
    'mismatch' => 'Still near the lab?',
    'maybe_here' => 'Phone is here',
    'help' => 'Needs help',
    'inside' => 'Signed in to lab',
    _ => 'No answer',
  };

  factory ClassStudent.fromJson(Map<String, dynamic> json) => ClassStudent(
    userId: json['user_id'] as int,
    name: json['name'] as String? ?? 'Student',
    state: json['state'] as String? ?? 'no_answer',
    scannedIn: json['scanned_in'] as bool? ?? true,
  );
}

class RollCallPerson {
  const RollCallPerson({
    required this.name,
    this.room,
    this.at,
    this.phone,
    this.answers = const {},
  });

  final String name;
  final String? room;
  final DateTime? at;
  final String? phone;

  /// What someone who asked for help answered: injured, trapped, breathing.
  final Map<String, bool> answers;

  /// Their "yes" answers, in the words the web roll call uses.
  List<String> get flags => [
    if (answers['trapped'] == true) 'TRAPPED',
    if (answers['injured'] == true) 'HURT',
    if (answers['breathing'] == true) 'HARD TO BREATHE',
  ];

  factory RollCallPerson.fromJson(Map<String, dynamic> json) => RollCallPerson(
    name: json['name'] as String? ?? 'Someone',
    room: json['room'] as String?,
    at: _time(json['at']),
    phone: json['phone'] as String?,
    // An empty PHP array arrives as a list, not a map.
    answers: json['answers'] is Map
        ? {
            for (final entry in (json['answers'] as Map).entries)
              entry.key.toString(): entry.value == true,
          }
        : const {},
  );
}

class PastRollCall {
  const PastRollCall({
    required this.startedAt,
    this.endedAt,
    this.practice = false,
    this.safe = 0,
    this.help = 0,
  });

  final DateTime startedAt;
  final DateTime? endedAt;
  final bool practice;
  final int safe;
  final int help;

  factory PastRollCall.fromJson(Map<String, dynamic> json) => PastRollCall(
    startedAt: _time(json['started_at']) ?? DateTime.now(),
    endedAt: _time(json['ended_at']),
    practice: json['practice'] as bool? ?? false,
    safe: json['safe'] as int? ?? 0,
    help: json['help'] as int? ?? 0,
  );
}

/// How ready the lab is for a fire inspection, what to fix, and every piece of fire equipment.
class FireSafetyOverview {
  const FireSafetyOverview({
    required this.score,
    required this.label,
    this.rules = const [],
    this.todo = const [],
    this.equipment = const [],
  });

  final int score;
  final String label;
  final List<FireSafetyRule> rules;
  final List<String> todo;
  final List<FireEquipment> equipment;

  factory FireSafetyOverview.fromJson(Map<String, dynamic> json) =>
      FireSafetyOverview(
        score: json['score'] as int? ?? 0,
        label: json['label'] as String? ?? '',
        rules: _list(json['rules']).map(FireSafetyRule.fromJson).toList(),
        todo: _strings(json['todo']),
        equipment: _list(
          json['equipment'],
        ).map(FireEquipment.fromJson).toList(),
      );
}

class FireSafetyRule {
  const FireSafetyRule({
    required this.label,
    required this.passed,
    required this.total,
  });

  final String label;
  final int passed;
  final int total;

  factory FireSafetyRule.fromJson(Map<String, dynamic> json) => FireSafetyRule(
    label: json['label'] as String? ?? '',
    passed: json['passed'] as int? ?? 0,
    total: json['total'] as int? ?? 0,
  );
}

class FireEquipment {
  const FireEquipment({
    required this.id,
    required this.name,
    required this.room,
    required this.monthly,
    required this.monthlyText,
    required this.service,
    required this.serviceText,
    this.extinguisher = false,
    this.dueSoon = false,
    this.serviceDueOn,
    this.problems = const [],
    this.checkedAt,
    this.checkedBy,
    this.items = const [],
  });

  final int id;
  final String name;
  final String room;
  final bool extinguisher;

  /// ok, never, overdue or problem.
  final String monthly;
  final bool dueSoon;
  final String monthlyText;

  /// ok, soon, expired, missing or n/a.
  final String service;
  final String serviceText;
  final String? serviceDueOn;
  final List<String> problems;
  final DateTime? checkedAt;
  final String? checkedBy;

  /// What to look at during the monthly check, as (key, label).
  final List<(String, String)> items;

  bool get needsAttention =>
      monthly != 'ok' || service == 'expired' || service == 'missing';

  factory FireEquipment.fromJson(Map<String, dynamic> json) => FireEquipment(
    id: json['id'] as int,
    name: json['name'] as String? ?? '',
    room: json['room'] as String? ?? '',
    extinguisher: json['extinguisher'] as bool? ?? false,
    monthly: json['monthly'] as String? ?? 'never',
    dueSoon: json['due_soon'] as bool? ?? false,
    monthlyText: json['monthly_text'] as String? ?? '',
    service: json['service'] as String? ?? 'n/a',
    serviceText: json['service_text'] as String? ?? '',
    serviceDueOn: json['service_due_on'] as String?,
    problems: _strings(json['problems']),
    checkedAt: _time(json['checked_at']),
    checkedBy: json['checked_by'] as String?,
    items: _list(
      json['items'],
    ).map((item) => (item['key'] as String, item['label'] as String)).toList(),
  );
}

/// Every room ranked by fire risk, with why and what would bring it down.
class RoomRiskOverview {
  const RoomRiskOverview({this.rooms = const [], this.firstFixes = const []});

  final List<RoomRiskItem> rooms;
  final List<RiskFix> firstFixes;

  factory RoomRiskOverview.fromJson(Map<String, dynamic> json) =>
      RoomRiskOverview(
        rooms: _list(json['rooms']).map(RoomRiskItem.fromJson).toList(),
        firstFixes: _list(json['first_fixes']).map(RiskFix.fromJson).toList(),
      );
}

class RoomRiskItem {
  const RoomRiskItem({
    required this.id,
    required this.name,
    required this.score,
    required this.level,
    this.roomCode,
    this.building,
    this.parts = const [],
  });

  final int id;
  final String name;
  final String? roomCode;
  final String? building;
  final int score;

  /// low, medium or high.
  final String level;
  final List<RiskPart> parts;

  factory RoomRiskItem.fromJson(Map<String, dynamic> json) => RoomRiskItem(
    id: json['id'] as int,
    name: json['name'] as String? ?? '',
    roomCode: json['room_code'] as String?,
    building: json['building'] as String?,
    score: json['score'] as int? ?? 0,
    level: json['level'] as String? ?? 'low',
    parts: _list(json['parts']).map(RiskPart.fromJson).toList(),
  );
}

class RiskPart {
  const RiskPart({
    required this.label,
    required this.points,
    required this.max,
    required this.reason,
    this.fix,
  });

  final String label;
  final int points;
  final int max;
  final String reason;
  final String? fix;

  factory RiskPart.fromJson(Map<String, dynamic> json) => RiskPart(
    label: json['label'] as String? ?? '',
    points: json['points'] as int? ?? 0,
    max: json['max'] as int? ?? 0,
    reason: json['reason'] as String? ?? '',
    fix: json['fix'] as String?,
  );
}

class RiskFix {
  const RiskFix({required this.room, required this.fix, required this.points});

  final String room;
  final String fix;
  final int points;

  factory RiskFix.fromJson(Map<String, dynamic> json) => RiskFix(
    room: json['room'] as String? ?? '',
    fix: json['fix'] as String? ?? '',
    points: json['points'] as int? ?? 0,
  );
}

/// One sensor's temperature and smoke over a period, with its alarm levels and alerts.
class SensorHistory {
  const SensorHistory({
    required this.code,
    required this.range,
    required this.from,
    required this.to,
    required this.temperatureLimit,
    required this.smokeLimit,
    this.room,
    this.ranges = const [],
    this.readingCount = 0,
    this.peakTemperature,
    this.peakSmoke,
    this.points = const [],
    this.alerts = const [],
    this.flameAlarm = true,
    this.latest,
  });

  final String code;
  final bool flameAlarm;

  /// The node's newest reading, for the three-sensor panel; null when it has sent nothing yet.
  final LatestReading? latest;
  final String? room;
  final String range;

  /// The periods to choose from, as (key, label).
  final List<(String, String)> ranges;
  final DateTime from;
  final DateTime to;
  final double temperatureLimit;
  final double smokeLimit;
  final int readingCount;
  final double? peakTemperature;
  final int? peakSmoke;
  final List<HistoryPoint> points;
  final List<HistoryAlert> alerts;

  factory SensorHistory.fromJson(Map<String, dynamic> json) {
    final node = json['node'] as Map<String, dynamic>? ?? const {};
    return SensorHistory(
      code: node['code'] as String? ?? 'Sensor',
      room: node['room'] as String?,
      range: json['range'] as String? ?? '1h',
      ranges: _list(json['ranges'])
          .map((item) => (item['key'] as String, item['label'] as String))
          .toList(),
      from: _time(json['from']) ?? DateTime.now(),
      to: _time(json['to']) ?? DateTime.now(),
      temperatureLimit: _number(json['temperature_limit']),
      smokeLimit: _number(json['smoke_limit']),
      readingCount: json['reading_count'] as int? ?? 0,
      peakTemperature: json['peak_temperature'] == null
          ? null
          : _number(json['peak_temperature']),
      peakSmoke: json['peak_smoke'] as int?,
      points: _list(json['points']).map(HistoryPoint.fromJson).toList(),
      alerts: _list(json['alerts']).map(HistoryAlert.fromJson).toList(),
      flameAlarm: json['flame_alarm'] as bool? ?? true,
      latest: json['latest'] is Map<String, dynamic>
          ? LatestReading.fromJson(json['latest'] as Map<String, dynamic>)
          : null,
    );
  }
}

/// The newest reading of a node: one value from each of its three sensors.
class LatestReading {
  const LatestReading({
    required this.at,
    required this.temperature,
    required this.smoke,
    required this.flame,
    this.humidity,
  });

  final DateTime at;
  final double temperature;
  final double? humidity;
  final int smoke;
  final bool flame;

  factory LatestReading.fromJson(Map<String, dynamic> json) => LatestReading(
    at: _time(json['at']) ?? DateTime.now(),
    temperature: _number(json['temperature']),
    humidity: json['humidity'] == null ? null : _number(json['humidity']),
    smoke: _number(json['smoke']).toInt(),
    flame: json['flame'] as bool? ?? false,
  );
}

class HistoryPoint {
  const HistoryPoint({
    required this.at,
    required this.temperature,
    required this.smoke,
    this.flame = false,
  });

  final DateTime at;
  final double temperature;
  final double smoke;
  final bool flame;

  factory HistoryPoint.fromJson(Map<String, dynamic> json) => HistoryPoint(
    at: _time(json['at']) ?? DateTime.now(),
    temperature: _number(json['temperature']),
    smoke: _number(json['smoke']),
    flame: json['flame'] as bool? ?? false,
  );
}

class HistoryAlert {
  const HistoryAlert({
    required this.type,
    required this.at,
    this.earlyWarning = false,
  });

  final String type;
  final DateTime at;
  final bool earlyWarning;

  factory HistoryAlert.fromJson(Map<String, dynamic> json) => HistoryAlert(
    type: json['type'] as String? ?? 'Alert',
    at: _time(json['at']) ?? DateTime.now(),
    earlyWarning: json['early_warning'] as bool? ?? false,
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
