import 'package:flutter/material.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/control_deck.dart';
import '../services/monitoring_service.dart';

/// A lecturer's classes today: where, when, and who has not come yet.
class TodayClassesCard extends StatelessWidget {
  const TodayClassesCard({super.key, required this.classes});

  final List<TodayClass> classes;

  @override
  Widget build(BuildContext context) {
    return DeckTile(
      padding: const EdgeInsets.fromLTRB(18, 16, 18, 18),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Text(
            'My classes today',
            style: TextStyle(
              fontSize: 18,
              fontWeight: FontWeight.w800,
              letterSpacing: -0.3,
            ),
          ),
          if (classes.isEmpty)
            Padding(
              padding: const EdgeInsets.only(top: 6),
              child: Text(
                'No class today.',
                style: TextStyle(fontSize: 14, color: AppColors.textMuted),
              ),
            ),
          for (final (index, item) in classes.indexed) ...[
            SizedBox(height: index == 0 ? 12 : 14),
            if (index > 0) ...[
              Divider(height: 1, color: AppColors.outlineVariant),
              const SizedBox(height: 14),
            ],
            _ClassRow(item: item),
          ],
        ],
      ),
    );
  }
}

class _ClassRow extends StatelessWidget {
  const _ClassRow({required this.item});

  final TodayClass item;

  @override
  Widget build(BuildContext context) {
    final muted = TextStyle(fontSize: 13, color: AppColors.textMuted);
    final total = item.total;
    final where = [
      '${item.startsAt}–${item.endsAt}',
      if (item.room != null) item.room!,
      if (item.coversFor != null) 'you cover for ${item.coversFor}',
      if (item.away) 'you are away',
    ].join(' · ');
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            Expanded(
              child: Text(
                item.name,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  fontSize: 15,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ),
            const SizedBox(width: 8),
            Text(
              switch (item.state) {
                'now' => 'Now',
                'ended' => 'Ended',
                _ => 'Later',
              },
              style: TextStyle(
                fontSize: 13,
                fontWeight: FontWeight.w700,
                color: item.state == 'now'
                    ? AppColors.text
                    : AppColors.textMuted,
              ),
            ),
          ],
        ),
        const SizedBox(height: 2),
        Text(where, style: muted),
        if (total != null && total == 0)
          Padding(
            padding: const EdgeInsets.only(top: 8),
            child: Text('No students on this class list yet.', style: muted),
          ),
        if (total != null && total > 0) ...[
          const SizedBox(height: 10),
          Row(
            crossAxisAlignment: CrossAxisAlignment.baseline,
            textBaseline: TextBaseline.alphabetic,
            children: [
              Text(
                '${item.came}',
                style: const TextStyle(
                  fontSize: 34,
                  height: 1,
                  fontWeight: FontWeight.w800,
                  letterSpacing: -1.4,
                ),
              ),
              Expanded(
                child: Text(
                  ' of $total students scanned in',
                  style: const TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          ClipRRect(
            borderRadius: BorderRadius.circular(4),
            child: LinearProgressIndicator(
              value: item.came / total,
              minHeight: 8,
              color: AppColors.primary,
              backgroundColor: AppColors.surfaceContainer,
            ),
          ),
          if (item.missing.isNotEmpty)
            _Names(
              label: item.state == 'ended' ? 'Did not come' : 'Not here yet',
              names: item.missing,
            )
          else
            Padding(
              padding: const EdgeInsets.only(top: 10),
              child: Text('Everyone came.', style: muted),
            ),
          if (item.left.isNotEmpty)
            _Names(label: 'Left the lab', names: item.left),
        ],
      ],
    );
  }
}

/// The first few names, so one large class does not push the rest off the screen.
class _Names extends StatelessWidget {
  const _Names({required this.label, required this.names});

  static const _shown = 6;

  final String label;
  final List<String> names;

  @override
  Widget build(BuildContext context) {
    final more = names.length - _shown;
    return Padding(
      padding: const EdgeInsets.only(top: 10),
      child: Text.rich(
        TextSpan(
          children: [
            TextSpan(
              text: '$label (${names.length}): ',
              style: const TextStyle(fontWeight: FontWeight.w700),
            ),
            TextSpan(text: names.take(_shown).join(', ')),
            if (more > 0) TextSpan(text: ' and $more more'),
          ],
        ),
        style: const TextStyle(fontSize: 14, height: 1.35),
      ),
    );
  }
}
