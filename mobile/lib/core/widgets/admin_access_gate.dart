import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

class AdminAccessGate extends StatefulWidget {
  const AdminAccessGate({
    super.key,
    required this.child,
    this.roleName,
    this.permissions,
    this.requiredPermission = 'sensor.manage',
  });

  final Widget child;
  final String? roleName;
  final Set<String>? permissions;
  final String requiredPermission;

  @override
  State<AdminAccessGate> createState() => _AdminAccessGateState();
}

class _AdminAccessGateState extends State<AdminAccessGate> {
  String? _roleName;
  Set<String>? _permissions;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _roleName = widget.roleName;
    _permissions = widget.permissions;
    _loading = _roleName == null || _permissions == null;
    if (_loading) {
      _loadAccess();
    }
  }

  Future<void> _loadAccess() async {
    const storage = FlutterSecureStorage();
    final role = await storage.read(key: 'auth_role_name');
    final encoded = await storage.read(key: 'auth_permissions');
    if (mounted) {
      setState(() {
        _roleName = role;
        _permissions = encoded == null
            ? <String>{}
            : (jsonDecode(encoded) as List<dynamic>).cast<String>().toSet();
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }
    if (_roleName == 'Super Administrator' ||
        (_permissions?.contains(widget.requiredPermission) ?? false)) {
      return widget.child;
    }
    return const Scaffold(
      body: Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.lock_outline, size: 40),
            SizedBox(height: 12),
            Text('Access restricted'),
            SizedBox(height: 4),
            Text('Your role profile does not grant this permission.'),
          ],
        ),
      ),
    );
  }
}
