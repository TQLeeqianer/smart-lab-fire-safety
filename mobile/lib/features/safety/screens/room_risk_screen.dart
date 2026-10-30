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
  final _search = TextEditingController();
  String? _level;
  String? _building;

  @override
  void initState() {
    super.initState();
    _service = widget.service ?? LaravelSafetyPagesService();
    _load();
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  /// The same filters as the web page: room name or code, building and risk level.
  List<RoomRiskItem> _shown(RoomRiskOverview overview) {
    final query = _search.text.trim().toLowerCase();
    return overview.rooms
        .where(
          (room) =>
              (_level == null || room.level == _level) &&
              (_building == null || room.building == _building) &&
              (query.isEmpty ||
                  '${room.name} ${room.roomCode ?? ''}'.toLowerCase().contains(
                    query,
                  )),
        )
        .toList();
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

  List<Widget> _filters(RoomRiskOverview overview, TextTheme text) {
    final buildings =
        overview.rooms.map((room) => room.building).nonNulls.toSet().toList()
          ..sort();
    final shown = _shown(overview);
    const levels = {'high': 'High', 'medium': 'Medium', 'low': 'Low'};
    return [
      Text('All rooms', style: text.titleMedium),
      const SizedBox(height: 8),
      TextField(
        key: const Key('room-risk-search'),
        controller: _search,
        onChanged: (_) => setState(() {}),
        decoration: const InputDecoration(
          prefixIcon: Icon(Icons.search),
          hintText: 'Search room name or code',
          isDense: true,
        ),
      ),
      const SizedBox(height: 8),
      Wrap(
        spacing: 8,
        runSpacing: 4,
        children: [
          ChoiceChip(
            label: Text('All ${overview.rooms.length}'),
            selected: _level == null,
            onSelected: (_) => setState(() => _level = null),
          ),
          for (final entry in levels.entries)
            ChoiceChip(
              key: Key('room-risk-level-${entry.key}'),
              label: Text(
                '${entry.value} ${overview.rooms.where((room) => room.level == entry.key).length}',
              ),
              selected: _level == entry.key,
              onSelected: (selected) =>
                  setState(() => _level = selected ? entry.key : null),
            ),
        ],
      ),
      if (buildings.length > 1) ...[
        const SizedBox(height: 8),
        DropdownButtonFormField<String?>(
          key: const Key('room-risk-building'),
          initialValue: _building,
          isExpanded: true,
          borderRadius: BorderRadius.circular(18),
          icon: const Icon(Icons.keyboard_arrow_down_rounded),
          decoration: const InputDecoration(
            labelText: 'Building',
            isDense: true,
          ),
          items: [
            const DropdownMenuItem(value: null, child: Text('All buildings')),
            for (final building in buildings)
              DropdownMenuItem(value: building, child: Text(building)),
          ],
          onChanged: (value) => setState(() => _building = value),
        ),
      ],
      const SizedBox(height: 8),
      if (shown.length != overview.rooms.length)
        Padding(
          padding: const EdgeInsets.only(bottom: 4),
          child: Text(
            shown.isEmpty
                ? 'No rooms match. Try another building or risk level.'
                : '${shown.length} of ${overview.rooms.length} rooms',
            style: text.bodySmall?.copyWith(color: AppColors.textMuted),
          ),
        ),
    ];
  }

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
                    const Text('No rooms have been set up yet.')
                  else
                    ..._filters(overview, text),
                  for (final room in _shown(overview))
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
                        title: Text(
                          room.roomCode == null
                              ? room.name
                              : '${room.name} (${room.roomCode})',
                        ),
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
