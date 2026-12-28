import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/widgets/control_deck.dart';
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
  bool _busy = false;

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

    final warning = alert.isEarlyWarning;
    final bg = warning ? DeckColors.watch : DeckColors.alarm;
    final fg = warning ? DeckColors.ink : Colors.white;
    final soft = fg.withValues(alpha: 0.8);
    final minutes = DateTime.now().difference(alert.triggeredAt).inMinutes;
    final type = alert.alertType;
    final word = type.contains('Flame')
        ? 'Fire.'
        : type.contains('Smoke')
        ? 'Smoke.'
        : type.contains('Temperature') || type.contains('Heat')
        ? 'Heat.'
        : type.contains('Offline')
        ? 'Offline.'
        : 'Alert.';

    return Scaffold(
      backgroundColor: bg,
      body: SafeArea(
        child: IconTheme.merge(
          data: IconThemeData(color: fg),
          child: ListView(
            padding: const EdgeInsets.fromLTRB(20, 4, 20, 32),
            children: [
              Row(
                children: [
                  IconButton(
                    tooltip: 'Back',
                    onPressed: () => context.pop(),
                    icon: Icon(Icons.arrow_back, color: fg),
                  ),
                  const SizedBox(width: 4),
                  Container(
                    width: 9,
                    height: 9,
                    decoration: BoxDecoration(
                      color: fg,
                      shape: BoxShape.circle,
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      '${warning ? 'EARLY WARNING' : 'CRITICAL ALERT'}'
                      '${minutes < 1
                          ? ' · just now'
                          : minutes < 120
                          ? ' · $minutes min ago'
                          : ''}',
                      style: TextStyle(
                        color: fg,
                        fontSize: 14,
                        fontWeight: FontWeight.w800,
                        letterSpacing: 0.4,
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 36),
              OneLineWord(
                child: Text(
                  word,
                  style: TextStyle(
                    color: fg,
                    fontSize: 96,
                    height: 0.9,
                    fontWeight: FontWeight.w800,
                    letterSpacing: -5.5,
                  ),
                ),
              ),
              const SizedBox(height: 18),
              Text(
                alert.alertType,
                style: TextStyle(
                  color: fg,
                  fontSize: 24,
                  fontWeight: FontWeight.w800,
                  letterSpacing: -0.4,
                ),
              ),
              const SizedBox(height: 4),
              Text(
                '${alert.nodeLocation ?? 'Unknown location'} - ${alert.nodeCode ?? 'Unknown sensor'}',
                style: TextStyle(color: soft, fontSize: 16),
              ),
              const SizedBox(height: 12),
              Align(
                alignment: Alignment.centerLeft,
                child: Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 11,
                    vertical: 6,
                  ),
                  decoration: BoxDecoration(
                    color: fg.withValues(alpha: 0.16),
                    borderRadius: BorderRadius.circular(99),
                  ),
                  child: Text(
                    'Open alert - ${severity.toLowerCase()}',
                    style: TextStyle(
                      color: fg,
                      fontSize: 12,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
              ),
              const SizedBox(height: 26),
              Row(
                children: [
                  Expanded(
                    child: _EmergencyMetric(
                      icon: Icons.thermostat,
                      label: 'Temperature',
                      value: alert.triggerReading == null
                          ? '--'
                          : '${alert.triggerReading!.temperature.toStringAsFixed(1)} C',
                      foreground: fg,
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: _EmergencyMetric(
                      icon: Icons.air,
                      label: 'Smoke Level',
                      value: alert.triggerReading == null
                          ? '--'
                          : '${alert.triggerReading!.smokeLevel} ppm',
                      foreground: fg,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              DeckTile(
                color: const Color(0x38000000),
                foreground: fg,
                radius: 14,
                child: Row(
                  children: [
                    const Icon(Icons.campaign_outlined, size: 22),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text(
                            'Telegram message',
                            style: TextStyle(
                              fontSize: 15,
                              fontWeight: FontWeight.w800,
                            ),
                          ),
                          Text(
                            deliveryLabel == 'Delivered'
                                ? 'Sent to the duty team'
                                : 'No confirmed delivery yet',
                            style: TextStyle(color: soft, fontSize: 13),
                          ),
                        ],
                      ),
                    ),
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 10,
                        vertical: 5,
                      ),
                      decoration: BoxDecoration(
                        color: fg,
                        borderRadius: BorderRadius.circular(99),
                      ),
                      child: Text(
                        deliveryLabel,
                        style: TextStyle(
                          color: bg,
                          fontSize: 12,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 28),
              SlideToConfirm(
                key: const Key('respond-to-alarm'),
                label: "Slide · I'm responding",
                enabled: !_busy,
                onConfirmed: () => _respond(alert),
                trackColor: fg.withValues(alpha: 0.18),
                knobColor: fg,
                iconColor: bg,
                textColor: fg,
              ),
              const SizedBox(height: 8),
              Center(
                child: TextButton.icon(
                  style: TextButton.styleFrom(foregroundColor: fg),
                  onPressed: () => _openDetails(alert),
                  icon: const Icon(Icons.visibility_outlined),
                  label: const Text('View Details'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  /// Tells the team this person is on it, then opens the full alert.
  Future<void> _respond(AlertEvent alert) async {
    setState(() => _busy = true);
    try {
      await _alertService.acknowledge(alert, 'Responding from the phone.');
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('The team can see you are responding.')),
      );
      _openDetails(alert);
    } on AlertException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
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
    required this.foreground,
  });

  final IconData icon;
  final String label;
  final String value;
  final Color foreground;

  @override
  Widget build(BuildContext context) => DeckTile(
    color: const Color(0x38000000),
    foreground: foreground,
    radius: 14,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Icon(icon, size: 22),
        const SizedBox(height: 18),
        Text(
          label,
          style: TextStyle(
            fontSize: 13,
            color: foreground.withValues(alpha: 0.8),
          ),
        ),
        Text(
          value,
          style: const TextStyle(
            fontSize: 24,
            fontWeight: FontWeight.w800,
            letterSpacing: -0.4,
          ),
        ),
      ],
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
          Text('No open alerts'),
        ],
      ),
    ),
  );
}
