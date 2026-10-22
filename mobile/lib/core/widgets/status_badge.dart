import 'package:flutter/material.dart';

import '../theme/app_colors.dart';

class StatusBadge extends StatelessWidget {
  const StatusBadge({
    super.key,
    required this.label,
    this.severity = StatusSeverity.neutral,
  });

  final String label;
  final StatusSeverity severity;

  @override
  Widget build(BuildContext context) {
    final color = switch (severity) {
      StatusSeverity.success => AppColors.success,
      StatusSeverity.warning => AppColors.warning,
      StatusSeverity.danger => AppColors.danger,
      StatusSeverity.neutral => AppColors.secondary,
    };

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.15),
        borderRadius: BorderRadius.circular(999),
      ),
      child: Text(
        label,
        style: Theme.of(context).textTheme.labelMedium?.copyWith(
          color: color,
          fontSize: 12,
          fontWeight: FontWeight.w600,
        ),
      ),
    );
  }
}

enum StatusSeverity { success, warning, danger, neutral }
