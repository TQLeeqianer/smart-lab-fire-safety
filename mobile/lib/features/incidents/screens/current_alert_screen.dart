import 'dart:async';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/control_deck.dart';
import '../../alerts/models/alert_briefing.dart';
import '../../alerts/models/alert_event.dart';
import '../../alerts/screens/alert_briefing_cards.dart';
import '../../alerts/screens/alert_detail_screen.dart';
import '../../alerts/services/alert_service.dart';
import '../../dashboard/services/monitoring_service.dart';

/// The alert that needs attention right now, in plain words: where it is, how far the response has got,
/// what to do next, who is still in the room, and the buttons to take it on and close it.
class CurrentAlertScreen extends StatefulWidget {
  const CurrentAlertScreen({
    super.key,
    this.alertService,
    this.monitoringService,
  });

  final AlertService? alertService;
  final MonitoringService? monitoringService;

  @override
  State<CurrentAlertScreen> createState() => _CurrentAlertScreenState();
}

class _CurrentAlertScreenState extends State<CurrentAlertScreen> {
  late final AlertService _alertService;
  late final MonitoringService _monitoringService;
  List<AlertEvent> _open = const [];
  AlertEvent? _alert;
  int? _chosenId;
  List<RollCallStatus> _rollCalls = const [];
  bool _loading = true;
  bool _busy = false;
  String? _error;
  Timer? _refreshTimer;

  @override
  void initState() {
    super.initState();
    _alertService = widget.alertService ?? LaravelAlertService();
    _monitoringService = widget.monitoringService ?? LaravelMonitoringService();
    _load();
    _refreshTimer = Timer.periodic(
      const Duration(seconds: 15),
      (_) => _load(quiet: true),
    );
  }

  @override
  void dispose() {
    _refreshTimer?.cancel();
    super.dispose();
  }

  /// Real alarms first, then early warnings, then practice alerts; newest first within each.
  static int _priority(AlertEvent alert) => alert.isPractice
      ? 2
      : alert.isEarlyWarning
      ? 1
      : 0;

  Future<void> _load({bool quiet = false}) async {
    if (!quiet) setState(() => _error = null);
    try {
      final alerts = await _alertService.fetchAlerts();
      final open = alerts.where((alert) => alert.isOpen).toList()
        ..sort((a, b) {
          final byPriority = _priority(a).compareTo(_priority(b));
          return byPriority != 0
              ? byPriority
              : b.triggeredAt.compareTo(a.triggeredAt);
        });
      final pick =
          open.where((alert) => alert.id == _chosenId).firstOrNull ??
          open.firstOrNull;
      AlertEvent? detail;
      if (pick != null) {
        try {
          detail = await _alertService.fetchAlert(pick.id);
        } on AlertException {
          detail = pick;
        }
      }
      var rollCalls = const <RollCallStatus>[];
      try {
        rollCalls = (await _monitoringService.fetchDashboard()).rollCalls;
      } catch (_) {
        // The alert is still worth showing without the roll call.
      }
      if (!mounted) return;
      setState(() {
        _open = open;
        _alert = detail;
        _rollCalls = rollCalls;
        _error = null;
      });
    } on AlertException catch (error) {
      if (mounted && !quiet) setState(() => _error = error.message);
    } catch (_) {
      if (mounted && !quiet) {
        setState(() => _error = 'Could not load the current alert.');
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _choose(AlertEvent alert) {
    setState(() {
      _chosenId = alert.id;
      _loading = true;
    });
    _load();
  }

  Future<void> _takeOn() async {
    final alert = _alert;
    if (alert == null) return;
    setState(() => _busy = true);
    try {
      await _alertService.acknowledge(alert, 'Responding from the phone.');
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('The team can see you are responding.')),
        );
      }
      await _load(quiet: true);
    } on AlertException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _close() async {
    final alert = _alert;
    if (alert == null || _alertService is! ResolvableAlertService) return;
    final choice = await showDialog<(String, String)>(
      context: context,
      builder: (_) => const CloseAlertDialog(),
    );
    if (choice == null || !mounted) return;
    setState(() => _busy = true);
    try {
      await (_alertService as ResolvableAlertService).resolve(
        alert,
        resolutionType: choice.$1,
        remarks: choice.$2,
      );
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(const SnackBar(content: Text('Alert closed.')));
      }
      _chosenId = null;
      await _load(quiet: true);
    } on AlertException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _openDetails() async {
    final alert = _alert;
    if (alert == null) return;
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) =>
            AlertDetailScreen(alert: alert, alertService: _alertService),
      ),
    );
    if (mounted) await _load(quiet: true);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Current alert')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(onRefresh: _load, child: _body(context)),
    );
  }

  Widget _body(BuildContext context) {
    if (_error != null) {
      return ListView(
        padding: const EdgeInsets.all(24),
        children: [
          const SizedBox(height: 80),
          Icon(Icons.cloud_off_outlined, size: 48, color: AppColors.textMuted),
          const SizedBox(height: 12),
          Text(_error!, textAlign: TextAlign.center),
          const SizedBox(height: 12),
          Center(
            child: OutlinedButton(
              onPressed: _load,
              child: const Text('Try again'),
            ),
          ),
        ],
      );
    }
    final alert = _alert;
    if (alert == null) return const _AllClear();

    final briefing = alert.briefing;
    final room = briefing?.room ?? alert.nodeLocation ?? 'Unknown room';
    final rollCall = _rollCallFor(alert);
    final canClose =
        alert.alertStatus == 'Acknowledged' &&
        (briefing?.canClose ?? false) &&
        _alertService is ResolvableAlertService;
    final others = _open.where((item) => item.id != alert.id).toList();

    return ListView(
      // Each alert keeps its own scroll position, so switching alerts starts at the top.
      key: PageStorageKey('current-alert-${alert.id}'),
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 108),
      children: [
        _AlertHeader(
          alert: alert,
          room: room,
          building: briefing?.building,
          busy: _busy,
          onTakeOn: _takeOn,
        ),
        if (briefing != null && briefing.steps.isNotEmpty) ...[
          const SizedBox(height: 20),
          ResponseProgress(steps: briefing.steps),
        ],
        if (briefing?.escalation != null) ...[
          const SizedBox(height: 12),
          EscalationNote(escalation: briefing!.escalation!),
        ],
        const SizedBox(height: 20),
        _WhatToDo(
          steps: _todo(alert, room, rollCall),
          isNew: alert.alertStatus == 'New',
          canClose: canClose,
          busy: _busy,
          onTakeOn: _takeOn,
          onClose: _close,
        ),
        if (briefing != null && briefing.responders.isNotEmpty) ...[
          const SizedBox(height: 16),
          _Responders(responders: briefing.responders),
        ],
        if (rollCall != null) ...[
          const SizedBox(height: 16),
          _RollCallCard(rollCall: rollCall),
        ],
        if (briefing != null && briefing.peopleInside.isNotEmpty) ...[
          const SizedBox(height: 16),
          PeopleInsideCard(people: briefing.peopleInside),
        ],
        if (briefing?.advice != null &&
            alert.alertType != 'Sensor Offline') ...[
          const SizedBox(height: 16),
          FireAdviceCard(advice: briefing!.advice!),
        ],
        const SizedBox(height: 16),
        OutlinedButton.icon(
          key: const Key('open-alert-details'),
          onPressed: _openDetails,
          icon: const Icon(Icons.article_outlined),
          label: const Text('See all details and notes'),
        ),
        if (others.isNotEmpty) ...[
          const SizedBox(height: 24),
          Text(
            'Other open alerts (${others.length})',
            style: Theme.of(context).textTheme.titleMedium,
          ),
          const SizedBox(height: 8),
          for (final other in others)
            Card(
              child: ListTile(
                leading: Icon(
                  other.isEarlyWarning
                      ? Icons.trending_up
                      : Icons.warning_amber_rounded,
                  color: other.isEarlyWarning
                      ? AppColors.warning
                      : AppColors.danger,
                ),
                title: Text(other.alertType),
                subtitle: Text(
                  [
                    other.briefing?.room ??
                        other.nodeLocation ??
                        'Unknown room',
                    DateFormat('HH:mm').format(other.triggeredAt),
                    if (other.isPractice) 'practice',
                  ].join(' · '),
                ),
                trailing: const Icon(Icons.chevron_right),
                onTap: () => _choose(other),
              ),
            ),
        ],
      ],
    );
  }

  RollCallStatus? _rollCallFor(AlertEvent alert) {
    final room = alert.briefing?.room;
    return _rollCalls
            .where(
              (call) =>
                  call.alertType == alert.alertType &&
                  (room == null || call.alertRoom == room),
            )
            .firstOrNull ??
        (alert.isPractice
            ? null
            : _rollCalls.where((call) => !call.practice).firstOrNull);
  }

  /// The next steps, written the way a person would say them.
  List<_Step> _todo(AlertEvent alert, String room, RollCallStatus? rollCall) {
    final briefing = alert.briefing;
    final responding = alert.alertStatus != 'New';
    final stillInside =
        briefing?.peopleInside
            .where((person) => person.left == null)
            .toList() ??
        const <PersonInside>[];
    final advice = briefing?.advice;
    return [
      _Step(
        'Tell the team you are responding',
        done: responding,
        detail: responding
            ? (briefing?.responders.isNotEmpty ?? false)
                  ? '${briefing!.responders.first.name} is responding.'
                  : 'Someone is responding.'
            : 'Slide "I\'m responding" at the top so the team knows.',
      ),
      if (alert.alertType == 'Sensor Offline')
        _Step(
          'Check the sensor in $room',
          detail: 'Make sure it has power and Wi-Fi. Nothing else needs doing.',
        )
      else
        _Step(
          'Go and look at $room',
          detail: alert.isEarlyWarning
              ? 'Readings are rising but have not reached the alarm level yet.'
              : 'Check for smoke, heat or fire before going in.',
        ),
      if (stillInside.isNotEmpty)
        _Step(
          'Get ${stillInside.length == 1 ? '1 person' : '${stillInside.length} people'} out of $room',
          detail: stillInside.map((person) => person.name).join(', '),
          urgent: true,
        ),
      if (advice != null && alert.alertType != 'Sensor Offline')
        _Step(
          advice.water
              ? 'If there is a fire: ${advice.extinguisher}'
              : 'If there is a fire: ${advice.extinguisher}. Do not use water.',
          detail: advice.leave,
          urgent: !advice.water,
        ),
      if (rollCall != null)
        _Step(
          'Count people at ${rollCall.point}',
          detail:
              '${rollCall.safe} safe'
              '${rollCall.needsHelp.isEmpty ? '' : ', ${rollCall.needsHelp.length} need help'}'
              '${rollCall.missing.isEmpty ? '' : ', ${rollCall.missing.length} on duty not checked in yet'}.',
          done:
              rollCall.needsHelp.isEmpty &&
              rollCall.missing.isEmpty &&
              rollCall.inside.isEmpty,
        ),
      _Step(
        'Close the alert once it is safe',
        detail:
            'Say whether it was a real fire or a false alarm, and what happened.',
        done: !alert.isOpen,
      ),
    ];
  }
}

class _Step {
  const _Step(
    this.title, {
    required this.detail,
    this.done = false,
    this.urgent = false,
  });

  final String title;
  final String detail;
  final bool done;
  final bool urgent;
}

/// The red hero: one big word for what happened, where, and the slide to take it on.
class _AlertHeader extends StatelessWidget {
  const _AlertHeader({
    required this.alert,
    required this.room,
    required this.busy,
    required this.onTakeOn,
    this.building,
  });

  final AlertEvent alert;
  final String room;
  final String? building;
  final bool busy;
  final VoidCallback onTakeOn;

  String get _word {
    final type = alert.alertType;
    if (type.contains('Flame')) return 'Fire.';
    if (type.contains('Smoke')) return 'Smoke.';
    if (type.contains('Temperature') || type.contains('Heat')) return 'Heat.';
    if (type.contains('Offline')) return 'Offline.';
    return 'Alert.';
  }

  @override
  Widget build(BuildContext context) {
    final minutes = DateTime.now().difference(alert.triggeredAt).inMinutes;
    final warning = alert.isEarlyWarning;
    final bg = warning ? DeckColors.watch : DeckColors.alarm;
    final fg = warning ? DeckColors.ink : Colors.white;
    final soft = fg.withValues(alpha: 0.8);
    final isNew = alert.alertStatus == 'New';

    Widget chip(String label, {bool strong = false}) => Container(
      padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 6),
      decoration: BoxDecoration(
        color: strong ? fg : fg.withValues(alpha: 0.16),
        borderRadius: BorderRadius.circular(99),
      ),
      child: Text(
        label,
        style: TextStyle(
          color: strong ? bg : fg,
          fontSize: 12,
          fontWeight: FontWeight.w700,
        ),
      ),
    );

    return Container(
      padding: const EdgeInsets.fromLTRB(20, 18, 20, 20),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(14),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Wrap(
            spacing: 6,
            runSpacing: 6,
            children: [
              chip(
                isNew ? 'Nobody responding yet' : 'Someone is responding',
                strong: !isNew,
              ),
              if (warning) chip('Early warning'),
              if (alert.isPractice) chip('Practice'),
            ],
          ),
          const SizedBox(height: 26),
          OneLineWord(
            child: Text(
              _word,
              style: TextStyle(
                color: fg,
                fontSize: 80,
                height: 0.9,
                fontWeight: FontWeight.w800,
                letterSpacing: -4.4,
              ),
            ),
          ),
          const SizedBox(height: 14),
          Text(
            alert.alertType,
            style: TextStyle(
              color: fg,
              fontSize: 20,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            building == null ? room : '$room, $building',
            style: TextStyle(
              color: fg,
              fontSize: 16,
              fontWeight: FontWeight.w600,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            'Started at ${DateFormat('HH:mm').format(alert.triggeredAt)}'
            '${minutes < 1
                ? ', just now'
                : minutes < 120
                ? ', $minutes min ago'
                : ''}',
            style: TextStyle(color: soft, fontSize: 14),
          ),
          if (isNew) ...[
            const SizedBox(height: 20),
            SlideToConfirm(
              key: const Key('take-on-alert'),
              label: "Slide · I'm responding",
              enabled: !busy,
              onConfirmed: onTakeOn,
              trackColor: fg.withValues(alpha: 0.18),
              knobColor: fg,
              iconColor: bg,
              textColor: fg,
            ),
          ],
        ],
      ),
    );
  }
}

class _WhatToDo extends StatelessWidget {
  const _WhatToDo({
    required this.steps,
    required this.isNew,
    required this.canClose,
    required this.busy,
    required this.onTakeOn,
    required this.onClose,
  });

  final List<_Step> steps;
  final bool isNew;
  final bool canClose;
  final bool busy;
  final VoidCallback onTakeOn;
  final VoidCallback onClose;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(14),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('What to do now', style: text.titleMedium),
          const SizedBox(height: 10),
          for (final step in steps)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Icon(
                    step.done
                        ? Icons.check_circle
                        : step.urgent
                        ? Icons.error_outline
                        : Icons.radio_button_unchecked,
                    size: 22,
                    color: step.done
                        ? AppColors.success
                        : step.urgent
                        ? AppColors.danger
                        : AppColors.textMuted,
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          step.title,
                          style: text.titleSmall?.copyWith(
                            decoration: step.done
                                ? TextDecoration.lineThrough
                                : null,
                            color: step.done ? AppColors.textMuted : null,
                          ),
                        ),
                        Text(
                          step.detail,
                          style: text.bodySmall?.copyWith(
                            color: AppColors.textMuted,
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          if (!isNew && canClose)
            SizedBox(
              width: double.infinity,
              height: 52,
              child: FilledButton.icon(
                key: const Key('close-current-alert'),
                onPressed: busy ? null : onClose,
                icon: const Icon(Icons.task_alt),
                label: const Text('Close alert'),
              ),
            ),
        ],
      ),
    );
  }
}

class _Responders extends StatelessWidget {
  const _Responders({required this.responders});

  final List<Responder> responders;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(14),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Who is responding',
            style: Theme.of(context).textTheme.titleMedium,
          ),
          const SizedBox(height: 8),
          for (final person in responders)
            Padding(
              padding: const EdgeInsets.only(bottom: 4),
              child: Row(
                children: [
                  Icon(Icons.person, size: 18, color: AppColors.success),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      person.at == null
                          ? person.name
                          : '${person.name}, since ${DateFormat('HH:mm').format(person.at!)}',
                    ),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

class _RollCallCard extends StatelessWidget {
  const _RollCallCard({required this.rollCall});

  final RollCallStatus rollCall;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    Widget count(String label, int value, Color color) => Expanded(
      child: Column(
        children: [
          Text(
            '$value',
            style: text.headlineSmall?.copyWith(
              color: color,
              fontWeight: FontWeight.w700,
            ),
          ),
          Text(label, textAlign: TextAlign.center, style: text.bodySmall),
        ],
      ),
    );
    final lookFor = [
      ...rollCall.needsHelp,
      ...rollCall.inside,
      ...rollCall.missing,
    ];
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(14),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('Roll call at ${rollCall.point}', style: text.titleMedium),
          const SizedBox(height: 10),
          Row(
            children: [
              count('Safe', rollCall.safe, AppColors.success),
              count('Need help', rollCall.needsHelp.length, AppColors.danger),
              count('Still in a lab', rollCall.inside.length, AppColors.danger),
              count(
                'Not checked in',
                rollCall.missing.length,
                AppColors.warning,
              ),
            ],
          ),
          if (lookFor.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text('Look for: ${lookFor.join(', ')}'),
          ],
        ],
      ),
    );
  }
}

class _AllClear extends StatelessWidget {
  const _AllClear();

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(24),
      children: [
        const SizedBox(height: 80),
        Icon(Icons.verified_outlined, size: 64, color: AppColors.success),
        const SizedBox(height: 16),
        Text(
          'No open alerts',
          textAlign: TextAlign.center,
          style: Theme.of(context).textTheme.headlineSmall,
        ),
        const SizedBox(height: 6),
        Text(
          'Everything is clear. When a sensor raises an alert, it shows up here with what to do.',
          textAlign: TextAlign.center,
          style: Theme.of(
            context,
          ).textTheme.bodyMedium?.copyWith(color: AppColors.textMuted),
        ),
      ],
    );
  }
}
