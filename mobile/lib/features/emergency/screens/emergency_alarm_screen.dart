import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/auth/session_controller.dart';
import '../models/emergency_alarm.dart';
import '../services/alarm_watcher.dart';

const _red = Color(0xFFC4000F);
const _darkRed = Color(0xFF7A1A10);
const _green = Color(0xFF17803E);
const _mint = Color(0xFF3DDC97);

/// The fire alarm. While it rings it cannot be closed: the back button does nothing until the person presses
/// "I am safe", or holds "I need help" for two seconds (with five seconds to take it back).
class EmergencyAlarmScreen extends StatefulWidget {
  const EmergencyAlarmScreen({super.key, AlarmWatcher? watcher})
    : _watcher = watcher;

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
    final ringing = _watcher.alarm.ringing;
    final still = MediaQuery.maybeDisableAnimationsOf(context) ?? false;
    if (ringing && !still && !_pulse.isAnimating) {
      _pulse.repeat(reverse: true);
    } else if (!ringing && _pulse.isAnimating) {
      _pulse.stop();
    }
    if (mounted) setState(() {});
  }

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
          backgroundColor: !alarm.active
              ? const Color(0xFF0D1628)
              : status == 'safe' || status == 'confirmed'
              ? _green
              : status == 'help'
              ? _darkRed
              : Color.lerp(_red, const Color(0xFFE0352A), _pulse.value),
          body: child,
        ),
        child: SafeArea(
          child: !alarm.active
              ? _NoAlarm(onClose: _close)
              : _undoLeft != null
              ? _UndoCountdown(seconds: _undoLeft!, onUndo: _undo)
              : ListView(
                  padding: const EdgeInsets.fromLTRB(20, 24, 20, 32),
                  children: [
                    if (alarm.practice) const _Pill('PRACTICE DRILL'),
                    Text(
                      switch (status) {
                        'help' => 'Help is coming',
                        'safe' || 'confirmed' => 'You are safe',
                        _ => 'FIRE ALARM',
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
                      [
                        alarm.type,
                        if (alarm.room != null) 'in ${alarm.room}',
                      ].join(' '),
                      textAlign: TextAlign.center,
                      style: const TextStyle(color: Colors.white, fontSize: 18),
                    ),
                    if (alarm.musterPoint != null)
                      Padding(
                        padding: const EdgeInsets.only(top: 4),
                        child: Text(
                          'Go to ${alarm.musterPoint}',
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
                      ..._answerButtons(),
                      if (alarm.demoAssembly)
                        Padding(
                          padding: const EdgeInsets.only(top: 12),
                          child: _WhiteButton(
                            key: const Key('alarm-demo-assembly'),
                            label: 'I am at the assembly point (demo)',
                            onPressed: _sending
                                ? null
                                : () => _send(_watcher.markSafeAtAssemblyDemo),
                          ),
                        ),
                      const Padding(
                        padding: EdgeInsets.only(top: 12),
                        child: Text(
                          'Your location is read when you press I am safe, to check you are out. Only the safety team sees it.',
                          textAlign: TextAlign.center,
                          style: TextStyle(color: Colors.white70, fontSize: 12),
                        ),
                      ),
                    ],
                    if (status == 'help') ..._helpView(alarm),
                    if (status == 'safe' || status == 'confirmed')
                      _WhiteButton(label: 'Close', onPressed: _close),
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
                ),
        ),
      ),
    );
  }

  List<Widget> _answerButtons() => [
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
        label: const Text('I AM SAFE'),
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
              const Center(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      'I NEED HELP',
                      style: TextStyle(
                        color: _red,
                        fontSize: 26,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                    Text(
                      'Hold 2 seconds',
                      style: TextStyle(color: _red, fontSize: 14),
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
        'Everyone has been told you are in ${mine?.where ?? 'the building'}.',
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
                label: 'Yes',
                selected: mine?.answers[entry.key] == true,
                onTap: () => _send(() => _watcher.answer(entry.key, true)),
              ),
              const SizedBox(width: 8),
              _Choice(
                label: 'No',
                selected: mine?.answers[entry.key] == false,
                onTap: () => _send(() => _watcher.answer(entry.key, false)),
              ),
            ],
          ),
        ),
      const SizedBox(height: 12),
      if (alarm.tips.isNotEmpty)
        const Padding(
          padding: EdgeInsets.only(bottom: 6),
          child: Text(
            'What to do now',
            style: TextStyle(
              color: Colors.white,
              fontSize: 18,
              fontWeight: FontWeight.w800,
            ),
          ),
        ),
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
        child: const Text('I pressed it by mistake'),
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
    if (context.canPop()) {
      context.pop();
    } else {
      context.go(appSession.answersAlarmOnly ? '/alarm' : '/dashboard');
    }
  }
}

class _NoAlarm extends StatelessWidget {
  const _NoAlarm({required this.onClose});

  final VoidCallback onClose;

  @override
  Widget build(BuildContext context) {
    final student = appSession.answersAlarmOnly;
    return Padding(
      padding: const EdgeInsets.all(28),
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          const Icon(Icons.verified_user_rounded, color: _mint, size: 72),
          const SizedBox(height: 16),
          const Text(
            'No fire alarm now',
            style: TextStyle(
              color: Colors.white,
              fontSize: 30,
              fontWeight: FontWeight.w900,
            ),
          ),
          const SizedBox(height: 8),
          const Text(
            'If the alarm goes off, this phone rings until you answer.',
            textAlign: TextAlign.center,
            style: TextStyle(color: Colors.white70, fontSize: 16),
          ),
          const SizedBox(height: 28),
          if (student)
            TextButton(
              onPressed: () async {
                await appSession.expire();
                if (context.mounted) context.go('/login');
              },
              child: const Text('Log out'),
            )
          else
            _WhiteButton(label: 'Close', onPressed: onClose),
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
