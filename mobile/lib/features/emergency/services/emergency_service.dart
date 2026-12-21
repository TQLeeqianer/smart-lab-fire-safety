import 'dart:ui' show PlatformDispatcher;

import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';
import '../models/emergency_alarm.dart';
import 'location_probe.dart';

class EmergencyException implements Exception {
  const EmergencyException(this.message);

  final String message;

  @override
  String toString() => message;
}

/// The phone's side of a fire alarm: "I am safe", "I need help", taking it back and the bot's questions.
abstract class EmergencyService {
  Future<EmergencyAlarm> fetch([Position? where]);
  Future<EmergencyAlarm> markSafe([
    Position? where,
    bool demoAtAssembly = false,
  ]);
  Future<EmergencyAlarm> askForHelp([Position? where]);
  Future<EmergencyAlarm> cancelHelp();
  Future<EmergencyAlarm> answer(String question, bool yes);

  /// The language switch on the alarm screen; remembered on the account.
  Future<EmergencyAlarm> setLanguage(String language);
}

class LaravelEmergencyService implements EmergencyService {
  LaravelEmergencyService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? ApiConfig.createClient(),
      _storage = storage ?? const FlutterSecureStorage();

  final Dio _dio;
  final FlutterSecureStorage _storage;

  @override
  Future<EmergencyAlarm> fetch([Position? where]) => _call(
    () async => _dio.get<Map<String, dynamic>>(
      '/emergency/alarm',
      queryParameters: where?.toJson(),
      options: await _options(),
    ),
  );

  @override
  Future<EmergencyAlarm> markSafe([
    Position? where,
    bool demoAtAssembly = false,
  ]) => _call(
    () async => _dio.post<Map<String, dynamic>>(
      '/emergency/safe',
      data: {...?where?.toJson(), if (demoAtAssembly) 'demo_at_assembly': true},
      options: await _options(),
    ),
  );

  @override
  Future<EmergencyAlarm> askForHelp([Position? where]) => _call(
    () async => _dio.post<Map<String, dynamic>>(
      '/emergency/help',
      data: where?.toJson() ?? const {},
      options: await _options(),
    ),
  );

  @override
  Future<EmergencyAlarm> cancelHelp() => _call(
    () async => _dio.post<Map<String, dynamic>>(
      '/emergency/help/cancel',
      options: await _options(),
    ),
  );

  @override
  Future<EmergencyAlarm> answer(String question, bool yes) => _call(
    () async => _dio.post<Map<String, dynamic>>(
      '/emergency/help/answers',
      data: {
        'answers': {question: yes},
      },
      options: await _options(),
    ),
  );

  @override
  Future<EmergencyAlarm> setLanguage(String language) => _call(
    () async => _dio.post<Map<String, dynamic>>(
      '/emergency/language',
      data: {'language': language},
      options: await _options(),
    ),
  );

  Future<EmergencyAlarm> _call(
    Future<Response<Map<String, dynamic>>> Function() request,
  ) async {
    try {
      final response = await request();
      return EmergencyAlarm.fromJson(response.data ?? const {});
    } on DioException catch (error) {
      if (error.response?.statusCode == 403) return EmergencyAlarm.none;
      final data = error.response?.data;
      if (data is Map && data['errors'] is Map) {
        final first = (data['errors'] as Map).values.first;
        if (first is List && first.isNotEmpty) {
          throw EmergencyException(first.first.toString());
        }
      }
      throw const EmergencyException(
        'No connection. Shout for help and call 999.',
      );
    }
  }

  Future<Options> _options() async {
    final token = await _storage.read(key: 'auth_token');
    if (token == null) throw const EmergencyException('Please log in again.');
    return Options(
      headers: {
        'Authorization': 'Bearer $token',
        // Until the person picks a language, the alarm speaks the phone's.
        'Accept-Language': PlatformDispatcher.instance.locale.toLanguageTag(),
      },
    );
  }
}
