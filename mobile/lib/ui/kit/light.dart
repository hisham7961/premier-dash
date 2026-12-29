/// The ground a page lies on, and the skin of every piece.
///
/// The ground is black with a breath of petrol in its depth, or cool chalk. A piece has one drawn outline, its cut
/// corner included, lit at the top. A block of colour is a piece of one hue.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../theme/app_theme.dart';
import 'head.dart' show HeadRoom;

/// Tells every part beneath it which center it belongs to, and lays the page on its ground.
class CenterLight extends InheritedWidget {
  CenterLight(this.center, {super.key, required Widget child})
    : super(
        child: _Ground(child: HeadRoom(child: child)),
      );

  final HouseCenter center;

  static HouseCenter of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<CenterLight>()?.center ?? HouseCenter.overview;

  /// The two hues of the center, for what has no matter of its own.
  static (HueStep, HueStep) huesOf(BuildContext context) {
    final (center, hues) = (of(context), context.hues);

    return (hues.named(center.first), hues.named(center.second));
  }

  @override
  bool updateShouldNotify(CenterLight old) => old.center != center;
}

/// The matter of what is drawn beneath it: its hue, on every page the same.
class InHue extends InheritedWidget {
  const InHue(this.hue, {super.key, required super.child});

  final HueStep Function(Spectrum hues) hue;

  /// The hue of what is drawn where [context] stands. On a block of colour it is a step of what is written there.
  static HueStep of(BuildContext context) {
    final hues = context.hues;
    if (hues.block != null) return hues.violet;
    final own = context.dependOnInheritedWidgetOfExactType<InHue>()?.hue(hues);
    if (own != null) return own;
    final (first, second) = CenterLight.huesOf(context);

    return first == hues.mute ? second : first;
  }

  @override
  bool updateShouldNotify(InHue old) => true;
}

/// The ground under a page: opaque, so that nothing shows through while one page follows another.
class _Ground extends StatelessWidget {
  const _Ground({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) => CustomPaint(
    painter: _Light(
      page: context.shades.page,
      petrol: context.hues.petrol.deep.withValues(alpha: context.hues.breath),
      isRight: Directionality.maybeOf(context) == TextDirection.rtl,
    ),
    child: child,
  );
}

class _Light extends CustomPainter {
  const _Light({required this.page, required this.petrol, required this.isRight});

  final Color page;
  final Color petrol;
  final bool isRight;

  @override
  void paint(Canvas canvas, Size size) {
    final all = Offset.zero & size;
    canvas.drawRect(all, Paint()..color = page);
    if (petrol.a == 0) return;
    final middle = Offset(isRight ? size.width * 0.85 : size.width * 0.15, -80);
    canvas.drawRect(
      all,
      Paint()
        ..shader = RadialGradient(colors: [petrol, petrol.withValues(alpha: 0)])
            .createShader(Rect.fromCircle(center: middle, radius: math.max(size.width, 420))),
    );
  }

  @override
  bool shouldRepaint(_Light old) =>
      old.page != page || old.petrol != petrol || old.isRight != isRight;
}

/// What a tile is made of.
enum Stuff {
  /// White on chalk, or charcoal on black.
  tile,

  /// Black in both themes: what leads, the bar, the rail.
  ink,

  /// One hue over the whole of it.
  block,
}

/// The skin of a tile, for a box and for a sheet of rows alike.
class Skin extends Decoration {
  const Skin({
    required this.hues,
    this.stuff = Stuff.tile,
    this.hue,
    this.shape = const RoundedRectangleBorder(
      borderRadius: BorderRadius.all(Radius.circular(Corner.tile)),
    ),
    this.isRight = false,
    this.isLifted = true,
  });

  /// The usual skin where [context] stands.
  factory Skin.of(
    BuildContext context, {
    Stuff stuff = Stuff.tile,
    HueStep? hue,
    ShapeBorder? shape,
    bool isLifted = true,
  }) => Skin(
    hues: context.hues,
    stuff: stuff,
    hue: hue,
    shape:
        shape ??
        const RoundedRectangleBorder(borderRadius: BorderRadius.all(Radius.circular(Corner.tile))),
    isRight: Directionality.of(context) == TextDirection.rtl,
    isLifted: isLifted,
  );

  final Spectrum hues;
  final Stuff stuff;

  /// Of a [Stuff.block].
  final HueStep? hue;
  final ShapeBorder shape;
  final bool isRight;

  /// Whether it casts a shade.
  final bool isLifted;

  @override
  Path getClipPath(Rect rect, TextDirection textDirection) =>
      shape.getOuterPath(rect, textDirection: textDirection);

  @override
  bool hitTest(Size size, Offset position, {TextDirection? textDirection}) =>
      shape.getOuterPath(Offset.zero & size, textDirection: textDirection).contains(position);

  @override
  BoxPainter createBoxPainter([VoidCallback? onChanged]) => _SkinPainter(this);

  @override
  bool operator ==(Object other) =>
      other is Skin &&
      other.hues == hues &&
      other.stuff == stuff &&
      other.hue == hue &&
      other.shape == shape &&
      other.isRight == isRight &&
      other.isLifted == isLifted;

  @override
  int get hashCode => Object.hash(hues, stuff, hue, shape, isRight, isLifted);
}

class _SkinPainter extends BoxPainter {
  _SkinPainter(this.of);

  final Skin of;

  @override
  void paint(Canvas canvas, Offset offset, ImageConfiguration configuration) {
    final rect = offset & configuration.size!;
    if (rect.isEmpty) return;
    final hues = of.hues;
    final path = of.shape.getOuterPath(rect, textDirection: configuration.textDirection);

    // Under a sheet of a thousand rows only its edges would be seen, and all of it blurred.
    if (of.isLifted && !debugDisableShadows && hues.shade.a > 0 && rect.height < 2400) {
      canvas.drawPath(
        path.shift(const Offset(0, 10)),
        Paint()
          ..color = hues.shade
          ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 13),
      );
    }

    final (a, b, rimA, rimB) = switch (of.stuff) {
      Stuff.tile => (hues.tileA, hues.tileB, hues.rimA, hues.rimB),
      Stuff.ink => (Spectrum.inkA, Spectrum.inkB, const Color(0x38FFFFFF), const Color(0x08FFFFFF)),
      Stuff.block => (of.hue!.from, of.hue!.to, const Color(0x80FFFFFF), const Color(0x14FFFFFF)),
    };
    canvas.drawPath(
      path,
      Paint()
        ..shader = LinearGradient(
          begin: Alignment(of.isRight ? 0.4 : -0.4, -1),
          end: Alignment(of.isRight ? -0.2 : 0.2, 1),
          colors: [a, b],
        ).createShader(rect),
    );
    // The outline is drawn within the tile, one path with its cut corner.
    canvas
      ..save()
      ..clipPath(path)
      ..drawPath(
        path,
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 2
          ..shader = LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: [rimA, rimB],
            stops: rect.height > 600 ? [0, 600 / rect.height] : null,
          ).createShader(rect),
      )
      ..restore();
  }
}

/// Lays [child] on a skin and cuts it to its shape.
class Skinned extends StatelessWidget {
  const Skinned({super.key, required this.skin, required this.child});

  final Skin skin;
  final Widget child;

  @override
  Widget build(BuildContext context) => DecoratedBox(
    decoration: skin,
    child: Material(
      type: MaterialType.transparency,
      shape: skin.shape,
      clipBehavior: Clip.antiAlias,
      child: child,
    ),
  );
}

/// Runs once from nothing to the whole, for a drawing that fills. It stands still at once where the phone asks for
/// less movement, and never runs again when the page is only built anew.
class Once extends StatefulWidget {
  const Once({super.key, required this.builder, this.within = const Duration(milliseconds: 900)});

  final Widget Function(BuildContext context, double done) builder;
  final Duration within;

  @override
  State<Once> createState() => _OnceState();
}

class _OnceState extends State<Once> with SingleTickerProviderStateMixin {
  late final _run = AnimationController(vsync: this, duration: widget.within);

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (MediaQuery.disableAnimationsOf(context)) {
      _run.value = 1;
    } else if (_run.value == 0 && !_run.isAnimating) {
      _run.forward();
    }
  }

  @override
  void dispose() {
    _run.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AnimatedBuilder(
    animation: _run,
    builder: (context, _) => widget.builder(context, spring.transform(_run.value)),
  );
}
