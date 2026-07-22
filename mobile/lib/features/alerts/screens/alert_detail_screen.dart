import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/status_badge.dart';
import '../../assets/models/asset_item.dart';
import '../models/alert_event.dart';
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
  late bool _acknowledged;
  late AlertEvent _alert;
  String? _savedRemarks;
  late final AlertService _alertService;
  bool _isAcknowledging = false;

  @override
  void initState() {
    super.initState();
    _acknowledged = widget.alert.alertStatus == 'Acknowledged';
    _savedRemarks = widget.alert.remarks;
    _alert = widget.alert;
    _alertService = widget.alertService ?? LaravelAlertService();
    _loadAlert();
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
          _acknowledged = alert.alertStatus == 'Acknowledged';
          _savedRemarks = alert.remarks;
        });
      }
    } on AlertException {
      // The list response remains visible if the detail API is unavailable.
    }
  }

  @override
  Widget build(BuildContext context) {
    final affectedAssets = _alert.affectedAssets;

    return Scaffold(
      appBar: AppBar(title: const Text('Alert details')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
        children: [
          _AlertOverview(
            alert: _alert,
            nodeCode: _alert.nodeCode ?? 'Unknown node',
            location: _alert.nodeLocation ?? 'Unknown location',
            acknowledged: _acknowledged,
          ),
          const SizedBox(height: 24),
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
              onPressed: _acknowledged || _isAcknowledging
                  ? null
                  : _acknowledge,
              icon: const Icon(Icons.verified_user_outlined),
              label: Text(
                _acknowledged
                    ? 'Acknowledged'
                    : _isAcknowledging
                    ? 'Acknowledging...'
                    : 'Acknowledge alert',
              ),
            ),
          ),
          const SizedBox(height: 24),
          Text(
            'Incident timeline',
            style: Theme.of(context).textTheme.titleLarge,
          ),
          const SizedBox(height: 10),
          _TimelineItem(
            icon: Icons.sensors,
            title: 'Alert triggered',
            subtitle: DateFormat(
              'd MMM yyyy, HH:mm',
            ).format(_alert.triggeredAt),
          ),
          _TimelineItem(
            icon: Icons.notifications_active_outlined,
            title: 'Notification queued',
            subtitle: _alert.notificationStatuses.isEmpty
                ? 'No notification attempts recorded.'
                : 'Telegram status: ${_alert.notificationStatuses.join(', ')}',
          ),
          if (_acknowledged)
            const _TimelineItem(
              icon: Icons.verified_user,
              title: 'Acknowledged',
              subtitle: 'Duty personnel response recorded in this session.',
            ),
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
          _acknowledged = alert.alertStatus == 'Acknowledged';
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
}

class _AlertOverview extends StatelessWidget {
  const _AlertOverview({
    required this.alert,
    required this.nodeCode,
    required this.location,
    required this.acknowledged,
  });

  final AlertEvent alert;
  final String nodeCode;
  final String location;
  final bool acknowledged;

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
                  label: acknowledged ? 'Acknowledged' : alert.alertStatus,
                  severity: acknowledged
                      ? StatusSeverity.warning
                      : StatusSeverity.danger,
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
