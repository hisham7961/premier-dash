/// A score and what it is made of: every part is a petal as wide as it weighs and as long as it stands, out of a hundred.
/// A part nothing is known of is hatched to its whole length and never short. The finger holds one petal, and its name and
/// figure stand under the rose.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../kit/kit.dart';

class Petal {
  const Petal({required this.name, required this.weight, required this.value});

  final String name;
  final double weight;

  /// Out of a hundred, or null where nobody knows.
  final double? value;
}

/// The hue of a part by its place in the score, the same in the petal and in its row.
HueStep hueOfPart(int place, Spectrum hues) =>
    [hues.teal, hues.violet, hues.azure, hues.amber, hues.orchid, hues.sky, hues.coral][place % 7];

class Rose extends StatelessWidget {
  const Rose(
    this.petals, {
    super.key,
    required this.says,
    required this.middle,
    this.chosen,
    required this.onChoose,
  });

  final List<Petal> petals;

  /// All parts with their figures, for whoever hears the page.
  final String says;

  /// What stands in the open middle: the score itself.
  final Widget? middle;
  final int? chosen;

  /// Null where the finger let the petal go again.
  final ValueChanged<int?> onChoose;

  static const double widest = 300;
  static const double _hole = 0.34;

  double get _whole => petals.fold<double>(0, (sum, one) => sum + one.weight);

  /// Which petal lies at [place], or null in the middle and outside.
  int? _at(Offset place, double wide) {
    final from = place - Offset(wide / 2, wide / 2);
    if (from.distance < wide / 2 * _hole || from.distance > wide / 2) return null;
    var turn =
        (math.atan2(from.dy, from.dx) + math.pi / 2) % (math.pi * 2) / (math.pi * 2) * _whole;
    for (final (index, one) in petals.indexed) {
      if ((turn -= one.weight) <= 0) return index;
    }

    return null;
  }

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final wide = math.min(room.maxWidth, widest);

      return Center(
        child: Semantics(
          container: true,
          image: true,
          label: says,
          child: GestureDetector(
            onTapUp: (tap) {
              final at = _at(tap.localPosition, wide);
              Feel.choose();
              onChoose(at == chosen ? null : at);
            },
            child: SizedBox.square(
              dimension: wide,
              child: Stack(
                alignment: Alignment.center,
                children: [
                  Positioned.fill(child: CustomPaint(painter: _Petals(this, context))),
                  if (middle != null)
                    ExcludeSemantics(
                      child: SizedBox(
                        width: wide * _hole * 0.86,
                        child: FittedBox(fit: BoxFit.scaleDown, child: middle),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ),
      );
    },
  );
}

class _Petals extends Painted {
  _Petals(this.of, super.context);

  final Rose of;

  @override
  List<Object?> get drawn => [
    of.chosen,
    for (final one in of.petals) ...[one.weight, one.value],
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final middle = size.center(Offset.zero);
    final outer = size.width / 2;
    final inner = outer * Rose._hole;
    final whole = of._whole == 0 ? 1 : of._whole;
    var at = -math.pi / 2;

    for (final (index, one) in of.petals.indexed) {
      final span = one.weight / whole * math.pi * 2;
      Path wedge(double radius) => _wedge(middle, inner, radius, at, span);
      final isQuiet = of.chosen != null && of.chosen != index;
      final hue = hueOfPart(index, hues).hue;
      if (one.value case final value?) {
        canvas.drawPath(wedge(outer), Paint()..color = hues.track);
        if (value > 0) {
          canvas.drawPath(
            wedge(inner + (outer - inner) * (value / 100).clamp(0.05, 1)),
            Paint()..color = isQuiet ? hue.withValues(alpha: 0.35) : hue,
          );
        }
      } else {
        canvas
          ..save()
          ..clipPath(wedge(outer));
        hatch(
          canvas,
          RRect.fromRectXY(Offset.zero & size, 0, 0),
          color: isQuiet ? shades.text3.withValues(alpha: 0.4) : shades.text3,
        );
        canvas.restore();
      }
      at += span;
    }
  }

  /// A piece of the ring with a gap of the same width along its whole length and rounded shoulders.
  static Path _wedge(Offset middle, double inner, double outer, double from, double span) {
    const gap = 2.5;
    Offset point(double angle, double radius) =>
        middle + Offset(math.cos(angle), math.sin(angle)) * radius;
    (double, double) edges(double radius) {
      final off = math.min(gap / radius, span / 3);

      return (from + off, from + span - off);
    }

    final (a, b) = edges(inner);
    final (c, d) = edges(outer);
    final round = math.min(Corner.small, (outer - inner) / 3);
    final turned = math.min(round / outer, (d - c) / 3);
    final start = point(a, inner);
    final up = point(c, outer - round);
    final shoulder = point(c, outer);
    final over = point(d - turned, outer);
    final corner = point(d, outer);
    final down = point(d, outer - round);
    final back = point(b, inner);
    final far = point(c + turned, outer);

    return Path()
      ..moveTo(start.dx, start.dy)
      ..lineTo(up.dx, up.dy)
      ..quadraticBezierTo(shoulder.dx, shoulder.dy, far.dx, far.dy)
      ..arcToPoint(over, radius: Radius.circular(outer), largeArc: d - c > math.pi)
      ..quadraticBezierTo(corner.dx, corner.dy, down.dx, down.dy)
      ..lineTo(back.dx, back.dy)
      ..arcToPoint(
        start,
        radius: Radius.circular(inner),
        largeArc: b - a > math.pi,
        clockwise: false,
      )
      ..close();
  }
}
