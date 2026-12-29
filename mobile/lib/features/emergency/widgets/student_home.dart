import 'dart:async';

import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../services/my_day_service.dart';
import 'door_sign_in_card.dart';
import 'student_menu.dart';
import 'student_settings.dart';
import 'student_style.dart';

/// A student's page while there is no fire, with the same parts in the same order as the web page: settings, the
/// calm sign, door sign-in with their records, the next seven days, the lab, and the fire question of the day.
class StudentHome extends StatefulWidget {
  const StudentHome({
    super.key,
    required this.title,
    required this.hint,
    required this.language,
    required this.onLanguage,
    this.service,
    this.scanner,
  });

  final String title;
  final String hint;
  final String language;
  final Future<void> Function(String language) onLanguage;
  final MyDayService? service;

  /// Tests pass their own camera.
  final DoorScannerBuilder? scanner;

  @override
  State<StudentHome> createState() => _StudentHomeState();
}

class _StudentHomeState extends State<StudentHome> {
  late final MyDayService _service = widget.service ?? LaravelMyDayService();
  MyDay _day = const MyDay();
  bool _loaded = false;
  bool _failed = false;
  bool _settings = false;
  bool _menu = false;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _load();
    _timer = Timer.periodic(const Duration(seconds: 15), (_) => _load());
  }

  @override
  void didUpdateWidget(StudentHome old) {
    super.didUpdateWidget(old);
    // A new language is asked for again, so the words follow it.
    if (old.language != widget.language) _load();
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final day = await _service.fetch();
      if (mounted) {
        setState(() {
          _day = day;
          _loaded = true;
          _failed = false;
        });
      }
    } catch (_) {
      // The alarm does not depend on this page: keep what was shown last.
      if (mounted) setState(() => _failed = true);
    }
  }

  Future<void> _open(String url) =>
      launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);

  @override
  Widget build(BuildContext context) => DecoratedBox(
    decoration: const BoxDecoration(gradient: studentGlow),
    child: DefaultTextStyle.merge(
      style: TextStyle(color: studentColors.text, fontSize: 15),
      child: PopScope(
        canPop: !_settings && !_menu,
        onPopInvokedWithResult: (popped, _) {
          if (popped) return;
          setState(() => _menu ? _menu = false : _settings = false);
        },
        child: Stack(
          children: [
            Column(
              children: [
                _bar(),
                Expanded(
                  child: _settings
                      ? StudentSettings(
                          words: _day.settings,
                          languages: _day.languages,
                          language: widget.language,
                          onLanguage: widget.onLanguage,
                          onBack: () => setState(() => _settings = false),
                        )
                      : RefreshIndicator(onRefresh: _load, child: _home()),
                ),
              ],
            ),
            Positioned.fill(
              child: StudentMenu(
                open: _menu,
                settings: _settings,
                words: _day.settings,
                name: _day.name,
                role: _day.role,
                onPick: (settings) => setState(() {
                  _settings = settings;
                  _menu = false;
                }),
                onClose: () => setState(() => _menu = false),
              ),
            ),
          ],
        ),
      ),
    ),
  );

  Widget _bar() => Padding(
    padding: const EdgeInsets.fromLTRB(6, 6, 16, 6),
    child: Row(
      children: [
        IconButton(
          key: const Key('student-menu'),
          onPressed: () => setState(() => _menu = true),
          tooltip: 'Open menu',
          color: studentColors.text,
          icon: const Icon(Icons.menu_rounded, size: 28),
        ),
        const Spacer(),
        if (!_settings)
          OutlinedButton.icon(
            key: const Key('student-settings'),
            onPressed: () => setState(() => _settings = true),
            icon: const Icon(Icons.settings_outlined, size: 20),
            label: Text(_day.settings['open'] ?? 'Settings'),
            style: OutlinedButton.styleFrom(
              minimumSize: const Size(0, 46),
              foregroundColor: studentColors.text,
              backgroundColor: studentColors.surfaceSolid,
              side: BorderSide(color: studentColors.outlineVariant),
              shape: const StadiumBorder(),
            ),
          ),
      ],
    ),
  );

  Widget _home() => ListView(
    padding: const EdgeInsets.fromLTRB(16, 18, 16, 32),
    children: [
      const Icon(Icons.verified_user_outlined, color: studentMint, size: 48),
      const SizedBox(height: 8),
      Text(
        widget.title,
        textAlign: TextAlign.center,
        style: const TextStyle(fontSize: 28, fontWeight: FontWeight.w700),
      ),
      const SizedBox(height: 6),
      Text(widget.hint, textAlign: TextAlign.center),
      const SizedBox(height: 28),
      if (!_loaded)
        Padding(
          padding: const EdgeInsets.all(24),
          child: Center(
            child: _failed
                ? Text(
                    'Cannot reach SafeLab. Trying again.',
                    textAlign: TextAlign.center,
                    style: TextStyle(color: studentColors.textMuted),
                  )
                : const CircularProgressIndicator(),
          ),
        )
      else ...[
        DoorSignInCard(
          day: _day,
          service: _service,
          onChanged: _load,
          onOpen: _open,
          scanner: widget.scanner,
        ),
        if (_day.week != null) ...[
          const SizedBox(height: 28),
          _Week(week: _day.week!),
        ],
        if (_day.facts != null) ...[
          const SizedBox(height: 16),
          _Facts(facts: _day.facts!),
        ],
        if (_day.quiz != null) ...[
          const SizedBox(height: 16),
          _Quiz(key: ValueKey(_day.quiz!.question), quiz: _day.quiz!),
        ],
      ],
    ],
  );
}

class _Week extends StatefulWidget {
  const _Week({required this.week});

  final MyWeek week;

  @override
  State<_Week> createState() => _WeekState();
}

class _WeekState extends State<_Week> {
  /// The day tapped, if any. Tapping it again shows the whole week.
  String? _day;

  @override
  Widget build(BuildContext context) {
    final week = widget.week;
    final next = week.next;
    final shown = [
      for (final item in week.classes)
        if (_day == null || item.dayKey == _day) item,
    ];
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(week.title, style: studentHeading),
        const SizedBox(height: 10),
        if (week.classes.isEmpty)
          Text(week.empty, style: TextStyle(color: studentColors.textMuted))
        else ...[
          if (next != null) ...[
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 16),
              decoration: BoxDecoration(
                color: next.now
                    ? const Color(0xFF0F5132)
                    : const Color(0xFF1D4ED8),
                borderRadius: BorderRadius.circular(18),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    next.badge,
                    style: const TextStyle(
                      color: Colors.white,
                      fontSize: 13,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  Text(
                    next.name,
                    style: const TextStyle(
                      color: Colors.white,
                      fontSize: 20,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  Text(next.line, style: const TextStyle(color: Colors.white)),
                ],
              ),
            ),
            const SizedBox(height: 10),
          ],
          Row(
            children: [
              for (final (index, day) in week.days.indexed) ...[
                if (index > 0) const SizedBox(width: 6),
                Expanded(child: _dayButton(day)),
              ],
            ],
          ),
          for (final item in shown) ...[
            const SizedBox(height: 8),
            _classRow(item, week.nowLabel),
          ],
          if (shown.isEmpty)
            Padding(
              padding: const EdgeInsets.only(top: 12),
              child: Text(
                week.freeDay,
                style: TextStyle(color: studentColors.textMuted),
              ),
            ),
        ],
      ],
    );
  }

  Widget _dayButton(WeekDay day) {
    final picked = _day == day.key;
    return Semantics(
      button: true,
      selected: picked,
      label: '${day.label} ${day.number}: ${day.count}',
      excludeSemantics: true,
      child: Material(
        color: studentColors.surfaceSolid,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(14),
          side: BorderSide(
            color: picked
                ? studentColors.accentFill
                : studentColors.outlineVariant,
            width: picked ? 2 : 1,
          ),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: () => setState(() => _day = picked ? null : day.key),
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 2),
            child: FittedBox(
              fit: BoxFit.scaleDown,
              child: Column(
                children: [
                  Text(
                    day.label,
                    style: TextStyle(
                      color: studentColors.textMuted,
                      fontSize: 12,
                    ),
                  ),
                  Text(
                    day.number,
                    style: TextStyle(
                      color: day.today
                          ? studentColors.success
                          : studentColors.text,
                      fontSize: 17,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Container(
                    width: 6,
                    height: 6,
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      color: day.count > 0
                          ? studentColors.accentFill
                          : Colors.transparent,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _classRow(WeekClass item, String nowLabel) => Opacity(
    opacity: item.moved ? 0.6 : 1,
    child: Container(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      decoration: BoxDecoration(
        color: studentColors.surfaceSolid,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(
          color: item.today
              ? studentMint.withValues(alpha: 0.55)
              : studentColors.outlineVariant,
        ),
      ),
      child: Row(
        children: [
          SizedBox(
            width: 54,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  item.day,
                  style: TextStyle(
                    color: item.today ? studentMint : studentColors.textMuted,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                Text(
                  item.date,
                  style: TextStyle(
                    color: studentColors.textMuted,
                    fontSize: 12,
                  ),
                ),
              ],
            ),
          ),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  item.name,
                  style: const TextStyle(fontWeight: FontWeight.w700),
                ),
                Text(
                  item.line,
                  style: TextStyle(
                    color: studentColors.textMuted,
                    fontSize: 13,
                    decoration: item.moved ? TextDecoration.lineThrough : null,
                  ),
                ),
                if (item.note != null)
                  Text(
                    item.note!,
                    style: const TextStyle(
                      color: Color(0xFFFFB547),
                      fontSize: 13,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
              ],
            ),
          ),
          if (item.now) ...[
            const SizedBox(width: 8),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
              decoration: const ShapeDecoration(
                color: studentMint,
                shape: StadiumBorder(),
              ),
              child: Text(
                nowLabel,
                style: const TextStyle(
                  color: Color(0xFF062016),
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ),
          ],
        ],
      ),
    ),
  );
}

class _Facts extends StatelessWidget {
  const _Facts({required this.facts});

  final RoomFacts facts;

  @override
  Widget build(BuildContext context) => StudentCard(
    children: [
      Text(facts.title, style: studentHeading),
      for (final item in facts.items)
        Padding(
          padding: const EdgeInsets.only(top: 12),
          child: Row(
            children: [
              Icon(
                switch (item.icon) {
                  'exit' => Icons.meeting_room_outlined,
                  'point' => Icons.signpost_outlined,
                  _ => Icons.warning_amber_rounded,
                },
                color: item.icon == 'warning'
                    ? const Color(0xFFFFB547)
                    : studentColors.text,
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      item.label,
                      style: TextStyle(
                        color: studentColors.textMuted,
                        fontSize: 14,
                      ),
                    ),
                    Text(
                      item.value,
                      style: const TextStyle(
                        fontSize: 16,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
    ],
  );
}

class _Quiz extends StatefulWidget {
  const _Quiz({super.key, required this.quiz});

  final FireQuiz quiz;

  @override
  State<_Quiz> createState() => _QuizState();
}

class _QuizState extends State<_Quiz> {
  int? _picked;

  @override
  Widget build(BuildContext context) {
    final quiz = widget.quiz;
    return StudentCard(
      children: [
        Text(quiz.title, style: studentHeading),
        const SizedBox(height: 10),
        Text(quiz.question),
        for (final (index, answer) in quiz.answers.indexed)
          Padding(
            padding: const EdgeInsets.only(top: 8),
            child: OutlinedButton(
              onPressed: () => setState(() => _picked = index),
              style: OutlinedButton.styleFrom(
                alignment: Alignment.centerLeft,
                minimumSize: const Size.fromHeight(48),
                foregroundColor: studentColors.text,
                backgroundColor: _tint(index)?.withValues(alpha: 0.2),
                side: BorderSide(
                  color: _tint(index) ?? studentColors.outlineVariant,
                ),
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(12),
                ),
              ),
              child: Text(answer),
            ),
          ),
        if (_picked != null)
          Padding(
            padding: const EdgeInsets.only(top: 12),
            child: Text.rich(
              TextSpan(
                children: [
                  TextSpan(
                    text: _picked == quiz.right
                        ? '${quiz.rightLabel} '
                        : '${quiz.wrongLabel} ',
                    style: const TextStyle(fontWeight: FontWeight.w700),
                  ),
                  TextSpan(text: quiz.why),
                ],
              ),
            ),
          ),
      ],
    );
  }

  Color? _tint(int index) => _picked == null
      ? null
      : index == widget.quiz.right
      ? studentMint
      : index == _picked
      ? const Color(0xFFF97066)
      : null;
}
