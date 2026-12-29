/// The current of the money, standing up: what was invoiced comes in from above by where it came from, what it cost and
/// what was spent leaves at the side, and what is left arrives in the pool below. All of it on one scale, as thick as
/// what it carries.
///
/// Solid happened. What nobody can place, or explain, runs as a dashed thread and is said so. The lines in the trunk are
/// water: they lead from no source to no end, for nobody knows which money went where.
library;

import 'dart:math' as math;

import 'package:intl/intl.dart' show Bidi;
import 'package:material_ui/material_ui.dart';

import '../../../theme/app_theme.dart';
import '../light.dart';
import '../touch.dart';
import 'drawing.dart';

/// One water of the river: where it comes from, or where it leaves to.
class Water {
  const Water(this.name, this.amount, this.said, {this.hue, this.isUnsure = false});

  final String name;

  /// On the scale of the whole. Nought where it is not known.
  final double amount;

  /// The figure as it is written beside it.
  final String said;
  final HueStep? hue;

  /// Nobody knows where it belongs: a thread, and no water.
  final bool isUnsure;
}

/// The river over the whole width it is given. [pool] stands in the water at its foot.
class River extends StatefulWidget {
  const River({
    super.key,
    required this.sources,
    required this.leaves,
    required this.whole,
    required this.left,
    required this.says,
    required this.pool,
    this.end,
    this.onChoose,
  });

  /// What is left arrives in this hue: lime, and another one where a lime block stands in the same window already.
  final HueStep Function(Spectrum hues)? end;

  /// The largest first.
  final List<Water> sources;

  /// In the order in which they are taken off.
  final List<Water> leaves;
  final double whole;
  final double left;

  /// What is drawn, for whoever hears the page.
  final String says;

  /// Stands in the pool, and is told what is chosen.
  final Widget Function(BuildContext context, Water? chosen) pool;
  final ValueChanged<Water?>? onChoose;

  @override
  State<River> createState() => _RiverState();
}

class _RiverState extends State<River> {
  Water? _chosen;

  @override
  void didUpdateWidget(River old) {
    super.didUpdateWidget(old);
    if (old.whole != widget.whole) _chosen = null;
  }

  void _press(Offset at, _Bed bed) {
    Water? found;
    for (final (area, water) in bed.places) {
      if (area.contains(at)) found = water;
    }
    if (found == _chosen) found = null;
    if (found == null && _chosen == null) return;
    Feel.choose();
    setState(() => _chosen = found);
    widget.onChoose?.call(found);
  }

  @override
  Widget build(BuildContext context) => Semantics(
    container: true,
    label: widget.says,
    child: LayoutBuilder(
      builder: (context, room) {
        final bed = _Bed(widget, context, room.maxWidth);

        return Stack(
          children: [
            Positioned.fill(
              child: GestureDetector(
                behavior: HitTestBehavior.opaque,
                excludeFromSemantics: true,
                onTapUp: (press) => _press(press.localPosition, bed),
                child: Once(
                  within: const Duration(milliseconds: 1100),
                  builder: (context, done) => CustomPaint(
                    painter: _River(
                      context,
                      bed: bed,
                      chosen: _chosen,
                      done: done,
                      end: (widget.end ?? (hues) => hues.lime)(context.hues),
                    ),
                    child: const SizedBox.expand(),
                  ),
                ),
              ),
            ),
            Padding(
              padding: EdgeInsets.only(top: bed.foot + 18),
              child: widget.pool(context, _chosen),
            ),
          ],
        );
      },
    ),
  );
}

typedef _In = ({Water water, double mid, double wide, double room});
typedef _Out = ({Water water, double from, double wide, double at, double high});

/// Where every water runs, worked out for a page that is read from the right. Whoever draws it turns it round.
class _Bed {
  _Bed(River of, BuildContext context, this.wide)
    : isRight = Directionality.of(context) == TextDirection.rtl,
      scaler = MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.35),
      _type = context.type.bodySmall! {
    final whole = of.whole <= 0 ? 1.0 : of.whole;
    final free = wide - 2 * _aside;
    var names = <double>[];
    double taken(double k) {
      var sum = -_gap;
      for (final (at, one) in of.sources.indexed) {
        sum += math.max(one.amount * k, names[at]) + _gap;
      }

      return sum;
    }

    // As thick as there is room for the names beside each other and for what leaves at the side.
    double thickest() {
      var (low, high) = (0.0, wide * 0.56 / whole);
      if (taken(high) <= free) return high;
      for (var n = 0; n < 30; n++) {
        final middle = (low + high) / 2;
        taken(middle) > free ? high = middle : low = middle;
      }

      return low;
    }

    List<double> named() => [
      for (final one in of.sources)
        math.max(_name(one.name, most: word).width, _figure(one.said).width) + 8,
    ];

    word = 64;
    isStepped = false;
    names = named();
    var most = thickest();
    // Large names would leave the water no room: every second one stands a step higher, over its neighbours.
    if (of.sources.length > 2 && whole * most < wide * 0.12) {
      isStepped = true;
      word = scaler.scale(64);
      names = [for (final one in named()) one * 0.62];
      most = thickest();
    }
    k = most;

    line = [
      for (final one in of.sources) _name(one.name, most: word).height + _figure(one.said).height,
    ].fold(0.0, math.max);
    labels = isStepped ? 2 * line + 6 : line;
    top = labels + 16;
    join = top + 78;
    var edge = wide - _aside;
    ins = [
      for (final (at, one) in of.sources.indexed)
        () {
          final own = math.max(1.6, one.amount * k);
          final room = math.max(own, names[at]);
          final mid = edge - room / 2;
          edge -= room + _gap;

          return (water: one, mid: mid, wide: own, room: room);
        }(),
    ];

    trunk = whole * k;
    start = wide - _aside - 16;
    side = wide * 0.29;
    var y = join + 8;
    var from = start - trunk;
    outs = [
      for (final one in of.leaves)
        () {
          final own = one.amount * k;
          final thick = math.max(1.6, own);
          final high =
              _name(one.name, most: side - 10).height + _figure(one.said, size: _large).height;
          final out = (water: one, from: from, wide: own, at: y, high: high);
          from += own;
          y += math.max(high + 9 + thick / 2, thick + 16);

          return out;
        }(),
    ];
    left = from;
    foot = math.max(y + 22, join + 150);
  }

  static const _aside = 14.0;
  static const _gap = 5.0;
  static const _large = 15.5;

  /// How far a leaf falls before it runs to its side.
  static const _fall = 24.0;

  final double wide;
  final bool isRight;
  final TextScaler scaler;
  final TextStyle _type;

  late final double k;

  /// How wide a name may be before it goes on in a second line, and whether every second one stands higher.
  late double word;
  late bool isStepped;

  /// How high one row of names is, and all of them.
  late final double line;
  late final double labels;
  late final double top;
  late final double join;
  late final double foot;

  /// The edge of the trunk where the page is begun, and how wide it is there.
  late final double start;
  late final double trunk;

  /// The other edge of it once all has left.
  late final double left;

  /// How much of the width the names of what leaves have.
  late final double side;
  late final List<_In> ins;
  late final List<_Out> outs;

  double turn(double x) => isRight ? x : wide - x;

  /// Where a finger finds each of them.
  List<(Rect, Water)> get places => [
    for (final one in ins)
      (
        Rect.fromCenter(
          center: Offset(turn(one.mid), join / 2),
          width: one.room + _gap,
          height: join,
        ),
        one.water,
      ),
    for (final one in outs)
      (
        Rect.fromPoints(Offset(turn(0), one.at - 4), Offset(turn(one.from), one.at + one.high + 6)),
        one.water,
      ),
  ];

  TextPainter _set(String text, TextStyle style, {double most = double.infinity}) => TextPainter(
    text: TextSpan(text: text, style: style),
    textAlign: most == double.infinity ? TextAlign.start : TextAlign.center,
    textDirection: Bidi.detectRtlDirectionality(text) ? TextDirection.rtl : TextDirection.ltr,
    textScaler: scaler,
  )..layout(maxWidth: most);

  TextPainter _name(String text, {double most = double.infinity, Color? color}) =>
      _set(text, _type.copyWith(height: 1.2, color: color), most: most);

  TextPainter _figure(String text, {double size = TypeStep.one, Color? color}) => _set(
    text,
    _type.copyWith(
      height: 1.25,
      fontSize: size,
      fontWeight: FontWeight.w700,
      fontFeatures: tabular,
      color: color,
    ),
  );
}

class _River extends Painted {
  _River(
    super.context, {
    required this.bed,
    required this.chosen,
    required this.done,
    required this.end,
  });

  final HueStep end;

  final _Bed bed;
  final Water? chosen;
  final double done;

  @override
  List<Object?> get drawn => [
    bed.wide,
    bed.k,
    bed.foot,
    bed.isRight,
    chosen,
    done,
    end,
    ...bed.outs,
  ];

  @override
  List<(Rect, String)> heard(Size size) => [
    for (final (area, water) in bed.places) (area, '${water.name}: ${water.said}'),
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final foot = bed.foot;
    canvas.save();
    if (!bed.isRight) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }
    canvas
      ..save()
      ..clipRect(Rect.fromLTWH(0, 0, size.width, foot * done + (size.height - foot) * done));

    _trunk(canvas, foot);
    var port = bed.start;
    for (final one in bed.ins) {
      _source(canvas, one, port);
      port -= one.water.amount * bed.k;
    }
    for (final one in bed.outs) {
      _leaf(canvas, one);
    }
    _pool(canvas, size, foot);
    canvas
      ..restore()
      ..restore();
    _words(canvas);
  }

  double _quiet(Water? own) => chosen == null || chosen == own ? 1 : 0.22;

  /// The trunk steps in wherever something leaves it, and turns from what was sold to what is left.
  Path _trunk(Canvas canvas, double foot) {
    final path = Path()
      ..moveTo(bed.start, bed.join - 1)
      ..lineTo(bed.start, foot + 30)
      ..lineTo(bed.left, foot + 30);
    for (final one in bed.outs.reversed) {
      path
        ..lineTo(one.from + one.wide, one.at)
        ..lineTo(one.from, one.at);
    }
    path
      ..lineTo(bed.start - bed.trunk, bed.join - 1)
      ..close();
    canvas.drawPath(
      path,
      Paint()
        ..shader = LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [
            _join,
            hues.violet.lit,
            Color.lerp(hues.violet.lit, end.lit, 0.55)!,
            if (end == hues.violet) end.hue else end.lit,
            end.from,
          ],
          stops: const [0, 0.22, 0.52, 0.84, 1],
        ).createShader(Rect.fromLTRB(0, bed.join - 1, bed.wide, foot + 24)),
    );

    return path;
  }

  Color get _join => hues.violet.hue;

  void _source(Canvas canvas, _In one, double port) {
    final (a, b) = (one.mid + one.wide / 2, one.mid - one.wide / 2);
    final (to, end) = (port, port - one.water.amount * bed.k);
    final middle = (bed.top + bed.join) / 2;
    final hue = one.water.hue ?? hues.mute;
    if (one.water.isUnsure) {
      final path = Path()
        ..moveTo(one.mid, bed.top)
        ..cubicTo(one.mid, middle, (to + end) / 2, middle, (to + end) / 2, bed.join);
      _thread(canvas, path, _quiet(one.water));

      return;
    }
    final path = Path()
      ..moveTo(a, bed.top)
      ..cubicTo(a, middle, to, middle, to, bed.join)
      ..lineTo(end, bed.join)
      ..cubicTo(end, middle, b, middle, b, bed.top)
      ..close();
    canvas
      ..drawPath(
        path,
        Paint()
          ..shader = LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: [
              for (final color in [hue.hue, _join])
                Color.lerp(shades.tile, color, _quiet(one.water))!,
            ],
          ).createShader(Rect.fromLTRB(0, bed.top, bed.wide, bed.join)),
      )
      ..drawRRect(
        RRect.fromLTRBR(b, bed.top - 9, a, bed.top - 3, const Radius.circular(3)),
        Paint()..color = hue.lit.withValues(alpha: _quiet(one.water)),
      );
  }

  void _leaf(Canvas canvas, _Out one) {
    final (xa, xb, y) = (one.from, one.from + one.wide, one.at);
    final end = bed.side + 12;
    final thick = math.max(1.6, one.wide);
    const fall = _Bed._fall;
    if (one.water.isUnsure || one.wide <= 0) {
      final path = Path()
        ..moveTo(xa + one.wide / 2, y - 4)
        ..quadraticBezierTo(xa, y + fall, math.max(xa - 24, end), y + fall)
        ..lineTo(end - 8, y + fall);
      _thread(canvas, path, _quiet(one.water));

      return;
    }
    final hue = one.water.hue ?? hues.mute;
    final turn = math.min(xa - fall, end + 200);
    final path = Path()
      ..moveTo(xb, y - 6)
      ..lineTo(xb, y)
      ..quadraticBezierTo(xb, y + fall + thick, turn, y + fall + thick)
      ..lineTo(end, y + fall + thick)
      ..lineTo(end, y + fall)
      ..lineTo(turn, y + fall)
      ..quadraticBezierTo(xa, y + fall, xa, y)
      ..lineTo(xa, y - 6)
      ..close();
    final alpha = _quiet(one.water);
    canvas
      ..drawPath(
        path,
        Paint()
          ..shader = LinearGradient(
            colors: [
              Color.lerp(shades.tile, hue.deep, alpha)!,
              Color.lerp(shades.tile, hue.lit, alpha)!,
              Color.lerp(shades.tile, hues.violet.lit, alpha)!,
            ],
            stops: const [0, 0.45, 1],
          ).createShader(Rect.fromLTRB(end, y, math.max(xb, end + 1), y + 1)),
      )
      ..drawRRect(
        RRect.fromLTRBR(end - 9, y + fall, end - 3, y + fall + thick, const Radius.circular(3)),
        Paint()..color = hue.deep.withValues(alpha: alpha),
      );
  }

  void _thread(Canvas canvas, Path path, double alpha) {
    final pen = Paint()
      ..color = hues.hatch.withValues(alpha: alpha)
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.8;
    for (final line in path.computeMetrics()) {
      for (var at = 0.0; at < line.length; at += 7.5) {
        canvas.drawPath(line.extractPath(at, math.min(at + 3.5, line.length)), pen);
      }
    }
  }

  void _pool(Canvas canvas, Size size, double foot) {
    Path wave(double down) {
      final (w, y) = (size.width, foot + down);

      return Path()
        ..moveTo(0, y + 4)
        ..quadraticBezierTo(w * 0.125, y - 7, w * 0.25, y + 1)
        ..quadraticBezierTo(w * 0.375, y + 9, w * 0.5, y)
        ..quadraticBezierTo(w * 0.625, y - 8, w * 0.75, y + 1)
        ..quadraticBezierTo(w * 0.875, y + 8, w, y - 3);
    }

    final water = wave(0)
      ..lineTo(size.width, size.height)
      ..lineTo(0, size.height)
      ..close();
    canvas.drawPath(
      water,
      Paint()..shader = end.run().createShader(Rect.fromLTRB(0, foot - 6, size.width, size.height)),
    );
    for (var n = 0; n < 3; n++) {
      canvas.drawPath(
        wave(7 + n * 8),
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 1
          ..color = Colors.white.withValues(alpha: 0.5 - n * 0.14),
      );
    }
  }

  void _words(Canvas canvas) {
    for (final (index, one) in bed.ins.indexed) {
      final alpha = _quiet(one.water);
      final name = bed._name(
        one.water.name,
        most: bed.word,
        color: shades.text2.withValues(alpha: alpha),
      );
      final figure = bed._figure(one.water.said, color: shades.text.withValues(alpha: alpha));
      final half = math.max(name.width, figure.width) / 2 + 2;
      final x = bed.turn(one.mid).clamp(half, bed.wide - half);
      final isHigher = bed.isStepped && index.isOdd;
      final y = (isHigher ? bed.line : bed.labels) - name.height - figure.height;
      name.paint(canvas, Offset(x - name.width / 2, y));
      figure.paint(canvas, Offset(x - figure.width / 2, y + name.height));
      name.dispose();
      figure.dispose();
    }
    for (final one in bed.outs) {
      final alpha = _quiet(one.water);
      final name = bed._name(
        one.water.name,
        most: bed.side - 10,
        color: shades.text2.withValues(alpha: alpha),
      );
      final ink = shades.text.withValues(alpha: alpha);
      var figure = bed._figure(one.water.said, size: _Bed._large, color: ink);
      // What is said for want of a figure can be longer than one: it is set as small as its room asks.
      if (figure.width > bed.side - 6) {
        final size = _Bed._large * (bed.side - 6) / figure.width;
        figure.dispose();
        figure = bed._figure(one.water.said, size: size, color: ink);
      }
      // Beside the end of its water, close to it.
      final x = bed.turn(bed.side - 2);
      final y = one.at + _Bed._fall + math.max(1.6, one.wide) / 2 - one.high / 2;
      double at(double wide) => bed.isRight ? x - wide : x;
      name.paint(canvas, Offset(at(name.width), y));
      // Signs above an Arabic word need the room under a name of two lines.
      figure.paint(
        canvas,
        Offset(at(figure.width), y + name.height + (one.water.isUnsure ? 5 : 0)),
      );
      name.dispose();
      figure.dispose();
    }
  }
}
