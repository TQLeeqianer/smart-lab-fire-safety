import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/auth/screens/login_screen.dart';
import 'package:mobile/features/auth/services/auth_service.dart';

class _FailingAuthService implements AuthService {
  @override
  Future<AuthSession> login({required String email, required String password}) {
    throw const AuthException('Invalid credentials.');
  }
}

void main() {
  testWidgets('shows an authentication error returned by the API', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(home: LoginScreen(authService: _FailingAuthService())),
    );

    await tester.tap(find.text('Log In'));
    await tester.pumpAndSettle();

    expect(find.text('Invalid credentials.'), findsOneWidget);
  });

  testWidgets('forgot password and request access open the SafeLab website', (
    tester,
  ) async {
    final opened = <Uri>[];
    await tester.pumpWidget(
      MaterialApp(
        home: LoginScreen(
          authService: _FailingAuthService(),
          openWebPage: (uri) async {
            opened.add(uri);
            return true;
          },
        ),
      ),
    );

    await tester.tap(find.text('Forgot password?'));
    await tester.pump();
    await tester.ensureVisible(find.text('No account yet? Request access'));
    await tester.tap(find.text('No account yet? Request access'));
    await tester.pump();

    expect(opened.map((uri) => uri.path), [
      '/forgot-password',
      '/request-access',
    ]);
    expect(opened.every((uri) => !uri.path.startsWith('/api')), isTrue);
  });

  testWidgets('says so when the browser cannot be opened', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: LoginScreen(
          authService: _FailingAuthService(),
          openWebPage: (uri) async => false,
        ),
      ),
    );

    await tester.tap(find.text('Forgot password?'));
    await tester.pump();

    expect(find.textContaining('Could not open'), findsOneWidget);
  });
}
