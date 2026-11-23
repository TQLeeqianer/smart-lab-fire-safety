import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_colors.dart';
import '../models/safety_pages.dart';
import '../services/safety_pages_service.dart';

/// The monthly look at each extinguisher and fire blanket, and how ready the lab is for a fire inspection.
class FireSafetyScreen extends StatefulWidget {
  const FireSafetyScreen({super.key, this.service});

  final SafetyPagesService? service;

  @override
  State<FireSafetyScreen> createState() => _FireSafetyScreenState();
}

class _FireSafetyScreenState extends State<FireSafetyScreen> {
  late final SafetyPagesService _service;
  FireSafetyOverview? _overview;
  String? _error;

  @override
  void initState() {
    super.initState();
    _service = widget.service ?? LaravelSafetyPagesService();
    _load();
  }

  Future<void> _load() async {
    try {
      final overview = await _service.fetchFireSafety();
      if (mounted) {
        setState(() {
          _overview = overview;
          _error = null;
        });
      }
    } on SafetyPagesException catch (error) {
      if (mounted) setState(() => _error = error.message);
    }
  }

  Future<void> _check(FireEquipment item) async {
    final result = await showModalBottomSheet<(String, FireSafetyOverview)>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _CheckSheet(item: item, service: _service),
    );
    if (result == null || !mounted) return;
    setState(() => _overview = result.$2);
    ScaffoldMessenger.of(
      context,
    ).showSnackBar(SnackBar(content: Text(result.$1)));
  }

  @override
  Widget build(BuildContext context) {
    final overview = _overview;
    final text = Theme.of(context).textTheme;
    return Scaffold(
      appBar: AppBar(title: const Text('Fire safety checks')),
      body: overview == null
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
                  _ScoreCard(overview: overview),
                  if (overview.todo.isNotEmpty) ...[
                    const SizedBox(height: 20),
                    Text('To fix', style: text.titleMedium),
                    const SizedBox(height: 6),
                    for (final item in overview.todo.take(8))
                      Padding(
                        padding: const EdgeInsets.only(bottom: 6),
                        child: Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Icon(
                              Icons.error_outline,
                              size: 18,
                              color: AppColors.warning,
                            ),
                            const SizedBox(width: 8),
                            Expanded(child: Text(item)),
                          ],
                        ),
                      ),
                    if (overview.todo.length > 8)
                      Text(
                        'and ${overview.todo.length - 8} more',
                        style: text.bodySmall,
                      ),
                  ],
                  const SizedBox(height: 20),
                  Text('Fire equipment', style: text.titleMedium),
                  const SizedBox(height: 6),
                  if (overview.equipment.isEmpty)
                    const Text(
                      'No extinguishers or other fire equipment recorded yet. Add them on the web under All equipment.',
                    ),
                  for (final item in overview.equipment)
                    Card(
                      child: ListTile(
                        key: Key('fire-equipment-${item.id}'),
                        leading: Icon(
                          item.extinguisher
                              ? Icons.fire_extinguisher
                              : Icons.health_and_safety_outlined,
                          color: item.needsAttention
                              ? AppColors.danger
                              : AppColors.success,
                        ),
                        title: Text(item.name),
                        subtitle: Text(
                          [
                            item.room,
                            item.monthlyText,
                            if (item.extinguisher) item.serviceText,
                            if (item.problems.isNotEmpty)
                              'Problem: ${item.problems.join(', ')}',
                          ].join('\n'),
                        ),
                        isThreeLine: true,
                        trailing: TextButton(
                          onPressed: () => _check(item),
                          child: const Text('Check'),
                        ),
                      ),
                    ),
                ],
              ),
            ),
    );
  }
}

class _ScoreCard extends StatelessWidget {
  const _ScoreCard({required this.overview});

  final FireSafetyOverview overview;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final color = overview.score >= 90
        ? AppColors.success
        : overview.score >= 70
        ? AppColors.warning
        : AppColors.danger;
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(14),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Text(
                '${overview.score}%',
                style: text.displaySmall?.copyWith(
                  color: color,
                  fontWeight: FontWeight.w700,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(overview.label, style: text.titleMedium),
                    Text(
                      'How ready the lab is for a fire inspection. A guide, not an official certificate.',
                      style: text.bodySmall?.copyWith(
                        color: AppColors.textMuted,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          for (final rule in overview.rules.where((rule) => rule.total > 0))
            Padding(
              padding: const EdgeInsets.only(bottom: 4),
              child: Row(
                children: [
                  Icon(
                    rule.passed == rule.total
                        ? Icons.check_circle
                        : Icons.cancel_outlined,
                    size: 18,
                    color: rule.passed == rule.total
                        ? AppColors.success
                        : AppColors.danger,
                  ),
                  const SizedBox(width: 8),
                  Expanded(child: Text(rule.label)),
                  Text('${rule.passed}/${rule.total}', style: text.bodySmall),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

/// Every item starts ticked: the person unticks what is wrong, as on the web.
class _CheckSheet extends StatefulWidget {
  const _CheckSheet({required this.item, required this.service});

  final FireEquipment item;
  final SafetyPagesService service;

  @override
  State<_CheckSheet> createState() => _CheckSheetState();
}

class _CheckSheetState extends State<_CheckSheet> {
  late final Map<String, bool> _answers = {
    for (final item in widget.item.items) item.$1: true,
  };
  final _notes = TextEditingController();
  late String? _serviceDueOn = widget.item.serviceDueOn;
  String? _error;
  bool _saving = false;

  @override
  void dispose() {
    _notes.dispose();
    super.dispose();
  }

  Future<void> _pickDate() async {
    final now = DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate:
          DateTime.tryParse(_serviceDueOn ?? '') ??
          now.add(const Duration(days: 180)),
      firstDate: now.subtract(const Duration(days: 365 * 2)),
      lastDate: now.add(const Duration(days: 365 * 6)),
      helpText: 'Next service date on the tag',
    );
    if (picked != null) {
      setState(() => _serviceDueOn = DateFormat('yyyy-MM-dd').format(picked));
    }
  }

  Future<void> _save() async {
    if (widget.item.extinguisher && _serviceDueOn == null) {
      setState(
        () => _error =
            'Enter the next service date printed on the extinguisher tag.',
      );
      return;
    }
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final result = await widget.service.recordFireCheck(
        widget.item.id,
        answers: _answers,
        serviceDueOn: widget.item.extinguisher ? _serviceDueOn : null,
        notes: _notes.text.trim().isEmpty ? null : _notes.text.trim(),
      );
      if (mounted) Navigator.of(context).pop(result);
    } on SafetyPagesException catch (error) {
      if (mounted) {
        setState(() {
          _error = error.message;
          _saving = false;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Padding(
      padding: EdgeInsets.fromLTRB(
        16,
        0,
        16,
        16 + MediaQuery.of(context).viewInsets.bottom,
      ),
      child: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('Check ${widget.item.name}', style: text.titleLarge),
            Text(widget.item.room, style: text.bodyMedium),
            const SizedBox(height: 8),
            Text(
              'Untick anything that is not right.',
              style: text.bodySmall?.copyWith(color: AppColors.textMuted),
            ),
            for (final item in widget.item.items)
              CheckboxListTile(
                key: Key('check-item-${item.$1}'),
                contentPadding: EdgeInsets.zero,
                value: _answers[item.$1],
                title: Text(item.$2),
                onChanged: (value) =>
                    setState(() => _answers[item.$1] = value ?? false),
              ),
            if (widget.item.extinguisher)
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: const Icon(Icons.event_outlined),
                title: const Text('Next service date on the tag'),
                subtitle: Text(_serviceDueOn ?? 'Not set'),
                trailing: TextButton(
                  onPressed: _pickDate,
                  child: const Text('Choose'),
                ),
              ),
            TextField(
              controller: _notes,
              minLines: 2,
              maxLines: 4,
              decoration: const InputDecoration(
                labelText: 'Notes (optional)',
                hintText: 'For example: needle in the red, sent for refill.',
              ),
            ),
            if (_error != null) ...[
              const SizedBox(height: 8),
              Text(_error!, style: TextStyle(color: AppColors.danger)),
            ],
            const SizedBox(height: 16),
            SizedBox(
              width: double.infinity,
              height: 50,
              child: FilledButton(
                key: const Key('save-fire-check'),
                onPressed: _saving ? null : _save,
                child: Text(_saving ? 'Saving...' : 'Save check'),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
