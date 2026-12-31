/// Motion — V3 §45.
///
/// The four durations and the easing are the ones `docs/DESIGN_SYSTEM.md` §5 states, and the
/// same ones the web keeps in `backend/resources/js/lib/motion.js` and as `--motion-*` in the
/// stylesheet. One scale across both clients, so a figure changes at the same speed wherever
/// it is read.
///
/// Three rules this file exists to enforce, because each is a way motion lies about money:
///
///  1. **A figure never counts up.** Animating 0 → 665,756.004 draws every number in between,
///     and each one is a false statement about the business. A changed figure CROSS-FADES:
///     the reader sees that it changed without ever reading a value that was not true.
///  2. **A chart reveals once, on mount.** Re-animating a series on every filter change turns
///     a comparison into a performance and costs a frame budget the handset does not have.
///  3. **Reduced motion means none.** Not shorter: none. Everything here collapses to its end
///     state when the platform asks for it, and nothing depends on an animation having run.
library;

import 'package:material_ui/material_ui.dart';

/// How long things take. One scale, so nothing in the app invents its own.
abstract final class Motion {
  /// A chip, a chevron, a colour: fast enough to feel like a response.
  static const quick = Duration(milliseconds: 120);

  /// A figure changing, a panel swapping: long enough to notice, short enough to ignore.
  static const normal = Duration(milliseconds: 180);

  /// Something settling into place after it moved.
  static const settle = Duration(milliseconds: 240);

  /// A chart drawing itself for the first time.
  static const reveal = Duration(milliseconds: 320);

  static const curve = Curves.easeOutCubic;

  /// Whether this reader wants motion at all. The platform setting, not a preference of ours:
  /// iOS Reduce Motion and Android's animator duration scale both land here.
  static bool allowed(BuildContext context) =>
      !MediaQuery.maybeDisableAnimationsOf(context).ordinarily(false);
}

extension on bool? {
  bool ordinarily(bool fallback) => this ?? fallback;
}

/// Draws a chart in, once, from a progress of 0 to 1.
///
/// The builder is handed the progress rather than a finished chart, so a painter can reveal
/// along its own axis — a curve drawing left to right says "this is a sequence" in a way a
/// fade does not. With reduced motion the builder is called once with 1 and never rebuilt,
/// which also means the chart costs nothing to show.
class ChartReveal extends StatefulWidget {
  const ChartReveal({super.key, required this.builder, this.duration = Motion.reveal});

  final Widget Function(BuildContext context, double progress) builder;
  final Duration duration;

  @override
  State<ChartReveal> createState() => _ChartRevealState();
}

class _ChartRevealState extends State<ChartReveal> with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(
    vsync: this,
    duration: widget.duration,
  );

  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();

    // Decided here rather than in initState because the media query is what decides it, and
    // a reader can change the setting while the app is open.
    if (_started) return;
    _started = true;

    if (Motion.allowed(context)) {
      _controller.forward();
    } else {
      _controller.value = 1;
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (_controller.isCompleted) return widget.builder(context, 1);

    return AnimatedBuilder(
      animation: _controller,
      builder: (context, _) => widget.builder(context, Motion.curve.transform(_controller.value)),
    );
  }
}

/// Reveals a chart from the start of its plot to the end, once.
///
/// A line that draws itself along its own axis says "this is a sequence" in a way a fade does
/// not. The clip is in PLOT space, which does not mirror: a time axis runs the same way in
/// both languages — the design system pins that — and so does the reveal that follows it.
///
/// Nothing is animated after the first pass. A chart whose data changed is redrawn at once,
/// because sweeping it again would draw the new series through the old one's positions, and
/// every frame in between is a figure the business never had.
class ChartSweep extends StatelessWidget {
  const ChartSweep({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) => ChartReveal(
    builder: (context, progress) =>
        progress >= 1 ? child : ClipRect(clipper: _Sweep(progress), child: child),
  );
}

class _Sweep extends CustomClipper<Rect> {
  const _Sweep(this.progress);

  final double progress;

  @override
  Rect getClip(Size size) => Rect.fromLTWH(0, 0, size.width * progress, size.height);

  @override
  bool shouldReclip(_Sweep oldClipper) => oldClipper.progress != progress;
}
