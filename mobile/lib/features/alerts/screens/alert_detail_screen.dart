import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/network/api_config.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/ios_components.dart';
import '../../../core/widgets/status_badge.dart';
import '../../assets/models/asset_item.dart';
import '../../dashboard/models/sensor_reading.dart';
import '../models/alert_event.dart';
import '../models/incident_replay.dart';
import '../services/alert_service.dart';
import 'alert_briefing_cards.dart';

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
  bool _isClosing = false;
  bool _isCallingBrigade = false;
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
    final briefing = _alert.briefing;
    final canClose =
        _alert.alertStatus == 'Acknowledged' &&
        (briefing?.canClose ?? false) &&
        _alertService is ResolvableAlertService;
    final busy = _isAcknowledging || _isSavingRemarks || _isClosing;

    return Scaffold(
      appBar: AppBar(title: const Text('Alert details')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
        children: [
          _AlertOverview(
            alert: _alert,
            nodeCode: _alert.nodeCode ?? 'Unknown sensor',
            location:
                briefing?.room ?? _alert.nodeLocation ?? 'Unknown location',
          ),
          // As on the web page, what to do comes right after how far the response has got.
          if (briefing != null && briefing.steps.isNotEmpty) ...[
            const SizedBox(height: 20),
            ResponseProgress(steps: briefing.steps),
          ],
          if (briefing?.escalation != null && _alert.isOpen) ...[
            const SizedBox(height: 12),
            EscalationNote(escalation: briefing!.escalation!),
          ],
          const SizedBox(height: 24),
          Text('Notes', style: Theme.of(context).textTheme.titleLarge),
          const SizedBox(height: 10),
          if (_savedRemarks != null) ...[
            _RemarksNote(remarks: _savedRemarks!),
            const SizedBox(height: 12),
          ],
          if (_alert.isOpen) ...[
            TextField(
              key: const Key('remarks-field'),
              controller: _remarksController,
              minLines: 3,
              maxLines: 5,
              decoration: const InputDecoration(
                labelText: 'Add a note',
                alignLabelWithHint: true,
              ),
            ),
            const SizedBox(height: 16),
          ],
          SizedBox(
            height: 56,
            child: FilledButton.icon(
              onPressed: busy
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
                    ? 'Saving...'
                    : _isSavingRemarks
                    ? 'Saving...'
                    : canAcknowledge
                    ? "I'm responding"
                    : _alert.alertStatus == 'Acknowledged'
                    ? 'Save note'
                    : _alert.alertStatus,
              ),
            ),
          ),
          if (canClose) ...[
            const SizedBox(height: 12),
            SizedBox(
              height: 52,
              child: OutlinedButton.icon(
                key: const Key('close-alert'),
                onPressed: busy ? null : _close,
                icon: const Icon(Icons.task_alt),
                label: Text(_isClosing ? 'Closing...' : 'Close alert'),
              ),
            ),
          ],
          if (!_alert.isOpen && _alert.resolutionType != null) ...[
            const SizedBox(height: 12),
            BriefingNote(
              icon: Icons.task_alt,
              color: _alert.resolutionType == 'False Alarm'
                  ? AppColors.secondary
                  : AppColors.success,
              title: _alert.resolutionType == 'False Alarm'
                  ? 'Closed as a false alarm${_alert.resolvedBy == null ? '' : ' by ${_alert.resolvedBy}'}'
                  : 'Resolved${_alert.resolvedBy == null ? '' : ' by ${_alert.resolvedBy}'}',
              text:
                  _alert.resolutionRemarks ?? 'No closing remark was written.',
            ),
          ],
          if (briefing?.trend != null) ...[
            const SizedBox(height: 24),
            BriefingNote(
              icon: Icons.trending_up,
              color: AppColors.warning,
              text: briefing!.trend!,
            ),
          ],
          if (briefing?.confidence != null) ...[
            const SizedBox(height: 16),
            ConfidenceCard(confidence: briefing!.confidence!),
          ],
          if (briefing?.hotWork != null) ...[
            const SizedBox(height: 16),
            BriefingNote(
              icon: Icons.local_fire_department_outlined,
              color: AppColors.warning,
              title: 'Hot work in this room',
              text:
                  '${[briefing!.hotWork!.work, if (briefing.hotWork!.doneBy != null) 'by ${briefing.hotWork!.doneBy}', if (briefing.hotWork!.startsAt != null && briefing.hotWork!.endsAt != null) '${DateFormat('HH:mm').format(briefing.hotWork!.startsAt!)} to ${DateFormat('HH:mm').format(briefing.hotWork!.endsAt!)}'].join(', ')}. '
                  'Welding or cutting can set off heat and smoke alarms, but check the room before calling it a false alarm.',
            ),
          ],
          if (briefing != null && briefing.peopleInside.isNotEmpty) ...[
            const SizedBox(height: 16),
            PeopleInsideCard(people: briefing.peopleInside),
          ],
          if (briefing?.advice != null &&
              _alert.alertType != 'Sensor Offline') ...[
            const SizedBox(height: 16),
            FireAdviceCard(advice: briefing!.advice!),
          ],
          if (_alert.isOpen &&
              _alert.alertType != 'Sensor Offline' &&
              _alertService is AlertCallService) ...[
            const SizedBox(height: 16),
            _AiCallCard(
              calling: _isCallingBrigade,
              onTalk: _talkToAi,
              onCallBrigade: _callBrigade,
            ),
          ],
          const SizedBox(height: 24),
          if (_alert.triggerReading != null) ...[
            Text(
              'Reading that set it off',
              style: Theme.of(context).textTheme.titleLarge,
            ),
            const SizedBox(height: 10),
            _TriggerReadingCard(reading: _alert.triggerReading!),
            const SizedBox(height: 24),
          ],
          Text(
            'Equipment near the sensor',
            style: Theme.of(context).textTheme.titleLarge,
          ),
          const SizedBox(height: 10),
          if (affectedAssets.isEmpty)
            const Text('No equipment is recorded near this sensor.')
          else
            ...affectedAssets.map((asset) => _AffectedAssetTile(asset: asset)),
          const SizedBox(height: 24),
          Text(
            'What happened, step by step',
            style: Theme.of(context).textTheme.titleLarge,
          ),
          const SizedBox(height: 10),
          if (_isLoadingReplay)
            const LinearProgressIndicator(minHeight: 2)
          else if (_replay == null)
            const Text('The step-by-step history is not available right now.')
          else
            _IncidentTimeline(replay: _replay!),
        ],
      ),
    );
  }

  /// Asks how the alert ended and for a remark, then closes it.
  Future<void> _close() async {
    final choice = await showDialog<(String, String)>(
      context: context,
      builder: (_) => const CloseAlertDialog(),
    );
    if (choice == null || !mounted) return;
    setState(() => _isClosing = true);
    try {
      final closed = await (_alertService as ResolvableAlertService).resolve(
        _alert,
        resolutionType: choice.$1,
        remarks: choice.$2,
      );
      if (mounted) {
        setState(() => _alert = closed);
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              choice.$1 == 'False Alarm'
                  ? 'Alert closed as a false alarm.'
                  : 'Alert closed as resolved.',
            ),
          ),
        );
      }
      await _loadAlert();
    } on AlertException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
      }
    } finally {
      if (mounted) setState(() => _isClosing = false);
    }
  }

  /// Opens the voice call with SafeLab AI about this alert in the browser.
  Future<void> _talkToAi() async {
    try {
      final url = await (_alertService as AlertCallService).callLink(_alert.id);
      await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
    } on AlertException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
      }
    }
  }

  /// "Call Bomba": SafeLab AI rings the fire brigade contact and reports the fire.
  Future<void> _callBrigade() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Call the fire brigade?'),
        content: const Text(
          'SafeLab AI will call the fire brigade contact and report where the fire is, who may be inside and what is in the room.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Call'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    setState(() => _isCallingBrigade = true);
    try {
      final message = await (_alertService as AlertCallService).callBrigade(
        _alert.id,
      );
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(message)));
      }
    } on AlertException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
      }
    } finally {
      if (mounted) setState(() => _isCallingBrigade = false);
    }
  }

  Future<void> _acknowledge() async {
    final remarks = _remarksController.text.trim().isEmpty
        ? 'Responding from the phone.'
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
        const SnackBar(content: Text('Write a note before saving.')),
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
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(const SnackBar(content: Text('Note saved.')));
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

/// Talk to SafeLab AI by voice, or have it call the fire brigade.
class _AiCallCard extends StatelessWidget {
  const _AiCallCard({
    required this.calling,
    required this.onTalk,
    required this.onCallBrigade,
  });

  final bool calling;
  final VoidCallback onTalk;
  final VoidCallback onCallBrigade;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Icon(Icons.phone_in_talk_outlined, color: AppColors.primary),
                const SizedBox(width: 8),
                Text('AI call', style: Theme.of(context).textTheme.titleMedium),
              ],
            ),
            const SizedBox(height: 6),
            const Text(
              'Ask SafeLab AI about this alert by voice, or have it call the fire brigade and report the fire.',
            ),
            const SizedBox(height: 12),
            OutlinedButton.icon(
              key: const Key('talk-to-ai'),
              onPressed: onTalk,
              icon: const Icon(Icons.call_outlined),
              label: const Text('Talk to SafeLab AI'),
            ),
            const SizedBox(height: 8),
            FilledButton.icon(
              key: const Key('call-brigade'),
              style: FilledButton.styleFrom(backgroundColor: AppColors.danger),
              onPressed: calling ? null : onCallBrigade,
              icon: const Icon(Icons.local_fire_department_outlined),
              label: Text(calling ? 'Calling...' : 'Call Bomba (AI)'),
            ),
          ],
        ),
      ),
    );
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
        if (events.isEmpty) const Text('Nothing recorded yet.'),
        if (replay.missingEvidence.isNotEmpty) ...[
          const SizedBox(height: 4),
          for (final message in replay.missingEvidence)
            Padding(
              padding: const EdgeInsets.only(bottom: 6),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Icon(Icons.info_outline, size: 17, color: AppColors.warning),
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
          label: const Text('Replay on the room map'),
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
        padding: const EdgeInsets.all(18),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                IosIconTile(
                  icon: alert.isEarlyWarning
                      ? Icons.trending_up
                      : Icons.warning_amber_rounded,
                  color: alert.isEarlyWarning
                      ? AppColors.warning
                      : AppColors.danger,
                  size: 36,
                ),
                const SizedBox(width: 12),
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
                  label: alert.isEarlyWarning
                      ? 'Early warning'
                      : alert.severityLevel,
                  severity: alert.isEarlyWarning
                      ? StatusSeverity.warning
                      : StatusSeverity.danger,
                ),
                StatusBadge(
                  label: alert.resolutionType == 'False Alarm'
                      ? 'False Alarm'
                      : alert.alertStatus,
                  severity: switch (alert.alertStatus) {
                    _ when alert.resolutionType == 'False Alarm' =>
                      StatusSeverity.neutral,
                    'Resolved' => StatusSeverity.success,
                    'False Alarm' => StatusSeverity.neutral,
                    'Acknowledged' => StatusSeverity.warning,
                    _ => StatusSeverity.danger,
                  },
                ),
                if (alert.isPractice)
                  const StatusBadge(
                    label: 'Practice',
                    severity: StatusSeverity.neutral,
                  ),
              ],
            ),
            if (alert.isEarlyWarning) ...[
              const SizedBox(height: 12),
              Text(
                'The readings are rising fast but have not reached the alarm level yet. Check the room before it does.',
                style: TextStyle(color: AppColors.warning),
              ),
            ],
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
        color: AppColors.surfaceLow,
        borderRadius: BorderRadius.circular(12),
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
          IosIconTile(icon: icon, color: AppColors.secondary, size: 28),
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

/// Resolved or false alarm, and a remark saying how the alert ended. Returns null when cancelled.
class CloseAlertDialog extends StatefulWidget {
  const CloseAlertDialog({super.key});

  @override
  State<CloseAlertDialog> createState() => CloseAlertDialogState();
}

class CloseAlertDialogState extends State<CloseAlertDialog> {
  final _remarks = TextEditingController();
  String _type = 'Resolved';
  String? _error;

  @override
  void dispose() {
    _remarks.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('Close this alert'),
      content: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            SegmentedButton<String>(
              segments: const [
                ButtonSegment(value: 'Resolved', label: Text('Resolved')),
                ButtonSegment(value: 'False Alarm', label: Text('False alarm')),
              ],
              selected: {_type},
              onSelectionChanged: (value) =>
                  setState(() => _type = value.first),
            ),
            const SizedBox(height: 16),
            TextField(
              key: const Key('close-remarks-field'),
              controller: _remarks,
              minLines: 3,
              maxLines: 5,
              decoration: InputDecoration(
                labelText: 'How did it end?',
                hintText: _type == 'False Alarm'
                    ? 'For example: steam from the autoclave, nothing burning.'
                    : 'For example: small fire put out with the CO2 extinguisher.',
                alignLabelWithHint: true,
                errorText: _error,
              ),
            ),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('Cancel'),
        ),
        FilledButton(
          key: const Key('confirm-close'),
          onPressed: () {
            final remarks = _remarks.text.trim();
            if (remarks.length < 3) {
              setState(() => _error = 'Write what happened before closing.');
              return;
            }
            Navigator.of(context).pop((_type, remarks));
          },
          child: const Text('Close alert'),
        ),
      ],
    );
  }
}
