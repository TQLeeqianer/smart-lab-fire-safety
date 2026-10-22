import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';
import '../models/duty_roster.dart';

class DutyRosterException implements Exception {
  const DutyRosterException(this.message);

  final String message;
}

abstract class DutyRosterService {
  Future<List<DutyRoster>> fetchRosters();
}

class LaravelDutyRosterService implements DutyRosterService {
  LaravelDutyRosterService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? ApiConfig.createClient(),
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

  Future<Options> _authenticatedOptions() async {
    final token = await _storage.read(key: 'auth_token');
    if (token == null) throw const DutyRosterException('Please log in again.');
    return Options(headers: {'Authorization': 'Bearer $token'});
  }
}
