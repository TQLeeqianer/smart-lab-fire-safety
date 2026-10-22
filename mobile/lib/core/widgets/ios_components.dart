import 'package:flutter/material.dart';

import '../theme/app_colors.dart';

/// Rounded-square icon on a solid colour, as in iOS Settings rows.
class IosIconTile extends StatelessWidget {
  const IosIconTile({
    super.key,
    required this.icon,
    this.color,
    this.size = 32,
  });

  final IconData icon;
  final Color? color;
  final double size;

  @override
  Widget build(BuildContext context) {
    final background = _fill(color ?? AppColors.primary);
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(size * 0.28),
      ),
      child: Icon(
        icon,
        size: size * 0.6,
        color: background == AppColors.primary
            ? AppColors.onPrimary
            : background.computeLuminance() > 0.5
            ? Colors.black
            : Colors.white,
      ),
    );
  }
}

/// Text-safe light colours are darkened for contrast; tiles use the bright
/// iOS system fill instead.
Color _fill(Color color) {
  if (AppColors.current.brightness == Brightness.dark) return color;
  if (color == AppColors.light.warning) return const Color(0xFFFF9500);
  if (color == AppColors.light.danger) return const Color(0xFFFF3B30);
  if (color == AppColors.light.success) return const Color(0xFF34C759);
  if (color == AppColors.light.secondary) return const Color(0xFF8E8E93);
  return color;
}

/// Small uppercase caption above a grouped card.
class IosSectionHeader extends StatelessWidget {
  const IosSectionHeader(this.title, {super.key, this.trailing});

  final String title;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(4, 0, 4, 8),
      child: Row(
        children: [
          Expanded(
            child: Text(
              title,
              style: Theme.of(context).textTheme.titleLarge?.copyWith(
                color: AppColors.text,
                fontSize: 20,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
          ?trailing,
        ],
      ),
    );
  }
}

/// Inset grouped card: rows separated by hairlines that start after the icon.
class IosGroupedCard extends StatelessWidget {
  const IosGroupedCard({
    super.key,
    required this.children,
    this.dividerIndent = 60,
  });

  final List<Widget> children;
  final double dividerIndent;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: AppColors.surface,
      borderRadius: BorderRadius.circular(16),
      clipBehavior: Clip.antiAlias,
      child: Column(
        children: [
          for (var index = 0; index < children.length; index++) ...[
            children[index],
            if (index != children.length - 1)
              Divider(height: 0.5, thickness: 0.5, indent: dividerIndent),
          ],
        ],
      ),
    );
  }
}

/// One row of an [IosGroupedCard].
class IosRow extends StatelessWidget {
  const IosRow({
    super.key,
    required this.title,
    this.icon,
    this.iconColor,
    this.subtitle,
    this.trailing,
    this.onTap,
  });

  final String title;
  final IconData? icon;
  final Color? iconColor;
  final String? subtitle;
  final Widget? trailing;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context).textTheme;
    return InkWell(
      onTap: onTap,
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 52),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
          child: Row(
            children: [
              if (icon != null) ...[
                IosIconTile(icon: icon!, color: iconColor),
                const SizedBox(width: 12),
              ],
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      style: theme.bodyLarge?.copyWith(
                        color: AppColors.text,
                        fontSize: 17,
                        fontWeight: FontWeight.w500,
                      ),
                    ),
                    if (subtitle != null) ...[
                      const SizedBox(height: 2),
                      Text(
                        subtitle!,
                        style: theme.bodyMedium?.copyWith(
                          color: AppColors.textMuted,
                          fontSize: 14,
                        ),
                      ),
                    ],
                  ],
                ),
              ),
              if (trailing != null) ...[const SizedBox(width: 8), trailing!],
              if (onTap != null && trailing == null)
                Icon(Icons.chevron_right, color: AppColors.outline),
            ],
          ),
        ),
      ),
    );
  }
}
