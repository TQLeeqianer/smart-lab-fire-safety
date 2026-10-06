import 'package:flutter/material.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/status_badge.dart';
import '../models/safety_drill.dart';
import '../models/safety_drill_task.dart';
import '../services/safety_drill_service.dart';

class SafetyDrillDetailScreen extends StatefulWidget {
  const SafetyDrillDetailScreen({
    super.key,
    required this.drillId,
    this.service,
  });

  final int drillId;
  final SafetyDrillService? service;

  @override
  State<SafetyDrillDetailScreen> createState() =>
      _SafetyDrillDetailScreenState();
}

class _SafetyDrillDetailScreenState extends State<SafetyDrillDetailScreen> {
  late final SafetyDrillService _service;
  SafetyDrill? _drill;
  String? _error;
  bool _offlineCopy = false;

  @override
  void initState() {
    super.initState();
    _service = widget.service ?? LaravelSafetyDrillService();
    _load();
  }

  Future<void> _load() async {
    try {
      final drill = await _service.fetchDrill(widget.drillId);
      if (mounted) {
        setState(() {
          _drill = drill;
          _error = null;
          _offlineCopy = false;
        });
      }
    } on SafetyDrillOfflineException catch (error) {
      if (!mounted) return;
      setState(() {
        if (_drill == null) {
          _error = error.message;
        } else {
          _offlineCopy = true;
        }
      });
    } on SafetyDrillException catch (error) {
      if (mounted) setState(() => _error = error.message);
    }
  }

  Future<void> _transition(
    SafetyDrillTask task,
    String status, {
    String? note,
  }) async {
    if (_offlineCopy) return;
    try {
      final updated = await _service.updateTask(task, status, note: note);
      _replaceTask(updated);
    } on SafetyDrillConflictException catch (error) {
      _replaceTask(error.currentTask);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Task changed on the server. Latest status loaded.'),
          ),
        );
      }
    } on SafetyDrillException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
      }
    }
  }

  void _replaceTask(SafetyDrillTask updated) {
    final drill = _drill;
    if (!mounted || drill == null) return;
    setState(() {
      _drill = drill.copyWith(
        tasks: drill.tasks
            .map((task) => task.id == updated.id ? updated : task)
            .toList(),
      );
    });
  }

  Future<void> _requestNote(SafetyDrillTask task, String status) async {
    final controller = TextEditingController();
    final note = await showModalBottomSheet<String>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (context) => Padding(
        padding: EdgeInsets.fromLTRB(
          20,
          4,
          20,
          20 + MediaQuery.viewInsetsOf(context).bottom,
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(
              'Reason required',
              style: Theme.of(context).textTheme.titleLarge,
            ),
            const SizedBox(height: 8),
            TextField(
              controller: controller,
              maxLines: 3,
              decoration: const InputDecoration(labelText: 'Operational note'),
            ),
            const SizedBox(height: 16),
            FilledButton(
              onPressed: () {
                final value = controller.text.trim();
                if (value.isNotEmpty) Navigator.pop(context, value);
              },
              child: const Text('Save status'),
            ),
          ],
        ),
      ),
    );
    controller.dispose();
    if (note != null) await _transition(task, status, note: note);
  }

  @override
  Widget build(BuildContext context) {
    final drill = _drill;
    return Scaffold(
      appBar: AppBar(title: const Text('Safety Drill')),
      body: _error != null
          ? Center(child: Text(_error!))
          : drill == null
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 108),
                children: [
                  if (_offlineCopy) ...[
                    Container(
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(
                        color: AppColors.warning.withValues(alpha: 0.12),
                        border: Border.all(color: AppColors.warning),
                        borderRadius: BorderRadius.circular(8),
                      ),
                      child: const Row(
                        children: [
                          Icon(Icons.cloud_off_outlined),
                          SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              'Offline · loaded copy',
                              style: TextStyle(fontWeight: FontWeight.w700),
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 12),
                  ],
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          drill.reference,
                          style: Theme.of(context).textTheme.headlineSmall
                              ?.copyWith(fontWeight: FontWeight.w800),
                        ),
                      ),
                      if (drill.isSimulation)
                        const StatusBadge(
                          label: 'SIMULATION',
                          severity: StatusSeverity.warning,
                        ),
                    ],
                  ),
                  const SizedBox(height: 8),
                  Text(drill.scenario),
                  const SizedBox(height: 4),
                  Text(
                    'Alert #${drill.alertEventId ?? 'Unavailable'}',
                    style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    drill.areaName,
                    style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                      color: AppColors.textMuted,
                    ),
                  ),
                  const SizedBox(height: 20),
                  for (final task in drill.tasks)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 12),
                      child: _TaskPanel(
                        task: task,
                        interactionsEnabled: !_offlineCopy,
                        onTransition: (status) =>
                            status == 'Skipped' ||
                                status == 'Unable to Complete'
                            ? _requestNote(task, status)
                            : _transition(task, status),
                      ),
                    ),
                ],
              ),
            ),
    );
  }
}

class _TaskPanel extends StatelessWidget {
  const _TaskPanel({
    required this.task,
    required this.interactionsEnabled,
    required this.onTransition,
  });
  final SafetyDrillTask task;
  final bool interactionsEnabled;
  final ValueChanged<String> onTransition;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(16),
    decoration: BoxDecoration(
      color: AppColors.surface,
      border: Border.all(color: AppColors.outlineVariant),
      borderRadius: BorderRadius.circular(8),
    ),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Expanded(
              child: Text(
                task.title,
                style: Theme.of(
                  context,
                ).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
              ),
            ),
            StatusBadge(label: task.status),
          ],
        ),
        if (task.safetyNote.isNotEmpty) ...[
          const SizedBox(height: 8),
          Text(task.safetyNote, style: Theme.of(context).textTheme.bodySmall),
        ],
        const SizedBox(height: 12),
        if (!task.canUpdate || task.permittedTransitions.isEmpty)
          const Text('Read only')
        else
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final transition in task.permittedTransitions)
                OutlinedButton(
                  onPressed: interactionsEnabled
                      ? () => onTransition(transition)
                      : null,
                  child: Text(_label(transition)),
                ),
            ],
          ),
      ],
    ),
  );
}

String _label(String status) => switch (status) {
  'In Progress' => 'Start task',
  'Completed' => 'Complete task',
  _ => status,
};
