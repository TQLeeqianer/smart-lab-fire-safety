import 'dart:async';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/status_badge.dart';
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
  String? _loadError;
  Timer? _refreshTimer;
  bool _isRefreshing = false;
  bool _hasMore = false;
  int _page = 1;
  int _total = 0;
  String? _cursor;

  @override
  void initState() {
    super.initState();
    _items = const [];
    _alertService = widget.alertService ?? LaravelAlertService();
    _loadAlerts();
    _refreshTimer = Timer.periodic(
      const Duration(seconds: 15),
      (_) => _loadAlerts(),
    );
  }

  List<AlertEvent> get _alerts => switch (_selectedFilter) {
    'All events' => _items,
    _ => _items.where((alert) => alert.alertStatus == _selectedFilter).toList(),
  };

  Future<void> _loadAlerts({bool append = false}) async {
    if (_isRefreshing) return;
    _isRefreshing = true;
    try {
      final requestedPage = append ? _page + 1 : 1;
      final result = _alertService is CursorPaginatedAlertService
          ? await (_alertService as CursorPaginatedAlertService)
                .fetchAlertCursor(cursor: append ? _cursor : null)
          : _alertService is PaginatedAlertService
          ? await (_alertService as PaginatedAlertService).fetchAlertPage(
              page: requestedPage,
            )
          : await _legacyAlertPage(requestedPage);
      if (mounted) {
        setState(() {
          _items = append ? [..._items, ...result.items] : result.items;
          _page = requestedPage;
          _total = _alertService is CursorPaginatedAlertService
              ? _items.length
              : result.total;
          _hasMore = result.hasMore;
          _cursor = result.nextCursor;
          _loadError = null;
        });
      }
    } on AlertException catch (error) {
      if (mounted) setState(() => _loadError = error.message);
    } finally {
      _isRefreshing = false;
    }
  }

  Future<AlertPage> _legacyAlertPage(int page) async {
    final items = await _alertService.fetchAlerts();
    final hasMore = items.length == 50;
    return AlertPage(
      items: items,
      total: hasMore ? (page * 50) + 1 : ((page - 1) * 50) + items.length,
      hasMore: hasMore,
    );
  }

  @override
  void dispose() {
    _refreshTimer?.cancel();
    super.dispose();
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
      body: RefreshIndicator(
        onRefresh: _loadAlerts,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 30, 20, 104),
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
            if (_loadError != null) ...[
              Text(
                _loadError!,
                style: const TextStyle(color: AppColors.danger),
              ),
              const SizedBox(height: 12),
            ],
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
            if (_items.isNotEmpty) ...[
              const SizedBox(height: 8),
              Center(child: Text('${_items.length} of $_total alerts')),
              if (_hasMore)
                TextButton.icon(
                  onPressed: () => _loadAlerts(append: true),
                  icon: const Icon(Icons.expand_more),
                  label: const Text('Load older alerts'),
                ),
            ],
          ],
        ),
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
    final nodeCode = alert.nodeCode ?? 'Unknown node';
    final nodeLocation = alert.nodeLocation ?? 'Unknown location';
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
          padding: const EdgeInsets.all(20),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 72,
                height: 72,
                decoration: BoxDecoration(
                  color: accent.withValues(alpha: 0.14),
                  shape: BoxShape.circle,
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
                    const SizedBox(height: 12),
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
