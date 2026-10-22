import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/time/operational_time.dart';
import '../../../core/widgets/status_badge.dart';
import '../models/shift_handover.dart';
import '../services/response_service.dart';

/// The latest handover sheet: what happened on the shift, what is still open, and notes for the next shift.
class ShiftHandoverScreen extends StatefulWidget {
  const ShiftHandoverScreen({super.key, this.service});

  final ResponseService? service;

  @override
  State<ShiftHandoverScreen> createState() => _ShiftHandoverScreenState();
}

class _ShiftHandoverScreenState extends State<ShiftHandoverScreen> {
  late final ResponseService _service;
  final _notes = TextEditingController();
  ShiftHandover? _handover;
  bool _loading = true;
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _service = widget.service ?? LaravelResponseService();
    _load();
  }

  @override
  void dispose() {
    _notes.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final handover = await _service.fetchLatestHandover();
      if (mounted) {
        setState(() {
          _handover = handover;
          _notes.text = handover?.notes ?? '';
          _error = null;
        });
      }
    } on ResponseException catch (error) {
      if (mounted) setState(() => _error = error.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _save() async {
    final handover = _handover;
    if (handover == null) return;
    setState(() => _saving = true);
    try {
      final saved = await _service.saveHandoverNotes(
        handover,
        _notes.text.trim(),
      );
      if (mounted) {
        setState(() => _handover = saved);
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Notes saved for the next shift.')),
        );
      }
    } on ResponseException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final handover = _handover;
    final text = Theme.of(context).textTheme;
    return Scaffold(
      appBar: AppBar(title: const Text('Shift handover')),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
          children: [
            if (_loading)
              const LinearProgressIndicator(minHeight: 2)
            else if (_error != null)
              Text(_error!, style: TextStyle(color: AppColors.danger))
            else if (handover == null)
              const Padding(
                padding: EdgeInsets.only(top: 40),
                child: Center(
                  child: Text(
                    'No handover yet. One is made when a rostered shift ends.',
                    textAlign: TextAlign.center,
                  ),
                ),
              )
            else ...[
              Row(
                children: [
                  Expanded(child: Text(handover.label, style: text.titleLarge)),
                  StatusBadge(
                    label: handover.complete ? 'Shift ended' : 'So far',
                    severity: handover.complete
                        ? StatusSeverity.success
                        : StatusSeverity.warning,
                  ),
                ],
              ),
              const SizedBox(height: 8),
              Text(_countsLine(handover)),
              ..._section(
                context,
                'Still open',
                handover.list('open'),
                (alert) =>
                    '${alert['type']} in ${alert['room']} (${alert['status']})${alert['practice'] == true ? ', practice' : ''}',
                empty: 'Nothing is open.',
              ),
              ..._section(
                context,
                'Sensors to check',
                handover.list('sensors'),
                (sensor) =>
                    '${sensor['code']}${sensor['room'] == null ? '' : ' in ${sensor['room']}'}: ${sensor['problem']}',
              ),
              ..._section(
                context,
                'Fire equipment to check',
                handover.list('equipment'),
                (item) =>
                    '${item['name']} in ${item['room']}: ${item['problem']}',
              ),
              ..._section(
                context,
                'Repairs still open',
                handover.list('repairs'),
                (ticket) =>
                    '${ticket['title']}${ticket['room'] == null ? '' : ' (${ticket['room']})'}, ${ticket['priority']}, ${ticket['status']}',
              ),
              if (handover.next != null) ...[
                const SizedBox(height: 20),
                Text('Next shift', style: text.titleMedium),
                const SizedBox(height: 4),
                Text(_nextLine(handover.next!)),
              ],
              const SizedBox(height: 24),
              Text('Notes for the next shift', style: text.titleMedium),
              const SizedBox(height: 8),
              TextField(
                key: const Key('handover-notes'),
                controller: _notes,
                minLines: 3,
                maxLines: 6,
                maxLength: 2000,
                decoration: const InputDecoration(
                  hintText: 'Anything the next shift should keep an eye on.',
                ),
              ),
              if (handover.notesBy != null)
                Text(
                  'Last saved by ${handover.notesBy}${handover.notesAt == null ? '' : ' at ${DateFormat('d MMM, HH:mm').format(handover.notesAt!)}'}',
                  style: TextStyle(color: AppColors.textMuted),
                ),
              const SizedBox(height: 12),
              FilledButton.icon(
                onPressed: _saving ? null : _save,
                icon: const Icon(Icons.save_outlined),
                label: Text(_saving ? 'Saving...' : 'Save notes'),
              ),
            ],
          ],
        ),
      ),
    );
  }

  static String _countsLine(ShiftHandover handover) {
    final counts = handover.counts;
    final alerts = counts['alerts'] as int? ?? 0;
    final real = counts['real'] as int? ?? alerts;
    final resolved = counts['resolved'] as int? ?? 0;
    final practice = alerts - real;
    return '$real alert${real == 1 ? '' : 's'} on this shift'
        '${practice > 0 ? ' (plus $practice practice)' : ''}, $resolved closed.';
  }

  static String _nextLine(Map<String, dynamic> next) {
    final clock = DateFormat('HH:mm');
    final staff = (next['staff'] as List<dynamic>? ?? const [])
        .map((person) => person is Map ? person['name'] : person)
        .whereType<String>()
        .toList();
    final start = next['start'] is String
        ? clock.format(OperationalTime.parse(next['start'] as String))
        : '';
    final end = next['end'] is String
        ? clock.format(OperationalTime.parse(next['end'] as String))
        : '';
    return '$start to $end: ${staff.isEmpty ? 'nobody rostered' : staff.join(', ')}';
  }

  static List<Widget> _section(
    BuildContext context,
    String title,
    List<Map<String, dynamic>> items,
    String Function(Map<String, dynamic>) line, {
    String? empty,
  }) {
    if (items.isEmpty && empty == null) return const [];
    return [
      const SizedBox(height: 20),
      Text(title, style: Theme.of(context).textTheme.titleMedium),
      const SizedBox(height: 4),
      if (items.isEmpty)
        Text(empty!, style: TextStyle(color: AppColors.textMuted))
      else
        for (final item in items)
          Padding(
            padding: const EdgeInsets.only(bottom: 4),
            child: Text('• ${line(item)}'),
          ),
    ];
  }
}
