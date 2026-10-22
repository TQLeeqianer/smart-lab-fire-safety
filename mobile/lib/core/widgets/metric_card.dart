import 'package:flutter/material.dart';

import '../theme/app_colors.dart';
import 'ios_components.dart';
import 'status_badge.dart';

class MetricCard extends StatelessWidget {
  const MetricCard({
    super.key,
    required this.icon,
    required this.label,
    required this.value,
    required this.status,
    required this.severity,
  });

  final IconData icon;
  final String label;
  final String value;
  final String status;
  final StatusSeverity severity;

  @override
  Widget build(BuildContext context) {
    final tone = switch (severity) {
      StatusSeverity.success => AppColors.success,
      StatusSeverity.warning => AppColors.warning,
      StatusSeverity.danger => AppColors.danger,
      StatusSeverity.neutral => AppColors.primary,
    };
    return Card(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            IosIconTile(icon: icon, color: tone, size: 34),
            const SizedBox(height: 14),
            Text(
              label,
              style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                color: AppColors.textMuted,
                fontSize: 15,
                fontWeight: FontWeight.w500,
              ),
            ),
            const SizedBox(height: 2),
            Text(
              value,
              style: Theme.of(context).textTheme.headlineMedium?.copyWith(
                color: AppColors.text,
                fontSize: 32,
                fontWeight: FontWeight.w700,
                letterSpacing: -0.5,
                height: 1.15,
                fontFeatures: const [FontFeature.tabularFigures()],
              ),
            ),
            const SizedBox(height: 10),
            StatusBadge(label: status, severity: severity),
          ],
        ),
      ),
    );
  }
}
