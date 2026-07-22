import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/auth/models/app_user.dart';
import 'package:mobile/features/profile/screens/profile_screen.dart';
import 'package:mobile/features/profile/services/profile_service.dart';

void main() {
  testWidgets('shows the current administrator profile', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: ProfileScreen()));
    expect(find.text('System Administrator'), findsWidgets);
    expect(find.text('admin@safelab.test'), findsOneWidget);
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
  String? fullName;
  String? phoneNumber;

  @override
  Future<AppUser> currentUser() async => _user;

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
      id: _user.id,
      roleId: _user.roleId,
      fullName: fullName,
      email: _user.email,
      phoneNumber: phoneNumber,
      roleName: _user.roleName,
      userStatus: _user.userStatus,
    );
  }

  static const _user = AppUser(
    id: 1,
    roleId: 1,
    fullName: 'System Administrator',
    email: 'admin@safelab.test',
    phoneNumber: '+60111111111',
    roleName: 'System Administrator',
    userStatus: 'Active',
  );
}
