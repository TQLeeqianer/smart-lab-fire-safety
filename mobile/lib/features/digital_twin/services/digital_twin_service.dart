import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';
import '../models/digital_twin.dart';

class DigitalTwinException implements Exception {
  const DigitalTwinException(this.message);

  final String message;
}

abstract class DigitalTwinService {
  Future<List<DigitalTwinArea>> fetchAreas();
  Future<DigitalTwinData> fetchTwin(int areaId);
}

class LaravelDigitalTwinService implements DigitalTwinService {
  LaravelDigitalTwinService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? ApiConfig.createClient(),
      _storage = storage ?? const FlutterSecureStorage();

  final Dio _dio;
  final FlutterSecureStorage _storage;

  @override
  Future<List<DigitalTwinArea>> fetchAreas() async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/areas',
        options: await _options(),
      );
      return (response.data?['data'] as List<dynamic>? ?? [])
          .map((item) => DigitalTwinArea.fromJson(item as Map<String, dynamic>))
          .toList();
    } on DioException {
      throw const DigitalTwinException('Unable to load published areas.');
    }
  }

  @override
  Future<DigitalTwinData> fetchTwin(int areaId) async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/areas/$areaId/digital-twin',
        options: await _options(),
      );
      final data = Map<String, dynamic>.from(
        response.data?['data'] as Map<String, dynamic>,
      );
      final plan = Map<String, dynamic>.from(
        data['plan'] as Map<String, dynamic>,
      );
      plan['image_url'] = _resolveLoopbackUrl(plan['image_url'] as String?);
      data['plan'] = plan;
      data['three_d_url'] = _resolveLoopbackUrl(data['three_d_url'] as String?);
      return DigitalTwinData.fromJson(data);
    } on DioException {
      throw const DigitalTwinException('Could not load the room map.');
    }
  }

  String? _resolveLoopbackUrl(String? value) {
    if (value == null) return null;
    final imageUri = Uri.tryParse(value);
    if (imageUri == null ||
        !const {'localhost', '127.0.0.1', '0.0.0.0'}.contains(imageUri.host)) {
      return value;
    }

    final apiUri = Uri.parse(_dio.options.baseUrl);
    return imageUri
        .replace(
          scheme: apiUri.scheme,
          host: apiUri.host,
          port: apiUri.hasPort ? apiUri.port : null,
        )
        .toString();
  }

  Future<Options> _options() async {
    final token = await _storage.read(key: 'auth_token');
    if (token == null) throw const DigitalTwinException('Please log in again.');
    return Options(headers: {'Authorization': 'Bearer $token'});
  }
}
