import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

class AdminAccessGate extends StatefulWidget {
  const AdminAccessGate({super.key, required this.child, this.roleName});

  final Widget child;
  final String? roleName;

  @override
  State<AdminAccessGate> createState() => _AdminAccessGateState();
}

class _AdminAccessGateState extends State<AdminAccessGate> {
  String? _roleName;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _roleName = widget.roleName;
    _loading = _roleName == null;
    if (_loading) {
      _loadRole();
    }
  }

  Future<void> _loadRole() async {
    final role = await const FlutterSecureStorage().read(key: 'auth_role_name');
    if (mounted) {
      setState(() {
        _roleName = role;
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }
    if (_roleName == 'System Administrator') {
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
            Text('System Administrator access is required.'),
          ],
        ),
      ),
    );
  }
}
