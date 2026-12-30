/// What is held of the law, drawn: a place and its subjects as a line of fields, and as a ring.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../kit/kit.dart';

/// How one subject stands in one place.
enum Held { inForce, notYet, nothing }

/// One field a subject: whole where a rule is in force, hatched where one is being prepared or begins later, an empty bed
/// where nobody has recorded anything.
class HeldFields extends StatelessWidget {
  const HeldFields(this.fields, {super.key});

  final List<Held> fields;

  @override
  Widget build(BuildContext context) =>
      CustomPaint(painter: _Fields(context, fields), size: const Size(double.infinity, 20));
}

class _Fields extends Painted {
  _Fields(super.context, this.fields) : isRight = Directionality.of(context) == TextDirection.rtl;

  final List<Held> fields;
  final bool isRight;

  @override
  List<Object?> get drawn => [...fields, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    const gap = 3.0;
    final wide = (size.width - gap * (fields.length - 1)) / fields.length;
    for (final (at, one) in fields.indexed) {
      final from = at * (wide + gap);
      final area = RRect.fromRectAndRadius(
        Rect.fromLTWH(isRight ? size.width - from - wide : from, 0, wide, size.height),
        const Radius.circular(Corner.mark),
      );
      switch (one) {
        case Held.inForce:
          canvas.drawRRect(area, Paint()..color = own.hue);
        case Held.notYet:
          notYet(canvas, area, color: own.hue);
        case Held.nothing:
          canvas.drawRRect(area, Paint()..color = shades.text.withValues(alpha: 0.10));
      }
    }
  }
}

/// The seal of a place: its subjects around the number of those in force.
class LawSeal extends StatelessWidget {
  const LawSeal({
    super.key,
    required this.inForce,
    required this.of,
    this.notYet = 0,
    this.wide = 76,
    this.middle,
  });

  final int inForce;
  final int notYet;
  final int of;
  final double wide;

  /// What stands in the middle, where it is not the number in force.
  final Widget? middle;

  @override
  Widget build(BuildContext context) => SizedBox.square(
    dimension: wide,
    child: CustomPaint(
      painter: _Seal(context, inForce, notYet, of),
      child: Center(child: middle),
    ),
  );
}

class _Seal extends Painted {
  _Seal(super.context, this.inForce, this.later, this.of)
    : isRight = Directionality.of(context) == TextDirection.rtl;

  final int inForce;
  final int later;
  final int of;
  final bool isRight;

  @override
  List<Object?> get drawn => [inForce, later, of, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    if (of == 0) return;
    final thick = size.width * 0.13;
    final ring = (Offset.zero & size).deflate(thick / 2);
    final step = 2 * math.pi / of;
    for (var at = 0; at < of; at++) {
      final way = isRight ? -1 : 1;
      canvas.drawArc(
        ring,
        -math.pi / 2 + way * (at * step + step * 0.1),
        way * step * 0.8,
        false,
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = at < inForce || at >= inForce + later ? thick : thick * 0.45
          ..color = at < inForce + later ? own.hue : shades.text.withValues(alpha: 0.12),
      );
    }
  }
}
