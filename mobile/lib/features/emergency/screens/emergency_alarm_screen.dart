import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/auth/session_controller.dart';
import '../models/emergency_alarm.dart';
import '../services/alarm_watcher.dart';
import '../services/my_day_service.dart';
import '../widgets/student_home.dart';

const _red = Color(0xFFC4000F);
const _darkRed = Color(0xFF7A1A10);
const _green = Color(0xFF17803E);
const _mint = Color(0xFF3DDC97);

/// The fire alarm. While it rings it cannot be closed: the back button does nothing until the person presses
/// "I am safe", or holds "I need help" for two seconds (with five seconds to take it back).
class EmergencyAlarmScreen extends StatefulWidget {
  const EmergencyAlarmScreen({
    super.key,
    AlarmWatcher? watcher,
    this.myDayService,
  }) : _watcher = watcher;

  /// Today's classes, shown to a student while there is no alarm.
  final MyDayService? myDayService;

  final AlarmWatcher? _watcher;

  @override
  State<EmergencyAlarmScreen> createState() => _EmergencyAlarmScreenState();
}

class _EmergencyAlarmScreenState extends State<EmergencyAlarmScreen>
    with TickerProviderStateMixin {
  late final AlarmWatcher _watcher = widget._watcher ?? alarmWatcher;
  late final AnimationController _hold = AnimationController(
    vsync: this,
    duration: const Duration(seconds: 2),
  );
  late final AnimationController _pulse = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 900),
  );
  Timer? _undoTimer;
  int? _undoLeft;
  bool _sending = false;

  /// The roll call a student closed after answering "I am safe". Their page comes back while the alarm is still on.
  int? _closedCall;

  /// Assembly point changes this person has already tapped away.
  final Set<String> _seenNotices = {};

  @override
  void initState() {
    super.initState();
    _watcher.addListener(_changed);
    _hold.addStatusListener((status) {
      if (status == AnimationStatus.completed) _startUndo();
    });
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _changed();
  }

  void _changed() {
    if (!mounted) return;
    // Asked again, or marked as needing help: the alarm covers the page again.
    if (!_answeredSafe(_watcher.alarm)) _closedCall = null;
    final ringing = _watcher.alarm.ringing;
    final still = MediaQuery.maybeDisableAnimationsOf(context) ?? false;
    if (ringing && !still && !_pulse.isAnimating) {
      _pulse.repeat(reverse: true);
    } else if (!ringing && _pulse.isAnimating) {
      _pulse.stop();
    }
    if (mounted) setState(() {});
  }

  bool _answeredSafe(EmergencyAlarm alarm) =>
      alarm.active &&
      !alarm.ringing &&
      (alarm.myStatus == 'safe' || alarm.myStatus == 'confirmed');

  bool _closed(EmergencyAlarm alarm) =>
      _closedCall != null &&
      _closedCall == alarm.rollCallId &&
      _answeredSafe(alarm);

  void _startUndo() {
    HapticFeedback.heavyImpact();
    setState(() => _undoLeft = _watcher.alarm.undoSeconds);
    _undoTimer = Timer.periodic(const Duration(seconds: 1), (timer) {
      final left = (_undoLeft ?? 0) - 1;
      if (left <= 0) {
        timer.cancel();
        setState(() => _undoLeft = null);
        _send(_watcher.askForHelp);
      } else {
        setState(() => _undoLeft = left);
      }
    });
  }

  void _undo() {
    _undoTimer?.cancel();
    _hold.reset();
    setState(() => _undoLeft = null);
  }

  Future<void> _send(Future<void> Function() action) async {
    setState(() => _sending = true);
    try {
      await action();
    } catch (_) {
      // The watcher keeps the message; it is shown below the buttons.
    } finally {
      _hold.reset();
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  void dispose() {
    _watcher.removeListener(_changed);
    _undoTimer?.cancel();
    _hold.dispose();
    _pulse.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final alarm = _watcher.alarm;
    final status = alarm.myStatus;
    final waiting = alarm.active && alarm.ringing;

    return PopScope(
      // While the alarm rings, back does nothing: answer first.
      canPop: !waiting && _undoLeft == null,
      child: AnimatedBuilder(
        animation: _pulse,
        builder: (context, child) => Scaffold(
          backgroundColor: !alarm.active || _closed(alarm)
              ? const Color(0xFF0D1628)
              : status == 'safe' || status == 'confirmed'
              ? _green
              : status == 'help'
              ? _darkRed
              : Color.lerp(_red, const Color(0xFFE0352A), _pulse.value),
          body: child,
        ),
        child: SafeArea(
          child: Stack(
            children: [
              Positioned.fill(child: _body(alarm, status)),
              if (alarm.musterNotice != null &&
                  !_seenNotices.contains(alarm.musterNotice!.key))
                _MusterNoticeOverlay(
                  notice: alarm.musterNotice!,
                  showWay: alarm.t('show_way', 'Show me the way'),
                  onOk: () =>
                      setState(() => _seenNotices.add(alarm.musterNotice!.key)),
                ),
            ],
          ),
        ),
      ),
    );
  }

  /// Stops only the ringing on this phone, for this alarm. The alarm and its questions stay, and a new alarm
  /// rings again.
  Widget _silenceControl(EmergencyAlarm alarm) {
    if (!alarm.ringing) return const SizedBox.shrink();
    if (_watcher.silenced) {
      return Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: Text(
          alarm.t(
            'silenced',
            'Alarm sound off on this phone for this alarm. A new alarm will ring again.',
          ),
          key: const Key('alarm-silenced'),
          textAlign: TextAlign.center,
          style: const TextStyle(color: Colors.white70, fontSize: 13),
        ),
      );
    }
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Center(
        child: OutlinedButton.icon(
          key: const Key('alarm-silence'),
          onPressed: _watcher.silence,
          icon: const Icon(Icons.volume_off_rounded, color: Colors.white),
          label: Text(
            alarm.t('silence', 'Stop the alarm sound'),
            style: const TextStyle(color: Colors.white),
          ),
          style: OutlinedButton.styleFrom(
            side: const BorderSide(color: Colors.white70),
          ),
        ),
      ),
    );
  }

  Widget _languages(EmergencyAlarm alarm) => alarm.languages.length < 2
      ? const SizedBox.shrink()
      : Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: Wrap(
            alignment: WrapAlignment.center,
            spacing: 6,
            runSpacing: 6,
            children: [
              for (final entry in alarm.languages.entries)
                ChoiceChip(
                  key: Key('alarm-lang-${entry.key}'),
                  label: Text(entry.value),
                  selected: alarm.language == entry.key,
                  onSelected: _sending
                      ? null
                      : (_) => _send(() => _watcher.setLanguage(entry.key)),
                ),
            ],
          ),
        );

  /// What a student still has to know after closing the alarm: it is not over yet.
  String _stillOn(EmergencyAlarm alarm) => [
    alarm.t(
      'alarm_still_on',
      'The fire alarm is still on. Do not go back in until staff say it is safe.',
    ),
    ?alarm.musterChanged,
    if (alarm.musterChanged == null && alarm.musterPoint != null)
      alarm
          .t('go_to', 'Go to :place.')
          .replaceAll(':place', alarm.musterPoint!),
    ?alarm.stayOut,
  ].join('\n');

  Widget _body(EmergencyAlarm alarm, String status) =>
      !alarm.active || _closed(alarm)
      ? appSession.answersAlarmOnly
            // Drawn inside this screen, scanner and settings included, so a new alarm always covers them.
            ? StudentHome(
                title: alarm.active
                    ? alarm.t('you_are_safe', 'You are safe')
                    : alarm.t('no_alarm', 'No fire alarm now'),
                hint: alarm.active
                    ? _stillOn(alarm)
                    : alarm.t(
                        'no_alarm_hint_app',
                        'If the alarm goes off, this phone rings until you answer.',
                      ),
                language: alarm.language,
                onLanguage: _watcher.setLanguage,
                service: widget.myDayService,
              )
            : _NoAlarm(
                onClose: _close,
                alarm: alarm,
                languages: _languages(alarm),
              )
      : _undoLeft != null
      ? _UndoCountdown(seconds: _undoLeft!, onUndo: _undo)
      : ListView(
          padding: const EdgeInsets.fromLTRB(20, 24, 20, 32),
          children: [
            _languages(alarm),
            _silenceControl(alarm),
            if (alarm.practice)
              _Pill(alarm.t('practice', 'Practice drill').toUpperCase()),
            Text(
              switch (status) {
                'help' => alarm.t('help_coming', 'Help is coming'),
                'safe' ||
                'confirmed' => alarm.t('you_are_safe', 'You are safe'),
                _ => alarm.t('fire_alarm', 'FIRE ALARM'),
              },
              textAlign: TextAlign.center,
              style: const TextStyle(
                color: Colors.white,
                fontSize: 38,
                fontWeight: FontWeight.w900,
              ),
            ),
            const SizedBox(height: 8),
            Text(
              alarm.room == null
                  ? alarm.typeLabel ?? alarm.type
                  : alarm
                        .t('where', ':type in :room')
                        .replaceAll(':type', alarm.typeLabel ?? alarm.type)
                        .replaceAll(':room', alarm.room!),
              textAlign: TextAlign.center,
              style: const TextStyle(color: Colors.white, fontSize: 18),
            ),
            if (alarm.musterPoint != null)
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: Text(
                  alarm
                      .t('go_to', 'Go to :place.')
                      .replaceAll(':place', alarm.musterPoint!),
                  textAlign: TextAlign.center,
                  style: const TextStyle(
                    color: Colors.white,
                    fontSize: 18,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
            if (alarm.musterChanged != null)
              _Banner(
                alarm.musterChanged!,
                key: const Key('alarm-muster-changed'),
                warning: true,
              ),
            if (alarm.recheck != null) _Banner(alarm.recheck!),
            const SizedBox(height: 24),
            if (status == 'waiting' || status == 'recheck') ...[
              ..._answerButtons(alarm),
              if (alarm.demoAssembly)
                Padding(
                  padding: const EdgeInsets.only(top: 12),
                  child: _WhiteButton(
                    key: const Key('alarm-demo-assembly'),
                    label: alarm.t(
                      'demo_assembly',
                      'I am at the assembly point (demo)',
                    ),
                    onPressed: _sending
                        ? null
                        : () => _send(_watcher.markSafeAtAssemblyDemo),
                  ),
                ),
              Padding(
                padding: const EdgeInsets.only(top: 12),
                child: Text(
                  alarm.t(
                    'location_note',
                    'Your location is read when you press I am safe, to check you are out. Only the safety team sees it.',
                  ),
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: Colors.white70, fontSize: 12),
                ),
              ),
            ],
            if (status == 'help') ..._helpView(alarm),
            if (status == 'safe' || status == 'confirmed')
              _WhiteButton(label: alarm.t('close', 'Close'), onPressed: _close),
            if (_watcher.error != null)
              Padding(
                padding: const EdgeInsets.only(top: 12),
                child: Text(
                  _watcher.error!,
                  textAlign: TextAlign.center,
                  style: const TextStyle(
                    color: Colors.white,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
            if (alarm.stayOut != null) _Banner(alarm.stayOut!),
            if (alarm.responder && alarm.helpRequests.isNotEmpty)
              ..._responderList(alarm.helpRequests),
          ],
        );

  List<Widget> _answerButtons(EmergencyAlarm alarm) => [
    SizedBox(
      height: 110,
      child: FilledButton.icon(
        key: const Key('alarm-safe'),
        style: FilledButton.styleFrom(
          backgroundColor: _mint,
          foregroundColor: const Color(0xFF062016),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(24),
          ),
          textStyle: const TextStyle(fontSize: 26, fontWeight: FontWeight.w900),
        ),
        onPressed: _sending ? null : () => _send(_watcher.markSafe),
        icon: const Icon(Icons.check_rounded, size: 34),
        label: Text(alarm.t('i_am_safe', 'I am safe').toUpperCase()),
      ),
    ),
    const SizedBox(height: 16),
    // Held, not tapped, so a pocket press does not send for help.
    GestureDetector(
      key: const Key('alarm-help'),
      onLongPressStart: (_) {
        if (!_sending) _hold.forward(from: 0);
      },
      onLongPressEnd: (_) {
        if (_hold.status != AnimationStatus.completed) _hold.reverse();
      },
      onLongPressCancel: () {
        if (_hold.status != AnimationStatus.completed) _hold.reverse();
      },
      child: AnimatedBuilder(
        animation: _hold,
        builder: (context, _) => Container(
          height: 110,
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(24),
          ),
          clipBehavior: Clip.antiAlias,
          child: Stack(
            children: [
              FractionallySizedBox(
                widthFactor: _hold.value,
                child: Container(color: const Color(0xFFFFC2BD)),
              ),
              Center(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      alarm.t('i_need_help', 'I need help').toUpperCase(),
                      style: const TextStyle(
                        color: _red,
                        fontSize: 26,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                    Text(
                      alarm.t('hold', 'Hold 2 seconds'),
                      style: const TextStyle(color: _red, fontSize: 14),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    ),
  ];

  List<Widget> _helpView(EmergencyAlarm alarm) {
    final mine = alarm.myHelp;
    return [
      Text(
        mine?.room == null
            ? alarm.t('told', 'Everyone has been told.')
            : alarm
                  .t('told_where', 'Everyone has been told you are in :room.')
                  .replaceAll(':room', mine!.where),
        textAlign: TextAlign.center,
        style: const TextStyle(color: Colors.white, fontSize: 17),
      ),
      const SizedBox(height: 16),
      for (final entry in alarm.questions.entries)
        Padding(
          padding: const EdgeInsets.only(bottom: 10),
          child: Row(
            children: [
              Expanded(
                child: Text(
                  entry.value,
                  style: const TextStyle(
                    color: Colors.white,
                    fontSize: 18,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
              _Choice(
                label: alarm.t('yes', 'Yes'),
                selected: mine?.answers[entry.key] == true,
                onTap: () => _send(() => _watcher.answer(entry.key, true)),
              ),
              const SizedBox(width: 8),
              _Choice(
                label: alarm.t('no', 'No'),
                selected: mine?.answers[entry.key] == false,
                onTap: () => _send(() => _watcher.answer(entry.key, false)),
              ),
            ],
          ),
        ),
      const SizedBox(height: 12),
      if (alarm.tips.isNotEmpty)
        Padding(
          padding: const EdgeInsets.only(bottom: 6),
          child: Text(
            alarm.t('what_now', 'What to do now'),
            style: const TextStyle(
              color: Colors.white,
              fontSize: 18,
              fontWeight: FontWeight.w800,
            ),
          ),
        ),
      // With pictures when the server sent them, so the step is seen before it is read.
      if (alarm.steps.isNotEmpty)
        for (final (index, step) in alarm.steps.indexed)
          _StepCard(number: index + 1, step: step)
      else
        for (final (index, tip) in alarm.tips.indexed)
          Padding(
            padding: const EdgeInsets.only(bottom: 6),
            child: Text(
              '${index + 1}.  $tip',
              style: const TextStyle(
                color: Colors.white,
                fontSize: 16,
                fontWeight: FontWeight.w600,
                height: 1.35,
              ),
            ),
          ),
      const SizedBox(height: 20),
      OutlinedButton(
        key: const Key('alarm-mistake'),
        style: OutlinedButton.styleFrom(
          foregroundColor: Colors.white,
          side: const BorderSide(color: Colors.white, width: 2),
          minimumSize: const Size.fromHeight(52),
        ),
        onPressed: _sending ? null : () => _send(_watcher.cancelHelp),
        child: Text(alarm.t('mistake', 'I pressed it by mistake')),
      ),
    ];
  }

  List<Widget> _responderList(List<HelpRequest> requests) => [
    const SizedBox(height: 24),
    const Text(
      'Needs help',
      style: TextStyle(
        color: Colors.white,
        fontSize: 20,
        fontWeight: FontWeight.w800,
      ),
    ),
    for (final help in requests)
      Card(
        color: Colors.white,
        margin: const EdgeInsets.only(top: 10),
        child: ListTile(
          title: Text(
            help.name ?? 'Someone',
            style: const TextStyle(fontWeight: FontWeight.w800),
          ),
          subtitle: Text(
            [
              help.where,
              if (help.answers['trapped'] == true) 'TRAPPED',
              if (help.answers['injured'] == true) 'HURT',
              if (help.answers['breathing'] == true) 'HARD TO BREATHE',
              if (help.noReply) 'NO REPLY',
            ].join(' · '),
          ),
          trailing: Wrap(
            spacing: 4,
            children: [
              if (help.latitude != null)
                IconButton(
                  tooltip: 'Map',
                  icon: const Icon(Icons.map_outlined),
                  onPressed: () => launchUrl(
                    Uri.parse(
                      'https://maps.google.com/?q=${help.latitude},${help.longitude}',
                    ),
                    mode: LaunchMode.externalApplication,
                  ),
                ),
              if (help.phone != null && help.phone!.isNotEmpty)
                IconButton(
                  tooltip: 'Call',
                  icon: const Icon(Icons.call),
                  onPressed: () => launchUrl(
                    Uri.parse(
                      'tel:${help.phone!.replaceAll(RegExp(r'[^0-9+]'), '')}',
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
  ];

  void _close() {
    if (appSession.answersAlarmOnly) {
      // A student's app has no other page: their own page is drawn here in place of the alarm.
      setState(() => _closedCall = _watcher.alarm.rollCallId);
      return;
    }
    if (context.canPop()) {
      context.pop();
    } else {
      context.go('/dashboard');
    }
  }
}

class _NoAlarm extends StatelessWidget {
  const _NoAlarm({
    required this.onClose,
    required this.alarm,
    required this.languages,
  });

  final VoidCallback onClose;
  final EmergencyAlarm alarm;
  final Widget languages;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: ListView(
        shrinkWrap: true,
        padding: const EdgeInsets.all(28),
        children: [
          languages,
          const Icon(Icons.verified_user_rounded, color: _mint, size: 72),
          const SizedBox(height: 16),
          Text(
            alarm.t('no_alarm', 'No fire alarm now'),
            textAlign: TextAlign.center,
            style: const TextStyle(
              color: Colors.white,
              fontSize: 30,
              fontWeight: FontWeight.w900,
            ),
          ),
          const SizedBox(height: 8),
          Text(
            alarm.t(
              'no_alarm_hint_app',
              'If the alarm goes off, this phone rings until you answer.',
            ),
            textAlign: TextAlign.center,
            style: const TextStyle(color: Colors.white70, fontSize: 16),
          ),
          const SizedBox(height: 28),
          _WhiteButton(label: alarm.t('close', 'Close'), onPressed: onClose),
        ],
      ),
    );
  }
}

class _UndoCountdown extends StatelessWidget {
  const _UndoCountdown({required this.seconds, required this.onUndo});

  final int seconds;
  final VoidCallback onUndo;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.all(28),
    child: Column(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        const Text(
          'Sending for help in',
          style: TextStyle(color: Colors.white, fontSize: 22),
        ),
        Text(
          '$seconds',
          style: const TextStyle(
            color: Colors.white,
            fontSize: 120,
            fontWeight: FontWeight.w900,
          ),
        ),
        const SizedBox(height: 24),
        _WhiteButton(
          key: const Key('alarm-undo'),
          label: 'Cancel, I am OK',
          onPressed: onUndo,
        ),
      ],
    ),
  );
}

class _WhiteButton extends StatelessWidget {
  const _WhiteButton({super.key, required this.label, required this.onPressed});

  final String label;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) => SizedBox(
    width: double.infinity,
    height: 64,
    child: FilledButton(
      style: FilledButton.styleFrom(
        backgroundColor: Colors.white,
        foregroundColor: _darkRed,
        textStyle: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
      ),
      onPressed: onPressed,
      child: Text(label),
    ),
  );
}

class _Choice extends StatelessWidget {
  const _Choice({
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => SizedBox(
    width: 76,
    height: 48,
    child: OutlinedButton(
      style: OutlinedButton.styleFrom(
        backgroundColor: selected ? Colors.white : Colors.transparent,
        foregroundColor: selected ? _darkRed : Colors.white,
        side: const BorderSide(color: Colors.white, width: 2),
      ),
      onPressed: onTap,
      child: Text(label, style: const TextStyle(fontWeight: FontWeight.w800)),
    ),
  );
}

class _Pill extends StatelessWidget {
  const _Pill(this.text);

  final String text;

  @override
  Widget build(BuildContext context) => Center(
    child: Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
      decoration: BoxDecoration(
        color: const Color(0xFFFFB547),
        borderRadius: BorderRadius.circular(99),
      ),
      child: Text(text, style: const TextStyle(fontWeight: FontWeight.w900)),
    ),
  );
}

class _Banner extends StatelessWidget {
  const _Banner(this.text, {super.key, this.warning = false});

  final String text;

  /// Yellow, for news that changes where to go.
  final bool warning;

  @override
  Widget build(BuildContext context) => Container(
    margin: const EdgeInsets.only(top: 20),
    padding: const EdgeInsets.all(14),
    decoration: BoxDecoration(
      color: warning
          ? const Color(0xFFFFC53D)
          : Colors.black.withValues(alpha: 0.25),
      borderRadius: BorderRadius.circular(14),
    ),
    child: Text(
      text,
      style: TextStyle(
        color: warning ? const Color(0xFF1A1300) : Colors.white,
        fontSize: 16,
        fontWeight: FontWeight.w700,
      ),
    ),
  );
}

/// One self-rescue step: its picture first, then the words.
class _StepCard extends StatelessWidget {
  const _StepCard({required this.number, required this.step});

  final int number;
  final SafetyStep step;

  @override
  Widget build(BuildContext context) => Container(
    margin: const EdgeInsets.only(bottom: 8),
    padding: const EdgeInsets.all(8),
    decoration: BoxDecoration(
      color: Colors.black.withValues(alpha: 0.2),
      borderRadius: BorderRadius.circular(14),
    ),
    child: Row(
      children: [
        ClipRRect(
          borderRadius: BorderRadius.circular(10),
          child: Image.asset(
            step.asset,
            width: 72,
            height: 72,
            errorBuilder: (_, _, _) => const SizedBox(width: 72, height: 72),
          ),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Text(
            '$number.  ${step.text}',
            style: const TextStyle(
              color: Colors.white,
              fontSize: 16,
              fontWeight: FontWeight.w600,
              height: 1.35,
            ),
          ),
        ),
      ],
    ),
  );
}

/// "Assembly point changed" over the whole screen, flashing, until the person taps that they read it.
class _MusterNoticeOverlay extends StatelessWidget {
  const _MusterNoticeOverlay({
    required this.notice,
    required this.showWay,
    required this.onOk,
  });

  final MusterNotice notice;
  final String showWay;
  final VoidCallback onOk;

  @override
  Widget build(BuildContext context) => Positioned.fill(
    child: ColoredBox(
      key: const Key('alarm-muster-notice'),
      color: Colors.black.withValues(alpha: 0.75),
      child: Center(
        child: Container(
          margin: const EdgeInsets.all(20),
          padding: const EdgeInsets.fromLTRB(22, 26, 22, 22),
          decoration: BoxDecoration(
            color: const Color(0xFFFFC53D),
            border: Border.all(color: const Color(0xFF1A1300), width: 6),
            borderRadius: BorderRadius.circular(22),
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(
                Icons.signpost_rounded,
                size: 56,
                color: Color(0xFF1A1300),
              ),
              const SizedBox(height: 10),
              Text(
                notice.title,
                textAlign: TextAlign.center,
                style: const TextStyle(
                  color: Color(0xFF1A1300),
                  fontSize: 26,
                  fontWeight: FontWeight.w900,
                ),
              ),
              const SizedBox(height: 10),
              Text(
                notice.body,
                textAlign: TextAlign.center,
                style: const TextStyle(
                  color: Color(0xFF1A1300),
                  fontSize: 20,
                  fontWeight: FontWeight.w700,
                ),
              ),
              if (notice.map != null)
                TextButton(
                  onPressed: () => launchUrl(
                    Uri.parse(notice.map!),
                    mode: LaunchMode.externalApplication,
                  ),
                  child: Text(
                    showWay,
                    style: const TextStyle(
                      color: Color(0xFF1A1300),
                      fontWeight: FontWeight.w800,
                      decoration: TextDecoration.underline,
                    ),
                  ),
                ),
              const SizedBox(height: 10),
              SizedBox(
                width: double.infinity,
                height: 58,
                child: FilledButton(
                  key: const Key('alarm-muster-ok'),
                  style: FilledButton.styleFrom(
                    backgroundColor: const Color(0xFF1A1300),
                    foregroundColor: const Color(0xFFFFC53D),
                    textStyle: const TextStyle(
                      fontSize: 18,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                  onPressed: onOk,
                  child: Text(notice.button, textAlign: TextAlign.center),
                ),
              ),
            ],
          ),
        ),
      ),
    ),
  );
}
