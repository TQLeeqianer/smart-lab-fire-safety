import 'package:flutter/material.dart';

/// The ease and timing the web admin uses when a page comes in.
const pageEnterCurve = Cubic(0.23, 1, 0.32, 1);
const pageEnterDuration = Duration(milliseconds: 340);

/// The ease the selection mark uses when it slides to another item.
const indicatorSlideCurve = Cubic(0.32, 0.72, 0, 1);
const indicatorSlideDuration = Duration(milliseconds: 320);

/// A new page fades in and settles up by a few pixels; the old one fades out
/// quickly underneath, so the two never sit on top of each other for long.
/// There is no blur and no scaling. With "reduce motion" on there is no motion.
class FadeShiftPageTransitionsBuilder extends PageTransitionsBuilder {
  const FadeShiftPageTransitionsBuilder();

  static const _shift = 12.0;

  @override
  Duration get transitionDuration => pageEnterDuration;

  @override
  Widget buildTransitions<T>(
    PageRoute<T> route,
    BuildContext context,
    Animation<double> animation,
    Animation<double> secondaryAnimation,
    Widget child,
  ) {
    if (MediaQuery.maybeDisableAnimationsOf(context) ?? false) return child;

    final enter = CurvedAnimation(
      parent: animation,
      curve: pageEnterCurve,
      reverseCurve: Curves.easeIn,
    );
    final leave = CurvedAnimation(
      parent: secondaryAnimation,
      curve: const Interval(0, 0.4, curve: Curves.easeOut),
    );

    return FadeTransition(
      opacity: ReverseAnimation(leave),
      child: FadeTransition(
        opacity: enter,
        child: AnimatedBuilder(
          animation: enter,
          child: child,
          builder: (context, child) => Transform.translate(
            offset: Offset(0, (1 - enter.value) * _shift),
            child: child,
          ),
        ),
      ),
    );
  }
}
