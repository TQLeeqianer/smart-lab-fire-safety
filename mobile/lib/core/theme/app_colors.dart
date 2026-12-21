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
    required this.accentFill,
    required this.live,
    required this.danger,
    required this.dangerSoft,
    required this.dangerTint,
    required this.warning,
    required this.success,
    required this.secondary,
    required this.secondarySoft,
    required this.surfaceSolid,
    required this.onAccent,
    required this.glowA,
    required this.glowB,
    required this.glassEdge,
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

  /// Background of a filled button; white text sits on it.
  final Color accentFill;
  final Color live;
  final Color danger;
  final Color dangerSoft;
  final Color dangerTint;
  final Color warning;
  final Color success;
  final Color secondary;
  final Color secondarySoft;

  /// Opaque surface for sheets, dialogs and menus, which sit over other content.
  final Color surfaceSolid;

  /// Text and icons on a blue [accentFill].
  final Color onAccent;

  /// The two soft lights behind every page, and the bright edge of a glass card.
  final Color glowA;
  final Color glowB;
  final Color glassEdge;
}

class AppColors {
  /// Light version, matching the web's deep navy: a pale blue-grey page with
  /// soft blue light behind frosted white cards. Blue marks what you can press;
  /// red means fire or danger, green means safe.
  static const light = AppPalette(
    brightness: Brightness.light,
    background: Color(0xFFEDF2FA),
    surface: Color(0xB8FFFFFF),
    surfaceLow: Color(0x99FFFFFF),
    surfaceContainer: Color(0x140B1730),
    surfaceContainerHigh: Color(0x260B1730),
    outline: Color(0xFF7A869C),
    outlineVariant: Color(0x1F0B1730),
    text: Color(0xFF0B1730),
    textMuted: Color(0xFF44526E),
    primary: Color(0xFF0B1730),
    onPrimary: Color(0xFFFFFFFF),
    primaryContainer: Color(0xFF16233F),
    accent: Color(0xFF1D4ED8),
    accentSoft: Color(0x1F1D4ED8),
    accentFill: Color(0xFF1D4ED8),
    live: Color(0xFF2FBF78),
    danger: Color(0xFFD70015),
    dangerSoft: Color(0xFFFCE5E7),
    dangerTint: Color(0xFFFFF3F3),
    warning: Color(0xFF8A5200),
    success: Color(0xFF0B7A44),
    secondary: Color(0xFF44526E),
    secondarySoft: Color(0x140B1730),
    surfaceSolid: Color(0xFFFFFFFF),
    onAccent: Color(0xFFFFFFFF),
    glowA: Color(0x803B82F6),
    glowB: Color(0x5938BDF8),
    glassEdge: Color(0xD9FFFFFF),
  );

  /// The web admin's deep navy console: navy page, blue light behind
  /// liquid-glass cards, one blue accent. Fire stays red, safe stays green.
  static const dark = AppPalette(
    brightness: Brightness.dark,
    background: Color(0xFF060C1A),
    surface: Color(0x1AA0BEFF),
    surfaceLow: Color(0x12A0BEFF),
    surfaceContainer: Color(0x17A0BEFF),
    surfaceContainerHigh: Color(0x29A0BEFF),
    outline: Color(0xFF6F7F9F),
    outlineVariant: Color(0x24A0BEFF),
    text: Color(0xFFEAF0FB),
    textMuted: Color(0xFFA3B1CC),
    primary: Color(0xFFEAF0FB),
    onPrimary: Color(0xFF060C1A),
    primaryContainer: Color(0xFFDCE5F5),
    accent: Color(0xFF7FB0FF),
    accentSoft: Color(0x293B82F6),
    accentFill: Color(0xFF3B82F6),
    live: Color(0xFF6FE3A5),
    danger: Color(0xFFFF5A5F),
    dangerSoft: Color(0xFF3B0B0E),
    dangerTint: Color(0xFF1F0A0B),
    warning: Color(0xFFF5C76B),
    success: Color(0xFF6FE3A5),
    secondary: Color(0xFFA3B1CC),
    secondarySoft: Color(0x17A0BEFF),
    surfaceSolid: Color(0xFF0D1628),
    onAccent: Color(0xFFFFFFFF),
    glowA: Color(0x6B2563EB),
    glowB: Color(0x591E40AF),
    glassEdge: Color(0x29A0BEFF),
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
  static Color get accentFill => _current.accentFill;
  static Color get live => _current.live;
  static Color get danger => _current.danger;
  static Color get dangerSoft => _current.dangerSoft;
  static Color get dangerTint => _current.dangerTint;
  static Color get warning => _current.warning;
  static Color get success => _current.success;
  static Color get secondary => _current.secondary;
  static Color get secondarySoft => _current.secondarySoft;
  static Color get surfaceSolid => _current.surfaceSolid;
  static Color get onAccent => _current.onAccent;
  static Color get glowA => _current.glowA;
  static Color get glowB => _current.glowB;
  static Color get glassEdge => _current.glassEdge;
}
