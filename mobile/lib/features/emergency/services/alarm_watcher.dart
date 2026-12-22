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

  /// False until the first answer from the server. A looping alarm notification outlives the app: if the app
  /// was closed and opened again while it rang, this new copy has never rung, yet the sound is still going.
  bool _checkedLeftover = false;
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
          !_locating &&
          (_lastPosition == null ||
              DateTime.now().difference(_lastPosition!) >= positionEvery);
      if (due) {
        _lastPosition = DateTime.now();
        // Never wait for the position here: reading it can open a permission prompt that nobody answers, and
        // the check must keep running so the alarm stops the moment the server ends it.
        unawaited(_locate());
      }
      final send = _unsentPosition;
      _unsentPosition = null;
      _set(await _service.fetch(send));
      error = null;
    } catch (_) {
      // Offline: keep the last state, so a ringing alarm keeps ringing.
    } finally {
      _busy = false;
    }
  }

  bool _locating = false;
  Position? _unsentPosition;

  Future<void> _locate() async {
    _locating = true;
    try {
      _position = await _probe.read(_alarm.beacons);
      _unsentPosition = _position;
    } catch (_) {
      // No position this time; the alarm itself does not depend on it.
    } finally {
      _locating = false;
    }
  }

  /// Which alarm was silenced: the sound stops for this alarm only, and a new alarm rings again.
  String? _silencedKey;

  bool get silenced => _alarm.ringing && _silencedKey == _key(_alarm);

  String _key(EmergencyAlarm alarm) =>
      '${alarm.rollCallId ?? 0}-${alarm.type}-${alarm.room}-${alarm.practice}';

  /// Stops the ringing on this phone without answering: the alarm screen stays until "I am safe" or the end.
  void silence() {
    if (!_alarm.ringing) return;
    _silencedKey = _key(_alarm);
    _notifications?.cancelAlarm();
    notifyListeners();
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
    if (next.ringing && _silencedKey == _key(next)) {
      // Silenced by this person: keep quiet, but stay "ringing" so the alarm screen stays up.
      _ringing = true;
      _checkedLeftover = true;
      return;
    }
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
    } else if (_ringing || !_checkedLeftover) {
      // Also on the first answer after the app starts, to stop a ring left over from before it was reopened.
      _ringing = false;
      _lastRing = null;
      notifications?.cancelAlarm();
    }
    _checkedLeftover = true;
    if (!next.active) _silencedKey = null;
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
