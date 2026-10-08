import 'dart:async';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/status_badge.dart';
import '../../alerts/models/alert_event.dart';
import '../../alerts/services/alert_service.dart';
import '../models/command_station_state.dart';
import '../../roster/models/duty_roster.dart';
import '../../roster/services/duty_roster_service.dart';
import '../widgets/fire_command_station.dart';

class IncidentResponseWorkspaceScreen extends StatefulWidget {
  const IncidentResponseWorkspaceScreen({
    super.key,
    this.alertService,
    this.dutyRosterService,
  });

  final AlertService? alertService;
  final DutyRosterService? dutyRosterService;

  @override
  State<IncidentResponseWorkspaceScreen> createState() =>
      _IncidentResponseWorkspaceScreenState();
}

class _IncidentResponseWorkspaceScreenState
    extends State<IncidentResponseWorkspaceScreen> {
  late final AlertService _alertService;
  late final DutyRosterService _dutyRosterService;
  AlertEvent? _alert;
  List<DutyRoster> _rosters = const [];
  bool _isLoading = true;
  bool _isRefreshing = false;
  bool _hasError = false;
  String? _errorMessage;
  Timer? _refreshTimer;

  @override
  void initState() {
    super.initState();
    _alertService = widget.alertService ?? LaravelAlertService();
    _dutyRosterService = widget.dutyRosterService ?? LaravelDutyRosterService();
    _loadWorkspace();
    _refreshTimer = Timer.periodic(
      const Duration(seconds: 15),
      (_) => _loadWorkspace(showLoading: false),
    );
  }

  @override
  void dispose() {
    _refreshTimer?.cancel();
    super.dispose();
  }

  Future<void> _loadWorkspace({bool showLoading = true}) async {
    if (_isRefreshing) return;
    _isRefreshing = true;
    if (showLoading) {
      setState(() {
        _isLoading = true;
        _hasError = false;
        _errorMessage = null;
      });
    }

    try {
      final alerts = await _alertService.fetchAlerts();
      final openAlerts = alerts.where((alert) => alert.isOpen).toList();
      if (openAlerts.isEmpty) {
        if (mounted) {
          setState(() {
            _alert = null;
            _rosters = const [];
          });
        }
        return;
      }

      final currentAlert = openAlerts.first;
      final results = await Future.wait<Object>([
        _alertService.fetchAlert(currentAlert.id),
        _dutyRosterService.fetchRosters(),
      ]);
      if (mounted) {
        setState(() {
          _alert = results[0] as AlertEvent;
          _rosters = results[1] as List<DutyRoster>;
        });
      }
    } catch (error) {
      if (mounted && showLoading) {
        setState(() {
          _hasError = true;
          _errorMessage = _messageFor(error);
        });
      }
    } finally {
      if (mounted) setState(() => _isLoading = false);
      _isRefreshing = false;
    }
  }

  String _messageFor(Object error) => switch (error) {
    AlertException(:final message) => message,
    DutyRosterException(:final message) => message,
    _ => 'Unable to load incident workspace.',
  };

  void _showZoneSheet(CommandStationZone zone) {
    final alert = _alert;
    if (alert == null) return;
    final zoneState = CommandStationState.fromIncident(
      alert,
      _rosters,
    ).zone(zone);
    final destination = switch (zone) {
      CommandStationZone.sensor => '/dashboard',
      CommandStationZone.asset => '/assets',
      CommandStationZone.duty => '/roster',
      _ => '/alerts',
    };
    final actionLabel = switch (zone) {
      CommandStationZone.sensor => 'Open monitoring dashboard',
      CommandStationZone.asset => 'Open asset inventory',
      CommandStationZone.duty => 'Open duty roster',
      _ => 'Open alert details',
    };

    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (sheetContext) => Padding(
        padding: const EdgeInsets.fromLTRB(24, 8, 24, 28),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              zoneState.title,
              style: Theme.of(context).textTheme.titleLarge,
            ),
            const SizedBox(height: 8),
            StatusBadge(
              label: _statusLabel(zoneState.status),
              severity: _statusSeverity(zoneState.status),
            ),
            const SizedBox(height: 12),
            Text(zoneState.detail),
            const SizedBox(height: 20),
            FilledButton.icon(
              onPressed: () {
                Navigator.of(sheetContext).pop();
                context.go(destination);
              },
              icon: const Icon(Icons.open_in_new),
              label: Text(actionLabel),
            ),
          ],
        ),
      ),
    );
  }

  void _showTaskSheet(ResponseTask task) {
    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (sheetContext) => Padding(
        padding: const EdgeInsets.fromLTRB(24, 8, 24, 28),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(task.title, style: Theme.of(context).textTheme.titleLarge),
            const SizedBox(height: 8),
            StatusBadge(
              label: _statusLabel(task.status),
              severity: _statusSeverity(task.status),
            ),
            const SizedBox(height: 12),
            Text(task.detail),
          ],
        ),
      ),
    );
  }

  String _statusLabel(CommandStationStatus status) => switch (status) {
    CommandStationStatus.attention => 'Attention required',
    CommandStationStatus.processing => 'Processing',
    CommandStationStatus.completed => 'Completed',
    CommandStationStatus.waiting => 'Waiting',
  };

  StatusSeverity _statusSeverity(CommandStationStatus status) =>
      switch (status) {
        CommandStationStatus.attention => StatusSeverity.danger,
        CommandStationStatus.processing => StatusSeverity.warning,
        CommandStationStatus.completed => StatusSeverity.success,
        CommandStationStatus.waiting => StatusSeverity.neutral,
      };

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('SafeLab Monitor'),
        actions: [
          IconButton(
            tooltip: 'Refresh incident workspace',
            icon: const Icon(Icons.refresh),
            onPressed: _loadWorkspace,
          ),
        ],
      ),
      body: _isLoading
          ? const Center(child: CircularProgressIndicator())
          : _hasError
          ? _WorkspaceFailure(
              message: _errorMessage ?? 'Unable to load incident workspace.',
              onRetry: _loadWorkspace,
            )
          : _alert == null
          ? const _WorkspaceEmpty()
          : RefreshIndicator(
              onRefresh: _loadWorkspace,
              child: ListView(
                padding: const EdgeInsets.fromLTRB(16, 18, 16, 96),
                children: [
                  StatusBadge(
                    label: 'ACTIVE INCIDENT',
                    severity: StatusSeverity.danger,
                  ),
                  const SizedBox(height: 12),
                  Text(
                    _alert!.nodeLocation ?? 'Emergency Response Centre',
                    style: Theme.of(context).textTheme.headlineMedium,
                  ),
                  const SizedBox(height: 6),
                  Text(
                    'Live response status for ${_alert!.alertType} at ${_alert!.nodeLocation ?? 'the monitored area'}',
                    style: Theme.of(
                      context,
                    ).textTheme.bodyLarge?.copyWith(color: AppColors.textMuted),
                  ),
                  const SizedBox(height: 20),
                  FilledButton.icon(
                    onPressed: () => context.go('/alerts'),
                    icon: const Icon(Icons.campaign_outlined),
                    label: const Text('Open Incident Response'),
                  ),
                  const SizedBox(height: 24),
                  FireCommandStation(
                    state: CommandStationState.fromIncident(_alert!, _rosters),
                    onZoneSelected: _showZoneSheet,
                    onTaskSelected: _showTaskSheet,
                  ),
                ],
              ),
            ),
    );
  }
}

class _WorkspaceEmpty extends StatelessWidget {
  const _WorkspaceEmpty();

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(32),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(
            Icons.task_alt_outlined,
            size: 48,
            color: AppColors.success,
          ),
          const SizedBox(height: 16),
          Text(
            'No active incident',
            style: Theme.of(context).textTheme.titleLarge,
          ),
          const SizedBox(height: 6),
          const Text('Open alert coordination will appear here.'),
        ],
      ),
    ),
  );
}

class _WorkspaceFailure extends StatelessWidget {
  const _WorkspaceFailure({required this.message, required this.onRetry});

  final String message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(32),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(
            Icons.cloud_off_outlined,
            size: 48,
            color: AppColors.danger,
          ),
          const SizedBox(height: 16),
          Text(
            message,
            style: Theme.of(context).textTheme.titleLarge,
            textAlign: TextAlign.center,
          ),
          const SizedBox(height: 16),
          FilledButton.icon(
            onPressed: onRetry,
            icon: const Icon(Icons.refresh),
            label: const Text('Retry'),
          ),
        ],
      ),
    ),
  );
}
