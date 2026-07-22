import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';
import '../../auth/models/app_user.dart';
import '../models/duty_roster.dart';

class DutyRosterException implements Exception {
  const DutyRosterException(this.message);

  final String message;
}

abstract class DutyRosterService {
  Future<List<DutyRoster>> fetchRosters();
  Future<DutyRoster> createRoster(DutyRoster roster);
  Future<List<AppUser>> fetchPersonnel();
}

class LaravelDutyRosterService implements DutyRosterService {
  LaravelDutyRosterService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? Dio(BaseOptions(baseUrl: ApiConfig.baseUrl)),
      _storage = storage ?? const FlutterSecureStorage();

  final Dio _dio;
  final FlutterSecureStorage _storage;

  @override
  Future<List<DutyRoster>> fetchRosters() async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/duty-rosters',
        options: await _authenticatedOptions(),
      );
      final data = response.data?['data'] as List<dynamic>? ?? [];
      return data
          .map((item) => DutyRoster.fromJson(item as Map<String, dynamic>))
          .toList();
    } on DioException catch (_) {
      throw const DutyRosterException('Unable to load duty rosters.');
    }
  }

  @override
  Future<DutyRoster> createRoster(DutyRoster roster) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        '/duty-rosters',
        data: {
          'user_id': roster.userId,
          'shift_date': roster.shiftDate.toIso8601String().substring(0, 10),
          'start_time': roster.startTime,
          'end_time': roster.endTime,
          'roster_status': roster.rosterStatus,
        },
        options: await _authenticatedOptions(),
      );
      final data = response.data;
      if (data == null) throw const DutyRosterException('Invalid duty roster.');
      return DutyRoster.fromJson(data);
    } on DioException catch (_) {
      throw const DutyRosterException('Unable to save duty roster.');
    }
  }

  @override
  Future<List<AppUser>> fetchPersonnel() async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/personnel',
        options: await _authenticatedOptions(),
      );
      final data = response.data?['data'] as List<dynamic>? ?? [];
      return data
          .map((item) => AppUser.fromJson(item as Map<String, dynamic>))
          .toList();
    } on DioException catch (_) {
      throw const DutyRosterException('Unable to load personnel.');
    }
  }

  Future<Options> _authenticatedOptions() async {
    final token = await _storage.read(key: 'auth_token');
    if (token == null) throw const DutyRosterException('Please log in again.');
    return Options(headers: {'Authorization': 'Bearer $token'});
  }
}
