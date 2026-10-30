import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';
import '../../../core/auth/session_controller.dart';
import '../../auth/models/app_user.dart';

abstract class ProfileService {
  Future<AppUser> currentUser();
  Future<AppUser> updateProfile({
    required String fullName,
    required String phoneNumber,
    required String staffId,
    required String department,
    required String jobTitle,
    required String emergencyContactName,
    required String emergencyContactPhone,
  });
  Future<void> changePassword({
    required String currentPassword,
    required String newPassword,
    required String passwordConfirmation,
  });
  Future<void> logout();
}

class LaravelProfileService implements ProfileService {
  LaravelProfileService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? ApiConfig.createClient(),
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
    required String staffId,
    required String department,
    required String jobTitle,
    required String emergencyContactName,
    required String emergencyContactPhone,
  }) async {
    final response = await _dio.put<Map<String, dynamic>>(
      '/user',
      data: {
        'full_name': fullName,
        'phone_number': phoneNumber,
        'staff_id': staffId,
        'department': department,
        'job_title': jobTitle,
        'emergency_contact_name': emergencyContactName,
        'emergency_contact_phone': emergencyContactPhone,
      },
      options: await _options(),
    );
    return AppUser.fromJson(response.data!);
  }

  @override
  Future<void> changePassword({
    required String currentPassword,
    required String newPassword,
    required String passwordConfirmation,
  }) async {
    await _dio.put<void>(
      '/user/password',
      data: {
        'current_password': currentPassword,
        'password': newPassword,
        'password_confirmation': passwordConfirmation,
      },
      options: await _options(),
    );
  }

  @override
  Future<void> logout() async {
    try {
      await _dio.post<void>('/logout', options: await _options());
    } finally {
      await _storage.delete(key: 'auth_token');
      await _storage.delete(key: 'auth_role_name');
      await _storage.delete(key: 'auth_full_name');
      appSession.expire();
    }
  }

  Future<Options> _options() async {
    final token = await _storage.read(key: 'auth_token');
    return Options(headers: {'Authorization': 'Bearer $token'});
  }
}
