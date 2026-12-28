import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';

import '../theme/app_colors.dart';

/// Colours of the "Control Deck" look that stay the same in light and dark.
class DeckColors {
  static const ink = Color(0xFF111111);
  static const alarm = Color(0xFFC4000F);
  static const exit = Color(0xFF17803E);
  static const indigo = Color(0xFF5B4AD8);
  static const watch = Color(0xFFFF9F0A);
  static const dockIdle = Color(0xFF8E8E93);
  static const dockPill = Color(0xFF2C2C30);
}

/// A rounded tile: label at the top, the thing that matters at the bottom.
class DeckTile extends StatelessWidget {
  const DeckTile({
    super.key,
    required this.child,
    this.color,
    this.foreground,
    this.height,
    this.padding = const EdgeInsets.all(16),
    this.radius = 14,
    this.onTap,
  });

  final Widget child;
  final Color? color;
  final Color? foreground;
  final double? height;
  final EdgeInsetsGeometry padding;
  final double radius;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final fg = foreground ?? AppColors.text;
    final content = DefaultTextStyle.merge(
      style: TextStyle(color: fg),
      child: IconTheme.merge(
        data: IconThemeData(color: fg),
        child: Padding(padding: padding, child: child),
      ),
    );
    return SizedBox(
      height: height,
      child: Material(
        color: color ?? AppColors.surface,
        borderRadius: BorderRadius.circular(radius),
        clipBehavior: Clip.antiAlias,
        child: onTap == null ? content : InkWell(onTap: onTap, child: content),
      ),
    );
  }
}

/// Slide the knob to the end to confirm, so a pocket tap never counts.
class SlideToConfirm extends StatefulWidget {
  const SlideToConfirm({
    super.key,
    required this.label,
    required this.onConfirmed,
    this.enabled = true,
    this.trackColor = const Color(0x2EFFFFFF),
    this.knobColor = Colors.white,
    this.iconColor = DeckColors.alarm,
    this.textColor = Colors.white,
  });

  final String label;
  final VoidCallback onConfirmed;
  final bool enabled;
  final Color trackColor;
  final Color knobColor;
  final Color iconColor;
  final Color textColor;

  @override
  State<SlideToConfirm> createState() => _SlideToConfirmState();
}

class _SlideToConfirmState extends State<SlideToConfirm> {
  static const _height = 68.0;
  static const _knob = 56.0;
  double _offset = 0;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        final travel = constraints.maxWidth - _knob - 12;
        final progress = travel <= 0 ? 0.0 : (_offset / travel).clamp(0, 1);
        return Semantics(
          button: true,
          enabled: widget.enabled,
          label: widget.label,
          onTap: widget.enabled ? widget.onConfirmed : null,
          child: GestureDetector(
            onHorizontalDragUpdate: widget.enabled
                ? (details) => setState(
                    () =>
                        _offset = (_offset + details.delta.dx).clamp(0, travel),
                  )
                : null,
            onHorizontalDragEnd: widget.enabled
                ? (_) {
                    final done = _offset >= travel * 0.85;
                    setState(() => _offset = 0);
                    if (done) widget.onConfirmed();
                  }
                : null,
            child: Container(
              height: _height,
              decoration: BoxDecoration(
                color: widget.trackColor,
                borderRadius: BorderRadius.circular(_height / 2),
              ),
              child: Stack(
                alignment: Alignment.centerLeft,
                children: [
                  Center(
                    child: Opacity(
                      opacity: (1 - progress * 1.4).clamp(0, 1).toDouble(),
                      child: Padding(
                        padding: const EdgeInsets.only(left: _knob),
                        child: ExcludeSemantics(
                          child: Text(
                            widget.label,
                            style: TextStyle(
                              color: widget.textColor,
                              fontWeight: FontWeight.w700,
                              fontSize: 16,
                            ),
                          ),
                        ),
                      ),
                    ),
                  ),
                  AnimatedPositioned(
                    duration: _offset == 0
                        ? const Duration(milliseconds: 250)
                        : Duration.zero,
                    curve: Curves.easeOutCubic,
                    left: 6 + _offset,
                    child: Container(
                      width: _knob,
                      height: _knob,
                      decoration: BoxDecoration(
                        color: widget.knobColor,
                        shape: BoxShape.circle,
                      ),
                      child: Icon(
                        Icons.arrow_forward_rounded,
                        color: widget.iconColor,
                        size: 26,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }
}

/// What the red button in the dock offers: the alert, a way out, help.
Future<void> showEmergencySheet(BuildContext context) {
  return showModalBottomSheet<void>(
    context: context,
    backgroundColor: DeckColors.alarm,
    showDragHandle: true,
    isScrollControlled: true,
    builder: (sheetContext) {
      void open(String path) {
        Navigator.of(sheetContext).pop();
        context.push(path);
      }

      return SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 0, 20, 20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text(
                'Emergency',
                style: TextStyle(
                  color: Colors.white,
                  fontSize: 40,
                  fontWeight: FontWeight.w800,
                  letterSpacing: -1.6,
                ),
              ),
              const SizedBox(height: 4),
              const Text(
                'If you can see fire or smoke, get out first, then call.',
                style: TextStyle(color: Color(0xFFFFD9DC), fontSize: 15),
              ),
              const SizedBox(height: 18),
              _SheetAction(
                key: const Key('emergency-call'),
                icon: Icons.call,
                title: 'Call 999',
                subtitle: 'Fire and rescue (Bomba)',
                color: Colors.white,
                foreground: DeckColors.alarm,
                onTap: () {
                  Navigator.of(sheetContext).pop();
                  launchUrl(Uri(scheme: 'tel', path: '999'));
                },
              ),
              const SizedBox(height: 10),
              Row(
                children: [
                  Expanded(
                    child: _SheetAction(
                      key: const Key('emergency-current-alert'),
                      icon: Icons.notification_important_outlined,
                      title: 'Current alert',
                      subtitle: 'What to do now',
                      color: const Color(0x38000000),
                      foreground: Colors.white,
                      onTap: () => open('/current-alert'),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: _SheetAction(
                      key: const Key('emergency-way-out'),
                      icon: Icons.directions_run,
                      title: 'Way out',
                      subtitle: 'Exits on the room map',
                      color: DeckColors.exit,
                      foreground: Colors.white,
                      onTap: () => open('/digital-twin'),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              _SheetAction(
                key: const Key('emergency-roll-call'),
                icon: Icons.how_to_reg_outlined,
                title: 'Roll call',
                subtitle: 'Who is safe at the assembly point',
                color: const Color(0x38000000),
                foreground: Colors.white,
                onTap: () => open('/roll-call'),
              ),
            ],
          ),
        ),
      );
    },
  );
}

class _SheetAction extends StatelessWidget {
  const _SheetAction({
    super.key,
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.color,
    required this.foreground,
    required this.onTap,
  });

  final IconData icon;
  final String title;
  final String subtitle;
  final Color color;
  final Color foreground;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return DeckTile(
      color: color,
      foreground: foreground,
      radius: 14,
      onTap: onTap,
      child: Row(
        children: [
          Icon(icon, size: 24),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  title,
                  style: const TextStyle(
                    fontSize: 17,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                Text(
                  subtitle,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontSize: 13,
                    color: foreground.withValues(alpha: 0.8),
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

/// How much larger than normal the phone's text setting is, at least 1. Tiles
/// with a fixed height multiply by it, so larger text still fits inside.
double textGrowth(BuildContext context) =>
    math.max(1, MediaQuery.textScalerOf(context).scale(14) / 14);

/// A big status word such as "Unknown." or "Evacuate.": on a narrow phone, or
/// with large system text, it shrinks to one line instead of breaking apart.
class OneLineWord extends StatelessWidget {
  const OneLineWord({super.key, required this.child});

  final Text child;

  @override
  Widget build(BuildContext context) => FittedBox(
    fit: BoxFit.scaleDown,
    alignment: Alignment.centerLeft,
    child: child,
  );
}
