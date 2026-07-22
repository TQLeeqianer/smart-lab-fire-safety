import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_colors.dart';
import '../models/alert_event.dart';
import '../services/alert_service.dart';
import 'alert_detail_screen.dart';

class ActiveFireAlertScreen extends StatefulWidget {
  const ActiveFireAlertScreen({super.key, this.alertService});

  final AlertService? alertService;

  @override
  State<ActiveFireAlertScreen> createState() => _ActiveFireAlertScreenState();
}

class _ActiveFireAlertScreenState extends State<ActiveFireAlertScreen> {
  late final AlertService _alertService;
  AlertEvent? _alert;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _alertService = widget.alertService ?? LaravelAlertService();
    _loadAlert();
  }

  Future<void> _loadAlert() async {
    try {
      final alerts = await _alertService.fetchAlerts();
      if (mounted) {
        setState(() {
          _alert = alerts
              .where((alert) => alert.alertStatus == 'New')
              .firstOrNull;
          _loading = false;
        });
      }
    } on AlertException {
      if (mounted) {
        setState(() => _loading = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }
    if (_alert == null) {
      return const _NoActiveEmergency();
    }
    final alert = _alert!;

    return Scaffold(
      backgroundColor: AppColors.danger,
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(24),
          children: [
            Align(
              alignment: Alignment.centerRight,
              child: IconButton(
                tooltip: 'Close emergency alert',
                onPressed: () => context.pop(),
                icon: const Icon(Icons.close, color: Colors.white),
              ),
            ),
            const SizedBox(height: 16),
            const Icon(
              Icons.warning_amber_rounded,
              color: Colors.white,
              size: 76,
            ),
            const SizedBox(height: 28),
            const Text(
              'FIRE ALERT',
              textAlign: TextAlign.center,
              style: TextStyle(
                color: Colors.white,
                fontSize: 38,
                fontWeight: FontWeight.w800,
              ),
            ),
            const SizedBox(height: 8),
            const Text(
              'Evacuate Immediately',
              textAlign: TextAlign.center,
              style: TextStyle(
                color: Color(0xFFFFDAD6),
                fontSize: 24,
                fontWeight: FontWeight.w700,
              ),
            ),
            const SizedBox(height: 40),
            Container(
              padding: const EdgeInsets.all(24),
              decoration: BoxDecoration(
                color: Colors.white.withValues(alpha: 0.12),
                border: Border.all(color: Colors.white, width: 2),
                borderRadius: BorderRadius.circular(12),
              ),
              child: Column(
                children: [
                  const Icon(Icons.thermostat, color: Colors.white, size: 42),
                  const SizedBox(height: 14),
                  Text(
                    alert.alertType,
                    textAlign: TextAlign.center,
                    style: const TextStyle(
                      color: Colors.white,
                      fontSize: 22,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  const SizedBox(height: 8),
                  const Text(
                    'Emergency response is required.',
                    textAlign: TextAlign.center,
                    style: TextStyle(color: Color(0xFFFFDAD6), fontSize: 16),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 32),
            SizedBox(
              height: 64,
              width: double.infinity,
              child: FilledButton.icon(
                style: FilledButton.styleFrom(
                  backgroundColor: Colors.white,
                  foregroundColor: AppColors.danger,
                ),
                onPressed: () => _openDetails(alert),
                icon: const Icon(Icons.verified_user_outlined),
                label: const Text('ACKNOWLEDGE'),
              ),
            ),
            const SizedBox(height: 12),
            SizedBox(
              height: 56,
              width: double.infinity,
              child: OutlinedButton.icon(
                style: OutlinedButton.styleFrom(
                  foregroundColor: Colors.white,
                  side: const BorderSide(color: Colors.white, width: 2),
                ),
                onPressed: () => _openDetails(alert),
                icon: const Icon(Icons.visibility_outlined),
                label: const Text('VIEW DETAILS'),
              ),
            ),
            const SizedBox(height: 18),
            const Text(
              'System ID: FGP-0992',
              textAlign: TextAlign.center,
              style: TextStyle(color: Color(0xFFFFDAD6)),
            ),
          ],
        ),
      ),
    );
  }

  void _openDetails(AlertEvent alert) {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) =>
            AlertDetailScreen(alert: alert, alertService: _alertService),
      ),
    );
  }
}

class _NoActiveEmergency extends StatelessWidget {
  const _NoActiveEmergency();

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('SafeLab Monitor')),
    body: const Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.verified_user_outlined, size: 48),
          SizedBox(height: 12),
          Text('No active emergency'),
        ],
      ),
    ),
  );
}
