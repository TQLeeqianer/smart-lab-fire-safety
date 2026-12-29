import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/auth/models/app_user.dart';
import 'package:mobile/features/emergency/models/emergency_alarm.dart';
import 'package:mobile/features/emergency/services/location_probe.dart';
import 'package:mobile/features/emergency/services/my_day_service.dart';
import 'package:mobile/features/emergency/widgets/door_sign_in_card.dart';
import 'package:mobile/features/emergency/widgets/student_home.dart';
import 'package:mobile/features/emergency/widgets/student_settings.dart';
import 'package:mobile/features/profile/services/profile_service.dart';

/// The student's page has the same parts as the web page, on the narrowest phones too.
void main() {
  Future<void> pump(
    WidgetTester tester,
    MyDayService service, {
    Size size = const Size(390, 2400),
    double scale = 1,
    String code = 'https://old.test/door/abc12345',
  }) async {
    tester.view.physicalSize = size;
    tester.view.devicePixelRatio = 1;
    tester.platformDispatcher.textScaleFactorTestValue = scale;
    addTearDown(tester.view.reset);
    addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: StudentHome(
            title: 'No fire alarm now',
            hint: 'If the alarm goes off, this phone rings until you answer.',
            language: 'en',
            onLanguage: (_) async {},
            service: service,
            scanner: (_, onCode, _) => TextButton(
              onPressed: () => onCode(code),
              child: const Text('camera'),
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
  }

  testWidgets('shows every part of the web page', (tester) async {
    await pump(tester, _Day());
    for (final text in [
      'Settings',
      'No fire alarm now',
      'Lab door sign-in',
      'Scan door QR code',
      'My sign-in records',
      'My classes, next 7 days',
      'Now, until 11:00',
      'Know before you go in: Chemistry Lab',
      'Do not use water',
      'Fire question of the day',
    ]) {
      expect(find.text(text).hitTestable(), findsOneWidget, reason: text);
    }

    // One day at a time, then the whole week again.
    expect(find.text('BTS200'), findsOneWidget);
    await tester.tap(find.text('30'));
    await tester.pumpAndSettle();
    expect(find.text('09:00–11:00 · Chemistry Lab'), findsNothing);
    expect(find.text('BTS200'), findsOneWidget);
    await tester.tap(find.text('31'));
    await tester.pumpAndSettle();
    expect(find.text('No class this day.'), findsOneWidget);

    await tester.tap(find.text('Water'));
    await tester.pumpAndSettle();
    expect(find.textContaining('Not quite.'), findsOneWidget);
  });

  testWidgets('the menu opens the settings, and closes from outside', (
    tester,
  ) async {
    await pump(tester, _Day(), size: const Size(360, 780), scale: 1.3);
    // The settings keep a spinner turning, so wait for the slide only.
    Future<void> settle() async {
      await tester.pump();
      await tester.pump(const Duration(seconds: 1));
    }

    await tester.tap(find.byKey(const Key('student-menu')));
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
    expect(find.text('Demo Student').hitTestable(), findsOneWidget);
    expect(
      find.byKey(const Key('student-menu-sign-out')).hitTestable(),
      findsOneWidget,
    );
    await tester.tapAt(const Offset(350, 400));
    await tester.pumpAndSettle();
    expect(find.text('Demo Student').hitTestable(), findsNothing);

    await tester.tap(find.byKey(const Key('student-menu')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('student-menu-settings')));
    await settle();
    expect(find.byKey(const Key('student-settings-page')), findsOneWidget);
    await tester.tap(find.byKey(const Key('student-menu')));
    await settle();
    await tester.tap(find.byKey(const Key('student-menu-home')));
    await settle();
    expect(find.text('No fire alarm now'), findsOneWidget);
  });

  testWidgets('scans in, asks before leaving, and signs out', (tester) async {
    final service = _Day();
    await pump(tester, service);
    await tester.tap(find.byKey(const Key('door-scan')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('camera'));
    await tester.pumpAndSettle();
    expect(service.scans, ['https://old.test/door/abc12345']);
    expect(find.text('Signed in to Chemistry Lab.'), findsOneWidget);
    expect(find.text('You are signed in to Chemistry Lab'), findsOneWidget);
    expect(find.text('camera'), findsNothing);

    // The same door again asks, and staying changes nothing.
    await tester.tap(find.byKey(const Key('door-scan')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('camera'));
    await tester.pumpAndSettle();
    expect(
      find.text('You are signed in here. Are you leaving the lab?'),
      findsOneWidget,
    );
    await tester.tap(find.text('No, I am staying'));
    await tester.pumpAndSettle();
    expect(service.inside, isTrue);

    await tester.tap(find.byKey(const Key('door-leave')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('door-leave-confirm')));
    await tester.pumpAndSettle();
    expect(service.inside, isFalse);
    expect(find.text('Signed out of Chemistry Lab.'), findsOneWidget);
  });

  testWidgets('a code that is not a door is refused in words', (tester) async {
    await pump(tester, _Day(), code: 'hello');
    await tester.tap(find.byKey(const Key('door-scan')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('camera'));
    await tester.pumpAndSettle();
    expect(find.text('This is not a SafeLab door QR code.'), findsOneWidget);
  });

  testWidgets('a slow GPS does not hold up the door', (tester) async {
    final service = _Day();
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: SingleChildScrollView(
            child: DoorSignInCard(
              day: await service.fetch(),
              service: service,
              onChanged: () async {},
              onOpen: (_) async {},
              probe: _NoFix(),
              scanner: (onRunning, onCode, _) => TextButton(
                onPressed: () {
                  onRunning();
                  onCode('https://old.test/door/abc12345');
                },
                child: const Text('camera'),
              ),
            ),
          ),
        ),
      ),
    );
    await tester.tap(find.byKey(const Key('door-scan')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('camera'));
    await tester.pump(const Duration(seconds: 1));
    expect(find.text('Signing in…'), findsOneWidget);
    await tester.pump(const Duration(seconds: 3));
    await tester.pump();
    expect(service.scans, hasLength(1));
  });

  testWidgets('without the server the settings, and signing out, still open', (
    tester,
  ) async {
    await pump(tester, _Offline());
    expect(find.textContaining('Cannot reach SafeLab'), findsOneWidget);
    await tester.tap(find.byKey(const Key('student-settings')));
    await tester.pump();
    expect(find.byKey(const Key('student-sign-out')), findsOneWidget);
  });

  for (final (width, scale) in [(360.0, 1.0), (360.0, 1.3), (320.0, 1.3)]) {
    testWidgets('fits $width wide at text size $scale', (tester) async {
      await pump(tester, _Day(), size: Size(width, 3200), scale: scale);
    });
  }

  testWidgets('settings show the profile, save the contact, change language', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(360, 2200);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final profile = _Profile();
    final languages = <String>[];
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: StudentSettings(
            words: const {},
            languages: const {'en': 'English', 'zh': '中文'},
            language: 'en',
            onLanguage: (language) async => languages.add(language),
            onBack: () {},
            service: profile,
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('B250099A'), findsOneWidget);
    await tester.tap(find.text('中文'));
    expect(languages, ['zh']);

    await tester.tap(find.byKey(const Key('student-edit')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField).at(1), 'Mum');
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    // Everything not on this page is sent back as it was.
    expect(profile.user.emergencyContactName, 'Mum');
    expect(profile.user.staffId, 'B250099A');
    expect(profile.user.department, 'Computing');
    expect(find.text('Saved.'), findsOneWidget);

    await tester.tap(find.byKey(const Key('student-sign-out')));
    await tester.pumpAndSettle();
    expect(profile.signedOut, isTrue);
    expect(tester.takeException(), isNull);
  });

  testWidgets('an open password box closes when the page is replaced', (
    tester,
  ) async {
    Widget app(Widget body) => MaterialApp(home: Scaffold(body: body));
    await tester.pumpWidget(
      app(
        StudentSettings(
          words: const {},
          languages: const {},
          language: 'en',
          onLanguage: (_) async {},
          onBack: () {},
          service: _Profile(),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Change password'), 200);
    await tester.tap(find.text('Change password'));
    await tester.pumpAndSettle();
    expect(find.byType(AlertDialog), findsOneWidget);
    await tester.pumpWidget(app(const Text('FIRE ALARM')));
    await tester.pumpAndSettle();
    expect(find.byType(AlertDialog), findsNothing);
    expect(find.text('FIRE ALARM'), findsOneWidget);
  });
}

class _NoFix extends LocationProbe {
  @override
  Future<Position> read(List<Beacon> beacons) => Completer<Position>().future;
}

class _Offline implements MyDayService {
  @override
  Future<MyDay> fetch() async => throw Exception('offline');
  @override
  Future<DoorResult> leave() async => throw Exception('offline');
  @override
  Future<DoorResult> scan(String text, Position where) async =>
      throw Exception('offline');
}

class _Day implements MyDayService {
  bool inside = false;
  final scans = <String>[];

  @override
  Future<DoorResult> scan(String text, Position where) async {
    scans.add(text);
    if (!text.contains('/door/')) {
      return const DoorResult(
        outcome: 'refused',
        message: 'This is not a SafeLab door QR code.',
      );
    }
    if (inside) return const DoorResult(outcome: 'leaving');
    inside = true;
    return const DoorResult(
      outcome: 'signed_in',
      message: 'Signed in to Chemistry Lab.',
    );
  }

  @override
  Future<DoorResult> leave() async {
    inside = false;
    return const DoorResult(
      outcome: 'signed_out',
      message: 'Signed out of Chemistry Lab.',
    );
  }

  @override
  Future<MyDay> fetch() async => MyDay.fromJson({
    'person': {'name': 'Demo Student', 'role': 'Student'},
    'signed_in': inside
        ? {
            'title': 'You are signed in to Chemistry Lab',
            'note': 'Since 09:02.',
          }
        : null,
    'records': [
      {
        'room': 'Instrument Room',
        'class': 'CHM101',
        'date': '28/12/2026',
        'time': '09:02 – 11:00',
      },
    ],
    'week': {
      'title': 'My classes, next 7 days',
      'free_day': 'No class this day.',
      'now': 'Now',
      'next': {
        'badge': 'Now, until 11:00',
        'name': 'Analytical Chemistry Laboratory',
        'line': 'Chemistry Lab',
        'now': true,
      },
      'days': [
        for (var i = 0; i < 7; i++)
          {
            'key': 'd$i',
            'label': ['Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun', 'Mon'][i],
            'number': '${[29, 30, 31, 1, 2, 3, 4][i]}',
            'today': i == 0,
            'count': i < 2 ? 1 : 0,
          },
      ],
      'classes': [
        {
          'day_key': 'd0',
          'day': 'Tue',
          'date': '29/12',
          'name': 'CHM101',
          'line': '09:00–11:00 · Chemistry Lab',
          'today': true,
          'now': true,
        },
        {
          'day_key': 'd1',
          'day': 'Wed',
          'date': '30/12',
          'name': 'BTS200',
          'line': '09:00–12:00 · Instrument Room',
          'note': 'Moved to 2/1',
          'moved': true,
        },
      ],
    },
    'facts': {
      'title': 'Know before you go in: Chemistry Lab',
      'items': [
        {'icon': 'exit', 'label': 'Nearest exit', 'value': 'Exit A'},
        {
          'icon': 'warning',
          'label': 'If something burns here',
          'value': 'Do not use water',
        },
      ],
    },
    'quiz': {
      'title': 'Fire question of the day',
      'question': 'A bottle of acetone is burning. What must you not use?',
      'answers': ['CO2', 'Water'],
      'right': 0,
      'why': 'Because.',
      'right_label': 'Correct.',
      'wrong_label': 'Not quite.',
    },
  });
}

class _Profile implements ProfileService {
  AppUser user = const AppUser(
    id: 5,
    roleId: 3,
    fullName: 'Demo Student',
    email: 'student@smartlab.test',
    phoneNumber: '',
    roleName: 'Student',
    userStatus: 'Active',
    staffId: 'B250099A',
    department: 'Computing',
  );
  bool signedOut = false;

  @override
  Future<AppUser> currentUser() async => user;

  @override
  Future<AppUser> updateProfile({
    required String fullName,
    required String phoneNumber,
    required String staffId,
    required String department,
    required String jobTitle,
    required String emergencyContactName,
    required String emergencyContactPhone,
  }) async => user = AppUser(
    id: user.id,
    roleId: user.roleId,
    fullName: fullName,
    email: user.email,
    phoneNumber: phoneNumber,
    roleName: user.roleName,
    userStatus: user.userStatus,
    staffId: staffId,
    department: department,
    jobTitle: jobTitle,
    emergencyContactName: emergencyContactName,
    emergencyContactPhone: emergencyContactPhone,
  );

  @override
  Future<void> changePassword({
    required String currentPassword,
    required String newPassword,
    required String passwordConfirmation,
  }) async {}

  @override
  Future<void> logout() async => signedOut = true;
}
