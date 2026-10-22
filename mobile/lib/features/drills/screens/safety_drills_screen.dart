import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/ios_components.dart';
import '../../../core/widgets/status_badge.dart';
import '../models/safety_drill.dart';
import '../services/safety_drill_service.dart';
import 'safety_drill_detail_screen.dart';

class SafetyDrillsScreen extends StatefulWidget {
  const SafetyDrillsScreen({super.key, this.service});
  final SafetyDrillService? service;

  @override
  State<SafetyDrillsScreen> createState() => _SafetyDrillsScreenState();
}

class _SafetyDrillsScreenState extends State<SafetyDrillsScreen> {
  late final SafetyDrillService _service;
  List<SafetyDrill> _drills = const [];
  String? _error;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _service = widget.service ?? LaravelSafetyDrillService();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final drills = await _service.fetchAssignedDrills();
      if (mounted) setState(() => _drills = drills);
    } on SafetyDrillException catch (error) {
      if (mounted) setState(() => _error = error.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Safety Drills')),
      body: switch ((_loading, _error)) {
        (true, _) => const Center(child: CircularProgressIndicator()),
        (false, String error) => _LoadFailure(message: error, onRetry: _load),
        _ => RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 108),
            children: [
              if (_drills.any((drill) => drill.status == 'Running')) ...[
                const _ActiveBanner(),
                const SizedBox(height: 16),
              ],
              if (_drills.isEmpty)
                const _EmptyDrills()
              else
                for (final drill in _drills)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 12),
                    child: _DrillCard(
                      drill: drill,
                      onTap: () {
                        if (widget.service == null) {
                          context.push('/operations/drills/${drill.id}');
                        } else {
                          Navigator.of(context).push(
                            MaterialPageRoute(
                              builder: (_) => SafetyDrillDetailScreen(
                                drillId: drill.id,
                                service: _service,
                              ),
                            ),
                          );
                        }
                      },
                    ),
                  ),
            ],
          ),
        ),
      },
    );
  }
}

class _ActiveBanner extends StatelessWidget {
  const _ActiveBanner();

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(14),
    decoration: BoxDecoration(
      color: AppColors.warning.withValues(alpha: 0.14),
      borderRadius: BorderRadius.circular(14),
    ),
    child: Row(
      children: [
        IosIconTile(icon: Icons.timer_outlined, color: AppColors.warning),
        const SizedBox(width: 12),
        Expanded(
          child: Text(
            'Active safety drill',
            style: TextStyle(fontWeight: FontWeight.w700),
          ),
        ),
      ],
    ),
  );
}

class _DrillCard extends StatelessWidget {
  const _DrillCard({required this.drill, required this.onTap});
  final SafetyDrill drill;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Card(
    clipBehavior: Clip.antiAlias,
    child: InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    drill.reference,
                    style: Theme.of(context).textTheme.titleMedium?.copyWith(
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
                if (drill.isSimulation)
                  const StatusBadge(
                    label: 'SIMULATION',
                    severity: StatusSeverity.warning,
                  ),
              ],
            ),
            const SizedBox(height: 6),
            Text(drill.scenario),
            const SizedBox(height: 10),
            Wrap(
              spacing: 10,
              runSpacing: 4,
              children: [
                Text(
                  drill.areaName,
                  style: Theme.of(
                    context,
                  ).textTheme.bodySmall?.copyWith(color: AppColors.textMuted),
                ),
                Text(
                  'Alert #${drill.alertEventId ?? 'Unavailable'}',
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(
                    color: AppColors.textMuted,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ],
            ),
            const Divider(height: 24),
            for (final task in drill.tasks)
              Padding(
                padding: const EdgeInsets.only(bottom: 6),
                child: Row(
                  children: [
                    Expanded(child: Text(task.title, maxLines: 2)),
                    const SizedBox(width: 8),
                    Text(
                      task.status,
                      style: Theme.of(context).textTheme.labelMedium,
                    ),
                  ],
                ),
              ),
          ],
        ),
      ),
    ),
  );
}

class _LoadFailure extends StatelessWidget {
  const _LoadFailure({required this.message, required this.onRetry});
  final String message;
  final Future<void> Function() onRetry;

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(24),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(Icons.cloud_off_outlined, size: 42),
          const SizedBox(height: 12),
          Text(message, textAlign: TextAlign.center),
          const SizedBox(height: 12),
          OutlinedButton(onPressed: onRetry, child: const Text('Retry')),
        ],
      ),
    ),
  );
}

class _EmptyDrills extends StatelessWidget {
  const _EmptyDrills();

  @override
  Widget build(BuildContext context) => const Padding(
    padding: EdgeInsets.symmetric(vertical: 80),
    child: Column(
      children: [
        Icon(Icons.assignment_turned_in_outlined, size: 48),
        SizedBox(height: 12),
        Text('No assigned safety drills.'),
      ],
    ),
  );
}
