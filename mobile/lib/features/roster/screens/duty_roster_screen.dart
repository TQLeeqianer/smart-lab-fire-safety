import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/status_badge.dart';
import '../../../mock/mock_data.dart';
import '../../auth/models/app_user.dart';
import '../models/duty_roster.dart';
import '../services/duty_roster_service.dart';

class DutyRosterScreen extends StatefulWidget {
  const DutyRosterScreen({super.key, this.rosterService});

  final DutyRosterService? rosterService;

  @override
  State<DutyRosterScreen> createState() => _DutyRosterScreenState();
}

class _DutyRosterScreenState extends State<DutyRosterScreen> {
  late List<DutyRoster> _rosters;
  late final DutyRosterService _rosterService;

  @override
  void initState() {
    super.initState();
    _rosters = List.of(mockDutyRosters);
    _rosterService = widget.rosterService ?? LaravelDutyRosterService();
    _loadRosters();
  }

  Future<void> _loadRosters() async {
    try {
      final rosters = await _rosterService.fetchRosters();
      if (mounted) setState(() => _rosters = rosters);
    } on DutyRosterException {
      // Mock data remains visible while the API is unavailable.
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('SafeLab Monitor'),
        actions: [
          IconButton(
            tooltip: 'Assign shift',
            icon: const Icon(Icons.add_circle_outline),
            onPressed: _openForm,
          ),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        tooltip: 'Assign shift',
        onPressed: _openForm,
        icon: const Icon(Icons.add),
        label: const Text('Assign shift'),
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 18, 16, 96),
        children: [
          Text(
            'Duty Roster',
            style: Theme.of(context).textTheme.headlineMedium,
          ),
          const SizedBox(height: 6),
          Text(
            'Upcoming shifts and assigned emergency personnel.',
            style: Theme.of(
              context,
            ).textTheme.bodyLarge?.copyWith(color: AppColors.textMuted),
          ),
          const SizedBox(height: 20),
          ..._rosters.map(
            (roster) => Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: _RosterCard(roster: roster),
            ),
          ),
        ],
      ),
    );
  }

  void _openForm() {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => ShiftFormScreen(
          rosterService: _rosterService,
          onSave: (roster) => setState(() => _rosters.add(roster)),
        ),
      ),
    );
  }
}

class _RosterCard extends StatelessWidget {
  const _RosterCard({required this.roster});
  final DutyRoster roster;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(Icons.schedule, color: AppColors.primary),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  DateFormat('EEE, d MMM yyyy').format(roster.shiftDate),
                  style: Theme.of(
                    context,
                  ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700),
                ),
              ),
              StatusBadge(
                label: roster.rosterStatus,
                severity: roster.rosterStatus == 'Active'
                    ? StatusSeverity.success
                    : StatusSeverity.warning,
              ),
            ],
          ),
          const SizedBox(height: 16),
          Text(
            '${roster.startTime} - ${roster.endTime}',
            style: Theme.of(context).textTheme.headlineSmall,
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              const Icon(Icons.person_outline, size: 20),
              const SizedBox(width: 8),
              Text(roster.fullName),
            ],
          ),
        ],
      ),
    ),
  );
}

class ShiftFormScreen extends StatefulWidget {
  const ShiftFormScreen({
    super.key,
    required this.onSave,
    required this.rosterService,
  });

  final ValueChanged<DutyRoster> onSave;
  final DutyRosterService rosterService;

  @override
  State<ShiftFormScreen> createState() => _ShiftFormScreenState();
}

class _ShiftFormScreenState extends State<ShiftFormScreen> {
  final _formKey = GlobalKey<FormState>();
  final _dateController = TextEditingController(text: '2026-07-22');
  final _startController = TextEditingController(text: '08:00');
  final _endController = TextEditingController(text: '16:00');
  late List<AppUser> _personnel;
  late int _userId;

  @override
  void initState() {
    super.initState();
    _personnel = List.of(mockUsers);
    _userId = _personnel.last.id;
    _loadPersonnel();
  }

  Future<void> _loadPersonnel() async {
    try {
      final personnel = await widget.rosterService.fetchPersonnel();
      if (!mounted || personnel.isEmpty) return;
      setState(() {
        _personnel = personnel;
        _userId = personnel.first.id;
      });
    } on DutyRosterException {
      // Mock personnel remains available while the API is unavailable.
    }
  }

  @override
  void dispose() {
    _dateController.dispose();
    _startController.dispose();
    _endController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Assign Shift')),
    body: Form(
      key: _formKey,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.all(20),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'Shift details',
                    style: Theme.of(context).textTheme.headlineSmall,
                  ),
                  const SizedBox(height: 20),
                  TextFormField(
                    controller: _dateController,
                    decoration: const InputDecoration(
                      labelText: 'Shift date (YYYY-MM-DD)',
                    ),
                    validator: (value) => DateTime.tryParse(value ?? '') == null
                        ? 'Shift date is required'
                        : null,
                  ),
                  const SizedBox(height: 16),
                  DropdownButtonFormField<int>(
                    initialValue: _userId,
                    isExpanded: true,
                    decoration: const InputDecoration(
                      labelText: 'Assigned personnel',
                    ),
                    items: [
                      for (final user in _personnel)
                        DropdownMenuItem(
                          value: user.id,
                          child: Text(
                            user.fullName,
                            overflow: TextOverflow.ellipsis,
                          ),
                        ),
                    ],
                    onChanged: (value) => setState(() => _userId = value!),
                  ),
                  const SizedBox(height: 16),
                  TextFormField(
                    key: const Key('shift-start'),
                    controller: _startController,
                    decoration: const InputDecoration(
                      labelText: 'Start time (HH:MM)',
                    ),
                    validator: _validTime,
                  ),
                  const SizedBox(height: 16),
                  TextFormField(
                    key: const Key('shift-end'),
                    controller: _endController,
                    decoration: const InputDecoration(
                      labelText: 'End time (HH:MM)',
                    ),
                    validator: (value) {
                      final formatError = _validTime(value);
                      if (formatError != null) return formatError;
                      return (value ?? '').compareTo(_startController.text) <= 0
                          ? 'End time must be later than start time'
                          : null;
                    },
                  ),
                  const SizedBox(height: 24),
                  SizedBox(
                    height: 56,
                    width: double.infinity,
                    child: FilledButton.icon(
                      onPressed: _save,
                      icon: const Icon(Icons.save_outlined),
                      label: const Text('Save shift'),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    ),
  );

  String? _validTime(String? value) =>
      RegExp(r'^([01]\d|2[0-3]):[0-5]\d$').hasMatch(value ?? '')
      ? null
      : 'Use HH:MM time';

  Future<void> _save() async {
    if (!_formKey.currentState!.validate()) return;
    final user = _personnel.firstWhere((item) => item.id == _userId);
    try {
      final roster = await widget.rosterService.createRoster(
        DutyRoster(
          id: DateTime.now().millisecondsSinceEpoch,
          userId: user.id,
          fullName: user.fullName,
          shiftDate: DateTime.parse(_dateController.text),
          startTime: _startController.text,
          endTime: _endController.text,
          rosterStatus: 'Active',
        ),
      );
      if (!mounted) return;
      widget.onSave(roster);
      Navigator.of(context).pop();
    } on DutyRosterException catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(error.message)));
    }
  }
}
