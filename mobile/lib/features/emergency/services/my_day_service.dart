import 'dart:ui' show PlatformDispatcher;

import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';
import 'location_probe.dart';

/// A student's page: the same parts and words as the web page, in their language.
class MyDay {
  const MyDay({
    this.name = '',
    this.role = '',
    this.door = const {},
    this.settings = const {},
    this.languages = const {},
    this.records = const [],
    this.week,
    this.facts,
    this.quiz,
    this.signedInTitle,
    this.signedInNote,
  });

  /// Who is signed in, for the menu.
  final String name;
  final String role;

  /// Words for the door sign-in card and for the settings.
  final Map<String, String> door;
  final Map<String, String> settings;
  final Map<String, String> languages;
  final List<SignInRecord> records;
  final MyWeek? week;
  final RoomFacts? facts;
  final FireQuiz? quiz;

  /// The lab they are signed in to now, if any.
  final String? signedInTitle;
  final String? signedInNote;

  factory MyDay.fromJson(Map<String, dynamic> json) {
    final signedIn = json['signed_in'] as Map<String, dynamic>?;
    final person = json['person'] as Map<String, dynamic>?;
    return MyDay(
      name: person?['name'] as String? ?? '',
      role: person?['role'] as String? ?? '',
      door: _words(json['door']),
      settings: _words(json['settings']),
      languages: _words(json['languages']),
      records: _rows(json['records']).map(SignInRecord.fromJson).toList(),
      week: json['week'] == null
          ? null
          : MyWeek.fromJson(json['week'] as Map<String, dynamic>),
      facts: json['facts'] == null
          ? null
          : RoomFacts.fromJson(json['facts'] as Map<String, dynamic>),
      quiz: json['quiz'] == null
          ? null
          : FireQuiz.fromJson(json['quiz'] as Map<String, dynamic>),
      signedInTitle: signedIn?['title'] as String?,
      signedInNote: signedIn?['note'] as String?,
    );
  }
}

Map<String, String> _words(Object? json) => {
  for (final entry in (json is Map ? json : const {}).entries)
    entry.key.toString(): entry.value.toString(),
};

List<Map<String, dynamic>> _rows(Object? json) =>
    (json as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

/// One of this person's own door sign-ins.
class SignInRecord {
  const SignInRecord({
    required this.room,
    required this.date,
    required this.time,
    this.className,
  });

  final String room;
  final String? className;
  final String date;
  final String time;

  factory SignInRecord.fromJson(Map<String, dynamic> json) => SignInRecord(
    room: json['room'] as String? ?? '-',
    className: json['class'] as String?,
    date: json['date'] as String? ?? '',
    time: json['time'] as String? ?? '',
  );
}

/// The next seven days of classes.
class MyWeek {
  const MyWeek({
    required this.title,
    required this.empty,
    required this.freeDay,
    required this.nowLabel,
    this.next,
    this.days = const [],
    this.classes = const [],
  });

  final String title;
  final String empty;
  final String freeDay;
  final String nowLabel;
  final NextClass? next;
  final List<WeekDay> days;
  final List<WeekClass> classes;

  factory MyWeek.fromJson(Map<String, dynamic> json) => MyWeek(
    title: json['title'] as String? ?? '',
    empty: json['empty'] as String? ?? '',
    freeDay: json['free_day'] as String? ?? '',
    nowLabel: json['now'] as String? ?? '',
    next: json['next'] == null
        ? null
        : NextClass.fromJson(json['next'] as Map<String, dynamic>),
    days: _rows(json['days']).map(WeekDay.fromJson).toList(),
    classes: _rows(json['classes']).map(WeekClass.fromJson).toList(),
  );
}

class NextClass {
  const NextClass({
    required this.badge,
    required this.name,
    required this.line,
    this.now = false,
  });

  final String badge;
  final String name;
  final String line;
  final bool now;

  factory NextClass.fromJson(Map<String, dynamic> json) => NextClass(
    badge: json['badge'] as String? ?? '',
    name: json['name'] as String? ?? '',
    line: json['line'] as String? ?? '',
    now: json['now'] as bool? ?? false,
  );
}

class WeekDay {
  const WeekDay({
    required this.key,
    required this.label,
    required this.number,
    this.today = false,
    this.count = 0,
  });

  final String key;
  final String label;
  final String number;
  final bool today;
  final int count;

  factory WeekDay.fromJson(Map<String, dynamic> json) => WeekDay(
    key: json['key'] as String? ?? '',
    label: json['label'] as String? ?? '',
    number: '${json['number'] ?? ''}',
    today: json['today'] as bool? ?? false,
    count: json['count'] as int? ?? 0,
  );
}

class WeekClass {
  const WeekClass({
    required this.dayKey,
    required this.day,
    required this.date,
    required this.name,
    required this.line,
    this.note,
    this.today = false,
    this.now = false,
    this.moved = false,
  });

  final String dayKey;
  final String day;
  final String date;
  final String name;
  final String line;
  final String? note;
  final bool today;
  final bool now;
  final bool moved;

  factory WeekClass.fromJson(Map<String, dynamic> json) => WeekClass(
    dayKey: json['day_key'] as String? ?? '',
    day: json['day'] as String? ?? '',
    date: json['date'] as String? ?? '',
    name: json['name'] as String? ?? '',
    line: json['line'] as String? ?? '',
    note: json['note'] as String?,
    today: json['today'] as bool? ?? false,
    now: json['now'] as bool? ?? false,
    moved: json['moved'] as bool? ?? false,
  );
}

/// What to know about the lab before anything happens there.
class RoomFacts {
  const RoomFacts({required this.title, this.items = const []});

  final String title;
  final List<({String icon, String label, String value})> items;

  factory RoomFacts.fromJson(Map<String, dynamic> json) => RoomFacts(
    title: json['title'] as String? ?? '',
    items: [
      for (final item in _rows(json['items']))
        (
          icon: item['icon'] as String? ?? '',
          label: item['label'] as String? ?? '',
          value: item['value'] as String? ?? '',
        ),
    ],
  );
}

/// One quick fire question a day. Nothing is saved or scored.
class FireQuiz {
  const FireQuiz({
    required this.title,
    required this.question,
    required this.answers,
    required this.right,
    required this.why,
    required this.rightLabel,
    required this.wrongLabel,
  });

  final String title;
  final String question;
  final List<String> answers;
  final int right;
  final String why;
  final String rightLabel;
  final String wrongLabel;

  factory FireQuiz.fromJson(Map<String, dynamic> json) => FireQuiz(
    title: json['title'] as String? ?? '',
    question: json['question'] as String? ?? '',
    answers: (json['answers'] as List<dynamic>? ?? const []).cast<String>(),
    right: json['right'] as int? ?? 0,
    why: json['why'] as String? ?? '',
    rightLabel: json['right_label'] as String? ?? '',
    wrongLabel: json['wrong_label'] as String? ?? '',
  );
}

/// What the server said about a door scan: signed_in, leaving (ask first), refused, cover or signed_out.
class DoorResult {
  const DoorResult({required this.outcome, this.message, this.open});

  final String outcome;
  final String? message;

  /// A page to open in the browser instead.
  final String? open;

  factory DoorResult.fromJson(Map<String, dynamic> json) => DoorResult(
    outcome: json['outcome'] as String? ?? 'refused',
    message: json['message'] as String?,
    open: json['open'] as String?,
  );
}

abstract class MyDayService {
  Future<MyDay> fetch();

  /// Signs in with the text of a lab door's QR code.
  Future<DoorResult> scan(String text, Position where);

  Future<DoorResult> leave();
}

class LaravelMyDayService implements MyDayService {
  LaravelMyDayService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? ApiConfig.createClient(),
      _storage = storage ?? const FlutterSecureStorage();

  final Dio _dio;
  final FlutterSecureStorage _storage;

  @override
  Future<MyDay> fetch() async {
    final response = await _dio.get<Map<String, dynamic>>(
      '/my-day',
      options: await _options(),
    );
    return MyDay.fromJson(response.data ?? const {});
  }

  @override
  Future<DoorResult> scan(String text, Position where) async {
    final response = await _dio.post<Map<String, dynamic>>(
      '/my-day/scan',
      data: {'text': text, ...where.toJson()},
      options: await _options(),
    );
    return DoorResult.fromJson(response.data ?? const {});
  }

  @override
  Future<DoorResult> leave() async {
    final response = await _dio.post<Map<String, dynamic>>(
      '/my-day/leave',
      options: await _options(),
    );
    return DoorResult.fromJson(response.data ?? const {});
  }

  Future<Options> _options() async {
    final token = await _storage.read(key: 'auth_token');
    return Options(
      headers: {
        'Authorization': 'Bearer $token',
        'Accept-Language': PlatformDispatcher.instance.locale.toLanguageTag(),
      },
    );
  }
}
