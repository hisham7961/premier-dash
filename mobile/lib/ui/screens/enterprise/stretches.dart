/// Lengths on one line: how much of a sum is there and how much is missing, how far a word about money goes, how long a
/// plan takes. Whole is what was read or confirmed, hatched what was only said, an outline what may still be.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../kit/kit.dart';

enum StretchLook { whole, hatched, outline }

/// A part of the line, from and to as shares of all of it.
typedef Stretch = ({double from, double to, StretchLook look, HueStep Function(Spectrum hues) hue});

class Stretches extends StatelessWidget {
  const Stretches(
    this.parts, {
    super.key,
    this.high = 14,
    this.marks = const [],
    this.seen,
    this.isTime = false,
  });

  final List<Stretch> parts;
  final double high;

  /// Where a line crosses it: nought, or what can be borne.
  final List<double> marks;

  /// Where on it lies what was seen: a bead.
  final double? seen;

  /// Time runs from left to right in both languages, everything else with the reading.
  final bool isTime;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(
      painter: _Stretches(
        context,
        parts,
        marks,
        seen,
        isTurned: !isTime && Directionality.of(context) == TextDirection.rtl,
      ),
      size: Size(double.infinity, high),
    ),
  );
}

class _Stretches extends Painted {
  _Stretches(super.context, this.parts, this.marks, this.seen, {required this.isTurned});

  final List<Stretch> parts;
  final List<double> marks;
  final double? seen;
  final bool isTurned;

  @override
  List<Object?> get drawn => [...parts, ...marks, seen, isTurned];

  @override
  void paint(Canvas canvas, Size size) {
    final reach = marks.isEmpty ? 0.0 : 3.0;
    double at(double share) => (isTurned ? 1 - share : share) * size.width;
    RRect lane(double from, double to, [double less = 0]) {
      final (a, b) = (at(from), at(to));
      final (left, right) = (math.min(a, b), math.max(a, b));

      return RRect.fromLTRBR(
        left + less,
        reach + less,
        math.max(right, left + 4) - less,
        size.height - reach - less,
        Radius.circular(math.min(Corner.small, (size.height - 2 * reach) / 2)),
      );
    }

    canvas.drawRRect(lane(0, 1), Paint()..color = shades.up);
    for (final part in parts) {
      final (area, hue) = (lane(part.from, part.to), part.hue(hues));
      switch (part.look) {
        case StretchLook.whole:
          canvas.drawRRect(area, Paint()..color = hue.hue);
        case StretchLook.hatched:
          canvas.drawRRect(area, Paint()..color = hue.hue.withValues(alpha: 0.22));
          hatch(canvas, area, color: hue.hue);
        case StretchLook.outline:
          canvas.drawRRect(
            lane(part.from, part.to, 0.75),
            Paint()
              ..color = hue.hue
              ..style = PaintingStyle.stroke
              ..strokeWidth = 1.5,
          );
      }
    }
    for (final mark in marks) {
      final x = at(mark).clamp(1.0, size.width - 1);
      canvas.drawLine(
        Offset(x, 0),
        Offset(x, size.height),
        Paint()
          ..color = shades.text
          ..strokeWidth = 2,
      );
    }
    if (seen case final seen?) {
      final middle = Offset(at(seen), size.height / 2);
      final wide = size.height / 2 - reach;
      canvas.drawCircle(middle, wide, Paint()..color = shades.tile);
      canvas.drawCircle(middle, wide - 2, Paint()..color = shades.text);
    }
  }
}
