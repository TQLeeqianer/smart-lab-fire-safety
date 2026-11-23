import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/app.dart';
import 'package:mobile/core/theme/app_colors.dart';
import 'package:mobile/core/theme/app_theme.dart';
import 'package:mobile/core/theme/page_motion.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  tearDown(() => AppColors.use(Brightness.light));

  test('publishes the Glass light palette', () {
    const colors = AppColors.light;
    expect(colors.background, const Color(0xFFF2F2F5));
    expect(colors.surface, const Color(0xFFFFFFFF));
    expect(colors.primary, const Color(0xFF1D1D1F));
    expect(colors.onPrimary, const Color(0xFFFFFFFF));
    expect(colors.accent, const Color(0xFF0071E3));
    expect(colors.accentFill, const Color(0xFF0071E3));

    expect(colors.danger, const Color(0xFFD70015));
    expect(colors.warning, const Color(0xFF9A4A00));
    expect(colors.success, const Color(0xFF18763A));
  });

  test('publishes the Glass dark palette', () {
    const colors = AppColors.dark;
    expect(colors.background, const Color(0xFF141416));
    expect(colors.surface, const Color(0xFF1D1D20));
    expect(colors.primary, const Color(0xFFF5F5F7));
    expect(colors.onPrimary, const Color(0xFF1D1D1F));
    expect(colors.accent, const Color(0xFF2997FF));
    expect(colors.accentFill, const Color(0xFF0A74E0));

    expect(colors.danger, const Color(0xFFFF453A));
    expect(colors.warning, const Color(0xFFFFB340));
    expect(colors.success, const Color(0xFF30D158));
  });

  test('uses Glass corners, blue buttons and a blue focus ring', () {
    final theme = AppTheme.lightTheme();
    final cardShape = theme.cardTheme.shape! as RoundedRectangleBorder;
    final cardRadius = cardShape.borderRadius.resolve(TextDirection.ltr);
    expect(cardRadius.topLeft.x, 14);

    final inputBorder =
        theme.inputDecorationTheme.border! as OutlineInputBorder;
    expect(inputBorder.borderRadius.topLeft.x, 10);

    final style = theme.filledButtonTheme.style!;
    expect(
      style.backgroundColor!.resolve(<WidgetState>{}),
      AppColors.light.accentFill,
    );
    expect(style.minimumSize!.resolve(<WidgetState>{})!.height, 48);
    final buttonShape =
        style.shape!.resolve(<WidgetState>{})! as RoundedRectangleBorder;
    expect(buttonShape.borderRadius.resolve(TextDirection.ltr).topLeft.x, 12);

    final menuShape = theme.popupMenuTheme.shape! as RoundedRectangleBorder;
    expect(menuShape.borderRadius.resolve(TextDirection.ltr).topLeft.x, 12);
    expect(theme.canvasColor, AppColors.light.surface);

    final focusedBorder =
        theme.inputDecorationTheme.focusedBorder! as OutlineInputBorder;
    expect(focusedBorder.borderSide.color, AppColors.light.accent);
    expect(theme.textTheme.bodyMedium!.fontFamily, 'Geist');
  });

  test('pages fade in with a small shift, iOS keeps its own slide', () {
    final builders = AppTheme.lightTheme().pageTransitionsTheme.builders;
    expect(
      builders[TargetPlatform.android],
      isA<FadeShiftPageTransitionsBuilder>(),
    );
    expect(
      builders[TargetPlatform.windows],
      isA<FadeShiftPageTransitionsBuilder>(),
    );
    expect(
      builders[TargetPlatform.iOS],
      isA<CupertinoPageTransitionsBuilder>(),
    );
    expect(
      const FadeShiftPageTransitionsBuilder().transitionDuration,
      const Duration(milliseconds: 340),
    );
  });

  test('builds matching light and dark themes', () {
    final light = AppTheme.lightTheme();
    final dark = AppTheme.darkTheme();
    expect(light.brightness, Brightness.light);
    expect(dark.brightness, Brightness.dark);
    expect(light.scaffoldBackgroundColor, AppColors.light.background);
    expect(dark.scaffoldBackgroundColor, AppColors.dark.background);
    expect(dark.colorScheme.primary, AppColors.dark.accent);
  });

  testWidgets('palette follows the system appearance', (tester) async {
    final platform = tester.platformDispatcher;
    addTearDown(platform.clearPlatformBrightnessTestValue);

    Widget app() => MaterialApp(
      theme: AppTheme.lightTheme(),
      darkTheme: AppTheme.darkTheme(),
      themeMode: ThemeMode.system,
      builder: (context, child) => AppPaletteScope(child: child!),
      home: Builder(
        builder: (context) => ColoredBox(color: AppColors.background),
      ),
    );

    platform.platformBrightnessTestValue = Brightness.light;
    await tester.pumpWidget(app());
    expect(AppColors.current, same(AppColors.light));
    expect(
      tester.widget<ColoredBox>(find.byType(ColoredBox).last).color,
      AppColors.light.background,
    );

    platform.platformBrightnessTestValue = Brightness.dark;
    await tester.pumpAndSettle();
    expect(AppColors.current, same(AppColors.dark));
    expect(
      tester.widget<ColoredBox>(find.byType(ColoredBox).last).color,
      AppColors.dark.background,
    );
  });
}
