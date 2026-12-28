import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';
import '../models/safety_pages.dart';

class SafetyPagesException implements Exception {
  const SafetyPagesException(this.message);

  final String message;
}

/// Roll call, fire safety checks, room risk and sensor reading history: the same pages as on the web.
abstract class SafetyPagesService {
  Future<RollCallBoard> fetchRollCalls();
  Future<RollCallBoard> startRollCall(int pointId);
  Future<RollCallBoard> endRollCall(int rollCallId);

  /// Sends everyone to the backup assembly point, or [back] to the main one.
  Future<RollCallBoard> moveAssemblyPoint(int rollCallId, {bool back = false});

  /// A lecturer saw (or un-sees) this person at the assembly point.
  Future<RollCallBoard> tickPerson(int rollCallId, int userId, {required bool seen});

  /// "Whole class here".
  Future<RollCallBoard> tickClass(int rollCallId, int classId);
  Future<FireSafetyOverview> fetchFireSafety();

  /// Saves a monthly check and returns the message to show with the updated list.
  Future<(String, FireSafetyOverview)> recordFireCheck(
    int assetId, {
    required Map<String, bool> answers,
    String? serviceDueOn,
    String? notes,
  });
  Future<RoomRiskOverview> fetchRoomRisk();
  Future<SensorHistory> fetchSensorHistory(int nodeId, {String? range});
}

class LaravelSafetyPagesService implements SafetyPagesService {
  LaravelSafetyPagesService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? ApiConfig.createClient(),
      _storage = storage ?? const FlutterSecureStorage();

  final Dio _dio;
  final FlutterSecureStorage _storage;

  @override
  Future<RollCallBoard> fetchRollCalls() async => RollCallBoard.fromJson(
    await _get('/roll-calls', 'Could not load the roll call.'),
  );

  @override
  Future<RollCallBoard> startRollCall(int pointId) async =>
      RollCallBoard.fromJson(
        await _post(
          '/muster-points/$pointId/roll-calls',
          null,
          'Could not start the roll call.',
        ),
      );

  @override
  Future<RollCallBoard> endRollCall(int rollCallId) async =>
      RollCallBoard.fromJson(
        await _post(
          '/roll-calls/$rollCallId/end',
          null,
          'Could not end the roll call.',
        ),
      );

  @override
  Future<RollCallBoard> moveAssemblyPoint(
    int rollCallId, {
    bool back = false,
  }) async => RollCallBoard.fromJson(
    await _post(
      '/roll-calls/$rollCallId/assembly-point',
      {'back': back},
      'Could not change the assembly point.',
    ),
  );

  @override
  Future<RollCallBoard> tickPerson(
    int rollCallId,
    int userId, {
    required bool seen,
  }) async {
    final path = '/roll-calls/$rollCallId/people/$userId/confirm';
    try {
      final response = seen
          ? await _dio.post<Map<String, dynamic>>(path, options: await _options())
          : await _dio.delete<Map<String, dynamic>>(path, options: await _options());
      return RollCallBoard.fromJson(response.data ?? const {});
    } on DioException catch (_) {
      throw const SafetyPagesException('Could not save the tick.');
    }
  }

  @override
  Future<RollCallBoard> tickClass(int rollCallId, int classId) async =>
      RollCallBoard.fromJson(
        await _post(
          '/roll-calls/$rollCallId/classes/$classId/confirm',
          null,
          'Could not tick the class.',
        ),
      );

  @override
  Future<FireSafetyOverview> fetchFireSafety() async =>
      FireSafetyOverview.fromJson(
        await _get('/fire-safety', 'Could not load the fire safety checks.'),
      );

  @override
  Future<(String, FireSafetyOverview)> recordFireCheck(
    int assetId, {
    required Map<String, bool> answers,
    String? serviceDueOn,
    String? notes,
  }) async {
    final data = await _post('/fire-safety/$assetId/checks', {
      'answers': answers,
      'service_due_on': serviceDueOn,
      'notes': notes,
    }, 'Could not save the check.');
    return (
      data['message'] as String? ?? 'Check saved.',
      FireSafetyOverview.fromJson(data),
    );
  }

  @override
  Future<RoomRiskOverview> fetchRoomRisk() async => RoomRiskOverview.fromJson(
    await _get('/room-risk', 'Could not load the room risk list.'),
  );

  @override
  Future<SensorHistory> fetchSensorHistory(int nodeId, {String? range}) async =>
      SensorHistory.fromJson(
        await _get(
          '/sensor-nodes/$nodeId/history',
          'Could not load this sensor\'s readings.',
          query: range == null ? null : {'range': range},
        ),
      );

  Future<Map<String, dynamic>> _get(
    String path,
    String failure, {
    Map<String, dynamic>? query,
  }) async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        path,
        queryParameters: query,
        options: await _options(),
      );
      return response.data ?? const {};
    } on DioException catch (error) {
      throw SafetyPagesException(_firstError(error) ?? failure);
    }
  }

  Future<Map<String, dynamic>> _post(
    String path,
    Object? body,
    String failure,
  ) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        path,
        data: body,
        options: await _options(),
      );
      return response.data ?? const {};
    } on DioException catch (error) {
      throw SafetyPagesException(_firstError(error) ?? failure);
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

  Future<Options> _options() async {
    final token = await _storage.read(key: 'auth_token');
    if (token == null) throw const SafetyPagesException('Please log in again.');
    return Options(headers: {'Authorization': 'Bearer $token'});
  }
}
