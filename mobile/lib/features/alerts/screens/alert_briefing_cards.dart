import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_colors.dart';
import '../models/alert_briefing.dart';

String _clock(DateTime at) => DateFormat('HH:mm').format(at);

/// Detected, team notified, someone responding, closed: the same four steps as the web alert page.
class ResponseProgress extends StatelessWidget {
  const ResponseProgress({super.key, required this.steps});

  final List<BriefingStep> steps;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        for (var index = 0; index < steps.length; index++)
          Expanded(
            child: Column(
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Container(
                        height: 2,
                        color: index == 0
                            ? Colors.transparent
                            : steps[index].done
                            ? AppColors.success
                            : AppColors.outlineVariant,
                      ),
                    ),
                    Icon(
                      steps[index].done
                          ? Icons.check_circle
                          : Icons.radio_button_unchecked,
                      size: 22,
                      color: steps[index].done
                          ? AppColors.success
                          : AppColors.textMuted,
                    ),
                    Expanded(
                      child: Container(
                        height: 2,
                        color: index == steps.length - 1
                            ? Colors.transparent
                            : steps[index + 1].done
                            ? AppColors.success
                            : AppColors.outlineVariant,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 6),
                Text(
                  steps[index].label,
                  textAlign: TextAlign.center,
                  style: text.labelMedium?.copyWith(
                    color: steps[index].done
                        ? AppColors.text
                        : AppColors.textMuted,
                  ),
                ),
                if (steps[index].at != null)
                  Text(
                    _clock(steps[index].at!),
                    style: text.bodySmall?.copyWith(color: AppColors.textMuted),
                  ),
              ],
            ),
          ),
      ],
    );
  }
}

/// A coloured note with an icon, used for warnings and short facts about the alert.
class BriefingNote extends StatelessWidget {
  const BriefingNote({
    super.key,
    required this.icon,
    required this.color,
    required this.text,
    this.title,
  });

  final IconData icon;
  final Color color;
  final String text;
  final String? title;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context).textTheme;
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 20, color: color),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (title != null) ...[
                  Text(title!, style: theme.titleSmall),
                  const SizedBox(height: 2),
                ],
                Text(text),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// Tells the duty officer the alert goes out again to everyone if nobody answers it.
class EscalationNote extends StatelessWidget {
  const EscalationNote({super.key, required this.escalation});

  final Escalation escalation;

  @override
  Widget build(BuildContext context) {
    return switch (escalation.state) {
      'waiting' => BriefingNote(
        icon: Icons.timer_outlined,
        color: AppColors.warning,
        text: escalation.at == null
            ? 'Nobody has responded yet. If nobody does within ${escalation.minutes} minutes, the alert goes out again to everyone.'
            : 'Nobody has responded yet. If nobody does by ${_clock(escalation.at!)}, the alert goes out again to everyone.',
      ),
      'escalated' => BriefingNote(
        icon: Icons.campaign_outlined,
        color: AppColors.danger,
        text:
            'Nobody responded within ${escalation.minutes} minutes, so the alert went out again to everyone'
            '${escalation.at == null ? '' : ' at ${_clock(escalation.at!)}'}.',
      ),
      _ => const SizedBox.shrink(),
    };
  }
}

/// How sure the system is that this is a real fire, and why.
class ConfidenceCard extends StatelessWidget {
  const ConfidenceCard({super.key, required this.confidence});

  final AlertConfidence confidence;

  @override
  Widget build(BuildContext context) {
    final color = switch (confidence.level) {
      'likely' => AppColors.danger,
      'check' => AppColors.warning,
      _ => AppColors.secondary,
    };
    return _Panel(
      title: 'How sure',
      trailing: Text(
        confidence.label,
        style: Theme.of(context).textTheme.titleSmall?.copyWith(color: color),
      ),
      children: [
        for (final reason in confidence.reasonsFor)
          _Reason(icon: Icons.add_circle_outline, color: color, text: reason),
        for (final reason in confidence.reasonsAgainst)
          _Reason(
            icon: Icons.remove_circle_outline,
            color: AppColors.success,
            text: reason,
          ),
      ],
    );
  }
}

/// Whether water is safe, which extinguisher to take and when to leave instead.
class FireAdviceCard extends StatelessWidget {
  const FireAdviceCard({super.key, required this.advice});

  final FireAdvice advice;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context).textTheme;
    return _Panel(
      title: 'If there is a fire here',
      accent: AppColors.danger,
      children: [
        Text(
          advice.headline,
          style: theme.titleMedium?.copyWith(color: AppColors.danger),
        ),
        const SizedBox(height: 4),
        Text('Take: ${advice.extinguisher}'),
        Text(advice.water ? 'Water is safe here.' : 'Do not use water.'),
        for (final hazard in advice.hazards) ...[
          const SizedBox(height: 10),
          Text(hazard.label, style: theme.titleSmall),
          Text(hazard.advice),
          if (hazard.items.isNotEmpty)
            Text(
              hazard.items.join(', '),
              style: theme.bodySmall?.copyWith(color: AppColors.textMuted),
            ),
        ],
        if (advice.equipment.isNotEmpty) ...[
          const SizedBox(height: 10),
          Text('Fire equipment in the room', style: theme.titleSmall),
          for (final item in advice.equipment) Text(item),
        ],
        const SizedBox(height: 10),
        BriefingNote(
          icon: Icons.directions_run,
          color: AppColors.danger,
          text: advice.leave,
        ),
      ],
    );
  }
}

/// People signed in at the room's door when the alert went off.
class PeopleInsideCard extends StatelessWidget {
  const PeopleInsideCard({super.key, required this.people});

  final List<PersonInside> people;

  @override
  Widget build(BuildContext context) {
    final stillInside = people.where((person) => person.left == null).length;
    return _Panel(
      title: 'Who was in the room',
      trailing: Text(
        stillInside == 0 ? 'All signed out' : '$stillInside not signed out',
        style: Theme.of(context).textTheme.titleSmall?.copyWith(
          color: stillInside == 0 ? AppColors.success : AppColors.danger,
        ),
      ),
      children: [
        for (final person in people)
          _Reason(
            icon: person.left == null
                ? Icons.person_outline
                : Icons.logout_outlined,
            color: person.left == null ? AppColors.danger : AppColors.textMuted,
            text: [
              person.name,
              if (person.since != null) 'in since ${_clock(person.since!)}',
              if (person.cameLater) 'came in after the alert',
              if (person.left != null) 'left at ${_clock(person.left!)}',
            ].join(', '),
          ),
      ],
    );
  }
}

class _Panel extends StatelessWidget {
  const _Panel({
    required this.title,
    required this.children,
    this.trailing,
    this.accent,
  });

  final String title;
  final List<Widget> children;
  final Widget? trailing;
  final Color? accent;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(14),
        border: accent == null
            ? null
            : Border.all(color: accent!.withValues(alpha: 0.4)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  title,
                  style: Theme.of(context).textTheme.titleMedium,
                ),
              ),
              ?trailing,
            ],
          ),
          const SizedBox(height: 8),
          ...children,
        ],
      ),
    );
  }
}

class _Reason extends StatelessWidget {
  const _Reason({required this.icon, required this.color, required this.text});

  final IconData icon;
  final Color color;
  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 18, color: color),
          const SizedBox(width: 8),
          Expanded(child: Text(text)),
        ],
      ),
    );
  }
}
