import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/auth/models/app_user.dart';
import 'package:mobile/features/profile/screens/profile_screen.dart';
import 'package:mobile/features/profile/services/profile_service.dart';

void main() {
  testWidgets('shows the current administrator profile', (tester) async {
    final completer = Completer<AppUser>();
    final service = _FakeProfileService(currentUserFuture: completer.future);

    await tester.pumpWidget(MaterialApp(home: ProfileScreen(profileService: service)));
    expect(find.byType(CircularProgressIndicator), findsOneWidget);
    expect(find.text('admin@safelab.test'), findsNothing);

    completer.complete(_FakeProfileService.user);
    await tester.pumpAndSettle();

    expect(find.text('System Administrator'), findsWidgets);
    expect(find.text('api@smartlab.test'), findsOneWidget);
    expect(find.byTooltip('Edit profile'), findsOneWidget);
  });

  testWidgets('updates the profile through the configured service', (tester) async {
    final service = _FakeProfileService();

    await tester.pumpWidget(MaterialApp(home: ProfileScreen(profileService: service)));
    await tester.pump();
    await tester.tap(find.byTooltip('Edit profile'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextFormField).at(0), 'Updated Administrator');
    await tester.enterText(find.byType(TextFormField).at(1), '+60123456789');
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();

    expect(service.fullName, 'Updated Administrator');
    expect(service.phoneNumber, '+60123456789');
    expect(find.text('Updated Administrator'), findsOneWidget);
  });
}

class _FakeProfileService implements ProfileService {
  _FakeProfileService({Future<AppUser>? currentUserFuture})
    : _currentUserFuture = currentUserFuture ?? Future.value(user);

  final Future<AppUser> _currentUserFuture;
  String? fullName;
  String? phoneNumber;

  @override
  Future<AppUser> currentUser() => _currentUserFuture;

  @override
  Future<void> logout() async {}

  @override
  Future<AppUser> updateProfile({
    required String fullName,
    required String phoneNumber,
  }) async {
    this.fullName = fullName;
    this.phoneNumber = phoneNumber;
    return AppUser(
      id: user.id,
      roleId: user.roleId,
      fullName: fullName,
      email: user.email,
      phoneNumber: phoneNumber,
      roleName: user.roleName,
      userStatus: user.userStatus,
    );
  }

  static const user = AppUser(
    id: 1,
    roleId: 1,
    fullName: 'System Administrator',
    email: 'api@smartlab.test',
    phoneNumber: '+60111111111',
    roleName: 'System Administrator',
    userStatus: 'Active',
  );
}
