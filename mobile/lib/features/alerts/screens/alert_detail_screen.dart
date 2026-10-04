import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/network/api_config.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/status_badge.dart';
import '../../assets/models/asset_item.dart';
import '../../dashboard/models/sensor_reading.dart';
import '../models/alert_event.dart';
import '../models/incident_replay.dart';
import '../services/alert_service.dart';

class AlertDetailScreen extends StatefulWidget {
  const AlertDetailScreen({super.key, required this.alert, this.alertService});

  final AlertEvent alert;
  final AlertService? alertService;

  @override
  State<AlertDetailScreen> createState() => _AlertDetailScreenState();
}

class _AlertDetailScreenState extends State<AlertDetailScreen> {
  final _remarksController = TextEditingController();
  late AlertEvent _alert;
  String? _savedRemarks;
  late final AlertService _alertService;
  bool _isAcknowledging = false;
  bool _isSavingRemarks = false;
  IncidentReplay? _replay;
  bool _isLoadingReplay = true;

  @override
  void initState() {
    super.initState();
    _savedRemarks = widget.alert.remarks;
    _alert = widget.alert;
    _alertService = widget.alertService ?? LaravelAlertService();
    _loadAlert();
    _loadReplay();
  }

  @override
  void dispose() {
    _remarksController.dispose();
    super.dispose();
  }

  Future<void> _loadAlert() async {
    try {
      final alert = await _alertService.fetchAlert(widget.alert.id);
      if (mounted) {
        setState(() {
          _alert = alert;
          _savedRemarks = alert.remarks;
        });
      }
    } on AlertException {
      // The list response remains visible if the detail API is unavailable.
    }
  }

  Future<void> _loadReplay() async {
    try {
      final replay = await _alertService.fetchReplay(widget.alert.id);
      if (mounted) setState(() => _replay = replay);
    } on AlertException {
      // Alert details remain usable when replay evidence is unavailable.
    } finally {
      if (mounted) setState(() => _isLoadingReplay = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final affectedAssets = _alert.affectedAssets;
    final canAcknowledge = _alert.alertStatus == 'New';

    return Scaffold(
      appBar: AppBar(title: const Text('Alert details')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
        children: [
          _AlertOverview(
            alert: _alert,
            nodeCode: _alert.nodeCode ?? 'Unknown node',
            location: _alert.nodeLocation ?? 'Unknown location',
          ),
          const SizedBox(height: 24),
          if (_alert.triggerReading != null) ...[
            Text(
              'Trigger Reading',
              style: Theme.of(context).textTheme.titleLarge,
            ),
            const SizedBox(height: 10),
            _TriggerReadingCard(reading: _alert.triggerReading!),
            const SizedBox(height: 24),
          ],
          Text(
            'Affected Assets',
            style: Theme.of(context).textTheme.titleLarge,
          ),
          const SizedBox(height: 10),
          if (affectedAssets.isEmpty)
            const Text('No assets are associated with this sensor node.')
          else
            ...affectedAssets.map((asset) => _AffectedAssetTile(asset: asset)),
          const SizedBox(height: 24),
          Text(
            'Incident remarks',
            style: Theme.of(context).textTheme.titleLarge,
          ),
          const SizedBox(height: 10),
          if (_savedRemarks != null) ...[
            _RemarksNote(remarks: _savedRemarks!),
            const SizedBox(height: 12),
          ],
          TextField(
            key: const Key('remarks-field'),
            controller: _remarksController,
            minLines: 3,
            maxLines: 5,
            decoration: const InputDecoration(
              labelText: 'Add incident remarks',
              alignLabelWithHint: true,
            ),
          ),
          const SizedBox(height: 16),
          SizedBox(
            height: 56,
            child: FilledButton.icon(
              onPressed: _isAcknowledging || _isSavingRemarks
                  ? null
                  : canAcknowledge
                  ? _acknowledge
                  : _alert.alertStatus == 'Acknowledged'
                  ? _saveRemarks
                  : null,
              icon: Icon(
                canAcknowledge
                    ? Icons.verified_user_outlined
                    : Icons.save_outlined,
              ),
              label: Text(
                _isAcknowledging
                    ? 'Acknowledging...'
                    : _isSavingRemarks
                    ? 'Saving remarks...'
                    : canAcknowledge
                    ? 'Acknowledge alert'
                    : _alert.alertStatus == 'Acknowledged'
                    ? 'Save incident remarks'
                    : _alert.alertStatus,
              ),
            ),
          ),
          const SizedBox(height: 24),
          Text(
            'Incident timeline',
            style: Theme.of(context).textTheme.titleLarge,
          ),
          const SizedBox(height: 10),
          if (_isLoadingReplay)
            const LinearProgressIndicator(minHeight: 2)
          else if (_replay == null)
            const Text(
              'Incident timeline is unavailable. Alert details remain current.',
            )
          else
            _IncidentTimeline(replay: _replay!),
        ],
      ),
    );
  }

  Future<void> _acknowledge() async {
    final remarks = _remarksController.text.trim().isEmpty
        ? 'Alert reviewed by duty personnel.'
        : _remarksController.text.trim();
    setState(() => _isAcknowledging = true);
    try {
      final alert = await _alertService.acknowledge(_alert, remarks);
      if (mounted) {
        setState(() {
          _savedRemarks = alert.remarks ?? remarks;
          _alert = alert;
        });
      }
    } on AlertException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
      }
    } finally {
      if (mounted) setState(() => _isAcknowledging = false);
    }
  }

  Future<void> _saveRemarks() async {
    final remarks = _remarksController.text.trim();
    if (remarks.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Enter incident remarks before saving.')),
      );
      return;
    }
    setState(() => _isSavingRemarks = true);
    try {
      final alert = await _alertService.updateRemarks(_alert, remarks);
      if (mounted) {
        setState(() {
          _savedRemarks = alert.remarks ?? remarks;
          _alert = alert;
        });
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Incident remarks saved.')),
        );
      }
    } on AlertException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
      }
    } finally {
      if (mounted) setState(() => _isSavingRemarks = false);
    }
  }
}

class _IncidentTimeline extends StatelessWidget {
  const _IncidentTimeline({required this.replay});

  final IncidentReplay replay;

  @override
  Widget build(BuildContext context) {
    final events = replay.events
        .where(
          (event) => const {
            'trigger',
            'notification',
            'acknowledgement',
            'resolution',
          }.contains(event.type),
        )
        .toList(growable: false);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Expanded(
              child: Text(
                'Alert ${replay.reference}',
                style: Theme.of(context).textTheme.titleMedium,
              ),
            ),
            StatusBadge(
              label: replay.source.toUpperCase(),
              severity: replay.source == 'simulation'
                  ? StatusSeverity.warning
                  : StatusSeverity.neutral,
            ),
          ],
        ),
        const SizedBox(height: 12),
        for (final event in events)
          _TimelineItem(
            icon: _eventIcon(event.type),
            title: _eventTitle(event),
            subtitle:
                '${DateFormat('d MMM yyyy, HH:mm:ss').format(event.occurredAt)}\n${_eventDetail(event)}',
          ),
        if (events.isEmpty)
          const Text('No retained lifecycle events are available.'),
        if (replay.missingEvidence.isNotEmpty) ...[
          const SizedBox(height: 4),
          for (final message in replay.missingEvidence)
            Padding(
              padding: const EdgeInsets.only(bottom: 6),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Icon(
                    Icons.info_outline,
                    size: 17,
                    color: AppColors.warning,
                  ),
                  const SizedBox(width: 8),
                  Expanded(child: Text(message)),
                ],
              ),
            ),
        ],
        const SizedBox(height: 8),
        OutlinedButton.icon(
          onPressed: () => _openDigitalTwin(replay),
          icon: const Icon(Icons.view_in_ar_outlined),
          label: const Text('View Digital Twin replay'),
        ),
      ],
    );
  }

  static IconData _eventIcon(String type) => switch (type) {
    'notification' => Icons.notifications_active_outlined,
    'acknowledgement' => Icons.verified_user_outlined,
    'resolution' => Icons.task_alt,
    _ => Icons.sensors,
  };

  static String _eventTitle(ReplayEvent event) => switch (event.type) {
    'trigger' => 'Triggered',
    'notification' =>
      '${event.channel ?? 'Notification'} ${event.deliveryStatus ?? 'status unavailable'}',
    'acknowledgement' =>
      'Acknowledged by ${event.actor ?? 'Former or unavailable user'}',
    'resolution' =>
      'Resolved by ${event.actor ?? 'Former or unavailable user'}',
    _ => event.label,
  };

  static String _eventDetail(ReplayEvent event) {
    if (event.remarks?.isNotEmpty == true) return event.remarks!;
    if (event.type == 'notification') return event.label;
    return event.state == 'critical'
        ? 'Retained incident evidence'
        : event.label;
  }

  static Future<void> _openDigitalTwin(IncidentReplay replay) async {
    final webBase = ApiConfig.baseUrl.replaceFirst(RegExp(r'/api/?$'), '');
    final uri = Uri.parse(
      '$webBase/admin/areas/${replay.areaId}/twin?presentation=1&replay=${replay.alertId}',
    );
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }
}

class _TriggerReadingCard extends StatelessWidget {
  const _TriggerReadingCard({required this.reading});

  final SensorReading reading;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(16),
      child: Text(
        'Temperature ${reading.temperature.toStringAsFixed(1)} C | '
        'Smoke ${reading.smokeLevel} ppm | '
        'Humidity ${reading.humidity.toStringAsFixed(1)}%',
      ),
    ),
  );
}

class _AlertOverview extends StatelessWidget {
  const _AlertOverview({
    required this.alert,
    required this.nodeCode,
    required this.location,
  });

  final AlertEvent alert;
  final String nodeCode;
  final String location;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Container(
        decoration: const BoxDecoration(
          border: Border(left: BorderSide(color: AppColors.danger, width: 4)),
        ),
        padding: const EdgeInsets.all(20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                const Icon(
                  Icons.warning_amber_rounded,
                  color: AppColors.danger,
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    alert.alertType,
                    style: Theme.of(context).textTheme.headlineSmall,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 8),
            Text(
              '$location - $nodeCode',
              style: Theme.of(context).textTheme.bodyLarge,
            ),
            const SizedBox(height: 16),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                StatusBadge(
                  label: alert.severityLevel,
                  severity: StatusSeverity.danger,
                ),
                StatusBadge(
                  label: alert.alertStatus,
                  severity: switch (alert.alertStatus) {
                    'Resolved' => StatusSeverity.success,
                    'False Alarm' => StatusSeverity.neutral,
                    'Acknowledged' => StatusSeverity.warning,
                    _ => StatusSeverity.danger,
                  },
                ),
              ],
            ),
            const SizedBox(height: 16),
            Text(
              'Triggered ${DateFormat('d MMM yyyy, HH:mm').format(alert.triggeredAt)}',
            ),
          ],
        ),
      ),
    );
  }
}

class _AffectedAssetTile extends StatelessWidget {
  const _AffectedAssetTile({required this.asset});

  final AssetItem asset;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Card(
        child: ListTile(
          leading: const Icon(Icons.inventory_2_outlined),
          title: Text(asset.assetName),
          subtitle: Text('${asset.assetType} - ${asset.location}'),
          trailing: StatusBadge(
            label: asset.assetStatus == 'High Risk' ? 'At risk' : 'Monitoring',
            severity: asset.assetStatus == 'High Risk'
                ? StatusSeverity.danger
                : StatusSeverity.neutral,
          ),
        ),
      ),
    );
  }
}

class _RemarksNote extends StatelessWidget {
  const _RemarksNote({required this.remarks});

  final String remarks;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: AppColors.secondarySoft,
        borderRadius: BorderRadius.circular(8),
      ),
      child: Text(remarks),
    );
  }
}

class _TimelineItem extends StatelessWidget {
  const _TimelineItem({
    required this.icon,
    required this.title,
    required this.subtitle,
  });

  final IconData icon;
  final String title;
  final String subtitle;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, color: AppColors.secondary),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title, style: Theme.of(context).textTheme.titleSmall),
                const SizedBox(height: 2),
                Text(subtitle, style: Theme.of(context).textTheme.bodySmall),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
