import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';
import '../../sensors/models/sensor_node.dart';
import '../models/sensor_reading.dart';

class DashboardData {
  const DashboardData({
    required this.openAlerts,
    required this.nodes,
    required this.latestReadings,
    this.practiceOpenAlerts = 0,
    this.hotWork = 0,
    this.rollCalls = const [],
    this.role,
    this.managesSensors = true,
    this.classes = const [],
  });

  /// Open alerts from real sensors; demo and drill alerts are not counted, as on the web.
  final int openAlerts;
  final List<SensorNode> nodes;
  final List<SensorReading> latestReadings;
  final int practiceOpenAlerts;

  /// Hot work going on, being watched or waiting for a sign-off.
  final int hotWork;
  final List<RollCallStatus> rollCalls;

  /// The signed-in person's role, such as Lecturer or Lab Manager.
  final String? role;

  /// Lab managers look after the sensors; a lecturer's Home shows their classes instead.
  final bool managesSensors;

  /// The classes this person teaches or covers today.
  final List<TodayClass> classes;
}

/// One of today's classes, with who has scanned in at the door.
class TodayClass {
  const TodayClass({
    required this.id,
    required this.name,
    required this.startsAt,
    required this.endsAt,
    required this.state,
    this.room,
    this.coversFor,
    this.away = false,
    this.total,
    this.came = 0,
    this.missing = const [],
    this.left = const [],
    this.students = const [],
  });

  final int id;
  final String name;
  final String? room;
  final String startsAt;
  final String endsAt;

  /// now, later or ended.
  final String state;
  final String? coversFor;
  final bool away;

  /// Students on the class list; null until they can scan in.
  final int? total;
  final int came;
  final List<String> missing;
  final List<String> left;

  /// Everyone on the class list in name order, one seat each.
  final List<ClassStudent> students;

  factory TodayClass.fromJson(Map<String, dynamic> json) {
    final register = json['register'] as Map<String, dynamic>?;
    List<String> names(Object? value) =>
        (value as List<dynamic>? ?? const []).whereType<String>().toList();
    return TodayClass(
      id: json['id'] as int,
      name: json['name'] as String? ?? 'Class',
      room: json['room'] as String?,
      startsAt: json['starts_at'] as String? ?? '',
      endsAt: json['ends_at'] as String? ?? '',
      state: json['state'] as String? ?? 'later',
      coversFor: json['covers_for'] as String?,
      away: json['away'] as bool? ?? false,
      total: register?['total'] as int?,
      came: register?['came'] as int? ?? 0,
      missing: names(register?['missing']),
      left: names(register?['left']),
      students: (register?['students'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(ClassStudent.fromJson)
          .toList(),
    );
  }
}

/// A student on a class list, and when they scanned in at the door.
class ClassStudent {
  const ClassStudent({
    required this.id,
    required this.name,
    this.cameAt,
    this.left = false,
  });

  final int id;
  final String name;

  /// First scan today, such as 08:03; null when they have not come.
  final String? cameAt;

  /// Scanned out before the class ended.
  final bool left;

  factory ClassStudent.fromJson(Map<String, dynamic> json) => ClassStudent(
    id: json['id'] as int,
    name: json['name'] as String? ?? 'Student',
    cameAt: json['came_at'] as String?,
    left: json['left'] as bool? ?? false,
  );
}

/// A roll call running at an assembly point, with the headcount so far.
class RollCallStatus {
  const RollCallStatus({
    required this.point,
    required this.checkInUrl,
    this.building,
    this.practice = false,
    this.alertType,
    this.alertRoom,
    this.safe = 0,
    this.needsHelp = const [],
    this.missing = const [],
    this.inside = const [],
  });

  final String point;
  final String checkInUrl;
  final String? building;
  final bool practice;
  final String? alertType;
  final String? alertRoom;
  final int safe;
  final List<String> needsHelp;

  /// On duty and not heard from yet.
  final List<String> missing;

  /// Signed in at a lab door and not checked in at the assembly point.
  final List<String> inside;

  factory RollCallStatus.fromJson(Map<String, dynamic> json) {
    final alert = json['alert'] as Map<String, dynamic>?;
    List<String> names(Object? value) =>
        (value as List<dynamic>? ?? const []).whereType<String>().toList();
    return RollCallStatus(
      point: json['point'] as String? ?? 'Assembly point',
      checkInUrl: json['check_in_url'] as String? ?? '',
      building: json['building'] as String?,
      practice: json['practice'] as bool? ?? false,
      alertType: alert?['type'] as String?,
      alertRoom: alert?['room'] as String?,
      safe: json['safe'] as int? ?? 0,
      needsHelp: names(json['help']),
      missing: names(json['missing']),
      inside: (json['inside'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(
            (person) => person['room'] == null
                ? person['name'] as String
                : '${person['name']} (${person['room']})',
          )
          .toList(),
    );
  }
}

abstract class MonitoringService {
  Future<DashboardData> fetchDashboard();
}

class LaravelMonitoringService implements MonitoringService {
  LaravelMonitoringService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? ApiConfig.createClient(),
      _storage = storage ?? const FlutterSecureStorage();
  final Dio _dio;
  final FlutterSecureStorage _storage;

  @override
  Future<DashboardData> fetchDashboard() async {
    final token = await _storage.read(key: 'auth_token');
    final response = await _dio.get<Map<String, dynamic>>(
      '/dashboard',
      options: Options(headers: {'Authorization': 'Bearer $token'}),
    );
    final data = response.data!;
    final nodes = (data['nodes'] as List<dynamic>)
        .map((item) => SensorNode.fromJson(item as Map<String, dynamic>))
        .toList();
    final readings = (data['nodes'] as List<dynamic>)
        .map((item) => item as Map<String, dynamic>)
        .where((item) => item['latest_reading'] != null)
        .map(
          (item) => SensorReading.fromJson(
            item['latest_reading'] as Map<String, dynamic>,
          ),
        )
        .toList();
    final metrics = data['metrics'] as Map<String, dynamic>;
    final viewer = data['viewer'] as Map<String, dynamic>?;
    return DashboardData(
      role: viewer?['role'] as String?,
      managesSensors: viewer?['manages_sensors'] as bool? ?? true,
      classes: (data['classes'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(TodayClass.fromJson)
          .toList(),
      openAlerts: metrics['open_alerts'] as int,
      practiceOpenAlerts: metrics['practice_open_alerts'] as int? ?? 0,
      hotWork: metrics['hot_work'] as int? ?? 0,
      rollCalls: (data['roll_calls'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(RollCallStatus.fromJson)
          .toList(),
      nodes: nodes,
      latestReadings: readings,
    );
  }
}
