import 'package:flutter/material.dart';

import 'app_colors.dart';
import 'page_motion.dart';

class AppTheme {
  static ThemeData lightTheme() => _build(AppColors.light);

  static ThemeData darkTheme() => _build(AppColors.dark);

  /// The bundled Geist, the same type as the web admin, on every platform.
  static const String _fontFamily = 'Geist';

  /// Pages fade in and settle; iOS keeps its own slide so swipe-back still works.
  static const _pageTransitions = PageTransitionsTheme(
    builders: {
      TargetPlatform.android: FadeShiftPageTransitionsBuilder(),
      TargetPlatform.fuchsia: FadeShiftPageTransitionsBuilder(),
      TargetPlatform.linux: FadeShiftPageTransitionsBuilder(),
      TargetPlatform.macOS: FadeShiftPageTransitionsBuilder(),
      TargetPlatform.windows: FadeShiftPageTransitionsBuilder(),
      TargetPlatform.iOS: CupertinoPageTransitionsBuilder(),
    },
  );

  static ThemeData _build(AppPalette colors) {
    final base = ThemeData(
      useMaterial3: true,
      brightness: colors.brightness,
      fontFamily: _fontFamily,
    ).textTheme;
    final textTheme = base
        .copyWith(
          displaySmall: base.displaySmall?.copyWith(
            fontWeight: FontWeight.w700,
            letterSpacing: -1.4,
          ),
          headlineLarge: base.headlineLarge?.copyWith(
            fontWeight: FontWeight.w700,
            letterSpacing: -1.0,
          ),
          headlineMedium: base.headlineMedium?.copyWith(
            fontWeight: FontWeight.w700,
            letterSpacing: -0.5,
          ),
          headlineSmall: base.headlineSmall?.copyWith(
            fontWeight: FontWeight.w700,
            letterSpacing: -0.3,
          ),
          titleLarge: base.titleLarge?.copyWith(
            fontWeight: FontWeight.w700,
            letterSpacing: -0.2,
          ),
        )
        .apply(bodyColor: colors.text, displayColor: colors.text);

    return ThemeData(
      useMaterial3: true,
      brightness: colors.brightness,
      fontFamily: _fontFamily,
      // Material's own "primary" is the blue of things you can press.
      colorScheme: ColorScheme.fromSeed(
        seedColor: colors.accent,
        brightness: colors.brightness,
        primary: colors.accent,
        onPrimary: Colors.white,
        secondary: colors.accent,
        error: colors.danger,
        surface: colors.surface,
        onSurface: colors.text,
        onSurfaceVariant: colors.textMuted,
        outline: colors.outline,
        outlineVariant: colors.outlineVariant,
      ),
      scaffoldBackgroundColor: colors.background,
      textTheme: textTheme,
      pageTransitionsTheme: _pageTransitions,
      dividerTheme: DividerThemeData(
        color: colors.outlineVariant,
        thickness: 0.5,
        space: 1,
      ),
      appBarTheme: AppBarTheme(
        backgroundColor: colors.background,
        foregroundColor: colors.text,
        surfaceTintColor: Colors.transparent,
        titleTextStyle: textTheme.titleMedium?.copyWith(
          color: colors.text,
          fontSize: 17,
          fontWeight: FontWeight.w600,
        ),
        elevation: 0,
        scrolledUnderElevation: 0,
        centerTitle: true,
      ),
      cardTheme: CardThemeData(
        color: colors.surface,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(_radiusLarge),
          side: BorderSide(
            color: colors.outlineVariant.withValues(alpha: 0.6),
            width: 0.5,
          ),
        ),
      ),
      listTileTheme: ListTileThemeData(
        iconColor: colors.textMuted,
        textColor: colors.text,
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: colors.surfaceLow,
        contentPadding: const EdgeInsets.symmetric(
          horizontal: 14,
          vertical: 14,
        ),
        border: _field(colors.outlineVariant, 0.5),
        enabledBorder: _field(colors.outlineVariant, 0.5),
        focusedBorder: _field(colors.accent, 2),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          backgroundColor: colors.accentFill,
          foregroundColor: Colors.white,
          minimumSize: const Size(0, _buttonHeight),
          padding: const EdgeInsets.symmetric(horizontal: 18),
          shape: _buttonShape,
          textStyle: textTheme.titleMedium?.copyWith(
            fontSize: 16,
            fontWeight: FontWeight.w600,
          ),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: colors.text,
          backgroundColor: colors.surfaceContainer,
          minimumSize: const Size(0, _buttonHeight),
          padding: const EdgeInsets.symmetric(horizontal: 18),
          side: BorderSide.none,
          shape: _buttonShape,
          textStyle: textTheme.titleMedium?.copyWith(
            fontSize: 16,
            fontWeight: FontWeight.w600,
          ),
        ),
      ),
      textButtonTheme: TextButtonThemeData(
        style: TextButton.styleFrom(
          foregroundColor: colors.accent,
          shape: _buttonShape,
        ),
      ),
      elevatedButtonTheme: ElevatedButtonThemeData(
        style: ElevatedButton.styleFrom(
          backgroundColor: colors.accentFill,
          foregroundColor: Colors.white,
          elevation: 0,
          minimumSize: const Size(0, _buttonHeight),
          shape: _buttonShape,
        ),
      ),
      iconButtonTheme: IconButtonThemeData(
        style: IconButton.styleFrom(foregroundColor: colors.text),
      ),
      // Drop-down lists, menus, sheets and dialogs share one rounded surface.
      canvasColor: colors.surface,
      dropdownMenuTheme: DropdownMenuThemeData(
        menuStyle: MenuStyle(
          backgroundColor: WidgetStatePropertyAll(colors.surface),
          surfaceTintColor: const WidgetStatePropertyAll(Colors.transparent),
          elevation: const WidgetStatePropertyAll(8),
          shape: WidgetStatePropertyAll(
            RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(_radiusMenu),
            ),
          ),
          padding: const WidgetStatePropertyAll(EdgeInsets.all(5)),
        ),
      ),
      menuTheme: MenuThemeData(
        style: MenuStyle(
          backgroundColor: WidgetStatePropertyAll(colors.surface),
          surfaceTintColor: const WidgetStatePropertyAll(Colors.transparent),
          shape: WidgetStatePropertyAll(
            RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(_radiusMenu),
            ),
          ),
        ),
      ),
      popupMenuTheme: PopupMenuThemeData(
        color: colors.surface,
        surfaceTintColor: Colors.transparent,
        elevation: 8,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(_radiusMenu),
        ),
        textStyle: textTheme.bodyLarge?.copyWith(color: colors.text),
      ),
      bottomSheetTheme: BottomSheetThemeData(
        backgroundColor: colors.surface,
        surfaceTintColor: Colors.transparent,
        showDragHandle: true,
        dragHandleColor: colors.surfaceContainerHigh,
        shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(
            top: Radius.circular(_radiusSheet),
          ),
        ),
      ),
      dialogTheme: DialogThemeData(
        backgroundColor: colors.surface,
        surfaceTintColor: Colors.transparent,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(_radiusSheet),
        ),
      ),
      snackBarTheme: SnackBarThemeData(
        behavior: SnackBarBehavior.floating,
        backgroundColor: colors.primary,
        contentTextStyle: textTheme.bodyMedium?.copyWith(
          color: colors.onPrimary,
        ),
        actionTextColor: colors.brightness == Brightness.dark
            ? AppColors.light.accent
            : AppColors.dark.accent,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(_radiusLarge),
        ),
      ),
      switchTheme: SwitchThemeData(
        thumbColor: const WidgetStatePropertyAll(Colors.white),
        trackColor: WidgetStateProperty.resolveWith(
          (states) => states.contains(WidgetState.selected)
              ? colors.live
              : colors.surfaceContainerHigh,
        ),
        trackOutlineColor: const WidgetStatePropertyAll(Colors.transparent),
      ),
      checkboxTheme: CheckboxThemeData(
        fillColor: WidgetStateProperty.resolveWith(
          (states) =>
              states.contains(WidgetState.selected) ? colors.accentFill : null,
        ),
        checkColor: const WidgetStatePropertyAll(Colors.white),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(5)),
      ),
      radioTheme: RadioThemeData(
        fillColor: WidgetStateProperty.resolveWith(
          (states) => states.contains(WidgetState.selected)
              ? colors.accentFill
              : colors.outline,
        ),
      ),
      progressIndicatorTheme: ProgressIndicatorThemeData(
        color: colors.accent,
        linearTrackColor: colors.surfaceContainer,
      ),
      // Like the web tabs: a grey track and a raised white chip on the open one.
      segmentedButtonTheme: SegmentedButtonThemeData(
        style: ButtonStyle(
          backgroundColor: WidgetStateProperty.resolveWith(
            (states) => states.contains(WidgetState.selected)
                ? (colors.brightness == Brightness.dark
                      ? colors.surfaceContainerHigh
                      : colors.surface)
                : colors.surfaceContainer,
          ),
          foregroundColor: WidgetStateProperty.resolveWith(
            (states) => states.contains(WidgetState.selected)
                ? colors.text
                : colors.textMuted,
          ),
          iconColor: WidgetStateProperty.resolveWith(
            (states) => states.contains(WidgetState.selected)
                ? colors.text
                : colors.textMuted,
          ),
          textStyle: WidgetStatePropertyAll(
            textTheme.labelLarge?.copyWith(fontWeight: FontWeight.w600),
          ),
          side: const WidgetStatePropertyAll(BorderSide.none),
          shape: WidgetStatePropertyAll(
            RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(_radiusSmall),
            ),
          ),
        ),
      ),
      navigationBarTheme: NavigationBarThemeData(
        height: 72,
        elevation: 0,
        backgroundColor: colors.surface,
        surfaceTintColor: Colors.transparent,
        indicatorColor: colors.surfaceContainer,
        indicatorShape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(_radiusSmall),
        ),
        labelTextStyle: WidgetStateProperty.resolveWith(
          (states) => textTheme.labelSmall?.copyWith(
            fontSize: 11,
            fontWeight: states.contains(WidgetState.selected)
                ? FontWeight.w600
                : FontWeight.w500,
            color: states.contains(WidgetState.selected)
                ? colors.text
                : colors.textMuted,
          ),
        ),
        iconTheme: WidgetStateProperty.resolveWith(
          (states) => IconThemeData(
            size: 24,
            color: states.contains(WidgetState.selected)
                ? colors.text
                : colors.textMuted,
          ),
        ),
      ),
      chipTheme: ChipThemeData(
        backgroundColor: colors.surfaceContainer,
        selectedColor: colors.accentSoft,
        secondarySelectedColor: colors.accentSoft,
        checkmarkColor: colors.accent,
        labelStyle: textTheme.labelLarge?.copyWith(color: colors.text),
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(_radiusSmall),
        ),
        side: BorderSide.none,
      ),
    );
  }

  /// Corner sizes shared with the web admin: cards, fields, small controls.
  static const double _radiusLarge = 14;
  static const double _radiusMedium = 10;
  static const double _radiusSmall = 8;
  static const double _radiusMenu = 12;
  static const double _radiusSheet = 20;

  /// Phones are touch screens, so buttons keep a full finger-sized height.
  static const double _buttonHeight = 48;

  static final _buttonShape = RoundedRectangleBorder(
    borderRadius: BorderRadius.circular(12),
  );

  static OutlineInputBorder _field(Color color, double width) =>
      OutlineInputBorder(
        borderRadius: BorderRadius.circular(_radiusMedium),
        borderSide: BorderSide(color: color, width: width),
      );
}
