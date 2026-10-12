import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';
import '../models/asset_item.dart';

class AssetException implements Exception {
  const AssetException(this.message);

  final String message;
}

abstract class AssetService {
  Future<List<AssetItem>> fetchAssets();
}

class LaravelAssetService implements AssetService {
  LaravelAssetService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? ApiConfig.createClient(),
      _storage = storage ?? const FlutterSecureStorage();

  final Dio _dio;
  final FlutterSecureStorage _storage;

  @override
  Future<List<AssetItem>> fetchAssets() async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/assets',
        options: await _authenticatedOptions(),
      );
      final data = response.data?['data'] as List<dynamic>? ?? [];
      return data
          .map((item) => AssetItem.fromJson(item as Map<String, dynamic>))
          .toList();
    } on DioException catch (_) {
      throw const AssetException('Unable to load asset records.');
    }
  }

  Future<Options> _authenticatedOptions() async {
    final token = await _storage.read(key: 'auth_token');
    if (token == null) throw const AssetException('Please log in again.');
    return Options(headers: {'Authorization': 'Bearer $token'});
  }
}
