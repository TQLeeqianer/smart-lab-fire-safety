import 'dart:async';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/status_badge.dart';
import '../models/safety_pages.dart';
import '../services/safety_pages_service.dart';

/// Who has reached the assembly point after leaving a building, and who is still missing. Same as the web Roll call page.
class RollCallScreen extends StatefulWidget {
  const RollCallScreen({super.key, this.service});

  final SafetyPagesService? service;

  @override
  State<RollCallScreen> createState() => _RollCallScreenState();
}

class _RollCallScreenState extends State<RollCallScreen> {
  late final SafetyPagesService _service;
  RollCallBoard? _board;
  String? _error;
  bool _busy = false;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _service = widget.service ?? LaravelSafetyPagesService();
    _load();
    // While a roll call runs the counts change by the second, as on the web page.
    _timer = Timer.periodic(const Duration(seconds: 5), (_) {
      if (_board?.anyRunning ?? false) _load();
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final board = await _service.fetchRollCalls();
      if (mounted) {
        setState(() {
          _board = board;
          _error = null;
        });
      }
    } on SafetyPagesException catch (error) {
      if (mounted && _board == null) setState(() => _error = error.message);
    }
  }

  Future<void> _run(Future<RollCallBoard> Function() action) async {
    setState(() => _busy = true);
    try {
      final board = await action();
      if (mounted) setState(() => _board = board);
    } on SafetyPagesException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _end(RunningRollCall call) async {
    final sure = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('End this roll call?'),
        content: const Text(
          'Only end it once everyone is accounted for. People can no longer check in afterwards.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: const Text('Not yet'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(context).pop(true),
            child: const Text('End roll call'),
          ),
        ],
      ),
    );
    if (sure == true) await _run(() => _service.endRollCall(call.id));
  }

  @override
  Widget build(BuildContext context) {
    final board = _board;
    return Scaffold(
      appBar: AppBar(title: const Text('Roll call')),
      body: board == null
          ? Center(
              child: _error == null
                  ? const CircularProgressIndicator()
                  : Padding(
                      padding: const EdgeInsets.all(24),
                      child: Text(_error!, textAlign: TextAlign.center),
                    ),
            )
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 108),
                children: [
                  Text(
                    'When people leave a building in a fire, they scan the QR code at the assembly point to say they are safe or need help. A fire alert starts the roll call by itself.',
                    style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                      color: AppColors.textMuted,
                    ),
                  ),
                  const SizedBox(height: 16),
                  if (board.buildings.isEmpty)
                    const Text('No buildings have been set up yet.'),
                  for (final building in board.buildings) ...[
                    _BuildingCard(
                      building: building,
                      canRun: board.canRun,
                      busy: _busy,
                      onStart: () =>
                          _run(() => _service.startRollCall(building.pointId!)),
                      onEnd: () => _end(building.running!),
                    ),
                    const SizedBox(height: 16),
                  ],
                ],
              ),
            ),
    );
  }
}

class _BuildingCard extends StatelessWidget {
  const _BuildingCard({
    required this.building,
    required this.canRun,
    required this.busy,
    required this.onStart,
    required this.onEnd,
  });

  final RollCallBuilding building;
  final bool canRun;
  final bool busy;
  final VoidCallback onStart;
  final VoidCallback onEnd;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final call = building.running;
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(14),
        border: call == null
            ? null
            : Border.all(color: AppColors.danger.withValues(alpha: 0.5)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(child: Text(building.name, style: text.titleMedium)),
              if (call != null)
                StatusBadge(
                  label: call.practice ? 'Practice running' : 'Running',
                  severity: call.practice
                      ? StatusSeverity.warning
                      : StatusSeverity.danger,
                ),
            ],
          ),
          const SizedBox(height: 2),
          Text(
            building.pointName == null
                ? 'No assembly point yet. An administrator sets it on the web.'
                : 'Assembly point: ${building.pointName}',
            style: text.bodyMedium?.copyWith(color: AppColors.textMuted),
          ),
          if (call != null) ...[
            const SizedBox(height: 4),
            Text(
              'Running since ${DateFormat('HH:mm').format(call.startedAt)}'
              '${call.startedBy == null ? '' : ', started by ${call.startedBy}'}',
              style: text.bodySmall,
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                _Count('Safe', call.safe.length, AppColors.success),
                _Count('Need help', call.help.length, AppColors.danger),
                _Count('Still in a lab', call.inside.length, AppColors.danger),
                _Count(
                  'Not checked in',
                  call.missing.length,
                  AppColors.warning,
                ),
              ],
            ),
            _People(
              title: 'Still signed in to a lab',
              color: AppColors.danger,
              people: call.inside,
              describe: (person) =>
                  '${person.room == null ? '' : 'In ${person.room}'}${person.at == null ? '' : ' since ${DateFormat('HH:mm').format(person.at!)}'}',
            ),
            _People(
              title: 'Need help',
              color: AppColors.danger,
              people: call.help,
              describe: (person) =>
                  person.room == null ? '' : 'Was in ${person.room}',
            ),
            _People(
              title: 'On duty, not checked in',
              color: AppColors.warning,
              people: call.missing,
              describe: (person) => person.phone ?? '',
            ),
            _People(
              title: 'Safe',
              color: AppColors.success,
              people: call.safe,
              empty: 'Nobody has checked in yet.',
              describe: (person) =>
                  '${person.room == null ? '' : 'Was in ${person.room} · '}${person.at == null ? '' : DateFormat('HH:mm').format(person.at!)}',
            ),
          ] else if (building.recent.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text('Last roll calls', style: text.titleSmall),
            for (final past in building.recent)
              Text(
                '${DateFormat('d MMM, HH:mm').format(past.startedAt)}: ${past.safe} safe'
                '${past.help == 0 ? '' : ', ${past.help} needed help'}'
                '${past.practice ? ' (practice)' : ''}',
                style: text.bodySmall,
              ),
          ],
          if (canRun && building.pointId != null) ...[
            const SizedBox(height: 12),
            SizedBox(
              width: double.infinity,
              child: call == null
                  ? FilledButton.icon(
                      key: Key('start-roll-call-${building.id}'),
                      onPressed: busy ? null : onStart,
                      icon: const Icon(Icons.how_to_reg_outlined),
                      label: const Text('Start roll call'),
                    )
                  : OutlinedButton(
                      key: Key('end-roll-call-${building.id}'),
                      onPressed: busy ? null : onEnd,
                      child: const Text('End roll call'),
                    ),
            ),
          ],
        ],
      ),
    );
  }
}

class _Count extends StatelessWidget {
  const _Count(this.label, this.value, this.color);

  final String label;
  final int value;
  final Color color;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Expanded(
      child: Column(
        children: [
          Text(
            '$value',
            style: text.headlineSmall?.copyWith(
              color: color,
              fontWeight: FontWeight.w700,
            ),
          ),
          Text(label, textAlign: TextAlign.center, style: text.bodySmall),
        ],
      ),
    );
  }
}

class _People extends StatelessWidget {
  const _People({
    required this.title,
    required this.color,
    required this.people,
    required this.describe,
    this.empty,
  });

  final String title;
  final Color color;
  final List<RollCallPerson> people;
  final String Function(RollCallPerson) describe;
  final String? empty;

  @override
  Widget build(BuildContext context) {
    if (people.isEmpty && empty == null) return const SizedBox.shrink();
    final text = Theme.of(context).textTheme;
    return Padding(
      padding: const EdgeInsets.only(top: 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(title, style: text.titleSmall?.copyWith(color: color)),
          if (people.isEmpty)
            Text(empty!, style: text.bodySmall)
          else
            for (final person in people)
              Padding(
                padding: const EdgeInsets.only(top: 2),
                child: Text.rich(
                  TextSpan(
                    children: [
                      TextSpan(
                        text: person.name,
                        style: const TextStyle(fontWeight: FontWeight.w600),
                      ),
                      if (describe(person).isNotEmpty)
                        TextSpan(
                          text: '  ${describe(person)}',
                          style: TextStyle(color: AppColors.textMuted),
                        ),
                    ],
                  ),
                ),
              ),
        ],
      ),
    );
  }
}
