import 'dart:async';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/auth/session_controller.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/ios_components.dart';
import '../../../core/widgets/status_badge.dart';
import '../models/alert_event.dart';
import '../services/alert_service.dart';
import 'alert_detail_screen.dart';

class AlertsListScreen extends StatefulWidget {
  const AlertsListScreen({super.key, this.alertService, this.openOnly});

  final AlertService? alertService;

  /// Show only alerts that are open now. Left out, a lecturer gets this and
  /// everyone else gets the full history.
  final bool? openOnly;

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
  bool _loaded = false;
  late final bool _openOnly;

  @override
  void initState() {
    super.initState();
    _items = const [];
    _openOnly = widget.openOnly ?? appSession.isLecturer;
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
      if (_openOnly) {
        final items = _alertService is OpenAlertService
            ? await (_alertService as OpenAlertService).fetchOpenAlerts()
            : await _alertService.fetchAlerts();
        if (mounted) {
          setState(() {
            _items = items.where((alert) => alert.isOpen).toList();
            _loaded = true;
            _loadError = null;
          });
        }
        return;
      }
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
              _openOnly ? 'Alerts' : 'Alert History',
              style: Theme.of(context).textTheme.headlineMedium,
            ),
            const SizedBox(height: 6),
            Text(
              _openOnly
                  ? 'Alerts that are open right now.'
                  : 'Review recent system events and notifications.',
              style: Theme.of(
                context,
              ).textTheme.bodyLarge?.copyWith(color: AppColors.textMuted),
            ),
            const SizedBox(height: 20),
            if (_loadError != null) ...[
              Text(_loadError!, style: TextStyle(color: AppColors.danger)),
              const SizedBox(height: 12),
            ],
            if (!_openOnly) ...[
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
            ],
            if (_openOnly && _alerts.isEmpty) ...[
              // Until the list has loaded, do not claim there is no alert.
              if (_loaded)
                const _EmptyAlerts(
                  title: 'No open alerts right now.',
                  detail:
                      'If you see fire or smoke, get out first and use the red button below.',
                )
              else if (_loadError == null)
                const Center(child: CircularProgressIndicator()),
            ] else if (_alerts.isEmpty)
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
            if (!_openOnly && _items.isNotEmpty) ...[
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
    // Early warnings are yellow whatever their level: the readings have not reached the alarm yet.
    final severity = switch (alert.severityLevel) {
      _ when alert.isEarlyWarning => StatusSeverity.warning,
      'Critical' || 'High' => StatusSeverity.danger,
      'Warning' || 'Medium' => StatusSeverity.warning,
      _ => StatusSeverity.neutral,
    };
    final accent = switch (severity) {
      StatusSeverity.danger => AppColors.danger,
      StatusSeverity.warning => AppColors.warning,
      _ => AppColors.secondary,
    };

    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 14, 12, 14),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              IosIconTile(
                icon: _iconFor(alert.alertType),
                color: accent,
                size: 40,
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: Text(
                            alert.alertType,
                            style: Theme.of(context).textTheme.titleMedium
                                ?.copyWith(
                                  color: AppColors.text,
                                  fontSize: 17,
                                  fontWeight: FontWeight.w600,
                                ),
                          ),
                        ),
                        Text(
                          DateFormat('d MMM, HH:mm').format(alert.triggeredAt),
                          style: Theme.of(context).textTheme.labelMedium
                              ?.copyWith(color: AppColors.textMuted),
                        ),
                      ],
                    ),
                    const SizedBox(height: 2),
                    Text(
                      '$nodeLocation - $nodeCode',
                      style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                        color: AppColors.textMuted,
                        fontSize: 14,
                      ),
                    ),
                    const SizedBox(height: 10),
                    Wrap(
                      spacing: 6,
                      runSpacing: 6,
                      children: [
                        StatusBadge(
                          label: alert.isEarlyWarning
                              ? 'Early warning'
                              : alert.severityLevel,
                          severity: severity,
                        ),
                        if (alert.isPractice)
                          const StatusBadge(label: 'Practice'),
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
                  ],
                ),
              ),
              Icon(Icons.chevron_right, color: AppColors.outline),
            ],
          ),
        ),
      ),
    );
  }

  IconData _iconFor(String type) {
    if (AlertEvent.earlyWarningTypes.contains(type)) return Icons.trending_up;
    if (type.toLowerCase().contains('smoke')) return Icons.cloud_outlined;
    if (type.toLowerCase().contains('temperature')) return Icons.thermostat;
    return Icons.warning_amber_rounded;
  }
}

class _EmptyAlerts extends StatelessWidget {
  const _EmptyAlerts({this.title = 'No alerts in this status.', this.detail});

  final String title;
  final String? detail;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 48),
      child: Column(
        children: [
          Icon(Icons.inbox_outlined, size: 40, color: AppColors.secondary),
          const SizedBox(height: 12),
          Text(
            title,
            style: Theme.of(context).textTheme.titleMedium,
          ),
          if (detail != null) ...[
            const SizedBox(height: 6),
            Text(
              detail!,
              textAlign: TextAlign.center,
              style: Theme.of(
                context,
              ).textTheme.bodyMedium?.copyWith(color: AppColors.textMuted),
            ),
          ],
        ],
      ),
    );
  }
}
