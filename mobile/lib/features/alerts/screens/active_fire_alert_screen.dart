import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/status_badge.dart';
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
    final severity = alert.severityLevel.toUpperCase();
    final deliveryStatuses = alert.notificationStatuses
        .map((status) => status.toLowerCase())
        .toSet();
    final deliveryLabel = deliveryStatuses.contains('sent')
        ? 'Delivered'
        : deliveryStatuses.contains('failed')
        ? 'Failed'
        : 'Pending';
    final deliverySeverity = deliveryLabel == 'Delivered'
        ? StatusSeverity.success
        : deliveryLabel == 'Failed'
        ? StatusSeverity.danger
        : StatusSeverity.warning;

    return Scaffold(
      backgroundColor: const Color(0xFFFFEDEF),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 8, 20, 120),
          children: [
            Row(
              children: [
                IconButton(
                  tooltip: 'Back',
                  onPressed: () => context.pop(),
                  icon: const Icon(Icons.arrow_back, color: AppColors.primary),
                ),
                Expanded(
                  child: Text(
                    'CRITICAL ALERT',
                    textAlign: TextAlign.center,
                    style: Theme.of(context).textTheme.titleLarge?.copyWith(
                      color: AppColors.danger,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                const CircleAvatar(
                  backgroundColor: AppColors.surfaceContainer,
                  child: Icon(Icons.person_outline, color: AppColors.textMuted),
                ),
              ],
            ),
            const SizedBox(height: 56),
            const Center(
              child: CircleAvatar(
                radius: 64,
                backgroundColor: AppColors.dangerSoft,
                child: Icon(
                  Icons.local_fire_department_outlined,
                  color: AppColors.danger,
                  size: 64,
                ),
              ),
            ),
            const SizedBox(height: 28),
            Text(
              alert.alertType,
              textAlign: TextAlign.center,
              style: TextStyle(
                color: AppColors.danger,
                fontSize: 38,
                fontWeight: FontWeight.w800,
              ),
            ),
            const SizedBox(height: 8),
            Text(
              '${alert.nodeLocation ?? 'Unknown location'} - ${alert.nodeCode ?? 'Unknown node'}',
              textAlign: TextAlign.center,
              style: TextStyle(color: AppColors.textMuted, fontSize: 21),
            ),
            const SizedBox(height: 10),
            Center(
              child: Chip(
                label: Text('Active incident - ${severity.toLowerCase()}'),
              ),
            ),
            const SizedBox(height: 32),
            Row(
              children: [
                Expanded(
                  child: _EmergencyMetric(
                    icon: Icons.thermostat,
                    label: 'Temperature',
                    value: alert.triggerReading == null
                        ? '--'
                        : '${alert.triggerReading!.temperature.toStringAsFixed(1)} C',
                  ),
                ),
                const SizedBox(width: 14),
                Expanded(
                  child: _EmergencyMetric(
                    icon: Icons.air,
                    label: 'Smoke Level',
                    value: alert.triggerReading == null
                        ? '--'
                        : '${alert.triggerReading!.smokeLevel} ppm',
                  ),
                ),
              ],
            ),
            const SizedBox(height: 20),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(20),
                child: Row(
                  children: [
                    const CircleAvatar(
                      backgroundColor: AppColors.secondarySoft,
                      child: Icon(
                        Icons.campaign_outlined,
                        color: AppColors.primary,
                      ),
                    ),
                    const SizedBox(width: 14),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text(
                            'Telegram Broadcast',
                            style: TextStyle(
                              fontWeight: FontWeight.w700,
                              fontSize: 20,
                            ),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            deliveryLabel == 'Delivered'
                                ? 'Sent to duty personnel'
                                : 'No confirmed delivery yet',
                          ),
                        ],
                      ),
                    ),
                    StatusBadge(
                      label: deliveryLabel,
                      severity: deliverySeverity,
                    ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 32),
            SizedBox(
              height: 64,
              width: double.infinity,
              child: FilledButton.icon(
                style: FilledButton.styleFrom(
                  backgroundColor: AppColors.danger,
                  foregroundColor: Colors.white,
                ),
                onPressed: () => _openDetails(alert),
                icon: const Icon(Icons.verified_user_outlined),
                label: const Text('Acknowledge Alert'),
              ),
            ),
            const SizedBox(height: 12),
            SizedBox(
              height: 56,
              width: double.infinity,
              child: OutlinedButton.icon(
                style: OutlinedButton.styleFrom(
                  foregroundColor: AppColors.text,
                  side: const BorderSide(color: AppColors.outlineVariant),
                ),
                onPressed: () => _openDetails(alert),
                icon: const Icon(Icons.visibility_outlined),
                label: const Text('View Details'),
              ),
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

class _EmergencyMetric extends StatelessWidget {
  const _EmergencyMetric({
    required this.icon,
    required this.label,
    required this.value,
  });

  final IconData icon;
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, color: AppColors.danger),
          const SizedBox(height: 18),
          Text(label, style: Theme.of(context).textTheme.bodyLarge),
          const SizedBox(height: 8),
          Text(
            value,
            style: Theme.of(
              context,
            ).textTheme.headlineMedium?.copyWith(fontWeight: FontWeight.w700),
          ),
        ],
      ),
    ),
  );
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
