import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/status_badge.dart';
import '../models/hot_work_permit.dart';
import '../services/response_service.dart';

/// Hot work going on now, being watched for fire, waiting for a sign-off, or booked for later today.
class HotWorkScreen extends StatefulWidget {
  const HotWorkScreen({super.key, this.service});

  final ResponseService? service;

  @override
  State<HotWorkScreen> createState() => _HotWorkScreenState();
}

class _HotWorkScreenState extends State<HotWorkScreen> {
  late final ResponseService _service;
  List<HotWorkPermit>? _permits;
  String? _error;
  int? _signingOff;

  @override
  void initState() {
    super.initState();
    _service = widget.service ?? LaravelResponseService();
    _load();
  }

  Future<void> _load() async {
    try {
      final permits = await _service.fetchHotWork();
      if (mounted) {
        setState(() {
          _permits = permits;
          _error = null;
        });
      }
    } on ResponseException catch (error) {
      if (mounted) setState(() => _error = error.message);
    }
  }

  Future<void> _signOff(HotWorkPermit permit) async {
    final sure = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Is the area safe?'),
        content: Text(
          'Check ${permit.room ?? 'the room'} once more for smoke, heat or smouldering before you sign off.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: const Text('Not yet'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(context).pop(true),
            child: const Text('Area is safe, sign off'),
          ),
        ],
      ),
    );
    if (sure != true || !mounted) return;
    setState(() => _signingOff = permit.id);
    try {
      await _service.signOffHotWork(permit);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Signed off. The permit is closed.')),
        );
      }
      await _load();
    } on ResponseException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
      }
    } finally {
      if (mounted) setState(() => _signingOff = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final permits = _permits;
    return Scaffold(
      appBar: AppBar(title: const Text('Hot work')),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
          children: [
            if (_error != null)
              Text(_error!, style: TextStyle(color: AppColors.danger))
            else if (permits == null)
              const LinearProgressIndicator(minHeight: 2)
            else if (permits.isEmpty)
              const Padding(
                padding: EdgeInsets.only(top: 40),
                child: Center(child: Text('No hot work going on or planned.')),
              )
            else
              for (final permit in permits)
                _PermitCard(
                  permit: permit,
                  busy: _signingOff == permit.id,
                  onSignOff: () => _signOff(permit),
                ),
            const SizedBox(height: 16),
            Text(
              'Permits are issued on the web, under Response > Hot work.',
              style: TextStyle(color: AppColors.textMuted),
            ),
          ],
        ),
      ),
    );
  }
}

class _PermitCard extends StatelessWidget {
  const _PermitCard({
    required this.permit,
    required this.busy,
    required this.onSignOff,
  });

  final HotWorkPermit permit;
  final bool busy;
  final VoidCallback onSignOff;

  @override
  Widget build(BuildContext context) {
    final clock = DateFormat('HH:mm');
    final (label, severity, line) = switch (permit.status) {
      'active' => (
        'Work going on',
        StatusSeverity.danger,
        'Until ${clock.format(permit.endsAt)}, then fire watch until ${clock.format(permit.watchEndsAt)}.',
      ),
      'fire watch' => (
        'Fire watch',
        StatusSeverity.warning,
        'Keep watching the area for fire until ${clock.format(permit.watchEndsAt)}.',
      ),
      'sign off' => (
        'Waiting for sign-off',
        StatusSeverity.warning,
        'The fire watch ended at ${clock.format(permit.watchEndsAt)}. Check the area and sign off.',
      ),
      _ => (
        'Starts later',
        StatusSeverity.neutral,
        '${clock.format(permit.startsAt)} to ${clock.format(permit.endsAt)}.',
      ),
    };
    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    permit.room ?? 'Unknown room',
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                ),
                StatusBadge(label: label, severity: severity),
              ],
            ),
            const SizedBox(height: 6),
            Text(
              [
                permit.work,
                if (permit.doneBy != null) 'by ${permit.doneBy}',
              ].join(', '),
            ),
            const SizedBox(height: 4),
            Text(line, style: TextStyle(color: AppColors.textMuted)),
            if (permit.waitingForSignOff) ...[
              const SizedBox(height: 12),
              FilledButton.icon(
                key: Key('sign-off-${permit.id}'),
                onPressed: busy ? null : onSignOff,
                icon: const Icon(Icons.verified_outlined),
                label: Text(busy ? 'Signing off...' : 'Area is safe, sign off'),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
