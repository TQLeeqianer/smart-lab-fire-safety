import 'package:flutter/foundation.dart';
import 'package:dio/dio.dart';

import '../auth/session_controller.dart';

class ApiConfig {
  const ApiConfig._();

  static const _configuredBaseUrl = String.fromEnvironment('API_BASE_URL');

  static String get baseUrl {
    if (_configuredBaseUrl.isNotEmpty) return _configuredBaseUrl;
    return kIsWeb ? 'http://127.0.0.1:8000/api' : 'http://10.0.2.2:8000/api';
  }

  static Dio createClient({SessionController? sessionController}) {
    final session = sessionController ?? appSession;
    final dio = Dio(
      BaseOptions(
        baseUrl: baseUrl,
        connectTimeout: const Duration(seconds: 8),
        receiveTimeout: const Duration(seconds: 12),
        sendTimeout: const Duration(seconds: 8),
      ),
    );
    dio.interceptors.add(
      InterceptorsWrapper(
        onError: (error, handler) async {
          if (error.response?.statusCode == 401) {
            await session.expire();
          }
          handler.next(error);
        },
      ),
    );
    return dio;
  }

  static void enforceReleaseTransport() {
    if (kReleaseMode && !baseUrl.startsWith('https://')) {
      throw StateError('Release builds require an HTTPS API_BASE_URL.');
    }
  }
}
