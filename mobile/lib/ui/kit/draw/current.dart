/// The letter of the house, written by a current: threads in the hues of all its matters come in from the edge of the
/// window, become one water in the stem, go round the bowl once, pass behind the stem and leave as lime. It stands where
/// nobody has come in yet, says nothing about a figure, and whoever hears the page is not told of it.
///
/// The same letter as on the web (`components/frame/theCurrent.js`). In a page that is read from the left it runs the other
/// way round, so that it always leaves towards what is asked.
library;

import 'dart:math' as math;
import 'dart:ui' as ui;

import 'package:material_ui/material_ui.dart';

import '../../../theme/app_theme.dart';
import '../light.dart';

/// Fills whatever it stands in, and writes the letter into the part of it that is not [beneath] something else.
///
/// It comes in once while the app is open and stands whole on every page after that, so that the first page, the lock and
/// the door follow each other without the letter being written anew.
///
/// Where somebody is under way, or the way is shut, it says so by how far it has come ([reach]): what it has not reached yet
/// stands there in threads as thin as a hair. Where two sides do not fit each other the letter [isCut].
class HouseCurrent extends StatelessWidget {
  const HouseCurrent({
    super.key,
    this.beneath = EdgeInsetsDirectional.zero,
    this.aside = 0.24,
    this.reach = 1,
    this.isCut = false,
    this.words = Size.zero,
  });

  /// How far words stand over it, across from the start of the line and down. The way out of the letter does not run
  /// through them.
  final Size words;

  /// What of it lies under what is asked: the foot on a phone, the end of the line in a wide window.
  final EdgeInsetsDirectional beneath;

  /// How far from the middle towards the end of the line the letter stands, as a part of the width: words stand at the start.
  final double aside;

  /// How much of its way it has come: a third to where the letter begins, whichever way it is written, a half for the letter,
  /// and the rest to where it leaves.
  final double reach;

  /// Its head no longer stands on its stem.
  final bool isCut;

  static bool _hasCome = false;

  /// Where the page before left it, from where it goes on.
  static double _stood = 1;

  @override
  Widget build(BuildContext context) {
    Widget drawn(double shown) => CustomPaint(
      size: Size.infinite,
      painter: _Current(
        hues: context.hues,
        isLight: Theme.of(context).brightness == Brightness.light,
        isRight: Directionality.of(context) == TextDirection.rtl,
        shown: shown,
        beneath: beneath.resolve(Directionality.of(context)),
        aside: aside,
        isCut: isCut,
        words: words,
      ),
    );

    return ExcludeSemantics(
      child: RepaintBoundary(
        child: _hasCome
            ? TweenAnimationBuilder<double>(
                tween: Tween(begin: _stood, end: reach),
                duration: MediaQuery.disableAnimationsOf(context)
                    ? Duration.zero
                    : const Duration(milliseconds: 480),
                curve: spring,
                builder: (_, at, _) => drawn(_stood = at),
              )
            : Once(
                within: const Duration(milliseconds: 1500),
                builder: (_, done) {
                  if (done == 1) {
                    _hasCome = true;
                    _stood = reach;
                  }

                  return drawn(done * reach);
                },
              ),
      ),
    );
  }
}

/// What a stretch of the way is: coming in from the edge, a stroke of the letter, or going out.
enum _Part { coming, stem, bowl, behind, going }

typedef _Point = ({double x, double y, double nx, double ny, double spread, _Part part});

class _Current extends CustomPainter {
  const _Current({
    required this.hues,
    required this.isLight,
    required this.isRight,
    required this.shown,
    required this.beneath,
    required this.aside,
    required this.isCut,
    required this.words,
  });

  final Spectrum hues;
  final bool isLight;
  final bool isRight;
  final double shown;
  final EdgeInsets beneath;
  final double aside;
  final bool isCut;
  final Size words;

  static const int _threads = 15;

  /// So many points of a thread are one stroke, which goes from one colour to the next.
  static const int _run = 6;

  static double _ease(double x) {
    final v = x.clamp(0.0, 1.0);

    return v * v * (3 - 2 * v);
  }

  (List<_Point>, double, double, double, double) _way(Size size) {
    final own = beneath.deflateRect(Offset.zero & size);
    final unit = math.min(own.height * 0.70 / 530, own.width * 0.60 / 330);
    final (band, r) = (100 * unit, 115 * unit);
    // From its stem to the round of its bowl it is 330 wide, and no edge of the window cuts it.
    final least = own.left + 50 * unit + 14;
    final most = own.right - 280 * unit - 14;
    final wished = own.center.dx - 65 * unit - (isRight ? 1 : -1) * own.width * aside;
    final xs = math.max(least, math.min(most, wished));
    final yc = own.center.dy - 100 * unit;
    final foot = yc + 330 * unit;
    final step = math.max(3.0, unit * 6);
    final out = <_Point>[];
    void put(double x, double y, double dx, double dy, double spread, _Part part) =>
        out.add((x: x, y: y, nx: -dy, ny: dx, spread: spread, part: part));

    // From the edge of the window: one long bend, wide as it comes and close as it rises.
    final turn = math.max(r * 1.55, 90.0);
    final (sx, sy) = (size.width + 60, foot + turn);
    final bend = [
      Offset(sx, sy),
      Offset(xs + (sx - xs) * 0.42, sy + turn * 0.1),
      Offset(xs, sy - turn * 0.02),
      Offset(xs, foot),
    ];
    final many = math.max(40, ((sx - xs + turn) / step).round());
    for (var i = 0; i < many; i++) {
      final (v, u) = (i / many, 1 - i / many);
      final at =
          bend[0] * (u * u * u) +
          bend[1] * (3 * u * u * v) +
          bend[2] * (3 * u * v * v) +
          bend[3] * (v * v * v);
      final by =
          (bend[1] - bend[0]) * (3 * u * u) +
          (bend[2] - bend[1]) * (6 * u * v) +
          (bend[3] - bend[2]) * (3 * v * v);
      final long = by.distance == 0 ? 1.0 : by.distance;
      put(at.dx, at.dy, by.dx / long, by.dy / long, 1 - _ease(i / many), _Part.coming);
    }
    for (var y = foot; y > yc; y -= step) {
      put(xs, y, 0, -1, 0, _Part.stem);
    }
    for (var a = math.pi; a < math.pi * 2.5; a += step / r) {
      put(xs + r + r * math.cos(a), yc + r * math.sin(a), -math.sin(a), math.cos(a), 0, _Part.bowl);
    }
    final end = xs - band / 2;
    for (var x = xs + r; x > end; x -= step) {
      put(x, yc + r, -1, 0, 0, _Part.behind);
    }
    final goes = math.max(1, ((end + 60) / step).ceil());
    for (var n = 0; n < goes; n++) {
      put(end - n * step, yc + r, -1, 0, _ease((n + 1) / goes * 1.15), _Part.going);
    }

    return (out, band, unit, xs, yc);
  }

  @override
  void paint(Canvas canvas, Size size) {
    final own = beneath.deflateRect(Offset.zero & size);
    // Lower than this it would be a knot and no letter: the keyboard is up.
    if (own.width < 120 || own.height < 118) return;
    final (_, _, unit, _, yc) = _way(size);
    if (!isRight && yc + 60 * unit < words.height) {
      canvas.saveLayer(Offset.zero & size, Paint());
      _whole(canvas, size, own);
      canvas
        ..drawRect(
          Offset.zero & size,
          Paint()
            ..blendMode = BlendMode.dstIn
            ..shader = LinearGradient(
              colors: const [Color(0x00000000), Color(0xFF000000)],
              stops: [
                for (final on in const [0, 60]) math.min(1, (words.width + on) / size.width),
              ],
            ).createShader(Offset.zero & size),
        )
        ..restore();
      return;
    }
    _whole(canvas, size, own);
  }

  void _whole(Canvas canvas, Size size, Rect own) {
    if (!isCut) return _write(canvas, size, Offset.zero & size);

    // Under the bowl, and as far aside as half of its stem is wide.
    final (_, band, _, _, yc) = _way(size);
    final at = yc + band * 1.15 + band * 0.62;
    _write(canvas, size, Rect.fromLTRB(0, at + band * 0.09, size.width, size.height));
    canvas
      ..save()
      ..translate((isRight ? 1 : -1) * band * 0.46, -band * 0.09);
    _write(canvas, size, Rect.fromLTRB(-size.width, -size.height, size.width * 2, at));
    canvas.restore();
  }

  void _write(Canvas canvas, Size size, Rect within) {
    canvas
      ..save()
      ..clipRect(within);
    final own = beneath.deflateRect(Offset.zero & size);

    Color of(HueStep step) => isLight ? step.to : step.hue;
    // What each thread is before it is one with the rest: sold, in hand, outside, in order, people, late, goods, running.
    final matters = [
      for (final hue in [
        hues.violet,
        hues.violet,
        hues.azure,
        hues.sky,
        hues.teal,
        hues.orchid,
        hues.orchid,
        hues.coral,
        hues.amber,
        hues.coral,
        hues.violet,
        hues.azure,
        hues.azure,
        hues.teal,
        hues.aqua,
      ])
        of(hue),
    ];
    final stops = [
      (hues.teal.to, 0.3),
      (hues.teal.from, 0.46),
      (hues.aqua.to, 0.58),
      (hues.lime.from, 0.74),
      (isLight ? hues.lime.deep : hues.lime.to, 1.0),
    ];
    Color one(double at) {
      if (at <= stops.first.$2) return stops.first.$1;
      for (var n = 1; n < stops.length; n++) {
        final ((a, x), (b, y)) = (stops[n - 1], stops[n]);
        if (at <= y) return Color.lerp(a, b, (at - x) / (y - x))!;
      }

      return stops.last.$1;
    }

    final (points, band, unit, xs, yc) = _way(size);
    // Each point is as far along as whoever reads this way comes to it.
    double along(int i) => (isRight ? i : points.length - 1 - i) / points.length;
    // The letter lies between these two, and before and after it the threads lie loose.
    final going = points.indexWhere((p) => p.part == _Part.going);
    final stem = points.indexWhere((p) => p.part == _Part.stem);
    final (first, last) = isRight ? (along(stem), along(going)) : (along(going), along(stem));
    final come = shown < 0.33
        ? first * shown / 0.33
        : shown < 0.83
        ? first + (last - first) * (shown - 0.33) / 0.5
        : last + (1 - last) * (shown - 0.83) / 0.17;
    // What it has reached ends round, as water does that comes on.
    bool isIn(int n, int i) {
      if (shown >= 1) return true;
      final off = (n + 0.5) / _threads * 2 - 1;

      return along(i) <= come - off * off * band * 0.42 / math.max(3, unit * 6) / points.length;
    }

    final thread = band / _threads;
    final wide = math.min(size.height * 0.5, band * (own.width < 600 ? 2.1 : 4.4));

    Offset place(int n, int i) {
      final p = points[i];
      final across = (n + 0.5) / _threads - 0.5;
      final loose = across * (band + (wide - band) * p.spread);
      final wave = p.spread * math.sin(i / 34 + n * 0.42) * band * (0.16 + 0.1 * math.sin(n * 1.7));

      // What goes out spreads downwards alone: over it stands a word for whoever comes.
      final under = p.part == _Part.going ? (wide - band) / 2 * p.spread + wave.abs() - wave : 0.0;

      return Offset(p.x + p.nx * (loose + wave), p.y + p.ny * (loose + wave) + under);
    }

    Color hueAt(int n, int i) {
      final p = points[i];
      final at = along(i);
      // Rounder towards its middle, as a rope of water is.
      final deep = 1 - ((n + 0.5) / _threads - 0.5).abs() * 2;
      final relief = (n.isOdd ? 0.05 : -0.05) + (deep - 0.5) * 0.26;

      return Color.lerp(
        Color.lerp(matters[n], one(at), _ease((at - 0.24) / 0.3)),
        relief > 0 ? Colors.white : const Color(0xFF001822),
        relief.abs() * (1 - p.spread),
      )!.withValues(alpha: math.min(1, 1.05 - p.spread * (isLight ? 0.42 : 0.55)));
    }

    /// The threads where they lie loose: each one body from end to end, thinner the further it is from the letter.
    void loose(int first, int until) {
      for (var n = 0; n < _threads; n++) {
        final seen = [
          for (var i = first; i < until; i++)
            if (isIn(n, i)) i,
        ];
        if (seen.length < 3) continue;
        final (near, far) = (<Offset>[], <Offset>[]);
        for (final (k, i) in seen.indexed) {
          final at = place(n, i);
          final before = place(n, seen[math.max(0, k - 1)]);
          final after = place(n, seen[math.min(seen.length - 1, k + 1)]);
          final way = after - before;
          final half =
              math.max(1.2, (thread + 0.7) * math.pow(1 - points[i].spread, 1.6)) /
              2 /
              math.max(0.001, way.distance);
          final side = Offset(-way.dy, way.dx) * half;
          near.add(at + side);
          far.add(at - side);
        }
        final (from, to) = (place(n, seen.first), place(n, seen.last));
        final line = to - from;
        final (colours, stops) = (<Color>[], <double>[]);
        // The last one counts whatever the step comes to, or the letter would begin in another colour than its thread ends in.
        for (final k in {for (var k = 0; k < seen.length; k += 5) k, seen.length - 1}) {
          final gone = place(n, seen[k]) - from;
          final stop = (gone.dx * line.dx + gone.dy * line.dy) / line.distanceSquared;
          stops.add(math.max(stops.lastOrNull ?? 0, stop.clamp(0.0, 1.0)));
          colours.add(hueAt(n, seen[k]));
        }
        if (colours.length < 2) continue;
        canvas.drawPath(
          Path()..addPolygon([...near, ...far.reversed], true),
          Paint()..shader = ui.Gradient.linear(from, to, colours, stops),
        );
      }
    }

    void run(int first, int until) {
      for (var n = 0; n < _threads; n++) {
        for (var i = first; i < until - 1; i += _run) {
          final last = math.min(until - 1, i + _run);
          // A little further than its end, so that no seam shows.
          final seen = [
            for (var j = i; j <= math.min(until - 1, last + 1); j++)
              if (isIn(n, j)) place(n, j),
          ];
          if (seen.length < 2) continue;
          final path = Path()..addPolygon(seen, false);
          canvas.drawPath(
            path,
            Paint()
              ..style = PaintingStyle.stroke
              ..strokeJoin = StrokeJoin.round
              ..strokeWidth = thread + 0.7
              ..shader = ui.Gradient.linear(place(n, i), place(n, last), [
                hueAt(n, i),
                hueAt(n, last),
              ]),
          );
        }
        // The light that lies on it.
        if (n.isEven) continue;
        final light = Path();
        var isDown = false;
        for (var i = first; i < until; i++) {
          if (points[i].spread > 0.5 || !isIn(n, i)) {
            isDown = false;
            continue;
          }
          final at = place(n, i);
          isDown ? light.lineTo(at.dx, at.dy) : light.moveTo(at.dx, at.dy);
          isDown = true;
        }
        canvas.drawPath(
          light,
          Paint()
            ..style = PaintingStyle.stroke
            ..strokeWidth = math.max(0.6, unit * 0.9)
            ..color = Colors.white.withValues(alpha: isLight ? 0.3 : 0.24),
        );
      }
    }

    void shade(Path path, Color colour, double width, double soft) => canvas.drawPath(
      path,
      Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = width
        ..color = colour
        ..maskFilter = MaskFilter.blur(BlurStyle.normal, soft),
    );

    final behind = points.indexWhere((p) => p.part == _Part.behind);

    // What it has not reached yet.
    if (shown < 1) {
      for (var n = 0; n < _threads; n++) {
        final hair = Path()..moveTo(place(n, 0).dx, place(n, 0).dy);
        for (var i = 1; i < points.length; i++) {
          hair.lineTo(place(n, i).dx, place(n, i).dy);
        }
        canvas.drawPath(
          hair,
          Paint()
            ..style = PaintingStyle.stroke
            ..strokeWidth = 1
            ..color = hues.mute.hue.withValues(alpha: isLight ? 0.5 : 0.42),
        );
      }
    }

    // Its shade on what lies beneath, before anything of it.
    final letter = Path();
    var isDown = false;
    for (var i = stem; i < behind; i++) {
      if (along(i) > come) continue;
      final at = Offset(points[i].x + unit * 6, points[i].y + unit * 26);
      isDown ? letter.lineTo(at.dx, at.dy) : letter.moveTo(at.dx, at.dy);
      isDown = true;
    }
    shade(
      letter,
      isLight ? const Color(0x3D141828) : const Color(0xB3000000),
      band * 0.92,
      unit * 20,
    );

    // What passes behind comes first, then the letter over it with its shade.
    loose(math.max(0, going - 3), points.length);
    run(behind - 2, going);
    final over = points.indexWhere((p) => p.part == _Part.stem && p.y <= yc + band * 1.15);
    if (isIn(_threads ~/ 2, over)) {
      shade(
        Path()
          ..moveTo(xs, yc + band * 0.55)
          ..lineTo(xs, yc + band * 1.85),
        const Color(0x8C001A24),
        band * 1.04,
        unit * 10,
      );
    }
    loose(0, math.min(points.length, stem + 3));
    // The light of the letter comes up along the threads as they close, and does not begin at a line.
    for (var n = 1; n < _threads; n += 2) {
      for (var i = 0; i < stem; i++) {
        final near = 1 - points[i].spread * 2;
        if (near <= 0 || !isIn(n, i) || !isIn(n, i + 1)) continue;
        canvas.drawLine(
          place(n, i),
          place(n, i + 1),
          Paint()
            ..strokeWidth = math.max(0.6, unit * 0.9)
            ..color = Colors.white.withValues(alpha: near * (isLight ? 0.3 : 0.24)),
        );
      }
    }
    run(stem, behind + 1);
    canvas.restore();
  }

  @override
  bool shouldRepaint(_Current old) =>
      old.shown != shown ||
      old.isRight != isRight ||
      old.isLight != isLight ||
      old.hues != hues ||
      old.beneath != beneath ||
      old.aside != aside ||
      old.isCut != isCut ||
      old.words != words;
}
