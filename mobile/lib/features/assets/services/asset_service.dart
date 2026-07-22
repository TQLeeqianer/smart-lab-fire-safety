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
  Future<AssetItem> create(AssetItem asset);
  Future<AssetItem> update(AssetItem asset);
  Future<void> delete(int assetId);
}

class LaravelAssetService implements AssetService {
  LaravelAssetService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? Dio(BaseOptions(baseUrl: ApiConfig.baseUrl)),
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

  @override
  Future<AssetItem> create(AssetItem asset) {
    return _save('/assets', asset.toJson(), _dio.post);
  }

  @override
  Future<AssetItem> update(AssetItem asset) {
    return _save('/assets/${asset.id}', asset.toJson(), _dio.put);
  }

  @override
  Future<void> delete(int assetId) async {
    try {
      await _dio.delete<void>(
        '/assets/$assetId',
        options: await _authenticatedOptions(),
      );
    } on DioException catch (_) {
      throw const AssetException('Unable to delete this asset.');
    }
  }

  Future<AssetItem> _save(
    String path,
    Map<String, dynamic> data,
    Future<Response<Map<String, dynamic>>> Function(
      String, {
      Object? data,
      Options? options,
    })
    method,
  ) async {
    try {
      final response = await method(
        path,
        data: data,
        options: await _authenticatedOptions(),
      );
      final responseData = response.data;
      if (responseData == null) {
        throw const AssetException(
          'The server returned an invalid asset response.',
        );
      }
      return AssetItem.fromJson(responseData);
    } on DioException catch (_) {
      throw const AssetException('Unable to save this asset.');
    }
  }

  Future<Options> _authenticatedOptions() async {
    final token = await _storage.read(key: 'auth_token');
    if (token == null) throw const AssetException('Please log in again.');
    return Options(headers: {'Authorization': 'Bearer $token'});
  }
}
