import 'dart:async';

import 'package:flutter/foundation.dart';

import '../../../core/auth/session_controller.dart';
import '../../../core/notifications/safety_notification_service.dart';
import '../models/emergency_alarm.dart';
import 'emergency_service.dart';
import 'location_probe.dart';

/// Checks every few seconds whether a fire alarm is running. While it is and this person has not answered,
/// the phone rings (Android: one looping alarm; iPhone: again every 30 s) and the alarm screen opens.
/// Calls for help from others show as notifications. Works without Firebase: the app polls the server.
class AlarmWatcher extends ChangeNotifier {
  AlarmWatcher({
    required SessionController session,
    EmergencyService? service,
    SafetyNotificationService? notifications,
    LocationProbe probe = const LocationProbe(),
    this.interval = const Duration(seconds: 5),
  }) : _session = session,
       _service = service ?? LaravelEmergencyService(),
       _notifications = notifications,
       _probe = probe {
    _session.addListener(_follow);
    _follow();
  }

  final SessionController _session;
  final EmergencyService _service;
  final SafetyNotificationService? _notifications;
  final LocationProbe _probe;
  final Duration interval;

  /// How often the phone's position is read during an alarm, and how often an iPhone rings again.
  static const positionEvery = Duration(seconds: 30);
  static const iosRingEvery = Duration(seconds: 30);

  EmergencyAlarm _alarm = EmergencyAlarm.none;
  Timer? _timer;
  bool _busy = false;
  bool _ringing = false;
  DateTime? _lastPosition;
  DateTime? _lastRing;
  Position? _position;
  final Set<int> _seenHelp = {};
  String? error;

  /// Called when the alarm starts ringing, to bring the alarm screen up.
  VoidCallback? onRing;

  EmergencyAlarm get alarm => _alarm;

  void _follow() {
    if (_session.isAuthenticated && _timer == null) {
      _timer = Timer.periodic(interval, (_) => check());
      check();
    } else if (!_session.isAuthenticated && _timer != null) {
      _timer?.cancel();
      _timer = null;
      _set(EmergencyAlarm.none);
    }
  }

  Future<void> check() async {
    if (_busy || !_session.isAuthenticated) return;
    _busy = true;
    try {
      final due =
          _alarm.active &&
          (_lastPosition == null ||
              DateTime.now().difference(_lastPosition!) >= positionEvery);
      if (due) {
        _lastPosition = DateTime.now();
        _position = await _probe.read(_alarm.beacons);
      }
      _set(await _service.fetch(due ? _position : null));
      error = null;
    } catch (_) {
      // Offline: keep the last state, so a ringing alarm keeps ringing.
    } finally {
      _busy = false;
    }
  }

  /// The server checks where the phone is: next to the lab it refuses, and the alarm stays.
  Future<void> markSafe() =>
      _act(() async => _service.markSafe(await _fresh()));

  /// Presentation only: the server accepts it in a practice drill or presentation mode.
  Future<void> markSafeAtAssemblyDemo() =>
      _act(() => _service.markSafe(null, true));

  Future<void> askForHelp() =>
      _act(() async => _service.askForHelp(await _where()));

  Future<void> cancelHelp() => _act(_service.cancelHelp);

  Future<void> answer(String question, bool yes) =>
      _act(() => _service.answer(question, yes));

  Future<void> setLanguage(String language) =>
      _act(() => _service.setLanguage(language));

  /// Always a new reading for "I am safe", so a position from inside the lab is not reused.
  Future<Position?> _fresh() async {
    _position = await _probe.read(_alarm.beacons);
    _lastPosition = DateTime.now();
    return _position;
  }

  Future<Position?> _where() async {
    if (_alarm.beacons.isEmpty && _position != null) return _position;
    _position = await _probe.read(_alarm.beacons);
    _lastPosition = DateTime.now();
    return _position;
  }

  Future<void> _act(Future<EmergencyAlarm> Function() action) async {
    try {
      _set(await action());
      error = null;
    } on EmergencyException catch (failure) {
      error = failure.message;
      notifyListeners();
      rethrow;
    }
  }

  void _set(EmergencyAlarm next) {
    _alarm = next;
    _ring(next);
    _announceHelp(next);
    notifyListeners();
  }

  void _ring(EmergencyAlarm next) {
    final notifications = _notifications;
    if (next.ringing) {
      final iosAgain =
          defaultTargetPlatform == TargetPlatform.iOS &&
          _lastRing != null &&
          DateTime.now().difference(_lastRing!) >= iosRingEvery;
      if (!_ringing || iosAgain) {
        _lastRing = DateTime.now();
        notifications?.showAlarm(
          title: next.practice
              ? 'FIRE DRILL: are you safe?'
              : 'FIRE ALARM: are you safe?',
          body: [
            next.type,
            if (next.room != null) 'in ${next.room}',
            if (next.musterPoint != null) '· go to ${next.musterPoint}',
          ].join(' '),
        );
      }
      if (!_ringing) {
        _ringing = true;
        onRing?.call();
      }
    } else if (_ringing) {
      _ringing = false;
      _lastRing = null;
      notifications?.cancelAlarm();
    }
  }

  void _announceHelp(EmergencyAlarm next) {
    if (!next.active) {
      _seenHelp.clear();
      return;
    }
    for (final help in next.helpRequests) {
      final id = help.id ?? help.where.hashCode;
      if (_seenHelp.add(id) && next.myStatus != 'help') {
        _notifications?.showSos(
          title: 'SOMEONE NEEDS HELP',
          body: [if (help.name != null) help.name!, help.where].join(' · '),
        );
      }
    }
  }

  @override
  void dispose() {
    _timer?.cancel();
    _session.removeListener(_follow);
    super.dispose();
  }
}

final alarmWatcher = AlarmWatcher(
  session: appSession,
  notifications: safetyNotificationService,
);
