import 'dart:async';
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../network/api_config.dart';

@pragma('vm:entry-point')
Future<void> firebaseMessagingBackgroundHandler(RemoteMessage message) async {
  try {
    await Firebase.initializeApp();
  } catch (_) {
    // Native Firebase configuration is supplied per deployment environment.
  }
}

class SafetyNotificationService {
  SafetyNotificationService({
    Dio? dio,
    FlutterSecureStorage? storage,
    FlutterLocalNotificationsPlugin? localNotifications,
  }) : _dio = dio ?? ApiConfig.createClient(),
       _storage = storage ?? const FlutterSecureStorage(),
       _localNotifications =
           localNotifications ?? FlutterLocalNotificationsPlugin();

  static const AndroidNotificationChannel fireChannel =
      AndroidNotificationChannel(
        'fire_alerts',
        'Fire Safety Alerts',
        description: 'Critical fire and sensor emergency alerts.',
        importance: Importance.max,
        playSound: true,
        sound: RawResourceAndroidNotificationSound('fire_alarm'),
      );

  static const AndroidNotificationChannel alarmChannel =
      AndroidNotificationChannel(
        'fire_alarm_ringing',
        'Fire alarm (rings until answered)',
        description: 'Rings until you answer I am safe or I need help.',
        importance: Importance.max,
        playSound: true,
        sound: RawResourceAndroidNotificationSound('fire_alarm'),
        audioAttributesUsage: AudioAttributesUsage.alarm,
      );

  static const alarmNotificationId = 9001;
  static const sosNotificationId = 9002;

  final Dio _dio;
  final FlutterSecureStorage _storage;
  final FlutterLocalNotificationsPlugin _localNotifications;
  final StreamController<int> _openedAlerts = StreamController.broadcast();
  final StreamController<int> _openedDrills = StreamController.broadcast();
  bool _available = false;
  int? _pendingDrillId;

  Stream<int> get openedAlerts => _openedAlerts.stream;
  Stream<int> get openedDrills => _openedDrills.stream;
  int? get pendingDrillId => _pendingDrillId;
  bool get available => _available;

  void clearPendingDrill(int drillId) {
    if (_pendingDrillId == drillId) _pendingDrillId = null;
  }

  Future<void> initialize() async {
    if (kIsWeb ||
        !{
          TargetPlatform.android,
          TargetPlatform.iOS,
        }.contains(defaultTargetPlatform)) {
      return;
    }
    // Local alarms work without Firebase: the app's own watcher rings the phone during a fire.
    await _initializeLocal();
    try {
      await Firebase.initializeApp().timeout(const Duration(seconds: 3));
      FirebaseMessaging.onBackgroundMessage(firebaseMessagingBackgroundHandler);
      await FirebaseMessaging.instance.requestPermission(
        alert: true,
        announcement: false,
        badge: true,
        carPlay: false,
        criticalAlert: false,
        provisional: false,
        sound: true,
      );
      await FirebaseMessaging.instance
          .setForegroundNotificationPresentationOptions(
            alert: true,
            badge: true,
            sound: true,
          );
      FirebaseMessaging.onMessage.listen(_showForegroundAlert);
      FirebaseMessaging.onMessageOpenedApp.listen(_recordOpen);
      FirebaseMessaging.instance.onTokenRefresh.listen(_registerToken);
      final initialMessage = await FirebaseMessaging.instance
          .getInitialMessage();
      if (initialMessage != null) _recordOpen(initialMessage);
      _available = true;
      await registerCurrentDevice();
    } catch (_) {
      _available = false;
    }
  }

  bool _localReady = false;

  Future<void> _initializeLocal() async {
    try {
      await _localNotifications.initialize(
        settings: const InitializationSettings(
          android: AndroidInitializationSettings('@mipmap/ic_launcher'),
          iOS: DarwinInitializationSettings(
            requestAlertPermission: true,
            requestBadgePermission: false,
            requestSoundPermission: true,
          ),
        ),
        onDidReceiveNotificationResponse: (response) {
          _recordPayload(response.payload);
        },
      );
      final android = _localNotifications
          .resolvePlatformSpecificImplementation<
            AndroidFlutterLocalNotificationsPlugin
          >();
      await android?.createNotificationChannel(fireChannel);
      await android?.createNotificationChannel(alarmChannel);
      await android?.requestNotificationsPermission();
      await android?.requestFullScreenIntentPermission();
      _localReady = true;
    } catch (_) {
      _localReady = false;
    }
  }

  /// The fire alarm on this phone. On Android it opens full screen over the lock screen and keeps ringing
  /// (the "insistent" flag) until [cancelAlarm]; iPhones cannot loop a sound, so the watcher calls this again
  /// every 30 seconds while the person has not answered.
  Future<void> showAlarm({required String title, required String body}) async {
    if (!_localReady) return;
    await _localNotifications.show(
      id: alarmNotificationId,
      title: title,
      body: body,
      notificationDetails: NotificationDetails(
        android: AndroidNotificationDetails(
          alarmChannel.id,
          alarmChannel.name,
          channelDescription: alarmChannel.description,
          importance: Importance.max,
          priority: Priority.max,
          sound: const RawResourceAndroidNotificationSound('fire_alarm'),
          playSound: true,
          enableVibration: true,
          fullScreenIntent: true,
          category: AndroidNotificationCategory.alarm,
          audioAttributesUsage: AudioAttributesUsage.alarm,
          ongoing: true,
          autoCancel: false,
          // FLAG_INSISTENT: the sound repeats until the notification is cancelled.
          additionalFlags: Int32List.fromList(const [4]),
        ),
        iOS: const DarwinNotificationDetails(
          presentAlert: true,
          presentSound: true,
          sound: 'fire_alarm.aiff',
          interruptionLevel: InterruptionLevel.timeSensitive,
        ),
      ),
      payload: jsonEncode({'type': 'alarm'}),
    );
  }

  Future<void> cancelAlarm() async {
    if (!_localReady) return;
    await _localNotifications.cancel(id: alarmNotificationId);
  }

  /// A short message about someone else's call for help (not the looping alarm).
  Future<void> showSos({required String title, required String body}) async {
    if (!_localReady) return;
    await _localNotifications.show(
      id: sosNotificationId,
      title: title,
      body: body,
      notificationDetails: const NotificationDetails(
        android: AndroidNotificationDetails(
          'fire_alerts',
          'Fire Safety Alerts',
          channelDescription: 'Critical fire and sensor emergency alerts.',
          importance: Importance.max,
          priority: Priority.max,
          sound: RawResourceAndroidNotificationSound('fire_alarm'),
          playSound: true,
        ),
        iOS: DarwinNotificationDetails(
          presentAlert: true,
          presentSound: true,
          sound: 'fire_alarm.aiff',
          interruptionLevel: InterruptionLevel.timeSensitive,
        ),
      ),
      payload: jsonEncode({'type': 'sos'}),
    );
  }

  Future<void> registerCurrentDevice() async {
    if (!_available) return;
    final authToken = await _storage.read(key: 'auth_token');
    if (authToken == null || authToken.isEmpty) return;
    final deviceToken = await FirebaseMessaging.instance.getToken();
    if (deviceToken != null) await _registerToken(deviceToken);
  }

  Future<void> _registerToken(String deviceToken) async {
    final authToken = await _storage.read(key: 'auth_token');
    if (authToken == null || authToken.isEmpty) return;
    await _dio.post<void>(
      '/push-devices',
      data: {
        'platform': defaultTargetPlatform == TargetPlatform.iOS
            ? 'ios'
            : 'android',
        'device_token': deviceToken,
      },
      options: Options(headers: {'Authorization': 'Bearer $authToken'}),
    );
  }

  Future<void> _showForegroundAlert(RemoteMessage message) async {
    final notification = message.notification;
    final alertId = int.tryParse(message.data['alert_id'] ?? '');
    await _localNotifications.show(
      id: alertId ?? message.hashCode,
      title: notification?.title ?? 'FIRE SAFETY ALERT',
      body: notification?.body ?? 'Open SafeLab Monitor for incident details.',
      notificationDetails: const NotificationDetails(
        android: AndroidNotificationDetails(
          'fire_alerts',
          'Fire Safety Alerts',
          channelDescription: 'Critical fire and sensor emergency alerts.',
          importance: Importance.max,
          priority: Priority.max,
          sound: RawResourceAndroidNotificationSound('fire_alarm'),
          playSound: true,
        ),
        iOS: DarwinNotificationDetails(
          presentAlert: true,
          presentBadge: true,
          presentSound: true,
          sound: 'fire_alarm.aiff',
          interruptionLevel: InterruptionLevel.timeSensitive,
        ),
      ),
      payload: jsonEncode(message.data),
    );
  }

  void _recordOpen(RemoteMessage message) {
    recordOpenedData(message.data);
  }

  final StreamController<void> _openedAlarm = StreamController.broadcast();

  /// The person tapped the alarm or a call for help: open the alarm screen.
  Stream<void> get openedAlarm => _openedAlarm.stream;

  void recordOpenedData(Map<String, dynamic> data) {
    if (data['type'] == 'alarm' || data['type'] == 'sos') {
      _openedAlarm.add(null);
      return;
    }
    if (data['type'] == 'safety_drill') {
      final drillId = int.tryParse('${data['drill_id'] ?? ''}');
      if (drillId != null) {
        _pendingDrillId = drillId;
        _openedDrills.add(drillId);
      }
      return;
    }
    final alertId = int.tryParse('${data['alert_id'] ?? ''}');
    if (alertId != null) _openedAlerts.add(alertId);
  }

  void _recordPayload(String? payload) {
    if (payload == null || payload.isEmpty) return;
    try {
      final data = jsonDecode(payload) as Map<String, dynamic>;
      recordOpenedData(data);
    } on FormatException {
      final alertId = int.tryParse(payload);
      if (alertId != null) _openedAlerts.add(alertId);
    }
  }
}

final safetyNotificationService = SafetyNotificationService();
