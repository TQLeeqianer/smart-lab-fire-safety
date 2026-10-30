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

  /// The signed-in person, so the screen knows which shift is theirs.
  Future<int?> currentUserId();

  Future<DutyRoster> clockIn(DutyRoster roster);

  Future<DutyRoster> clockOut(DutyRoster roster, {String? handoverNotes});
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

  @override
  Future<int?> currentUserId() async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/user',
        options: await _authenticatedOptions(),
      );
      return response.data?['id'] as int?;
    } on DioException catch (_) {
      return null;
    }
  }

  @override
  Future<DutyRoster> clockIn(DutyRoster roster) =>
      _attendance('/duty-rosters/${roster.id}/clock-in', const {});

  @override
  Future<DutyRoster> clockOut(DutyRoster roster, {String? handoverNotes}) =>
      _attendance('/duty-rosters/${roster.id}/clock-out', {
        if (handoverNotes != null && handoverNotes.trim().isNotEmpty)
          'handover_notes': handoverNotes.trim(),
      });

  // Same clock in / clock out the web roster records, so both show the same attendance.
  Future<DutyRoster> _attendance(String path, Map<String, dynamic> data) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        path,
        data: data,
        options: await _authenticatedOptions(),
      );
      return DutyRoster.fromJson(response.data!);
    } on DioException catch (error) {
      final body = error.response?.data;
      final errors = body is Map<String, dynamic> ? body['errors'] : null;
      final first = errors is Map<String, dynamic>
          ? (errors.values.firstOrNull as List<dynamic>?)?.firstOrNull
          : null;
      final message = body is Map<String, dynamic> ? body['message'] : null;
      throw DutyRosterException(
        first as String? ?? message as String? ?? 'Unable to save attendance.',
      );
    }
  }

  Future<Options> _authenticatedOptions() async {
    final token = await _storage.read(key: 'auth_token');
    if (token == null) throw const DutyRosterException('Please log in again.');
    return Options(headers: {'Authorization': 'Bearer $token'});
  }
}
