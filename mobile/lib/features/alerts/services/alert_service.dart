import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';
import '../models/alert_event.dart';

class AlertException implements Exception {
  const AlertException(this.message);

  final String message;
}

abstract class AlertService {
  Future<List<AlertEvent>> fetchAlerts();
  Future<AlertEvent> fetchAlert(int alertId);
  Future<AlertEvent> acknowledge(AlertEvent alert, String remarks);
}

class LaravelAlertService implements AlertService {
  LaravelAlertService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? Dio(BaseOptions(baseUrl: ApiConfig.baseUrl)),
      _storage = storage ?? const FlutterSecureStorage();

  final Dio _dio;
  final FlutterSecureStorage _storage;

  @override
  Future<List<AlertEvent>> fetchAlerts() async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/alerts',
        options: await _authenticatedOptions(),
      );
      final data = response.data?['data'] as List<dynamic>? ?? [];
      return data
          .map((item) => AlertEvent.fromJson(item as Map<String, dynamic>))
          .toList();
    } on DioException catch (_) {
      throw const AlertException('Unable to load alert events.');
    }
  }

  @override
  Future<AlertEvent> fetchAlert(int alertId) async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/alerts/$alertId',
        options: await _authenticatedOptions(),
      );
      final data = response.data;
      if (data == null) throw const AlertException('Invalid alert response.');
      return AlertEvent.fromJson(data);
    } on DioException catch (_) {
      throw const AlertException('Unable to load alert details.');
    }
  }

  @override
  Future<AlertEvent> acknowledge(AlertEvent alert, String remarks) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        '/alerts/${alert.id}/acknowledgements',
        data: {'remarks': remarks},
        options: await _authenticatedOptions(),
      );
      final data = response.data;
      if (data == null) throw const AlertException('Invalid alert response.');
      return AlertEvent.fromJson(data);
    } on DioException catch (_) {
      throw const AlertException('Unable to acknowledge this alert.');
    }
  }

  Future<Options> _authenticatedOptions() async {
    final token = await _storage.read(key: 'auth_token');
    if (token == null) throw const AlertException('Please log in again.');
    return Options(headers: {'Authorization': 'Bearer $token'});
  }
}
