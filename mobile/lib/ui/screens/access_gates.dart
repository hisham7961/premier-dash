/// What stands between everybody and one account, drawn.
library;

import 'package:material_ui/material_ui.dart';

import '../kit/kit.dart';

/// Everything that comes meets the first gate, the password, and a part of it passes. With a second step there is a second
/// gate and one thread gets in; without it that gate is an outline and stands open, and all that passed the first is inside. It
/// draws a state and no count: the words beside it say the same. The drawing of the web (`access/TwoGates.vue`).
class TwoGates extends StatelessWidget {
  const TwoGates({super.key, required this.hasSecond});

  final bool hasSecond;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: AspectRatio(
      aspectRatio: 640 / 300,
      child: CustomPaint(
        painter: _Gates(
          hues: context.hues,
          ink: context.shades.text,
          hasSecond: hasSecond,
          isRight: Directionality.of(context) == TextDirection.rtl,
        ),
      ),
    ),
  );
}

class _Gates extends CustomPainter {
  const _Gates({
    required this.hues,
    required this.ink,
    required this.hasSecond,
    required this.isRight,
  });

  final Spectrum hues;
  final Color ink;
  final bool hasSecond;
  final bool isRight;

  static const int _middle = 6;

  @override
  void paint(Canvas canvas, Size size) {
    canvas.save();
    // It goes in with the reading.
    if (isRight) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }
    canvas.scale(size.width / 640);

    final matters = [
      hues.violet,
      hues.azure,
      hues.sky,
      hues.teal,
      hues.orchid,
      hues.coral,
      hues.amber,
      hues.violet,
      hues.azure,
      hues.teal,
      hues.orchid,
      hues.coral,
      hues.sky,
    ];
    for (final (k, matter) in matters.indexed) {
      final off = (k - _middle).toDouble();
      final (near, at, thin) = (off.abs(), 150 + off * 21, 150 + off * 13);
      final path = Path()..moveTo(-20, at + (k % 3) * 8 - 8);
      Offset? stops;
      if (near > 2) {
        path.cubicTo(70, at - 14, 130, at + 10, 218, at);
        stops = Offset(218, at);
      } else {
        path.cubicTo(70, at - 14, 130, at + 10, 236, thin);
        if (hasSecond && near > 0) {
          stops = Offset(398, 150 + off * 24);
          path.cubicTo(290, thin, 330, at, stops.dx, stops.dy);
        } else {
          path
            ..lineTo(hasSecond ? 440 : 420, thin)
            ..cubicTo(480, thin, 520, 150 + off * 9, 580, 150 + off * 9);
        }
      }
      final isIn = stops == null;
      canvas.drawPath(
        path,
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeCap = StrokeCap.round
          ..strokeWidth = isIn ? 7 : 5
          ..shader = LinearGradient(
            colors: [
              matter.hue.withValues(alpha: 0),
              matter.hue,
              isIn ? hues.teal.hue : matter.hue,
              isIn ? hues.lime.hue : matter.hue,
            ],
            stops: const [0, 0.1, 0.36, 1],
          ).createShader(const Rect.fromLTWH(0, 0, 600, 300)),
      );
      if (stops != null) canvas.drawCircle(stops, 5, Paint()..color = matter.hue);
    }

    // More than half of its width: it is round at both ends.
    RRect post(double x, double top, double high) => RRect.fromRectAndRadius(
      Rect.fromLTWH(x, top, 30, high),
      const Radius.circular(Corner.tile),
    );
    final first = Paint()..color = ink;
    canvas
      ..drawRRect(post(226, 6, 104), first)
      ..drawRRect(post(226, 190, 104), first);
    final second = hasSecond
        ? (Paint()..color = hues.teal.hue)
        : (Paint()
            ..style = PaintingStyle.stroke
            ..strokeWidth = 2.5
            ..color = ink.withValues(alpha: 0.5));
    canvas
      ..drawRRect(post(406, 6, hasSecond ? 126 : 84), second)
      ..drawRRect(post(406, hasSecond ? 168 : 210, hasSecond ? 126 : 84), second)
      ..drawCircle(const Offset(580, 150), 42, Paint()..color = hues.lime.hue);
    if (isRight) {
      // A tick is never turned.
      canvas
        ..translate(1160, 0)
        ..scale(-1, 1);
    }
    canvas
      ..drawPath(
        Path()
          ..moveTo(564, 151)
          ..lineTo(575, 162)
          ..lineTo(596, 138),
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeCap = StrokeCap.round
          ..strokeJoin = StrokeJoin.round
          ..strokeWidth = 7
          ..color = hues.lime.on,
      )
      ..restore();
  }

  @override
  bool shouldRepaint(_Gates old) =>
      old.hues != hues || old.ink != ink || old.hasSecond != hasSecond || old.isRight != isRight;
}
