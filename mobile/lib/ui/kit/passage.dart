/// How one page follows another.
///
/// A page that comes next moves along the reading direction ([passages]): from the left in Arabic,
/// from the right in English. A tile that opens grows into its page ([growPage]). An iPhone keeps
/// its own movement for the first, and its swipe back for both; Android keeps its predictive back.
/// Whoever asked their device for less movement gets the page at once.
library;

import 'package:cupertino_ui/cupertino_ui.dart'
    show CupertinoPageTransitionsBuilder, CupertinoRouteTransitionMixin;
import 'package:material_ui/material_ui.dart';

import '../../theme/app_theme.dart';
import 'light.dart';
import 'panes.dart';

const passages = PageTransitionsTheme(
  builders: {
    TargetPlatform.android: _AlongTheLine(),
    TargetPlatform.fuchsia: _AlongTheLine(),
    TargetPlatform.linux: _AlongTheLine(),
    TargetPlatform.windows: _AlongTheLine(),
    TargetPlatform.iOS: _AsAnIPhone(),
    TargetPlatform.macOS: _AsAnIPhone(),
  },
);

/// Opens [page] over the one [context] stands in, or beside it where the window has room for both.
///
/// What is opened out of a center stands in the light of that center.
Future<T?> openPage<T>(BuildContext context, Widget page) {
  final lit = _litAs(context, page);

  return Panes.open<T>(context, lit) ??
      Navigator.of(context).push<T>(MaterialPageRoute<T>(builder: (_) => lit));
}

Widget _litAs(BuildContext context, Widget page) => page is CenterLight
    ? page
    : CenterLight(
        context.getInheritedWidgetOfExactType<CenterLight>()?.center ?? HouseCenter.overview,
        child: page,
      );

/// Opens [page] out of the part of the screen [context] is: the tile that was pressed.
Future<T?> growPage<T>(BuildContext context, Widget opened) {
  final page = _litAs(context, opened);
  if (Panes.open<T>(context, page) case final beside?) return beside;
  final box = context.findRenderObject();
  final navigator = Navigator.of(context);
  if (box is! RenderBox || !box.hasSize) return openPage<T>(context, page);
  final from = box.localToGlobal(Offset.zero, ancestor: navigator.context.findRenderObject());

  return navigator.push<T>(
    _Growing<T>(from: from & box.size, tile: context.shades.tile, builder: (_) => page),
  );
}

class _AlongTheLine extends PageTransitionsBuilder {
  const _AlongTheLine();

  @override
  Duration get transitionDuration => Time.slow;

  @override
  Widget buildTransitions<T>(
    PageRoute<T> route,
    BuildContext context,
    Animation<double> animation,
    Animation<double> secondaryAnimation,
    Widget child,
  ) {
    final drawn = route.popGestureInProgress;
    final page = CenterLight(HouseCenter.overview, child: child);

    // The platform's own builder holds what follows a finger, and moves nothing without one.
    return const PredictiveBackPageTransitionsBuilder().buildTransitions(
      route,
      context,
      drawn ? animation : kAlwaysCompleteAnimation,
      drawn ? secondaryAnimation : kAlwaysDismissedAnimation,
      drawn || MediaQuery.disableAnimationsOf(context)
          ? page
          : _Along(coming: animation, going: secondaryAnimation, child: page),
    );
  }
}

/// The movement of the platform itself, over the ground of ours.
class _AsAnIPhone extends CupertinoPageTransitionsBuilder {
  const _AsAnIPhone();

  @override
  Widget buildTransitions<T>(
    PageRoute<T> route,
    BuildContext context,
    Animation<double> animation,
    Animation<double> secondaryAnimation,
    Widget child,
  ) => super.buildTransitions<T>(
    route,
    context,
    animation,
    secondaryAnimation,
    CenterLight(HouseCenter.overview, child: child),
  );
}

/// Thirty points along the line, and gone before the next one is there.
class _Along extends StatelessWidget {
  const _Along({required this.coming, required this.going, required this.child});

  final Animation<double> coming;
  final Animation<double> going;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final onward = Directionality.of(context) == TextDirection.rtl ? -30.0 : 30.0;

    return ColoredBox(
      color: context.shades.page,
      child: AnimatedBuilder(
        animation: Listenable.merge([coming, going]),
        builder: (context, page) => Transform.translate(
          offset: Offset(
            onward * (1 - spring.transform(coming.value) - spring.transform(going.value)),
            0,
          ),
          child: page,
        ),
        child: FadeTransition(
          opacity: CurvedAnimation(parent: coming, curve: const Interval(0.2, 0.8)),
          child: FadeTransition(
            opacity: ReverseAnimation(
              CurvedAnimation(parent: going, curve: const Interval(0, 0.35)),
            ),
            child: child,
          ),
        ),
      ),
    );
  }
}

class _Growing<T> extends MaterialPageRoute<T> {
  _Growing({required super.builder, required this.from, required this.tile});

  final Rect from;
  final Color tile;

  @override
  Duration get transitionDuration => Time.slow;

  /// The page beneath stays where it is: the tile is a part of it.
  @override
  bool canTransitionFrom(TransitionRoute<dynamic> previousRoute) => false;

  @override
  Widget buildTransitions(
    BuildContext context,
    Animation<double> animation,
    Animation<double> secondaryAnimation,
    Widget child,
  ) {
    final platform = Theme.of(context).platform;
    if (MediaQuery.disableAnimationsOf(context)) {
      return super.buildTransitions(context, animation, secondaryAnimation, child);
    }
    final grown = popGestureInProgress
        ? child
        : _Grown(coming: animation, from: from, tile: tile, child: child);
    final still = popGestureInProgress ? animation : kAlwaysCompleteAnimation;

    return platform == TargetPlatform.iOS || platform == TargetPlatform.macOS
        ? CupertinoRouteTransitionMixin.buildPageTransitions<T>(
            this,
            context,
            still,
            secondaryAnimation,
            grown,
          )
        : const _AlongTheLine().buildTransitions<T>(
            this,
            context,
            still,
            secondaryAnimation,
            grown,
          );
  }
}

class _Grown extends StatelessWidget {
  const _Grown({required this.coming, required this.from, required this.tile, required this.child});

  final Animation<double> coming;
  final Rect from;
  final Color tile;
  final Widget child;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) => AnimatedBuilder(
      animation: coming,
      builder: (context, page) {
        final done = spring.transform(coming.value);
        if (coming.isCompleted) return page!;
        final now = Rect.lerp(from, Offset.zero & room.biggest, done)!;
        final scale = now.width / room.maxWidth;

        return Stack(
          children: [
            Positioned.fromRect(
              rect: now,
              child: ClipRRect(
                borderRadius: BorderRadius.circular(Corner.tile * (1 - done)),
                child: ColoredBox(
                  color: tile,
                  child: OverflowBox(
                    alignment: Alignment.topCenter,
                    minWidth: room.maxWidth,
                    maxWidth: room.maxWidth,
                    minHeight: room.maxHeight,
                    maxHeight: room.maxHeight,
                    child: Transform.scale(
                      scale: scale,
                      alignment: Alignment.topCenter,
                      child: Opacity(
                        opacity: const Interval(0.1, 0.55).transform(coming.value),
                        child: page,
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ],
        );
      },
      child: child,
    ),
  );
}
