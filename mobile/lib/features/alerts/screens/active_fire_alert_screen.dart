import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/ios_components.dart';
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
          // A real alarm comes before an early warning, which has not reached the alarm level yet.
          final waiting = alerts.where((alert) => alert.alertStatus == 'New');
          _alert =
              waiting.where((alert) => !alert.isEarlyWarning).firstOrNull ??
              waiting.firstOrNull;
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
      backgroundColor: AppColors.dangerTint,
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 8, 20, 120),
          children: [
            Row(
              children: [
                IconButton(
                  tooltip: 'Back',
                  onPressed: () => context.pop(),
                  icon: Icon(Icons.arrow_back, color: AppColors.primary),
                ),
                Expanded(
                  child: Text(
                    alert.isEarlyWarning ? 'EARLY WARNING' : 'CRITICAL ALERT',
                    textAlign: TextAlign.center,
                    style: Theme.of(context).textTheme.titleLarge?.copyWith(
                      color: AppColors.danger,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                CircleAvatar(
                  backgroundColor: AppColors.surfaceContainer,
                  child: Icon(Icons.person_outline, color: AppColors.textMuted),
                ),
              ],
            ),
            const SizedBox(height: 40),
            const Center(child: _AlertHeroIcon()),
            const SizedBox(height: 24),
            Text(
              alert.alertType,
              textAlign: TextAlign.center,
              style: TextStyle(
                color: AppColors.text,
                fontSize: 34,
                fontWeight: FontWeight.w800,
                letterSpacing: -0.6,
                height: 1.1,
              ),
            ),
            const SizedBox(height: 8),
            Text(
              '${alert.nodeLocation ?? 'Unknown location'} - ${alert.nodeCode ?? 'Unknown node'}',
              textAlign: TextAlign.center,
              style: TextStyle(color: AppColors.textMuted, fontSize: 17),
            ),
            const SizedBox(height: 10),
            Center(
              child: StatusBadge(
                label: 'Active incident - ${severity.toLowerCase()}',
                severity: StatusSeverity.danger,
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
            IosGroupedCard(
              children: [
                IosRow(
                  icon: Icons.campaign_outlined,
                  iconColor: AppColors.primary,
                  title: 'Telegram Broadcast',
                  subtitle: deliveryLabel == 'Delivered'
                      ? 'Sent to duty personnel'
                      : 'No confirmed delivery yet',
                  trailing: StatusBadge(
                    label: deliveryLabel,
                    severity: deliverySeverity,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 32),
            SizedBox(
              height: 56,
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
                  foregroundColor: AppColors.primary,
                  backgroundColor: AppColors.surface,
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
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          IosIconTile(icon: icon, color: AppColors.danger, size: 34),
          const SizedBox(height: 14),
          Text(
            label,
            style: Theme.of(context).textTheme.bodyMedium?.copyWith(
              color: AppColors.textMuted,
              fontSize: 15,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            value,
            style: Theme.of(context).textTheme.headlineMedium?.copyWith(
              color: AppColors.text,
              fontSize: 28,
              fontWeight: FontWeight.w700,
              letterSpacing: -0.4,
            ),
          ),
        ],
      ),
    ),
  );
}

class _AlertHeroIcon extends StatelessWidget {
  const _AlertHeroIcon();

  @override
  Widget build(BuildContext context) => Container(
    width: 96,
    height: 96,
    decoration: BoxDecoration(
      color: AppColors.danger,
      borderRadius: BorderRadius.circular(28),
      boxShadow: [
        BoxShadow(
          color: AppColors.danger.withValues(alpha: 0.35),
          blurRadius: 32,
          offset: const Offset(0, 12),
        ),
      ],
    ),
    child: const Icon(
      Icons.local_fire_department_rounded,
      color: Colors.white,
      size: 56,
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
