import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

void main() {
  test('mobile notification integration covers permissions and app states', () {
    final manifest = File(
      'android/app/src/main/AndroidManifest.xml',
    ).readAsStringSync();
    final source = File(
      'lib/core/notifications/safety_notification_service.dart',
    ).readAsStringSync();

    expect(manifest, contains('android.permission.POST_NOTIFICATIONS'));
    expect(source, contains('FirebaseMessaging.onBackgroundMessage'));
    expect(source, contains('FirebaseMessaging.onMessage.listen'));
    expect(source, contains('FirebaseMessaging.onMessageOpenedApp'));
    expect(source, contains('getInitialMessage'));
    expect(source, contains('AndroidNotificationChannel'));
    expect(source, contains("'fire_alerts'"));
    expect(source, contains('criticalAlert: false'));
    expect(source, contains("'/push-devices'"));
  });

  test('platform-specific fire alert sound assets exist', () {
    expect(
      File('android/app/src/main/res/raw/fire_alarm.wav').lengthSync(),
      greaterThan(1000),
    );
    expect(File('ios/Runner/fire_alarm.aiff').lengthSync(), greaterThan(1000));
  });
}
