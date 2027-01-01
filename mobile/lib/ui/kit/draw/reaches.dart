/// What was said of several periods and how each came in: one reach beside another on one scale.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import 'drawing.dart';

/// One period: between what it was expected, what was expected, and what came in where it is over.
class SaidReach {
  const SaidReach(
    this.name, {
    required this.says,
    this.low,
    this.likely,
    this.high,
    this.came,
    this.isWithin = true,
  });

  /// Short, under its mark.
  final String name;

  /// All of it in words, for whoever hears the page.
  final String says;
  final Decimal? low;
  final Decimal? likely;
  final Decimal? high;
  final Decimal? came;

  /// False where what came in lies outside the bounds.
  final bool isWithin;

  List<Object?> get drawn => [name, low, likely, high, came, isWithin];
}

/// What was said of one period after another: a hatched reach for where it was expected, a line in it for what was
/// expected, a ball where it came in. The finger chooses one. Days run from left to right in both languages.
class Reaches extends StatelessWidget {
  const Reaches(
    this.all, {
    super.key,
    required this.chosen,
    required this.onChoose,
    required this.says,
    this.high = 132,
  });

  final List<SaidReach> all;
  final int chosen;
  final ValueChanged<int> onChoose;
  final String says;
  final double high;

  @override
  Widget build(BuildContext context) => Drawing(
    says: says,
    hasTable: false,
    rows: [for (final one in all) (one.name, one.says)],
    child: Finger(
      count: all.length,
      chosen: chosen,
      onChoose: onChoose,
      child: Builder(
        builder: (context) {
          final painter = _Reaches(context, all: all, chosen: chosen);

          return SizedBox(
            height: high + painter.line + 10,
            width: double.infinity,
            child: CustomPaint(painter: painter),
          );
        },
      ),
    ),
  );
}

class _Reaches extends Painted {
  _Reaches(super.context, {required this.all, required this.chosen});

  final List<SaidReach> all;
  final int chosen;

  @override
  List<Object?> get drawn => [for (final one in all) ...one.drawn, chosen];

  @override
  List<(Rect, String)> heard(Size size) {
    final slot = size.width / all.length;

    return [
      for (final (index, one) in all.indexed)
        (Rect.fromLTWH(index * slot, 0, slot, size.height), one.says),
    ];
  }

  static double? _at(Decimal? value) => value == null ? null : double.parse('$value');

  @override
  void paint(Canvas canvas, Size size) {
    final high = size.height - line - 10;
    final values = [
      for (final one in all) ...[?_at(one.low), ?_at(one.high), ?_at(one.likely), ?_at(one.came)],
    ];
    if (values.isEmpty) return;
    final (least, most) = (values.reduce(math.min), values.reduce(math.max));
    final span = most == least ? 1.0 : most - least;
    double y(double value) => 9 + (most - value) / span * (high - 18);
    final slot = size.width / all.length;
    final wide = math.min(slot * 0.46, 56.0);

    // Nought is drawn where the bounds reach over it, for to lie under it is news.
    if (least < 0 && most > 0) {
      dashes(canvas, Offset(0, y(0)), Offset(size.width, y(0)), shades.edge);
      words(canvas, '0', Offset(0, y(0) - line - 1), align: TextAlign.left, color: shades.text3);
    }
    for (final (index, one) in all.indexed) {
      final (middle, isChosen) = ((index + 0.5) * slot, index == chosen);
      final (low, top) = (_at(one.low), _at(one.high));
      if (low != null && top != null) {
        final reach = RRect.fromLTRBR(
          middle - wide / 2,
          y(top) - 2,
          middle + wide / 2,
          y(low) + 2,
          Radius.circular(math.min(wide / 2, 16)),
        );
        if (isChosen) canvas.drawRRect(reach, Paint()..color = own.hue.withValues(alpha: 0.24));
        notYet(canvas, reach, color: isChosen ? own.hue : null);
      }
      if (_at(one.likely) case final likely?) {
        canvas.drawRRect(
          RRect.fromRectAndRadius(
            Rect.fromCenter(center: Offset(middle, y(likely)), width: wide + 10, height: 4),
            const Radius.circular(2),
          ),
          Paint()..color = isChosen ? shades.bone : shades.text2,
        );
      }
      if (_at(one.came) case final came?) {
        final at = Offset(middle, y(came));
        canvas
          ..drawCircle(at, 10, Paint()..color = shades.tile)
          ..drawCircle(at, 7.5, Paint()..color = one.isWithin ? hues.teal.hue : hues.coral.hue);
      }
      words(
        canvas,
        one.name,
        Offset(middle, size.height - line),
        color: isChosen ? shades.text : shades.text2,
        isStrong: isChosen,
        widest: slot,
      );
    }
  }
}
