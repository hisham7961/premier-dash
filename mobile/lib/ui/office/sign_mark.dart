/// The sign of a state: a disc with a drawing of its own, the same over the heads, in the counts, in the plan and
/// in the lists, so that it is read without its colour.
library;

import 'dart:math' as math;

import 'package:flutter/widgets.dart';

import '../../models/office/picture.dart';
import 'hq_colors.dart';

/// Drawn as large as [size] around [middle]. The strokes are those of the web's `MarkSign.vue`.
void drawSign(Canvas canvas, Offset middle, double size, OfficeSign sign) {
  final tone = HqColors.sign(sign);
  final line = Paint()
    ..style = PaintingStyle.stroke
    ..color = HqColors.signPaper
    ..strokeWidth = 2.2
    ..strokeCap = StrokeCap.round
    ..strokeJoin = StrokeJoin.round;
  void dashes(double width, int many, double part) {
    final ring = Paint()
      ..style = PaintingStyle.stroke
      ..color = tone
      ..strokeWidth = width;
    for (var n = 0; n < many; n++) {
      canvas.drawArc(
        Rect.fromCircle(center: Offset.zero, radius: 6.2),
        n * 2 * math.pi / many,
        2 * math.pi / many * part,
        false,
        ring,
      );
    }
  }

  canvas
    ..save()
    ..translate(middle.dx, middle.dy)
    ..scale(size / 24)
    ..drawCircle(Offset.zero, 11.4, Paint()..color = HqColors.signPaper);
  if (sign.isDisc) canvas.drawCircle(Offset.zero, 9.1, Paint()..color = tone);
  switch (sign) {
    case OfficeSign.free:
      dashes(3.2, 1, 1);
    case OfficeSign.none:
      dashes(1.6, 8, 0.41);
    case OfficeSign.old:
      dashes(4, 6, 0.7);
    case OfficeSign.waits:
      canvas.drawPath(
        Path()
          ..moveTo(0, -5)
          ..lineTo(0, 0)
          ..lineTo(3.8, 0),
        line,
      );
    case OfficeSign.review:
      canvas
        ..drawCircle(Offset.zero, 4.6, line)
        ..drawCircle(Offset.zero, 1.6, Paint()..color = HqColors.signPaper);
    case OfficeSign.stopped:
      canvas
        ..drawLine(const Offset(-2.2, -3.1), const Offset(-2.2, 3.1), line)
        ..drawLine(const Offset(2.2, -3.1), const Offset(2.2, 3.1), line);
    case OfficeSign.failed:
      canvas
        ..drawLine(const Offset(-3.1, -3.1), const Offset(3.1, 3.1), line)
        ..drawLine(const Offset(-3.1, 3.1), const Offset(3.1, -3.1), line);
    case OfficeSign.done:
      canvas.drawPath(
        Path()
          ..moveTo(-3.8, 0)
          ..lineTo(-1, 3.1)
          ..lineTo(4, -3.1),
        line,
      );
    case OfficeSign.busy:
      break;
  }
  canvas.restore();
}

/// The sign beside its word. It says nothing aloud, because the word does.
class SignMark extends StatelessWidget {
  const SignMark(this.sign, {super.key, this.size = 18});

  final OfficeSign sign;
  final double size;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(size: Size.square(size), painter: _SignPainter(sign)),
  );
}

class _SignPainter extends CustomPainter {
  const _SignPainter(this.sign);
  final OfficeSign sign;

  @override
  void paint(Canvas canvas, Size size) =>
      drawSign(canvas, size.center(Offset.zero), size.width, sign);

  @override
  bool shouldRepaint(_SignPainter old) => old.sign != sign;
}
