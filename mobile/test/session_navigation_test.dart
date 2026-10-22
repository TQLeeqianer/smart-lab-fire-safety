import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/auth/session_controller.dart';
import 'package:mobile/core/network/api_config.dart';
import 'package:mobile/core/routing/app_router.dart';

class _MemorySessionStore implements SessionStore {
  _MemorySessionStore(this.token);
  String? token;

  @override
  Future<void> clear() async => token = null;

  @override
  Future<String?> readToken() async => token;
}

class _UnauthorizedAdapter implements HttpClientAdapter {
  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<List<int>>? requestStream,
    Future<void>? cancelFuture,
  ) async => ResponseBody.fromString('{"message":"Unauthenticated."}', 401);

  @override
  void close({bool force = false}) {}
}

void main() {
  testWidgets('protected deep links redirect an anonymous user to login', (
    tester,
  ) async {
    final session = SessionController(_MemorySessionStore(null));
    await session.initialize();
    final router = createAppRouter(session, initialLocation: '/reports');

    await tester.pumpWidget(MaterialApp.router(routerConfig: router));
    await tester.pumpAndSettle();

    expect(find.text('Log In'), findsOneWidget);
  });

  testWidgets('authenticated users cannot be returned to the login screen', (
    tester,
  ) async {
    final session = SessionController(_MemorySessionStore('valid-token'));
    await session.initialize();
    final router = createAppRouter(session, initialLocation: '/login');

    await tester.pumpWidget(MaterialApp.router(routerConfig: router));
    await tester.pump(const Duration(milliseconds: 200));

    expect(router.routerDelegate.currentConfiguration.uri.path, '/dashboard');
    expect(find.text('Log In'), findsNothing);
  });

  test('a 401 response clears the shared session', () async {
    final store = _MemorySessionStore('expired-token');
    final session = SessionController(store);
    await session.initialize();
    final dio = ApiConfig.createClient(sessionController: session);
    dio.httpClientAdapter = _UnauthorizedAdapter();

    await expectLater(
      dio.get<void>('/dashboard'),
      throwsA(isA<DioException>()),
    );

    expect(session.isAuthenticated, isFalse);
    expect(store.token, isNull);
  });
}
