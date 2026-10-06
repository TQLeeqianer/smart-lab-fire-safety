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
    try {
      await Firebase.initializeApp().timeout(const Duration(seconds: 3));
      FirebaseMessaging.onBackgroundMessage(firebaseMessagingBackgroundHandler);
      await _localNotifications.initialize(
        settings: const InitializationSettings(
          android: AndroidInitializationSettings('@mipmap/ic_launcher'),
          iOS: IOSInitializationSettings(
            requestAlertPermission: false,
            requestBadgePermission: false,
            requestSoundPermission: false,
          ),
        ),
        onDidReceiveNotificationResponse: (response) {
          _recordPayload(response.payload);
        },
      );
      await _localNotifications
          .resolvePlatformSpecificImplementation<
            AndroidFlutterLocalNotificationsPlugin
          >()
          ?.createNotificationChannel(fireChannel);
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

  void recordOpenedData(Map<String, dynamic> data) {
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
