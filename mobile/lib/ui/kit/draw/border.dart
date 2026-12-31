/// The border of a country drawn: all of an amount as one stretch, and what went over it widening into the countries it went to.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../theme/tokens.dart';
import '../hatch.dart';

/// On which side of the border a part of an amount lies.
enum Lies { abroad, unplaced, home }

/// A part that lies on one side of it.
abstract interface class LiesSomewhere {
  Lies get side;
}

/// How strongly the hue of the world outside stands in each country's part, from the first to the last.
double shadeOf(int index) => const [1.0, .7, .48, .34][math.min(index, 3)];

/// The drawing itself, between the places its parts begin and end at; its words are the screen's.
class BorderDrawing extends StatelessWidget {
  const BorderDrawing({
    super.key,
    required this.drawn,
    required this.abroad,
    required this.above,
    required this.below,
    required this.touched,
    required this.isTurned,
    required this.sky,
    required this.unplaced,
    required this.home,
    required this.water,
    this.child,
  });

  static const double whole = 44;
  static const double neck = 34;
  static const double countries = 52;

  final List<LiesSomewhere> drawn;
  final List<LiesSomewhere> abroad;
  final List<(double, double)> above;
  final List<(double, double)> below;
  final LiesSomewhere? touched;
  final bool isTurned;
  final HueStep sky;
  final Color unplaced;
  final Color home;
  final Color water;
  final Widget? child;

  @override
  Widget build(BuildContext context) => CustomPaint(
    painter: _Border(
      drawn: drawn,
      abroad: abroad,
      above: above,
      below: below,
      touched: touched,
      isTurned: isTurned,
      sky: sky,
      unplaced: unplaced,
      home: home,
      water: water,
    ),
    child: child,
  );
}

class _Border extends CustomPainter {
  const _Border({
    required this.drawn,
    required this.abroad,
    required this.above,
    required this.below,
    required this.touched,
    required this.isTurned,
    required this.sky,
    required this.unplaced,
    required this.home,
    required this.water,
  });

  final List<LiesSomewhere> drawn;
  final List<LiesSomewhere> abroad;
  final List<(double, double)> above;
  final List<(double, double)> below;
  final LiesSomewhere? touched;
  final bool isTurned;
  final HueStep sky;
  final Color unplaced;
  final Color home;
  final Color water;

  /// The parts beside the one that is read step back.
  double _strength(LiesSomewhere one) => touched == null || identical(touched, one) ? 1 : .38;

  @override
  void paint(Canvas canvas, Size size) {
    if (isTurned) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }
    const whole = BorderDrawing.whole;
    const neck = BorderDrawing.neck;

    for (final (index, one) in drawn.indexed) {
      final (from, to) = above[index];
      final area = RRect.fromLTRBR(
        from,
        0,
        to,
        whole,
        Radius.circular(math.min(12, (to - from) / 2)),
      );
      final color = switch (one.side) {
        Lies.abroad => sky.hue.withValues(alpha: shadeOf(abroad.indexOf(one))),
        Lies.unplaced => unplaced,
        Lies.home => home,
      };
      if (one.side == Lies.unplaced) {
        hatch(canvas, area, color: color.withValues(alpha: _strength(one)));
      } else {
        canvas.drawRRect(area, Paint()..color = color.withValues(alpha: color.a * _strength(one)));
      }
    }
    if (abroad.isEmpty) return;

    // Out of what went over the border into the countries, each its own water.
    const top = whole + 3;
    const foot = whole + neck - 3;
    const middle = (top + foot) / 2;
    for (final (index, one) in abroad.indexed) {
      final (a, b) = above[index];
      final (from, to) = below[index];
      final flow = Path()
        ..moveTo(a, top)
        ..cubicTo(a, middle, from, middle, from, foot)
        ..lineTo(to, foot)
        ..cubicTo(to, middle, b, middle, b, top)
        ..close();
      final strength = shadeOf(index) * _strength(one);
      canvas.drawPath(
        flow,
        Paint()
          ..shader = LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: [
              sky.hue.withValues(alpha: .7 * strength),
              sky.hue.withValues(alpha: .16 * strength),
            ],
          ).createShader(Rect.fromLTRB(0, top, size.width, foot)),
      );
      final threads = math.min(5, (to - from) ~/ 26);
      for (var thread = 1; thread <= threads; thread++) {
        final share = thread / (threads + 1);
        final (start, end) = (a + (b - a) * share, from + (to - from) * share);
        canvas.drawPath(
          Path()
            ..moveTo(start, top)
            ..cubicTo(start, middle, end, middle, end, foot),
          Paint()
            ..style = PaintingStyle.stroke
            ..strokeWidth = 1
            ..color = water.withValues(alpha: .3 * _strength(one)),
        );
      }
      canvas.drawRRect(
        RRect.fromLTRBR(
          from,
          whole + neck,
          to,
          size.height,
          Radius.circular(math.min(14, (to - from) / 2)),
        ),
        Paint()..color = sky.hue.withValues(alpha: strength),
      );
    }
  }

  @override
  bool shouldRepaint(_Border old) =>
      old.touched != touched ||
      old.drawn.length != drawn.length ||
      old.isTurned != isTurned ||
      old.sky != sky ||
      old.home != home;
}
