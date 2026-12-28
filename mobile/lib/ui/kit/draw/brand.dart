/// The water of the house: the currents of every company that run into one. It stands where nobody has signed in yet
/// and says nothing about a figure, so whoever hears the page is not told of it.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../theme/app_theme.dart';
import '../light.dart';

class BrandWater extends StatelessWidget {
  const BrandWater({super.key, this.high = 210});

  final double high;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: SizedBox(
      height: high,
      width: double.infinity,
      child: Once(
        builder: (context, done) => CustomPaint(
          painter: _BrandWater(context.hues, done, Directionality.of(context) == TextDirection.rtl),
        ),
      ),
    ),
  );
}

class _BrandWater extends CustomPainter {
  _BrandWater(this.hues, this.done, this.isRight);

  final Spectrum hues;
  final double done;
  final bool isRight;

  @override
  void paint(Canvas canvas, Size size) {
    canvas
      ..save()
      ..clipRect(Offset.zero & Size(size.width, size.height * math.max(0.02, done)));
    if (isRight) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }
    final foot = size.height * 0.74;
    final join = size.height * 0.52;
    // Where each comes from, how wide it is, and its hue. Together they are as wide as what they run into.
    final ways = [
      (0.07, 0.115, hues.violet),
      (0.27, 0.075, hues.azure),
      (0.46, 0.055, hues.teal),
      (0.64, 0.035, hues.orchid),
      (0.80, 0.028, hues.coral),
      (0.93, 0.018, hues.amber),
    ];
    final first = size.width * 0.12;
    var into = first;
    for (final (from, wide, hue) in ways) {
      final (x, w) = (size.width * from, size.width * wide);
      final path = Path()
        ..moveTo(x, 0)
        ..cubicTo(x, join * 0.62, into, join * 0.45, into, join)
        ..lineTo(into, foot + 14)
        ..lineTo(into + w + 0.6, foot + 14)
        ..lineTo(into + w + 0.6, join)
        ..cubicTo(into + w, join * 0.45, x + w, join * 0.62, x + w, 0)
        ..close();
      canvas.drawPath(
        path,
        Paint()
          ..shader = LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: [hue.hue, hue.lit, hues.lime.lit, hues.lime.hue],
            stops: const [0, 0.42, 0.86, 1],
          ).createShader(Rect.fromLTRB(0, 0, size.width, foot + 14)),
      );
      into += w;
    }

    Path wave(double down) {
      final (w, y) = (size.width, foot + down);

      return Path()
        ..moveTo(0, y + 3)
        ..quadraticBezierTo(w * 0.125, y - 9, w * 0.25, y)
        ..quadraticBezierTo(w * 0.375, y + 10, w * 0.5, y + 1)
        ..quadraticBezierTo(w * 0.625, y - 9, w * 0.75, y + 1)
        ..quadraticBezierTo(w * 0.875, y + 9, w, y - 3);
    }

    canvas.drawPath(
      wave(0)
        ..lineTo(size.width, size.height)
        ..lineTo(0, size.height)
        ..close(),
      Paint()
        ..shader = hues.lime.run().createShader(
          Rect.fromLTRB(0, foot - 6, size.width, size.height),
        ),
    );
    for (var n = 0; n < 4; n++) {
      canvas.drawPath(
        wave(9 + n * 10),
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 1.2
          ..color = Colors.white.withValues(alpha: 0.5 - n * 0.11),
      );
    }
    canvas.restore();
  }

  @override
  bool shouldRepaint(_BrandWater old) =>
      old.done != done || old.hues != hues || old.isRight != isRight;
}
