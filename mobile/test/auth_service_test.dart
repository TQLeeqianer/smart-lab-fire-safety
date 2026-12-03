import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/auth/services/auth_service.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('login stores the server permission profile for navigation', () async {
    FlutterSecureStorage.setMockInitialValues({});
    const storage = FlutterSecureStorage();
    final dio = Dio(BaseOptions(baseUrl: 'http://safelab.test/api'));
    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) => handler.resolve(
          Response<Map<String, dynamic>>(
            requestOptions: options,
            statusCode: 200,
            data: {
              'token': 'mobile-token',
              'user': {
                'email': 'duty@safelab.test',
                'full_name': 'Duty Officer',
                'role': {'role_name': 'Duty Personnel'},
                'permissions': ['dashboard.view', 'alert.view'],
              },
            },
          ),
        ),
      ),
    );

    final session = await LaravelAuthService(
      dio: dio,
      storage: storage,
    ).login(email: 'duty@safelab.test', password: 'password');

    expect(session.permissions, {'dashboard.view', 'alert.view'});
    expect(jsonDecode((await storage.read(key: 'auth_permissions'))!), [
      'alert.view',
      'dashboard.view',
    ]);
  });

  test(
    'too many sign-in attempts is not shown as a connection problem',
    () async {
      final dio = Dio(BaseOptions(baseUrl: 'http://safelab.test/api'));
      dio.interceptors.add(
        InterceptorsWrapper(
          onRequest: (options, handler) => handler.reject(
            DioException.badResponse(
              statusCode: 429,
              requestOptions: options,
              response: Response<String>(
                requestOptions: options,
                statusCode: 429,
                data: '<html>Too Many Attempts.</html>',
              ),
            ),
          ),
        ),
      );

      await expectLater(
        LaravelAuthService(
          dio: dio,
        ).login(email: 'duty@safelab.test', password: 'wrong'),
        throwsA(
          isA<AuthException>().having(
            (error) => error.message,
            'message',
            contains('Too many sign-in attempts'),
          ),
        ),
      );
    },
  );
}
