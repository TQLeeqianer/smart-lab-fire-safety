import 'package:flutter/material.dart';

import 'app.dart';
import 'core/auth/session_controller.dart';
import 'core/network/api_config.dart';
import 'core/notifications/safety_notification_service.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await appSession.initialize();
  ApiConfig.enforceReleaseTransport();
  await safetyNotificationService.initialize();
  runApp(const SmartLabApp());
}
