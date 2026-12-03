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

  /// Text and icons on a mint [accentFill].
  final Color onAccent;

  /// The two soft lights behind every page, and the bright edge of a glass card.
  final Color glowA;
  final Color glowB;
  final Color glassEdge;
}

class AppColors {
  /// Light version of the console look: a pale green-grey page with soft mint
  /// light behind frosted white cards. Mint marks what you can press; red means
  /// fire or danger, nothing else.
  static const light = AppPalette(
    brightness: Brightness.light,
    background: Color(0xFFEEF2F0),
    surface: Color(0xB8FFFFFF),
    surfaceLow: Color(0x99FFFFFF),
    surfaceContainer: Color(0x140B0F0E),
    surfaceContainerHigh: Color(0x260B0F0E),
    outline: Color(0xFF7D8884),
    outlineVariant: Color(0x1F0B0F0E),
    text: Color(0xFF0E1513),
    textMuted: Color(0xFF4F5B57),
    primary: Color(0xFF0E1513),
    onPrimary: Color(0xFFFFFFFF),
    primaryContainer: Color(0xFF1C2522),
    accent: Color(0xFF0B7A44),
    accentSoft: Color(0x2457D695),
    accentFill: Color(0xFF57D695),
    live: Color(0xFF2FBF78),
    danger: Color(0xFFD70015),
    dangerSoft: Color(0xFFFCE5E7),
    dangerTint: Color(0xFFFFF3F3),
    warning: Color(0xFF8A5200),
    success: Color(0xFF0B7A44),
    secondary: Color(0xFF4F5B57),
    secondarySoft: Color(0x140B0F0E),
    surfaceSolid: Color(0xFFFFFFFF),
    onAccent: Color(0xFF05130B),
    glowA: Color(0x8C57D695),
    glowB: Color(0x6B40C4D2),
    glassEdge: Color(0xD9FFFFFF),
  );

  /// The web admin's console: near-black page, mint and teal light behind
  /// liquid-glass cards, one mint accent. Fire stays red.
  static const dark = AppPalette(
    brightness: Brightness.dark,
    background: Color(0xFF0B0F0E),
    surface: Color(0x1AFFFFFF),
    surfaceLow: Color(0x12FFFFFF),
    surfaceContainer: Color(0x17FFFFFF),
    surfaceContainerHigh: Color(0x29FFFFFF),
    outline: Color(0xFF75807C),
    outlineVariant: Color(0x24FFFFFF),
    text: Color(0xFFEDF3F0),
    textMuted: Color(0xFFA7B2AE),
    primary: Color(0xFFEDF3F0),
    onPrimary: Color(0xFF0B0F0E),
    primaryContainer: Color(0xFFDDE6E2),
    accent: Color(0xFF7CEAB0),
    accentSoft: Color(0x246FE3A5),
    accentFill: Color(0xFF6FE3A5),
    live: Color(0xFF6FE3A5),
    danger: Color(0xFFFF5A5F),
    dangerSoft: Color(0xFF3B0B0E),
    dangerTint: Color(0xFF1F0A0B),
    warning: Color(0xFFF5C76B),
    success: Color(0xFF7CEAB0),
    secondary: Color(0xFFA7B2AE),
    secondarySoft: Color(0x17FFFFFF),
    surfaceSolid: Color(0xFF151C1A),
    onAccent: Color(0xFF05130B),
    glowA: Color(0x616FE3A5),
    glowB: Color(0x4D40C4D2),
    glassEdge: Color(0x29FFFFFF),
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
