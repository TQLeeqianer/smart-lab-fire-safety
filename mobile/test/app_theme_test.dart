import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/app.dart';
import 'package:mobile/core/theme/app_colors.dart';
import 'package:mobile/core/theme/app_theme.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  tearDown(() => AppColors.use(Brightness.light));

  test('publishes the black and white light palette', () {
    const colors = AppColors.light;
    expect(colors.background, const Color(0xFFF2F2F5));
    expect(colors.surface, const Color(0xFFFFFFFF));
    expect(colors.primary, const Color(0xFF111111));
    expect(colors.onPrimary, const Color(0xFFFFFFFF));
    expect(colors.accent, const Color(0xFF4B3FC4));

    expect(colors.danger, const Color(0xFFC4000F));
    expect(colors.warning, const Color(0xFF9A5300));
    expect(colors.success, const Color(0xFF17803E));
  });

  test('publishes the white on black dark palette', () {
    const colors = AppColors.dark;
    expect(colors.background, const Color(0xFF000000));
    expect(colors.surface, const Color(0xFF161618));
    expect(colors.primary, const Color(0xFFFFFFFF));
    expect(colors.onPrimary, const Color(0xFF111111));

    expect(colors.danger, const Color(0xFFFF453A));
    expect(colors.warning, const Color(0xFFFFB340));
    expect(colors.success, const Color(0xFF30D158));
  });

  test('uses pill buttons, rounded cards and lists, and a black focus ring', () {
    final theme = AppTheme.lightTheme();
    final cardShape = theme.cardTheme.shape! as RoundedRectangleBorder;
    final cardRadius = cardShape.borderRadius.resolve(TextDirection.ltr);
    expect(cardRadius.topLeft.x, 24);

    final inputBorder =
        theme.inputDecorationTheme.border! as OutlineInputBorder;
    expect(inputBorder.borderRadius.topLeft.x, 12);

    expect(
      theme.filledButtonTheme.style!.shape!.resolve(<WidgetState>{}),
      isA<StadiumBorder>(),
    );

    final menuShape = theme.popupMenuTheme.shape! as RoundedRectangleBorder;
    expect(menuShape.borderRadius.resolve(TextDirection.ltr).topLeft.x, 18);
    expect(theme.canvasColor, AppColors.light.surface);

    final focusedBorder =
        theme.inputDecorationTheme.focusedBorder! as OutlineInputBorder;
    expect(focusedBorder.borderSide.color, AppColors.light.primary);
  });

  test('builds matching light and dark themes', () {
    final light = AppTheme.lightTheme();
    final dark = AppTheme.darkTheme();
    expect(light.brightness, Brightness.light);
    expect(dark.brightness, Brightness.dark);
    expect(light.scaffoldBackgroundColor, AppColors.light.background);
    expect(dark.scaffoldBackgroundColor, AppColors.dark.background);
    expect(dark.colorScheme.primary, AppColors.dark.primary);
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
