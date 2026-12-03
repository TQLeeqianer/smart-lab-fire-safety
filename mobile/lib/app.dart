import 'package:flutter/material.dart';

import 'core/routing/app_router.dart';
import 'core/theme/app_colors.dart';
import 'core/theme/app_theme.dart';

class SmartLabApp extends StatelessWidget {
  const SmartLabApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp.router(
      title: 'SafeLab Monitor',
      theme: AppTheme.lightTheme(),
      darkTheme: AppTheme.darkTheme(),
      // Dark console by default, like the web admin.
      themeMode: ThemeMode.dark,
      routerConfig: appRouter,
      debugShowCheckedModeBanner: false,
      builder: (context, child) => AppPaletteScope(child: child!),
    );
  }
}

/// Points [AppColors] at the palette of the active theme and repaints the
/// tree when the system switches between light and dark.
class AppPaletteScope extends StatefulWidget {
  const AppPaletteScope({super.key, required this.child});

  final Widget child;

  @override
  State<AppPaletteScope> createState() => _AppPaletteScopeState();
}

class _AppPaletteScopeState extends State<AppPaletteScope> {
  Brightness? _brightness;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final brightness = Theme.of(context).brightness;
    if (brightness == _brightness) return;
    final switching = _brightness != null;
    _brightness = brightness;
    AppColors.use(brightness);
    if (switching) {
      // Screens read AppColors directly, so rebuild them all, keeping state.
      void rebuild(Element element) {
        element.markNeedsBuild();
        element.visitChildren(rebuild);
      }

      (context as Element).visitChildren(rebuild);
    }
  }

  @override
  Widget build(BuildContext context) {
    // Soft mint and teal light behind every page; cards are frosted glass over it.
    return DecoratedBox(
      decoration: BoxDecoration(color: AppColors.background),
      child: Stack(
        children: [
          Positioned.fill(
            child: DecoratedBox(
              decoration: BoxDecoration(
                gradient: RadialGradient(
                  center: const Alignment(-0.9, -1.0),
                  radius: 1.1,
                  colors: [AppColors.glowA, AppColors.glowA.withValues(alpha: 0)],
                ),
              ),
            ),
          ),
          Positioned.fill(
            child: DecoratedBox(
              decoration: BoxDecoration(
                gradient: RadialGradient(
                  center: const Alignment(1.1, 0.15),
                  radius: 1.0,
                  colors: [AppColors.glowB, AppColors.glowB.withValues(alpha: 0)],
                ),
              ),
            ),
          ),
          Positioned.fill(
            child: DecoratedBox(
              decoration: BoxDecoration(
                gradient: RadialGradient(
                  center: const Alignment(-0.2, 1.2),
                  radius: 1.0,
                  colors: [
                    AppColors.glowA.withValues(alpha: AppColors.glowA.a * 0.6),
                    AppColors.glowA.withValues(alpha: 0),
                  ],
                ),
              ),
            ),
          ),
          widget.child,
        ],
      ),
    );
  }
}
