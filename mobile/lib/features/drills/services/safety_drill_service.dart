import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';
import '../models/safety_drill.dart';
import '../models/safety_drill_task.dart';

class SafetyDrillException implements Exception {
  const SafetyDrillException(this.message);
  final String message;
}

class SafetyDrillConflictException extends SafetyDrillException {
  const SafetyDrillConflictException(super.message, this.currentTask);
  final SafetyDrillTask currentTask;
}

class SafetyDrillOfflineException extends SafetyDrillException {
  const SafetyDrillOfflineException()
    : super('Offline. The loaded copy remains available.');
}

abstract class SafetyDrillService {
  Future<List<SafetyDrill>> fetchAssignedDrills();
  Future<SafetyDrill> fetchDrill(int id);
  Future<SafetyDrillTask> updateTask(
    SafetyDrillTask task,
    String status, {
    String? note,
  });
}

class LaravelSafetyDrillService implements SafetyDrillService {
  LaravelSafetyDrillService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? ApiConfig.createClient(),
      _storage = storage ?? const FlutterSecureStorage();

  final Dio _dio;
  final FlutterSecureStorage _storage;

  @override
  Future<List<SafetyDrill>> fetchAssignedDrills() async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/safety-drills/assigned',
        options: await _options(),
      );
      return (response.data?['data'] as List<dynamic>? ?? const [])
          .map((item) => SafetyDrill.fromJson(item as Map<String, dynamic>))
          .toList();
    } on DioException catch (error) {
      if (_isOffline(error)) throw const SafetyDrillOfflineException();
      throw const SafetyDrillException(
        'Unable to load drills. Check your connection and try again.',
      );
    }
  }

  @override
  Future<SafetyDrill> fetchDrill(int id) async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/safety-drills/$id',
        options: await _options(),
      );
      if (response.data == null) {
        throw const SafetyDrillException('Invalid safety drill response.');
      }
      return SafetyDrill.fromJson(response.data!);
    } on SafetyDrillException {
      rethrow;
    } on DioException catch (error) {
      if (_isOffline(error)) throw const SafetyDrillOfflineException();
      throw const SafetyDrillException(
        'Unable to load this drill. Check your connection and try again.',
      );
    }
  }

  @override
  Future<SafetyDrillTask> updateTask(
    SafetyDrillTask task,
    String status, {
    String? note,
  }) async {
    try {
      final response = await _dio.patch<Map<String, dynamic>>(
        '/safety-drill-tasks/${task.id}',
        data: {
          'status': status,
          'note': note,
          'expected_version': task.lockVersion,
        },
        options: await _options(),
      );
      return SafetyDrillTask.fromJson(response.data!);
    } on DioException catch (error) {
      final data = error.response?.data;
      if (error.response?.statusCode == 409 && data is Map<String, dynamic>) {
        throw SafetyDrillConflictException(
          data['message'] as String? ?? 'Task changed on the server.',
          SafetyDrillTask.fromJson(data['task'] as Map<String, dynamic>),
        );
      }
      if (_isOffline(error)) throw const SafetyDrillOfflineException();
      throw const SafetyDrillException('Unable to update this task.');
    }
  }

  Future<Options> _options() async {
    final token = await _storage.read(key: 'auth_token');
    if (token == null) throw const SafetyDrillException('Please log in again.');
    return Options(headers: {'Authorization': 'Bearer $token'});
  }

  bool _isOffline(DioException error) => const {
    DioExceptionType.connectionError,
    DioExceptionType.connectionTimeout,
    DioExceptionType.receiveTimeout,
    DioExceptionType.sendTimeout,
  }.contains(error.type);
}
