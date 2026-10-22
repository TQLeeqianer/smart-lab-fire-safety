import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';
import '../models/hot_work_permit.dart';
import '../models/shift_handover.dart';

class ResponseException implements Exception {
  const ResponseException(this.message);

  final String message;
}

/// Hot work permits and shift handovers, the duty officer's day-to-day records.
abstract class ResponseService {
  Future<List<HotWorkPermit>> fetchHotWork();
  Future<HotWorkPermit> signOffHotWork(HotWorkPermit permit);
  Future<ShiftHandover?> fetchLatestHandover();
  Future<ShiftHandover> saveHandoverNotes(ShiftHandover handover, String notes);
}

class LaravelResponseService implements ResponseService {
  LaravelResponseService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? ApiConfig.createClient(),
      _storage = storage ?? const FlutterSecureStorage();

  final Dio _dio;
  final FlutterSecureStorage _storage;

  @override
  Future<List<HotWorkPermit>> fetchHotWork() async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/hot-work',
        options: await _authenticatedOptions(),
      );
      return (response.data?['data'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(HotWorkPermit.fromJson)
          .toList();
    } on DioException catch (_) {
      throw const ResponseException('Unable to load hot work permits.');
    }
  }

  @override
  Future<HotWorkPermit> signOffHotWork(HotWorkPermit permit) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        '/hot-work/${permit.id}/sign-off',
        options: await _authenticatedOptions(),
      );
      return HotWorkPermit.fromJson(response.data!);
    } on DioException catch (error) {
      throw ResponseException(
        _firstError(error) ?? 'Unable to sign off this permit.',
      );
    }
  }

  @override
  Future<ShiftHandover?> fetchLatestHandover() async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/shift-handovers/latest',
        options: await _authenticatedOptions(),
      );
      final data = response.data?['data'] as Map<String, dynamic>?;
      return data == null ? null : ShiftHandover.fromJson(data);
    } on DioException catch (_) {
      throw const ResponseException('Unable to load the shift handover.');
    }
  }

  @override
  Future<ShiftHandover> saveHandoverNotes(
    ShiftHandover handover,
    String notes,
  ) async {
    try {
      final response = await _dio.put<Map<String, dynamic>>(
        '/shift-handovers/${handover.id}/notes',
        data: {'notes': notes},
        options: await _authenticatedOptions(),
      );
      return ShiftHandover.fromJson(
        response.data!['data'] as Map<String, dynamic>,
      );
    } on DioException catch (error) {
      throw ResponseException(_firstError(error) ?? 'Unable to save notes.');
    }
  }

  static String? _firstError(DioException error) {
    final data = error.response?.data;
    if (data is! Map) return null;
    final errors = data['errors'];
    if (errors is Map && errors.isNotEmpty) {
      final first = errors.values.first;
      if (first is List && first.isNotEmpty) return first.first.toString();
    }
    return null;
  }

  Future<Options> _authenticatedOptions() async {
    final token = await _storage.read(key: 'auth_token');
    if (token == null) throw const ResponseException('Please log in again.');
    return Options(headers: {'Authorization': 'Bearer $token'});
  }
}
