import 'package:flutter/material.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/status_badge.dart';
import '../../alerts/models/alert_event.dart';
import '../../alerts/services/alert_service.dart';
import '../../roster/models/duty_roster.dart';
import '../../roster/services/duty_roster_service.dart';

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
  bool _hasError = false;

  @override
  void initState() {
    super.initState();
    _alertService = widget.alertService ?? LaravelAlertService();
    _dutyRosterService = widget.dutyRosterService ?? LaravelDutyRosterService();
    _loadWorkspace();
  }

  Future<void> _loadWorkspace() async {
    setState(() {
      _isLoading = true;
      _hasError = false;
    });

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
    } catch (_) {
      if (mounted) setState(() => _hasError = true);
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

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
          ? _WorkspaceFailure(onRetry: _loadWorkspace)
          : _alert == null
          ? const _WorkspaceEmpty()
          : RefreshIndicator(
              onRefresh: _loadWorkspace,
              child: ListView(
                padding: const EdgeInsets.fromLTRB(16, 18, 16, 96),
                children: [
                  Text(
                    'Incident response workspace',
                    style: Theme.of(context).textTheme.headlineMedium,
                  ),
                  const SizedBox(height: 6),
                  Text(
                    'Live incident coordination based on the latest open alert.',
                    style: Theme.of(
                      context,
                    ).textTheme.bodyLarge?.copyWith(color: AppColors.textMuted),
                  ),
                  const SizedBox(height: 20),
                  _WorkflowGrid(alert: _alert!, rosters: _rosters),
                ],
              ),
            ),
    );
  }
}

class _WorkflowGrid extends StatelessWidget {
  const _WorkflowGrid({required this.alert, required this.rosters});

  final AlertEvent alert;
  final List<DutyRoster> rosters;

  @override
  Widget build(BuildContext context) {
    final matchingRoster = rosters.where(_isAssignedOnAlertDate).firstOrNull;
    final cards = [
      _WorkflowData(
        'Alert Coordinator',
        Icons.crisis_alert_outlined,
        alert.alertStatus == 'New' ? 'Attention required' : 'Processing',
        ['${alert.alertType} alert', '${alert.severityLevel} severity'],
      ),
      _WorkflowData('Sensor Analyst', Icons.sensors_outlined, 'Processing', [
        alert.nodeCode ?? 'Sensor node ${alert.nodeId}',
        alert.nodeLocation ?? 'Location not available',
      ]),
      _WorkflowData(
        'Asset Impact',
        Icons.inventory_2_outlined,
        alert.affectedAssets.isEmpty ? 'Waiting' : 'Completed',
        alert.affectedAssets.isEmpty
            ? const ['No affected assets returned']
            : [
                '${alert.affectedAssets.length} affected asset(s)',
                ...alert.affectedAssets.map((asset) => asset.assetName),
              ],
      ),
      _WorkflowData(
        'Duty Roster',
        Icons.badge_outlined,
        matchingRoster == null ? 'Attention required' : 'Completed',
        matchingRoster == null
            ? const ['No personnel assigned for this alert date']
            : [
                matchingRoster.fullName,
                '${matchingRoster.startTime} - ${matchingRoster.endTime}',
              ],
      ),
      _WorkflowData(
        'Notification',
        Icons.send_outlined,
        alert.notificationStatuses.isEmpty ? 'Waiting' : 'Completed',
        alert.notificationStatuses.isEmpty
            ? const ['No notification delivery record']
            : alert.notificationStatuses
                  .map((status) => 'Telegram: $status')
                  .toList(),
      ),
      _WorkflowData(
        'Incident Report',
        Icons.description_outlined,
        alert.remarks == null ? 'Waiting' : 'Completed',
        alert.remarks == null
            ? const ['Acknowledgement and remarks are pending']
            : ['Remarks recorded', alert.remarks!],
      ),
    ];

    return LayoutBuilder(
      builder: (context, constraints) {
        final columns = constraints.maxWidth < 600
            ? 1
            : constraints.maxWidth < 1000
            ? 2
            : 3;
        return GridView.builder(
          key: Key('workflow-grid-$columns'),
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          itemCount: cards.length,
          gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
            crossAxisCount: columns,
            crossAxisSpacing: 12,
            mainAxisSpacing: 12,
            mainAxisExtent: 188,
          ),
          itemBuilder: (context, index) => _WorkflowCard(data: cards[index]),
        );
      },
    );
  }

  bool _isAssignedOnAlertDate(DutyRoster roster) {
    final alertDate = DateUtils.dateOnly(alert.triggeredAt);
    return DateUtils.isSameDay(roster.shiftDate, alertDate);
  }
}

class _WorkflowCard extends StatelessWidget {
  const _WorkflowCard({required this.data});

  final _WorkflowData data;

  @override
  Widget build(BuildContext context) {
    return Card(
      key: ValueKey('workflow-card-${data.title}'),
      margin: EdgeInsets.zero,
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Icon(data.icon, color: AppColors.primary),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    data.title,
                    style: Theme.of(context).textTheme.titleMedium?.copyWith(
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 12),
            StatusBadge(
              label: data.status,
              severity: _statusSeverity(data.status),
            ),
            const SizedBox(height: 12),
            ...data.details.map(
              (detail) => Padding(
                padding: const EdgeInsets.only(bottom: 4),
                child: Text(
                  detail,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: Theme.of(
                    context,
                  ).textTheme.bodyMedium?.copyWith(color: AppColors.textMuted),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  StatusSeverity _statusSeverity(String status) => switch (status) {
    'Completed' => StatusSeverity.success,
    'Attention required' => StatusSeverity.danger,
    'Processing' => StatusSeverity.warning,
    _ => StatusSeverity.neutral,
  };
}

class _WorkflowData {
  const _WorkflowData(this.title, this.icon, this.status, this.details);

  final String title;
  final IconData icon;
  final String status;
  final List<String> details;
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
  const _WorkspaceFailure({required this.onRetry});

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
            'Unable to load incident workspace.',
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
