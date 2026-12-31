/// How much may pass, drawn: gates beside each other, and whether one person decides or two.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../kit/kit.dart';

/// A gate for each kind of difference, open from the ground as far as somebody approved, hatched as far as it was only
/// asked for, and with the least slit where nothing was approved. The finger goes along them.
class Gates extends StatelessWidget {
  const Gates(this.gates, {super.key, required this.chosen, required this.onChoose});

  /// How far each is open and how far that was asked for, as shares of the widest in its currency.
  final List<({double? open, double? asked})> gates;
  final int chosen;
  final ValueChanged<int> onChoose;

  @override
  Widget build(BuildContext context) {
    // They stand in the order the page is read in; a finger counts from the left.
    final isTurned = Directionality.of(context) == TextDirection.rtl;
    int turned(int at) => isTurned ? gates.length - 1 - at : at;

    return ExcludeSemantics(
      child: Finger(
        count: gates.length,
        chosen: turned(chosen),
        onChoose: (at) => onChoose(turned(at)),
        child: CustomPaint(
          painter: _Gates(context, isTurned ? gates.reversed.toList() : gates, turned(chosen)),
          size: const Size(double.infinity, 112),
        ),
      ),
    );
  }
}

class _Gates extends Painted {
  _Gates(super.context, this.gates, this.chosen);

  final List<({double? open, double? asked})> gates;
  final int chosen;

  @override
  List<Object?> get drawn => [...gates, chosen];

  @override
  void paint(Canvas canvas, Size size) {
    const between = 7.0;
    final wide = (size.width - between * (gates.length - 1)) / gates.length;
    final ground = size.height - 10;
    double high(double share) => math.max(5, share * (ground - 14));

    for (final (at, gate) in gates.indexed) {
      final left = at * (wide + between);
      final frame = RRect.fromLTRBAndCorners(
        left,
        0,
        left + wide,
        ground,
        topLeft: const Radius.circular(Corner.small),
        topRight: const Radius.circular(Corner.small),
      );
      RRect from(double share) =>
          RRect.fromLTRBR(left, ground - high(share), left + wide, ground, Radius.zero);

      canvas
        ..save()
        ..clipRRect(frame)
        ..drawRRect(frame, Paint()..color = shades.up);
      for (var y = 9.0; y < ground; y += 9) {
        canvas.drawLine(
          Offset(left, y),
          Offset(left + wide, y),
          Paint()
            ..color = shades.text.withValues(alpha: 0.13)
            ..strokeWidth = 1.5,
        );
      }
      if (gate.asked case final asked?) {
        canvas.drawRRect(from(asked), Paint()..color = shades.tile);
        hatch(canvas, from(asked), color: hues.amber.hue);
      }
      canvas
        ..drawRRect(
          from(gate.open ?? 0),
          Paint()..color = gate.open == null ? shades.text2 : hues.teal.hue,
        )
        ..restore();
      if (at == chosen) {
        canvas.drawRRect(
          RRect.fromLTRBR(left, ground + 5, left + wide, size.height, const Radius.circular(3)),
          Paint()..color = shades.text,
        );
      }
    }
  }
}

/// Who decides: one, and a second beside him, whole where every decision needs both, in dashes where he is asked only
/// beyond an amount.
class OneOrTwo extends StatelessWidget {
  const OneOrTwo({super.key, required this.isBeyond});

  final bool isBeyond;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(painter: _OneOrTwo(context, isBeyond), size: const Size(92, 52)),
  );
}

class _OneOrTwo extends Painted {
  _OneOrTwo(super.context, this.isBeyond);

  final bool isBeyond;

  @override
  List<Object?> get drawn => [isBeyond];

  @override
  void paint(Canvas canvas, Size size) {
    final r = size.height / 2;
    final (one, other) = (Offset(r, r), Offset(size.width - r, r));
    if (isBeyond) {
      final edge = Paint()
        ..color = own.hue
        ..style = PaintingStyle.stroke
        ..strokeWidth = 2.5;
      const turn = math.pi / 7;
      for (var at = 0; at < 14; at += 2) {
        canvas.drawArc(Rect.fromCircle(center: other, radius: r - 2), at * turn, turn, false, edge);
      }
    } else {
      canvas.drawCircle(other, r, Paint()..color = own.hue);
    }
    canvas
      ..drawCircle(one, r + 3, Paint()..color = shades.tile)
      ..drawCircle(one, r, Paint()..color = own.hue);
  }
}
