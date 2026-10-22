import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/app.dart';
import 'package:mobile/core/theme/app_colors.dart';
import 'package:mobile/core/theme/app_theme.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  tearDown(() => AppColors.use(Brightness.light));

  test('publishes the iOS light palette', () {
    const colors = AppColors.light;
    expect(colors.background, const Color(0xFFF2F2F7));
    expect(colors.surface, const Color(0xFFFFFFFF));
    expect(colors.primary, const Color(0xFF007AFF));
    expect(colors.accent, const Color(0xFF007AFF));

    expect(colors.danger, const Color(0xFFD70015));
    expect(colors.warning, const Color(0xFFA05A00));
    expect(colors.success, const Color(0xFF248A3D));
  });

  test('publishes the iOS dark command-centre palette', () {
    const colors = AppColors.dark;
    expect(colors.background, const Color(0xFF000000));
    expect(colors.surface, const Color(0xFF1C1C1E));
    expect(colors.primary, const Color(0xFFFF9F0A));
    expect(colors.onPrimary, const Color(0xFF000000));

    expect(colors.danger, const Color(0xFFFF453A));
    expect(colors.warning, const Color(0xFFFFD60A));
    expect(colors.success, const Color(0xFF30D158));
  });

  test('uses rounded iOS controls with an accent focus state', () {
    final theme = AppTheme.lightTheme();
    final cardShape = theme.cardTheme.shape! as RoundedRectangleBorder;
    final cardRadius = cardShape.borderRadius.resolve(TextDirection.ltr);
    expect(cardRadius.topLeft.x, 16);

    final inputBorder =
        theme.inputDecorationTheme.border! as OutlineInputBorder;
    expect(inputBorder.borderRadius.topLeft.x, 12);

    final buttonShape =
        theme.filledButtonTheme.style!.shape!.resolve(<WidgetState>{})!
            as RoundedRectangleBorder;
    final buttonRadius = buttonShape.borderRadius.resolve(TextDirection.ltr);
    expect(buttonRadius.topLeft.x, 12);

    final focusedBorder =
        theme.inputDecorationTheme.focusedBorder! as OutlineInputBorder;
    expect(focusedBorder.borderSide.color, AppColors.light.accent);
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
