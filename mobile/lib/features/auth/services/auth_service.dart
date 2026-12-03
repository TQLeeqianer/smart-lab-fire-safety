import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';

class AuthSession {
  const AuthSession({
    required this.token,
    required this.email,
    required this.fullName,
    required this.roleName,
    required this.permissions,
  });

  final String token;
  final String email;
  final String fullName;
  final String roleName;
  final Set<String> permissions;
}

class AuthException implements Exception {
  const AuthException(this.message);

  final String message;
}

abstract class AuthService {
  Future<AuthSession> login({required String email, required String password});
}

class LaravelAuthService implements AuthService {
  LaravelAuthService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? ApiConfig.createClient(),
      _storage = storage ?? const FlutterSecureStorage();

  final Dio _dio;
  final FlutterSecureStorage _storage;

  @override
  Future<AuthSession> login({
    required String email,
    required String password,
  }) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        '/login',
        data: {'email': email, 'password': password},
      );
      final data = response.data;
      final user = data?['user'] as Map<String, dynamic>?;
      final token = data?['token'] as String?;

      if (token == null || user == null) {
        throw const AuthException(
          'The server returned an invalid login response.',
        );
      }

      final session = AuthSession(
        token: token,
        email: user['email'] as String? ?? email,
        fullName: user['full_name'] as String? ?? user['name'] as String? ?? '',
        roleName:
            (user['role'] as Map<String, dynamic>?)?['role_name'] as String? ??
            'Unassigned',
        permissions: ((user['permissions'] as List<dynamic>?) ?? const [])
            .cast<String>()
            .toSet(),
      );
      await _storage.write(key: 'auth_token', value: session.token);
      await _storage.write(key: 'auth_role_name', value: session.roleName);
      await _storage.write(key: 'auth_full_name', value: session.fullName);
      await _storage.write(
        key: 'auth_permissions',
        value: jsonEncode(session.permissions.toList()..sort()),
      );

      return session;
    } on DioException catch (error) {
      // Too many tries is not a connection problem: say so, and point to the
      // way out instead of making people think the server is down.
      if (error.response?.statusCode == 429) {
        throw const AuthException(
          'Too many sign-in attempts. Wait a minute and try again, or tap '
          'Forgot password?.',
        );
      }
      final data = error.response?.data;
      final message = data is Map<String, dynamic>
          ? data['message'] as String?
          : null;
      throw AuthException(message ?? 'Unable to connect to the safety system.');
    }
  }
}
