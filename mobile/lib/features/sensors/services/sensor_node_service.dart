import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';
import '../models/sensor_node.dart';

class SensorNodeException implements Exception {
  const SensorNodeException(this.message);

  final String message;
}

abstract class SensorNodeService {
  Future<List<SensorNode>> fetchNodes();
  Future<SensorNode> update(SensorNode node);
}

class LaravelSensorNodeService implements SensorNodeService {
  LaravelSensorNodeService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? Dio(BaseOptions(baseUrl: ApiConfig.baseUrl)),
      _storage = storage ?? const FlutterSecureStorage();

  final Dio _dio;
  final FlutterSecureStorage _storage;

  @override
  Future<List<SensorNode>> fetchNodes() async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/sensor-nodes',
        options: await _authenticatedOptions(),
      );
      final data = response.data?['data'] as List<dynamic>? ?? [];
      return data
          .map((item) => SensorNode.fromJson(item as Map<String, dynamic>))
          .toList();
    } on DioException catch (_) {
      throw const SensorNodeException('Unable to load sensor nodes.');
    }
  }

  @override
  Future<SensorNode> update(SensorNode node) async {
    try {
      final response = await _dio.put<Map<String, dynamic>>(
        '/sensor-nodes/${node.id}',
        data: node.toJson(),
        options: await _authenticatedOptions(),
      );
      final data = response.data;
      if (data == null) {
        throw const SensorNodeException(
          'The server returned an invalid sensor node response.',
        );
      }
      return SensorNode.fromJson(data);
    } on DioException catch (_) {
      throw const SensorNodeException('Unable to save sensor thresholds.');
    }
  }

  Future<Options> _authenticatedOptions() async {
    final token = await _storage.read(key: 'auth_token');
    if (token == null) throw const SensorNodeException('Please log in again.');
    return Options(headers: {'Authorization': 'Bearer $token'});
  }
}
