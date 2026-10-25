import 'package:flutter/material.dart';

import '../../../core/theme/app_colors.dart';
import '../models/safety_pages.dart';
import '../services/safety_pages_service.dart';

/// Every room ranked by fire risk, with the reasons and what would bring each score down.
class RoomRiskScreen extends StatefulWidget {
  const RoomRiskScreen({super.key, this.service});

  final SafetyPagesService? service;

  @override
  State<RoomRiskScreen> createState() => _RoomRiskScreenState();
}

class _RoomRiskScreenState extends State<RoomRiskScreen> {
  late final SafetyPagesService _service;
  RoomRiskOverview? _overview;
  String? _error;

  @override
  void initState() {
    super.initState();
    _service = widget.service ?? LaravelSafetyPagesService();
    _load();
  }

  Future<void> _load() async {
    try {
      final overview = await _service.fetchRoomRisk();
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

  static Color colorFor(String level) => switch (level) {
    'high' => AppColors.danger,
    'medium' => AppColors.warning,
    _ => AppColors.success,
  };

  @override
  Widget build(BuildContext context) {
    final overview = _overview;
    final text = Theme.of(context).textTheme;
    return Scaffold(
      appBar: AppBar(title: const Text('Room risk')),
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
                  Text(
                    'A score out of 100 for each room, from what is in it, its recent alerts, its sensors and fire equipment. Tap a room to see why and what would lower it.',
                    style: text.bodyMedium?.copyWith(
                      color: AppColors.textMuted,
                    ),
                  ),
                  if (overview.firstFixes.isNotEmpty) ...[
                    const SizedBox(height: 16),
                    Container(
                      padding: const EdgeInsets.all(16),
                      decoration: BoxDecoration(
                        color: AppColors.surface,
                        borderRadius: BorderRadius.circular(16),
                      ),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text('Do these first', style: text.titleMedium),
                          const SizedBox(height: 6),
                          for (final fix in overview.firstFixes)
                            Padding(
                              padding: const EdgeInsets.only(bottom: 6),
                              child: Text.rich(
                                TextSpan(
                                  children: [
                                    TextSpan(
                                      text: '${fix.room}: ',
                                      style: const TextStyle(
                                        fontWeight: FontWeight.w600,
                                      ),
                                    ),
                                    TextSpan(text: fix.fix),
                                    TextSpan(
                                      text: '  -${fix.points} points',
                                      style: TextStyle(
                                        color: AppColors.success,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            ),
                        ],
                      ),
                    ),
                  ],
                  const SizedBox(height: 16),
                  if (overview.rooms.isEmpty)
                    const Text('No rooms have been set up yet.'),
                  for (final room in overview.rooms)
                    Card(
                      child: ExpansionTile(
                        key: Key('room-risk-${room.id}'),
                        leading: CircleAvatar(
                          backgroundColor: colorFor(
                            room.level,
                          ).withValues(alpha: 0.15),
                          child: Text(
                            '${room.score}',
                            style: TextStyle(
                              color: colorFor(room.level),
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                        title: Text(room.name),
                        subtitle: Text(
                          '${switch (room.level) {
                            'high' => 'High risk',
                            'medium' => 'Medium risk',
                            _ => 'Low risk',
                          }}${room.building == null ? '' : ' · ${room.building}'}',
                        ),
                        childrenPadding: const EdgeInsets.fromLTRB(
                          16,
                          0,
                          16,
                          12,
                        ),
                        expandedCrossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          for (final part in room.parts)
                            Padding(
                              padding: const EdgeInsets.only(bottom: 10),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Row(
                                    children: [
                                      Expanded(
                                        child: Text(
                                          part.label,
                                          style: text.titleSmall,
                                        ),
                                      ),
                                      Text(
                                        '${part.points} / ${part.max}',
                                        style: text.bodySmall,
                                      ),
                                    ],
                                  ),
                                  const SizedBox(height: 4),
                                  LinearProgressIndicator(
                                    value: part.max == 0
                                        ? 0
                                        : part.points / part.max,
                                    minHeight: 4,
                                    color: part.points == 0
                                        ? AppColors.success
                                        : colorFor(room.level),
                                    backgroundColor: AppColors.outlineVariant
                                        .withValues(alpha: 0.4),
                                  ),
                                  const SizedBox(height: 4),
                                  Text(part.reason, style: text.bodySmall),
                                  if (part.fix != null)
                                    Text(
                                      'To lower it: ${part.fix}',
                                      style: text.bodySmall?.copyWith(
                                        color: AppColors.success,
                                      ),
                                    ),
                                ],
                              ),
                            ),
                        ],
                      ),
                    ),
                ],
              ),
            ),
    );
  }
}
