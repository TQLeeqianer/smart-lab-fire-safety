import 'package:flutter/material.dart';

import '../../../core/theme/app_colors.dart';

/// The student's page is always the dark navy of the web page, whatever the phone's theme.
const studentColors = AppColors.dark;
const studentMint = Color(0xFF3DDC97);

const studentHeading = TextStyle(fontSize: 18, fontWeight: FontWeight.w700);

const studentGlow = LinearGradient(
  begin: Alignment.topCenter,
  end: Alignment.bottomCenter,
  colors: [Color(0xFF14275A), Color(0xFF060C1A)],
  stops: [0, 0.5],
);

/// Filled blue button, the page's one main action.
final studentPrimary = FilledButton.styleFrom(
  minimumSize: const Size.fromHeight(50),
  backgroundColor: studentColors.accentFill,
  foregroundColor: studentColors.onAccent,
  disabledBackgroundColor: studentColors.accentFill.withValues(alpha: 0.5),
  disabledForegroundColor: studentColors.onAccent,
  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
);

final studentSecondary = OutlinedButton.styleFrom(
  minimumSize: const Size.fromHeight(50),
  foregroundColor: studentColors.text,
  side: BorderSide(color: studentColors.outlineVariant),
  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
);

class StudentCard extends StatelessWidget {
  const StudentCard({super.key, required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(18),
    decoration: BoxDecoration(
      color: studentColors.surfaceSolid,
      borderRadius: BorderRadius.circular(18),
      border: Border.all(color: studentColors.outlineVariant),
    ),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: children,
    ),
  );
}
