import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

abstract class SessionStore {
  Future<String?> readToken();
  Future<void> clear();
}

class SecureSessionStore implements SessionStore {
  const SecureSessionStore([this.storage = const FlutterSecureStorage()]);

  final FlutterSecureStorage storage;

  @override
  Future<String?> readToken() => storage.read(key: 'auth_token');

  @override
  Future<void> clear() async {
    await storage.delete(key: 'auth_token');
    await storage.delete(key: 'auth_role_name');
    await storage.delete(key: 'auth_full_name');
    await storage.delete(key: 'auth_permissions');
  }
}

/// A lecturer: sees Home and alerts, but does not look after the lab's
/// sensors, equipment or reports. Their app keeps only what they use.
/// Not known yet (null) counts as no, so nothing is hidden by mistake.
bool isLecturerAccess(Set<String>? permissions) =>
    permissions != null &&
    permissions.contains('dashboard.view') &&
    permissions.contains('alert.view') &&
    !permissions.contains('sensor.manage') &&
    !permissions.contains('asset.manage') &&
    !permissions.contains('report.export');

class SessionController extends ChangeNotifier {
  SessionController(this._store);

  final SessionStore _store;
  bool _initialized = false;
  bool _isAuthenticated = false;

  Set<String>? _permissions;

  bool get initialized => _initialized;
  bool get isAuthenticated => _isAuthenticated;

  /// A student: may only answer the fire alarm, so the app opens on the alarm page instead of Home.
  bool get answersAlarmOnly =>
      _isAuthenticated &&
      _permissions != null &&
      _permissions!.contains('safety.respond') &&
      !_permissions!.contains('dashboard.view');

  Set<String>? get permissions => _permissions;

  bool get isLecturer => isLecturerAccess(_permissions);

  void setPermissions(Set<String>? permissions) {
    _permissions = permissions;
    notifyListeners();
  }

  Future<void> initialize() async {
    _isAuthenticated = (await _store.readToken())?.isNotEmpty ?? false;
    _initialized = true;
    notifyListeners();
  }

  void markAuthenticated() {
    _initialized = true;
    _isAuthenticated = true;
    notifyListeners();
  }

  Future<void> expire() async {
    await _store.clear();
    _permissions = null;
    _initialized = true;
    _isAuthenticated = false;
    notifyListeners();
  }
}

final appSession = SessionController(const SecureSessionStore());
