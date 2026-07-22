import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/status_badge.dart';
import '../../../mock/mock_data.dart';
import '../models/alert_event.dart';
import '../services/alert_service.dart';
import 'alert_detail_screen.dart';

class AlertsListScreen extends StatefulWidget {
  const AlertsListScreen({super.key, this.alertService});

  final AlertService? alertService;

  @override
  State<AlertsListScreen> createState() => _AlertsListScreenState();
}

class _AlertsListScreenState extends State<AlertsListScreen> {
  String _selectedFilter = 'All events';
  late List<AlertEvent> _items;
  late final AlertService _alertService;

  @override
  void initState() {
    super.initState();
    _items = List.of(mockAlerts);
    _alertService = widget.alertService ?? LaravelAlertService();
    _loadAlerts();
  }

  List<AlertEvent> get _alerts => switch (_selectedFilter) {
    'All events' => _items,
    _ => _items.where((alert) => alert.alertStatus == _selectedFilter).toList(),
  };

  Future<void> _loadAlerts() async {
    try {
      final alerts = await _alertService.fetchAlerts();
      if (mounted) setState(() => _items = alerts);
    } on AlertException {
      // Mock data remains visible while the API is unavailable.
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('SafeLab Monitor'),
        actions: [
          IconButton(
            tooltip: 'Active emergency',
            onPressed: () => context.push('/active-alert'),
            icon: const Icon(Icons.notification_important_outlined),
          ),
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 20, 16, 32),
        children: [
          Text(
            'Alert History',
            style: Theme.of(context).textTheme.headlineMedium,
          ),
          const SizedBox(height: 6),
          Text(
            'Review recent system events and notifications.',
            style: Theme.of(
              context,
            ).textTheme.bodyLarge?.copyWith(color: AppColors.textMuted),
          ),
          const SizedBox(height: 20),
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: Row(
              children: ['All events', 'New', 'Acknowledged', 'Resolved']
                  .map(
                    (filter) => Padding(
                      padding: const EdgeInsets.only(right: 8),
                      child: ChoiceChip(
                        label: Text(filter),
                        selected: _selectedFilter == filter,
                        onSelected: (_) =>
                            setState(() => _selectedFilter = filter),
                      ),
                    ),
                  )
                  .toList(),
            ),
          ),
          const SizedBox(height: 20),
          if (_alerts.isEmpty)
            const _EmptyAlerts()
          else
            ..._alerts.map(
              (alert) => Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: _AlertCard(
                  alert: alert,
                  onTap: () => Navigator.of(context).push(
                    MaterialPageRoute(
                      builder: (_) => AlertDetailScreen(
                        alert: alert,
                        alertService: _alertService,
                      ),
                    ),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class _AlertCard extends StatelessWidget {
  const _AlertCard({required this.alert, required this.onTap});

  final AlertEvent alert;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final matchingNodes = mockSensorNodes
        .where((item) => item.id == alert.nodeId)
        .toList();
    final fallbackNode = matchingNodes.isEmpty ? null : matchingNodes.first;
    final nodeCode = alert.nodeCode ?? fallbackNode?.nodeCode ?? 'Unknown node';
    final nodeLocation =
        alert.nodeLocation ?? fallbackNode?.location ?? 'Unknown location';
    final severity = switch (alert.severityLevel) {
      'Critical' || 'High' => StatusSeverity.danger,
      'Warning' || 'Medium' => StatusSeverity.warning,
      _ => StatusSeverity.neutral,
    };
    final accent = switch (severity) {
      StatusSeverity.danger => AppColors.danger,
      StatusSeverity.warning => const Color(0xFFA76600),
      _ => AppColors.secondary,
    };

    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Container(
          decoration: BoxDecoration(
            border: Border(left: BorderSide(color: accent, width: 4)),
          ),
          padding: const EdgeInsets.all(16),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 48,
                height: 48,
                decoration: BoxDecoration(
                  color: accent.withValues(alpha: 0.14),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Icon(_iconFor(alert.alertType), color: accent),
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: StatusBadge(
                            label: alert.severityLevel,
                            severity: severity,
                          ),
                        ),
                        Text(
                          DateFormat('d MMM, HH:mm').format(alert.triggeredAt),
                          style: Theme.of(context).textTheme.labelMedium,
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),
                    Text(
                      alert.alertType,
                      style: Theme.of(context).textTheme.titleLarge?.copyWith(
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      '$nodeLocation - $nodeCode',
                      style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                        color: AppColors.textMuted,
                      ),
                    ),
                    const SizedBox(height: 10),
                    StatusBadge(
                      label: alert.alertStatus,
                      severity: alert.isOpen
                          ? (alert.alertStatus == 'New'
                                ? StatusSeverity.danger
                                : StatusSeverity.warning)
                          : StatusSeverity.success,
                    ),
                  ],
                ),
              ),
              const Icon(Icons.chevron_right),
            ],
          ),
        ),
      ),
    );
  }

  IconData _iconFor(String type) {
    if (type.toLowerCase().contains('smoke')) return Icons.cloud_outlined;
    if (type.toLowerCase().contains('temperature')) return Icons.thermostat;
    return Icons.warning_amber_rounded;
  }
}

class _EmptyAlerts extends StatelessWidget {
  const _EmptyAlerts();

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 48),
      child: Column(
        children: [
          const Icon(
            Icons.inbox_outlined,
            size: 40,
            color: AppColors.secondary,
          ),
          const SizedBox(height: 12),
          Text(
            'No alerts in this status.',
            style: Theme.of(context).textTheme.titleMedium,
          ),
        ],
      ),
    );
  }
}
