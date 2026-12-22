import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/auth/session_controller.dart';
import 'package:mobile/core/notifications/safety_notification_service.dart';
import 'package:mobile/features/emergency/models/emergency_alarm.dart';
import 'package:mobile/features/emergency/screens/emergency_alarm_screen.dart';
import 'package:mobile/features/emergency/services/alarm_watcher.dart';
import 'package:mobile/features/emergency/services/emergency_service.dart';
import 'package:mobile/features/emergency/services/location_probe.dart';

class _Store implements SessionStore {
  @override
  Future<void> clear() async {}

  @override
  Future<String?> readToken() async => 'token';
}

/// A location read that never finishes, like a permission prompt nobody answers.
class _StuckProbe extends LocationProbe {
  const _StuckProbe();

  @override
  Future<Position> read(List<Beacon> beacons) => Completer<Position>().future;
}

class _Bell implements SafetyNotificationService {
  final events = <String>[];

  @override
  Future<void> showAlarm({required String title, required String body}) async =>
      events.add('ring');

  @override
  Future<void> cancelAlarm() async => events.add('stop');

  @override
  Future<void> showSos({required String title, required String body}) async {}

  @override
  dynamic noSuchMethod(Invocation invocation) => null;
}

Map<String, dynamic> _ringing(int rollCall) => {
  'active': true,
  'ringing': true,
  'practice': true,
  'situation': {
    'roll_call_id': rollCall,
    'type': 'Flame Detected',
    'room': 'Chemistry Lab',
    'muster_point': 'Car park A',
  },
  'my_status': 'waiting',
  'help_requests': [],
  'beacons': [],
  'questions': <String, dynamic>{},
  'tips': [],
};

class _Service implements EmergencyService {
  Map<String, dynamic> now = _ringing(1);

  @override
  Future<EmergencyAlarm> fetch([Position? where]) async =>
      EmergencyAlarm.fromJson(now);

  @override
  dynamic noSuchMethod(Invocation invocation) => null;
}

void main() {
  late SessionController session;
  late _Service service;
  late _Bell bell;

  setUp(() async {
    session = SessionController(_Store());
    await session.initialize();
    service = _Service();
    bell = _Bell();
  });

  AlarmWatcher watcher() => AlarmWatcher(
    session: session,
    service: service,
    notifications: bell,
    probe: const _StuckProbe(),
    interval: const Duration(hours: 1),
  );

  test(
    'an unanswered location prompt does not keep the alarm ringing after it ends',
    () async {
      final w = watcher();
      await w.check();
      expect(bell.events, ['ring']);

      // The drill ends while the location read is still waiting.
      service.now = {'active': false, 'ringing': false};
      await w.check();
      expect(w.alarm.active, isFalse);
      expect(bell.events, ['ring', 'stop']);
      w.dispose();
    },
  );

  test(
    'a ring left over from before the app was reopened stops once the server says it is over',
    () async {
      // A fresh app: it never rang, but the looping notification from before it was closed is still sounding.
      service.now = {'active': false, 'ringing': false};
      final w = watcher();
      await w.check();
      expect(bell.events, ['stop']);

      // Only once: later quiet checks do not touch the notification again.
      await w.check();
      expect(bell.events, ['stop']);
      w.dispose();
    },
  );

  test('silencing stops this alarm only; a new alarm rings again', () async {
    final w = watcher();
    await w.check();
    w.silence();
    expect(w.silenced, isTrue);
    expect(bell.events, ['ring', 'stop']);

    // The same alarm keeps polling: it stays quiet but still on screen.
    await w.check();
    expect(bell.events, ['ring', 'stop']);
    expect(w.alarm.ringing, isTrue);

    // It ends, then a new one starts: that one rings.
    service.now = {'active': false, 'ringing': false};
    await w.check();
    service.now = _ringing(2);
    await w.check();
    expect(bell.events.last, 'ring');
    expect(w.silenced, isFalse);
    w.dispose();
  });

  testWidgets('the alarm screen has a button that only stops the sound', (
    tester,
  ) async {
    final w = watcher();
    await w.check();
    await tester.pumpWidget(
      MaterialApp(home: EmergencyAlarmScreen(watcher: w)),
    );
    await tester.pump();

    await tester.tap(find.byKey(const Key('alarm-silence')));
    await tester.pump();
    expect(bell.events.last, 'stop');
    expect(find.byKey(const Key('alarm-silenced')), findsOneWidget);
    expect(find.byKey(const Key('alarm-safe')), findsOneWidget);
    w.dispose();
  });
}
