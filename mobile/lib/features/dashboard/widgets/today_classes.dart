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
          const SizedBox(height: 14),
          _Headline(item: item, total: total),
          if (item.students.isNotEmpty) ...[
            const SizedBox(height: 14),
            _Seats(item: item),
          ],
          // With a few students each seat has its own name.
          if (item.missing.isNotEmpty &&
              (item.students.isEmpty || item.students.length > _namedSeats))
            _Names(
              label: item.state == 'ended' ? 'Did not come' : 'Not here yet',
              names: item.missing,
            ),
          if (item.left.isNotEmpty &&
              (item.students.isEmpty || item.students.length > _namedSeats))
            _Names(label: 'Left the lab', names: item.left),
        ],
      ],
    );
  }
}

/// Up to this many students each get a large seat with a name under it.
const _namedSeats = 8;

/// The count, and in words what is still open.
class _Headline extends StatelessWidget {
  const _Headline({required this.item, required this.total});

  final TodayClass item;
  final int total;

  @override
  Widget build(BuildContext context) {
    final waiting = total - item.came;
    final full = waiting <= 0;
    final ended = item.state == 'ended';
    return Row(
      children: [
        Text.rich(
          TextSpan(
            children: [
              TextSpan(text: '${item.came}'),
              TextSpan(
                text: '/$total',
                style: TextStyle(fontSize: 22, color: AppColors.textMuted),
              ),
            ],
          ),
          style: const TextStyle(
            fontSize: 44,
            height: 1,
            fontWeight: FontWeight.w800,
            letterSpacing: -1.6,
          ),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                full
                    ? 'Everyone came'
                    : ended
                    ? '$waiting did not come'
                    : 'Waiting for $waiting',
                style: TextStyle(
                  fontSize: 16,
                  fontWeight: FontWeight.w800,
                  color: full ? AppColors.success : AppColors.warning,
                ),
              ),
              Text(
                'Students scanned in',
                style: TextStyle(fontSize: 13, color: AppColors.textMuted),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// The class as seats: a seat fills when its student scans in at the door.
class _Seats extends StatelessWidget {
  const _Seats({required this.item});

  static const _perRow = 4;

  final TodayClass item;

  @override
  Widget build(BuildContext context) {
    final named = item.students.length <= _namedSeats;
    return LayoutBuilder(
      builder: (context, constraints) => Wrap(
        spacing: named ? 0 : 6,
        runSpacing: named ? 12 : 6,
        children: [
          for (final student in item.students)
            if (named)
              SizedBox(
                key: ValueKey('seat-${student.id}'),
                // A hair less than a quarter, so rounding never drops the last one.
                width: constraints.maxWidth / _perRow - 0.01,
                child: _NamedSeat(
                  student: student,
                  ended: item.state == 'ended',
                ),
              )
            else
              _Seat(
                key: ValueKey('seat-${student.id}'),
                student: student,
                size: 24,
              ),
        ],
      ),
    );
  }
}

class _NamedSeat extends StatelessWidget {
  const _NamedSeat({required this.student, required this.ended});

  final ClassStudent student;
  final bool ended;

  @override
  Widget build(BuildContext context) {
    final cameAt = student.cameAt;
    return Column(
      children: [
        _Seat(student: student, size: 48),
        const SizedBox(height: 6),
        // The time comes first, so the times line up when a name needs two lines.
        Text(
          student.left ? 'Left' : cameAt ?? (ended ? 'Absent' : 'Not yet'),
          maxLines: 1,
          style: TextStyle(
            fontSize: 12,
            color: cameAt == null ? AppColors.warning : AppColors.textMuted,
          ),
        ),
        // One line each, so a long word shrinks instead of breaking apart.
        for (final line in _nameLines(student.name))
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 3),
            child: FittedBox(
              fit: BoxFit.scaleDown,
              child: Text(
                line,
                maxLines: 1,
                style: const TextStyle(
                  fontSize: 13,
                  height: 1.2,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ),
          ),
      ],
    );
  }
}

/// The first word, then the next two: enough to know the student.
List<String> _nameLines(String name) {
  final words = name.trim().split(RegExp(r'\s+'));
  return [words.first, if (words.length > 1) words.skip(1).take(2).join(' ')];
}

/// Filled with a tick once the student came, an empty ring until then.
class _Seat extends StatelessWidget {
  const _Seat({super.key, required this.student, required this.size});

  final ClassStudent student;
  final double size;

  @override
  Widget build(BuildContext context) {
    final came = student.cameAt != null;
    final here = came && !student.left;
    final large = size > 30;
    final moving = MediaQuery.disableAnimationsOf(context)
        ? Duration.zero
        : const Duration(milliseconds: 300);
    return Semantics(
      label:
          '${student.name}, ${student.left
              ? 'left the lab'
              : came
              ? 'scanned in at ${student.cameAt}'
              : 'not here'}',
      excludeSemantics: true,
      child: AnimatedContainer(
        duration: moving,
        curve: Curves.easeOutCubic,
        width: size,
        height: size,
        alignment: Alignment.center,
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          color: here ? AppColors.success : AppColors.surfaceContainer,
          border: Border.all(
            color: here
                ? AppColors.success
                : came
                ? AppColors.outline
                : AppColors.warning,
            width: large ? 2 : 1.5,
          ),
        ),
        child: came
            ? Icon(
                here ? Icons.check_rounded : Icons.logout_rounded,
                size: size * (here ? 0.58 : 0.42),
                color: here ? AppColors.background : AppColors.textMuted,
              )
            : large
            ? Text(
                _initials(student.name),
                textScaler: TextScaler.noScaling,
                style: TextStyle(
                  fontSize: 15,
                  fontWeight: FontWeight.w800,
                  color: AppColors.textMuted,
                ),
              )
            : null,
      ),
    );
  }

  static String _initials(String name) => name
      .trim()
      .split(RegExp(r'\s+'))
      .where((word) => word.isNotEmpty)
      .take(2)
      .map((word) => word.characters.first.toUpperCase())
      .join();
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
