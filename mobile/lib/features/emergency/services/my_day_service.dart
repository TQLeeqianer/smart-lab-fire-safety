import 'dart:ui' show PlatformDispatcher;

import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';

/// A student's classes today, in their language.
class MyDay {
  const MyDay({
    this.labels = const {},
    this.signedInTitle,
    this.signedInNote,
    this.classes = const [],
  });

  final Map<String, String> labels;

  /// The lab they are signed in to now, if any.
  final String? signedInTitle;
  final String? signedInNote;
  final List<MyDayClass> classes;

  String t(String key, String fallback) => labels[key] ?? fallback;

  factory MyDay.fromJson(Map<String, dynamic> json) {
    final signedIn = json['signed_in'] as Map<String, dynamic>?;
    return MyDay(
      labels: {
        for (final entry in (json['labels'] as Map? ?? const {}).entries)
          entry.key.toString(): entry.value.toString(),
      },
      signedInTitle: signedIn?['title'] as String?,
      signedInNote: signedIn?['note'] as String?,
      classes: (json['classes'] as List<dynamic>? ?? const [])
          .cast<Map<String, dynamic>>()
          .map(MyDayClass.fromJson)
          .toList(),
    );
  }
}

class MyDayClass {
  const MyDayClass({
    required this.name,
    required this.time,
    this.room,
    this.now = false,
    this.over = false,
    this.movedTo,
    this.scannedIn = false,
  });

  final String name;
  final String time;
  final String? room;
  final bool now;
  final bool over;

  /// Set when the lecturer moved today's class to another date.
  final String? movedTo;
  final bool scannedIn;

  factory MyDayClass.fromJson(Map<String, dynamic> json) => MyDayClass(
    name: json['name'] as String? ?? 'Class',
    time: json['time'] as String? ?? '',
    room: json['room'] as String?,
    now: json['now'] as bool? ?? false,
    over: json['over'] as bool? ?? false,
    movedTo: json['moved_to'] as String?,
    scannedIn: json['scanned_in'] as bool? ?? false,
  );
}

abstract class MyDayService {
  Future<MyDay> fetch();
}

class LaravelMyDayService implements MyDayService {
  LaravelMyDayService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? ApiConfig.createClient(),
      _storage = storage ?? const FlutterSecureStorage();

  final Dio _dio;
  final FlutterSecureStorage _storage;

  @override
  Future<MyDay> fetch() async {
    final token = await _storage.read(key: 'auth_token');
    final response = await _dio.get<Map<String, dynamic>>(
      '/my-day',
      options: Options(
        headers: {
          'Authorization': 'Bearer $token',
          'Accept-Language': PlatformDispatcher.instance.locale.toLanguageTag(),
        },
      ),
    );
    return MyDay.fromJson(response.data ?? const {});
  }
}
