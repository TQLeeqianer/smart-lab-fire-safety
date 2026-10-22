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

    await tester.pumpWidget(
      MaterialApp(home: ProfileScreen(profileService: service)),
    );
    expect(find.byType(CircularProgressIndicator), findsOneWidget);
    expect(find.text('admin@safelab.test'), findsNothing);

    completer.complete(_FakeProfileService.user);
    await tester.pumpAndSettle();

    expect(find.text('System Administrator'), findsWidgets);
    expect(find.text('api@smartlab.test'), findsOneWidget);
    expect(find.text('SL-ADM-0001'), findsOneWidget);
    await tester.scrollUntilVisible(
      find.text('Laboratory Safety'),
      220,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('Laboratory Safety'), findsOneWidget);
    expect(find.text('Duty Safety Officer'), findsOneWidget);
    await tester.scrollUntilVisible(
      find.text('Emergency Desk'),
      220,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('Emergency Desk'), findsOneWidget);
    expect(find.byTooltip('Edit profile'), findsOneWidget);
    await tester.scrollUntilVisible(
      find.text('PLANNED - Future phase'),
      220,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('PLANNED - Future phase'), findsOneWidget);
  });

  testWidgets('updates the profile through the configured service', (
    tester,
  ) async {
    final service = _FakeProfileService();

    await tester.pumpWidget(
      MaterialApp(home: ProfileScreen(profileService: service)),
    );
    await tester.pump();
    await tester.tap(find.byTooltip('Edit profile'));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byType(TextFormField).at(0),
      'Updated Administrator',
    );
    await tester.enterText(find.byType(TextFormField).at(1), '+60123456789');
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();

    expect(service.fullName, 'Updated Administrator');
    expect(service.phoneNumber, '+60123456789');
    expect(find.text('Updated Administrator'), findsOneWidget);
  });

  testWidgets('changes the password through the configured service', (
    tester,
  ) async {
    final service = _FakeProfileService();
    await tester.pumpWidget(
      MaterialApp(home: ProfileScreen(profileService: service)),
    );
    await tester.pumpAndSettle();
    await tester.dragUntilVisible(
      find.text('Change Password'),
      find.byType(ListView),
      const Offset(0, -300),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Change Password'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextFormField).at(0), 'old-password');
    await tester.enterText(find.byType(TextFormField).at(1), 'new-password');
    await tester.enterText(find.byType(TextFormField).at(2), 'new-password');
    await tester.tap(find.text('Update Password'));
    await tester.pumpAndSettle();

    expect(service.currentPassword, 'old-password');
    expect(service.newPassword, 'new-password');
    expect(find.text('Password updated successfully.'), findsOneWidget);
  });
}

class _FakeProfileService implements ProfileService {
  _FakeProfileService({Future<AppUser>? currentUserFuture})
    : _currentUserFuture = currentUserFuture ?? Future.value(user);

  final Future<AppUser> _currentUserFuture;
  String? fullName;
  String? phoneNumber;
  String? currentPassword;
  String? newPassword;

  @override
  Future<AppUser> currentUser() => _currentUserFuture;

  @override
  Future<void> logout() async {}

  @override
  Future<void> changePassword({
    required String currentPassword,
    required String newPassword,
    required String passwordConfirmation,
  }) async {
    this.currentPassword = currentPassword;
    this.newPassword = newPassword;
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
      staffId: user.staffId,
      department: user.department,
      jobTitle: user.jobTitle,
      emergencyContactName: user.emergencyContactName,
      emergencyContactPhone: user.emergencyContactPhone,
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
    staffId: 'SL-ADM-0001',
    department: 'Laboratory Safety',
    jobTitle: 'Duty Safety Officer',
    emergencyContactName: 'Emergency Desk',
    emergencyContactPhone: '+6071234567',
  );
}
