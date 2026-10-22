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
  /// iOS grouped light appearance: system blue on grouped grey.
  static const light = AppPalette(
    brightness: Brightness.light,
    background: Color(0xFFF2F2F7),
    surface: Color(0xFFFFFFFF),
    surfaceLow: Color(0xFFEEEEF3),
    surfaceContainer: Color(0xFFE5E5EA),
    surfaceContainerHigh: Color(0xFFD1D1D6),
    outline: Color(0xFF8E8E93),
    outlineVariant: Color(0xFFC6C6C8),
    text: Color(0xFF000000),
    textMuted: Color(0xFF6C6C70),
    primary: Color(0xFF007AFF),
    onPrimary: Color(0xFFFFFFFF),
    primaryContainer: Color(0xFF0062CC),
    accent: Color(0xFF007AFF),
    accentSoft: Color(0xFFE5F0FF),
    live: Color(0xFF30B0C7),
    danger: Color(0xFFD70015),
    dangerSoft: Color(0xFFFFE5E3),
    dangerTint: Color(0xFFFFF2F1),
    warning: Color(0xFFA05A00),
    success: Color(0xFF248A3D),
    secondary: Color(0xFF6C6C70),
    secondarySoft: Color(0xFFE9E9EE),
  );

  /// iOS dark command-centre appearance: system orange on true black.
  static const dark = AppPalette(
    brightness: Brightness.dark,
    background: Color(0xFF000000),
    surface: Color(0xFF1C1C1E),
    surfaceLow: Color(0xFF2C2C2E),
    surfaceContainer: Color(0xFF2C2C2E),
    surfaceContainerHigh: Color(0xFF3A3A3C),
    outline: Color(0xFF8E8E93),
    outlineVariant: Color(0xFF38383A),
    text: Color(0xFFFFFFFF),
    textMuted: Color(0xFF98989F),
    primary: Color(0xFFFF9F0A),
    onPrimary: Color(0xFF000000),
    primaryContainer: Color(0xFFFFB340),
    accent: Color(0xFFFF9F0A),
    accentSoft: Color(0xFF3A2A0F),
    live: Color(0xFF64D2FF),
    danger: Color(0xFFFF453A),
    dangerSoft: Color(0xFF3B0B0B),
    dangerTint: Color(0xFF1A0505),
    warning: Color(0xFFFFD60A),
    success: Color(0xFF30D158),
    secondary: Color(0xFF98989F),
    secondarySoft: Color(0xFF2C2C2E),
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
