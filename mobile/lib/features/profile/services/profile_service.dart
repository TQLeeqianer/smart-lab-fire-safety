import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';
import '../../auth/models/app_user.dart';

abstract class ProfileService {
  Future<AppUser> currentUser();
  Future<AppUser> updateProfile({
    required String fullName,
    required String phoneNumber,
  });
  Future<void> logout();
}

class LaravelProfileService implements ProfileService {
  LaravelProfileService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? Dio(BaseOptions(baseUrl: ApiConfig.baseUrl)),
      _storage = storage ?? const FlutterSecureStorage();

  final Dio _dio;
  final FlutterSecureStorage _storage;

  @override
  Future<AppUser> currentUser() async {
    final response = await _dio.get<Map<String, dynamic>>(
      '/user',
      options: await _options(),
    );
    return AppUser.fromJson(response.data!);
  }

  @override
  Future<AppUser> updateProfile({
    required String fullName,
    required String phoneNumber,
  }) async {
    final response = await _dio.put<Map<String, dynamic>>(
      '/user',
      data: {'full_name': fullName, 'phone_number': phoneNumber},
      options: await _options(),
    );
    return AppUser.fromJson(response.data!);
  }

  @override
  Future<void> logout() async {
    try {
      await _dio.post<void>('/logout', options: await _options());
    } finally {
      await _storage.delete(key: 'auth_token');
      await _storage.delete(key: 'auth_role_name');
    }
  }

  Future<Options> _options() async {
    final token = await _storage.read(key: 'auth_token');
    return Options(headers: {'Authorization': 'Bearer $token'});
  }
}
