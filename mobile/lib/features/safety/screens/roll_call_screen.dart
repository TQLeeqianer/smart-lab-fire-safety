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

  Future<void> _move(RollCallBuilding building) async {
    final back = building.moved;
    final to = back ? building.mainPointName : building.backupPointName;
    final sure = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text('Send everyone to $to?'),
        content: const Text('Every phone is told at once.'),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: const Text('Cancel'),
          ),
          FilledButton(
            key: const Key('confirm-move'),
            onPressed: () => Navigator.of(context).pop(true),
            child: const Text('Send everyone'),
          ),
        ],
      ),
    );
    if (sure == true) {
      await _run(
        () => _service.moveAssemblyPoint(building.running!.id, back: back),
      );
    }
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
                      onTick: (call, student) => _run(
                        () => _service.tickPerson(
                          call.id,
                          student.userId,
                          seen: !student.seen,
                        ),
                      ),
                      onTickClass: (call, group) =>
                          _run(() => _service.tickClass(call.id, group.id)),
                      onStart: () =>
                          _run(() => _service.startRollCall(building.pointId!)),
                      onEnd: () => _end(building.running!),
                      onMove: () => _move(building),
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
    required this.onMove,
    this.onTick,
    this.onTickClass,
  });

  final RollCallBuilding building;
  final bool canRun;
  final bool busy;
  final VoidCallback onStart;
  final VoidCallback onEnd;
  final VoidCallback onMove;
  final void Function(RunningRollCall, ClassStudent)? onTick;
  final void Function(RunningRollCall, RollCallClass)? onTickClass;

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
          if (building.moved)
            Text(
              '${building.mainPointName} cannot be used. Every phone was told.',
              style: text.bodyMedium?.copyWith(
                color: AppColors.warning,
                fontWeight: FontWeight.w700,
              ),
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
                _Count('No answer', call.missing.length, AppColors.warning),
              ],
            ),
            if (call.mismatch.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(top: 12),
                child: Text(
                  'Said safe, but the phone still hears a lab: '
                  '${call.mismatch.map((person) => person.name).join(', ')}. Check by eye.',
                  style: text.bodyMedium?.copyWith(
                    color: AppColors.warning,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
            _LabCards(labs: building.labs, running: true),
            for (final group in [
              ...call.classes.where((group) => group.mine),
              ...call.classes.where((group) => !group.mine),
            ])
              _ClassList(
                group: group,
                canTick: canRun && !busy,
                onTick: (student) => onTick?.call(call, student),
                onTickClass: () => onTickClass?.call(call, group),
              ),
            _People(
              title: 'Need help',
              color: AppColors.danger,
              people: call.help,
              describe: (person) => [
                if (person.room != null) 'In ${person.room}',
                ...person.flags,
                if (person.phone != null) person.phone!,
              ].join(' · '),
            ),
            _People(
              title: 'On duty or in class, no answer',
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
          ] else ...[
            _LabCards(labs: building.labs, running: false),
            if (building.recent.isNotEmpty) ...[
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
          ],
          if (canRun && call != null && building.backupPointName != null) ...[
            const SizedBox(height: 12),
            SizedBox(
              width: double.infinity,
              child: OutlinedButton.icon(
                key: Key('move-assembly-${building.id}'),
                onPressed: busy ? null : onMove,
                icon: const Icon(Icons.signpost_outlined),
                label: Text(
                  building.moved
                      ? 'Use ${building.mainPointName} again'
                      : '${building.mainPointName} blocked? Use ${building.backupPointName}',
                  textAlign: TextAlign.center,
                ),
              ),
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

/// Each lab with people in it: a big number and their names side by side, so a class of 30 stays short. During a roll
/// call only the people to look for are listed and the safe ones fold away. Same as the web page.
class _LabCards extends StatelessWidget {
  const _LabCards({required this.labs, required this.running});

  final List<LabHeadcount> labs;
  final bool running;

  @override
  Widget build(BuildContext context) {
    if (labs.isEmpty) return const SizedBox.shrink();
    final text = Theme.of(context).textTheme;
    final used = labs.where((lab) => lab.people.isNotEmpty).toList()
      ..sort((a, b) => b.stillIn.compareTo(a.stillIn));
    final empty = labs.where((lab) => lab.people.isEmpty);
    return Padding(
      padding: const EdgeInsets.only(top: 16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            running ? 'Who was in each lab' : 'Who is in each lab now',
            style: text.titleMedium,
          ),
          for (final lab in used) _LabCard(lab: lab, running: running),
          const SizedBox(height: 8),
          Text(
            used.isEmpty
                ? 'All labs are empty. Names appear here when people scan the QR code at a lab door.'
                : empty.isEmpty
                ? ''
                : 'Empty: ${empty.map((lab) => lab.title).join(', ')}',
            style: text.bodyMedium?.copyWith(color: AppColors.textMuted),
          ),
        ],
      ),
    );
  }
}

class _LabCard extends StatelessWidget {
  const _LabCard({required this.lab, required this.running});

  final LabHeadcount lab;
  final bool running;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final help = lab.inState(const {'help'});
    final inside = lab.inState(const {'inside'});
    final out = lab.inState(const {'safe', 'left'});
    final total = lab.people.length;
    final color = !running
        ? null
        : lab.stillIn > 0
        ? AppColors.danger
        : AppColors.success;
    return Container(
      width: double.infinity,
      margin: const EdgeInsets.only(top: 10),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        border: Border.all(
          color: color ?? AppColors.glassEdge,
          width: color == null ? 1 : 2,
        ),
        borderRadius: BorderRadius.circular(14),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Text(
                '${running ? lab.stillIn : total}',
                style: text.displaySmall?.copyWith(
                  color: color,
                  fontWeight: FontWeight.w800,
                ),
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      lab.title,
                      style: text.titleMedium?.copyWith(
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    Text(
                      running
                          ? (lab.stillIn > 0
                                ? 'still to find, out of $total'
                                : 'still to find. Everyone is out ($total)')
                          : (total == 1 ? 'person inside' : 'people inside'),
                      style: text.bodyMedium?.copyWith(
                        color: AppColors.textMuted,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
          if (!running) _Names(lab.people),
          if (running && help.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text(
              'Needs help: ${help.length}',
              style: text.titleSmall?.copyWith(color: AppColors.danger),
            ),
            _Names(help),
          ],
          if (running && inside.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text(
              'Not out yet: ${inside.length}',
              style: text.titleSmall?.copyWith(color: AppColors.warning),
            ),
            _Names(inside),
          ],
          if (running && out.isNotEmpty)
            Theme(
              data: Theme.of(
                context,
              ).copyWith(dividerColor: Colors.transparent),
              child: ExpansionTile(
                key: PageStorageKey('lab-out-${lab.title}'),
                tilePadding: EdgeInsets.zero,
                childrenPadding: EdgeInsets.zero,
                title: Text(
                  'Out and safe: ${out.length}',
                  style: text.titleSmall?.copyWith(color: AppColors.success),
                ),
                children: [_Names(out)],
              ),
            ),
        ],
      ),
    );
  }
}

/// Two names to a row.
class _Names extends StatelessWidget {
  const _Names(this.people);

  final List<LabPerson> people;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, box) => Wrap(
      spacing: 12,
      children: [
        for (final person in people)
          SizedBox(
            width: (box.maxWidth - 12) / 2,
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: 5),
              child: Text(
                person.lecturer ? '${person.name} (lecturer)' : person.name,
                style: const TextStyle(
                  fontSize: 15,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ),
          ),
      ],
    ),
  );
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

/// A class in session: the lecturer ticks each student they see, or the whole class at once.
class _ClassList extends StatelessWidget {
  const _ClassList({
    required this.group,
    required this.canTick,
    required this.onTick,
    required this.onTickClass,
  });

  final RollCallClass group;
  final bool canTick;
  final ValueChanged<ClassStudent> onTick;
  final VoidCallback onTickClass;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Container(
      margin: const EdgeInsets.only(top: 12),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        border: Border.all(color: AppColors.glassEdge),
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(group.name, style: text.titleSmall),
                    Text(
                      '${group.seen}/${group.students.length} seen'
                      '${group.lecturer == null ? '' : ' · ${group.lecturer}'}',
                      style: text.bodySmall?.copyWith(
                        color: AppColors.textMuted,
                      ),
                    ),
                  ],
                ),
              ),
              if (canTick && group.seen < group.students.length)
                FilledButton.icon(
                  key: Key('tick-class-${group.id}'),
                  onPressed: onTickClass,
                  icon: const Icon(Icons.done_all),
                  label: const Text('Whole class here'),
                ),
            ],
          ),
          for (final student in group.students)
            ListTile(
              key: Key('student-${student.userId}'),
              dense: true,
              contentPadding: EdgeInsets.zero,
              leading: IconButton(
                tooltip: student.seen ? 'Untick' : 'Tick',
                onPressed: canTick ? () => onTick(student) : null,
                icon: Icon(
                  student.seen
                      ? Icons.check_circle
                      : Icons.radio_button_unchecked,
                  color: student.seen ? AppColors.success : null,
                ),
              ),
              title: Text(student.name),
              subtitle: student.scannedIn
                  ? null
                  : const Text('Did not scan in today'),
              trailing: Text(
                student.label,
                style: text.bodySmall?.copyWith(
                  color: switch (student.state) {
                    'help' || 'mismatch' => AppColors.danger,
                    'maybe_here' => AppColors.warning,
                    _ => AppColors.textMuted,
                  },
                  fontWeight: FontWeight.w600,
                ),
              ),
            ),
        ],
      ),
    );
  }
}
