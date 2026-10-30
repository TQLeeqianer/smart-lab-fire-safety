import 'package:flutter/material.dart';

/// One set of semantic colours. [AppColors] serves the light or dark set,
/// following the theme that [AppTheme] resolves from the system setting.
@immutable
class AppPalette {
  const AppPalette({
    required this.brightness,
    required this.background,
    required this.surface,
    required this.surfaceLow,
    required this.surfaceContainer,
    required this.surfaceContainerHigh,
    required this.outline,
    required this.outlineVariant,
    required this.text,
    required this.textMuted,
    required this.primary,
    required this.onPrimary,
    required this.primaryContainer,
    required this.accent,
    required this.accentSoft,
    required this.live,
    required this.danger,
    required this.dangerSoft,
    required this.dangerTint,
    required this.warning,
    required this.success,
    required this.secondary,
    required this.secondarySoft,
  });

  final Brightness brightness;
  final Color background;
  final Color surface;
  final Color surfaceLow;
  final Color surfaceContainer;
  final Color surfaceContainerHigh;
  final Color outline;
  final Color outlineVariant;
  final Color text;
  final Color textMuted;
  final Color primary;
  final Color onPrimary;
  final Color primaryContainer;
  final Color accent;
  final Color accentSoft;
  final Color live;
  final Color danger;
  final Color dangerSoft;
  final Color dangerTint;
  final Color warning;
  final Color success;
  final Color secondary;
  final Color secondarySoft;
}

class AppColors {
  /// Light "3 + 10" look: black and white with big type; colour only where it
  /// means something (green safe, orange to do, red danger, purple people).
  static const light = AppPalette(
    brightness: Brightness.light,
    background: Color(0xFFF2F2F5),
    surface: Color(0xFFFFFFFF),
    surfaceLow: Color(0xFFF4F4F6),
    surfaceContainer: Color(0xFFECECF0),
    surfaceContainerHigh: Color(0xFFD9D9DE),
    outline: Color(0xFF8A8A90),
    outlineVariant: Color(0xFFDCDCE1),
    text: Color(0xFF111111),
    textMuted: Color(0xFF66666C),
    primary: Color(0xFF111111),
    onPrimary: Color(0xFFFFFFFF),
    primaryContainer: Color(0xFF2B2B30),
    accent: Color(0xFF4B3FC4),
    accentSoft: Color(0xFFEDEAFD),
    live: Color(0xFF34C759),
    danger: Color(0xFFC4000F),
    dangerSoft: Color(0xFFFFE7E8),
    dangerTint: Color(0xFFFFF3F3),
    warning: Color(0xFF9A5300),
    success: Color(0xFF17803E),
    secondary: Color(0xFF66666C),
    secondarySoft: Color(0xFFECECF0),
  );

  /// Dark "3 + 10" look: white on true black, same status colours.
  static const dark = AppPalette(
    brightness: Brightness.dark,
    background: Color(0xFF000000),
    surface: Color(0xFF161618),
    surfaceLow: Color(0xFF232326),
    surfaceContainer: Color(0xFF2C2C30),
    surfaceContainerHigh: Color(0xFF3A3A3E),
    outline: Color(0xFF8E8E93),
    outlineVariant: Color(0xFF38383C),
    text: Color(0xFFFFFFFF),
    textMuted: Color(0xFFA1A1A8),
    primary: Color(0xFFFFFFFF),
    onPrimary: Color(0xFF111111),
    primaryContainer: Color(0xFFE4E4EA),
    accent: Color(0xFFA59BFF),
    accentSoft: Color(0xFF24213F),
    live: Color(0xFF30D158),
    danger: Color(0xFFFF453A),
    dangerSoft: Color(0xFF3B0B0E),
    dangerTint: Color(0xFF1A0507),
    warning: Color(0xFFFFB340),
    success: Color(0xFF30D158),
    secondary: Color(0xFFA1A1A8),
    secondarySoft: Color(0xFF2C2C30),
  );

  static AppPalette _current = light;

  /// The palette the app is drawing with right now.
  static AppPalette get current => _current;

  static void use(Brightness brightness) {
    _current = brightness == Brightness.dark ? dark : light;
  }

  static Color get background => _current.background;
  static Color get surface => _current.surface;
  static Color get surfaceLow => _current.surfaceLow;
  static Color get surfaceContainer => _current.surfaceContainer;
  static Color get surfaceContainerHigh => _current.surfaceContainerHigh;
  static Color get outline => _current.outline;
  static Color get outlineVariant => _current.outlineVariant;
  static Color get text => _current.text;
  static Color get textMuted => _current.textMuted;
  static Color get primary => _current.primary;
  static Color get onPrimary => _current.onPrimary;
  static Color get primaryContainer => _current.primaryContainer;
  static Color get accent => _current.accent;
  static Color get accentSoft => _current.accentSoft;
  static Color get live => _current.live;
  static Color get danger => _current.danger;
  static Color get dangerSoft => _current.dangerSoft;
  static Color get dangerTint => _current.dangerTint;
  static Color get warning => _current.warning;
  static Color get success => _current.success;
  static Color get secondary => _current.secondary;
  static Color get secondarySoft => _current.secondarySoft;
}
