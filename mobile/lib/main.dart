import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import 'app.dart';
import 'core/auth/session_controller.dart';
import 'core/network/api_config.dart';
import 'core/notifications/safety_notification_service.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await appSession.initialize();
  final permissions = await const FlutterSecureStorage().read(
    key: 'auth_permissions',
  );
  if (permissions != null) {
    appSession.setPermissions(
      (jsonDecode(permissions) as List<dynamic>).cast<String>().toSet(),
    );
  }
  ApiConfig.enforceReleaseTransport();
  await safetyNotificationService.initialize();
  runApp(const SmartLabApp());
}
