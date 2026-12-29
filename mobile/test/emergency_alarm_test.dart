import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/auth/session_controller.dart';
import 'package:mobile/features/emergency/models/emergency_alarm.dart';
import 'package:mobile/features/emergency/screens/emergency_alarm_screen.dart';
import 'package:mobile/features/emergency/services/alarm_watcher.dart';
import 'package:mobile/features/emergency/services/emergency_service.dart';
import 'package:mobile/features/emergency/services/location_probe.dart';
import 'package:mobile/features/emergency/services/my_day_service.dart';

class _Store implements SessionStore {
  @override
  Future<void> clear() async {}

  @override
  Future<String?> readToken() async => 'token';
}

class _NoProbe extends LocationProbe {
  const _NoProbe();

  @override
  Future<Position> read(List<Beacon> beacons) async =>
      const Position(latitude: 1.55, longitude: 103.64, accuracy: 10);
}

Map<String, dynamic> _alarm(
  String status, {
  Map<String, bool> answers = const {},
  bool moved = false,
}) => {
  'active': true,
  'ringing': status == 'waiting' || status == 'recheck',
  'practice': false,
  'recheck': status == 'recheck' ? 'We could not confirm you are out.' : null,
  'demo_assembly': true,
  'situation': {
    'roll_call_id': 1,
    'type': 'Flame Detected',
    'room': 'Chemistry Lab',
    'floor': '1',
    'building': 'Science Block',
    'muster_point': moved ? 'Field behind Block C' : 'Car park A',
    'muster_changed': moved
        ? 'Assembly point changed: Car park A cannot be used. Go to Field behind Block C instead.'
        : null,
  },
  'my_status': status,
  'my_help': status == 'help'
      ? {
          'id': 9,
          'name': 'Siti',
          'room': 'Chemistry Lab',
          'floor': '1',
          'answers': answers,
        }
      : null,
  'responder': false,
  'help_requests': [],
  'stay_out': null,
  'beacons': [],
  'questions': {'injured': 'Are you hurt?', 'trapped': 'Are you trapped?'},
  'tips': ['Stay low, under the smoke.'],
  'undo_seconds': 5,
};

class _Day implements MyDayService {
  @override
  Future<MyDay> fetch() async => const MyDay();

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

class _Service implements EmergencyService {
  @override
  Future<EmergencyAlarm> setLanguage(String language) async {
    calls.add('lang=$language');
    return EmergencyAlarm.fromJson(_alarm(status));
  }

  String status = 'waiting';
  final calls = <String>[];

  /// Set to refuse the next "I am safe", as the server does next to the lab.
  String? refuse;
  Position? lastWhere;
  final answers = <String, bool>{};

  EmergencyAlarm get _now =>
      EmergencyAlarm.fromJson(_alarm(status, answers: answers));

  @override
  Future<EmergencyAlarm> fetch([Position? where]) async => _now;

  @override
  Future<EmergencyAlarm> markSafe([
    Position? where,
    bool demoAtAssembly = false,
  ]) async {
    if (refuse != null) {
      final message = refuse!;
      refuse = null;
      throw EmergencyException(message);
    }
    calls.add(demoAtAssembly ? 'safe-demo' : 'safe');
    lastWhere = where;
    status = 'safe';
    return _now;
  }

  @override
  Future<EmergencyAlarm> askForHelp([Position? where]) async {
    calls.add('help');
    lastWhere = where;
    status = 'help';
    return _now;
  }

  @override
  Future<EmergencyAlarm> cancelHelp() async {
    calls.add('cancel');
    status = 'waiting';
    return _now;
  }

  @override
  Future<EmergencyAlarm> answer(String question, bool yes) async {
    calls.add('$question=$yes');
    answers[question] = yes;
    return _now;
  }
}

void main() {
  late SessionController session;
  late _Service service;
  late AlarmWatcher watcher;
  var rang = 0;

  setUp(() async {
    session = SessionController(_Store());
    await session.initialize();
    service = _Service();
    watcher = AlarmWatcher(
      session: session,
      service: service,
      probe: const _NoProbe(),
      interval: const Duration(hours: 1),
    )..onRing = () => rang++;
    await watcher.check();
  });

  tearDown(() => watcher.dispose());

  Future<void> open(WidgetTester tester) async {
    await tester.pumpWidget(
      MaterialApp(home: EmergencyAlarmScreen(watcher: watcher)),
    );
    await tester.pump();
  }

  testWidgets('the alarm rings until answered and back does not close it', (
    tester,
  ) async {
    expect(rang, 1);
    await open(tester);
    expect(find.text('FIRE ALARM'), findsOneWidget);
    expect(find.text('Go to Car park A.'), findsOneWidget);

    // Back is blocked while it rings.
    final popScope = tester.widget<PopScope>(find.byType(PopScope));
    expect(popScope.canPop, isFalse);

    await tester.tap(find.byKey(const Key('alarm-safe')));
    await tester.pump();
    expect(service.calls, ['safe']);
    expect(service.lastWhere?.latitude, 1.55);
    expect(find.text('You are safe'), findsOneWidget);
    expect(tester.widget<PopScope>(find.byType(PopScope)).canPop, isTrue);
  });

  testWidgets(
    'a student who is safe closes the alarm and is back on their page',
    (tester) async {
      appSession
        ..markAuthenticated()
        ..setPermissions({'admin.access', 'safety.respond'});
      addTearDown(() => appSession.setPermissions(null));
      await tester.pumpWidget(
        MaterialApp(
          home: EmergencyAlarmScreen(watcher: watcher, myDayService: _Day()),
        ),
      );
      await tester.pump();
      expect(find.byKey(const Key('student-menu')), findsNothing);
      await tester.tap(find.byKey(const Key('alarm-safe')));
      await tester.pump();
      await tester.tap(find.text('Close'));
      await tester.pump();

      // Their own page, which says the alarm is not over.
      expect(find.byKey(const Key('student-menu')), findsOneWidget);
      expect(find.text('Close'), findsNothing);
      expect(find.text('No fire alarm now'), findsNothing);
      expect(find.textContaining('The fire alarm is still on'), findsOneWidget);
      expect(find.textContaining('Go to Car park A.'), findsOneWidget);

      // Asked again: the alarm covers the page, and it does not stay closed afterwards.
      service.status = 'recheck';
      await watcher.check();
      await tester.pump();
      expect(find.text('FIRE ALARM'), findsOneWidget);
      expect(find.byKey(const Key('student-menu')), findsNothing);
      service.status = 'confirmed';
      await watcher.check();
      await tester.pump();
      expect(find.text('Close'), findsOneWidget);
      await tester.pumpWidget(const SizedBox());
    },
  );

  testWidgets(
    'a refused I am safe keeps the alarm, and it comes back to ask again',
    (tester) async {
      await open(tester);
      service.refuse = 'You still look to be at Chemistry Lab.';
      await tester.tap(find.byKey(const Key('alarm-safe')));
      await tester.pump();
      expect(
        find.text('You still look to be at Chemistry Lab.'),
        findsOneWidget,
      );
      expect(find.text('FIRE ALARM'), findsOneWidget);
      expect(tester.widget<PopScope>(find.byType(PopScope)).canPop, isFalse);

      // Nothing could confirm it: the alarm rings again and says why.
      service.status = 'recheck';
      await watcher.check();
      await tester.pump();
      expect(find.text('We could not confirm you are out.'), findsOneWidget);
      expect(tester.widget<PopScope>(find.byType(PopScope)).canPop, isFalse);

      // The presentation button.
      await tester.scrollUntilVisible(
        find.byKey(const Key('alarm-demo-assembly')),
        200,
      );
      await tester.tap(find.byKey(const Key('alarm-demo-assembly')));
      await tester.pump();
      expect(service.calls, ['safe-demo']);
      // The stop-sound button above makes the page longer: scroll back to the title.
      await tester.scrollUntilVisible(find.text('You are safe'), -200);
      expect(find.text('You are safe'), findsOneWidget);
    },
  );

  testWidgets(
    'I need help must be held for two seconds and can be taken back',
    (tester) async {
      await open(tester);

      // A tap does nothing.
      await tester.tap(find.byKey(const Key('alarm-help')));
      await tester.pump(const Duration(seconds: 3));
      expect(service.calls, isEmpty);

      // Holding starts a five-second countdown that can be cancelled.
      final gesture = await tester.startGesture(
        tester.getCenter(find.byKey(const Key('alarm-help'))),
      );
      await tester.pump(const Duration(milliseconds: 600));
      await tester.pump(const Duration(milliseconds: 2100));
      await gesture.up();
      await tester.pump();
      expect(find.text('Sending for help in'), findsOneWidget);
      await tester.tap(find.byKey(const Key('alarm-undo')));
      await tester.pump(const Duration(seconds: 6));
      expect(service.calls, isEmpty);
      expect(find.text('FIRE ALARM'), findsOneWidget);

      // Hold again and let the countdown run out: help is sent.
      final again = await tester.startGesture(
        tester.getCenter(find.byKey(const Key('alarm-help'))),
      );
      await tester.pump(const Duration(milliseconds: 600));
      await tester.pump(const Duration(milliseconds: 2100));
      await again.up();
      for (var i = 0; i < 6; i++) {
        await tester.pump(const Duration(seconds: 1));
      }
      expect(service.calls, ['help']);
      expect(find.text('Help is coming'), findsOneWidget);
      expect(find.text('Are you trapped?'), findsOneWidget);

      await tester.tap(find.text('Yes').last);
      await tester.pump();
      expect(service.calls.last, 'trapped=true');

      await tester.ensureVisible(find.byKey(const Key('alarm-mistake')));
      await tester.tap(find.byKey(const Key('alarm-mistake')));
      await tester.pump();
      expect(service.calls.last, 'cancel');
      expect(find.text('FIRE ALARM'), findsOneWidget);
    },
  );

  test('a moved assembly point says where to go instead', () {
    final alarm = EmergencyAlarm.fromJson(_alarm('waiting', moved: true));
    expect(alarm.musterPoint, 'Field behind Block C');
    expect(alarm.musterChanged, contains('Car park A cannot be used'));
    expect(EmergencyAlarm.fromJson(_alarm('waiting')).musterChanged, isNull);
  });

  test('steps carry their picture, and labels follow the language', () {
    final alarm = EmergencyAlarm.fromJson({
      ..._alarm('help'),
      'language': 'zh',
      'languages': {'en': 'English', 'ms': 'Bahasa Melayu', 'zh': '中文'},
      'labels': {'i_am_safe': '我安全了'},
      'steps': [
        {'icon': 'crawl', 'text': '趴下'},
      ],
    });
    expect(alarm.t('i_am_safe', 'I am safe'), '我安全了');
    expect(alarm.t('i_need_help', 'I need help'), 'I need help');
    expect(alarm.steps.single.asset, 'assets/safety/crawl.png');
    expect(alarm.languages.length, 3);
  });
}
