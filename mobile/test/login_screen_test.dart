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
}
