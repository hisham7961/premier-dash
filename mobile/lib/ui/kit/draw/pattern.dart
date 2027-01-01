/// The light of a center: the pattern that is its own, at rest behind what is read on a block of its colour. It says nothing
/// and whoever hears the page is not told of it. The same ones as on the web (`components/frame/CenterLight.vue`).
library;

import 'dart:math' as math;
import 'dart:ui' as ui;

import 'package:material_ui/material_ui.dart';

import '../../../theme/app_theme.dart';

/// Fills the end and the foot of what holds it, and is gone before it comes to a word at the start.
class CenterPattern extends StatelessWidget {
  const CenterPattern(this.center, {super.key, this.strength = 0.32});

  final HouseCenter center;

  /// How much of it is seen where it is nearest.
  final double strength;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: IgnorePointer(
      child: CustomPaint(
        size: Size.infinite,
        painter: _Pattern(
          center.pattern,
          context.shades.text.withValues(alpha: strength),
          Directionality.of(context) == TextDirection.rtl,
        ),
      ),
    ),
  );
}

class _Pattern extends CustomPainter {
  const _Pattern(this.name, this.ink, this.isRight);

  final String name;
  final Color ink;
  final bool isRight;

  @override
  void paint(Canvas canvas, Size size) {
    // Each is drawn in a field of 400 by 260, which fills what holds it from its last corner.
    final scale = math.max(size.width / 400, size.height / 260);
    canvas
      ..save()
      ..clipRect(Offset.zero & size);
    if (isRight) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }
    canvas
      ..translate(size.width - 400 * scale, size.height - 260 * scale)
      ..scale(scale);

    final light = ui.Gradient.linear(
      Offset(400 - size.width / scale * 0.95, 260 - size.height / scale),
      const Offset(400, 260),
      [ink.withValues(alpha: 0), ink],
      const [0.1, 1],
    );
    final line = Paint()
      ..shader = light
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.3 / scale;
    final body = Paint()..shader = light;
    void draw(Path path) => canvas.drawPath(path, line);
    void point(double x, double y, double r) => canvas.drawCircle(Offset(x, y), r, body);
    void block(double x, double y, double w, double h, double r) =>
        canvas.drawRRect(RRect.fromLTRBR(x, y, x + w, y + h, Radius.circular(r)), body);

    switch (name) {
      case 'falls':
        for (var n = 0; n < 11; n++) {
          final (x, down) = (150.0 + n * 13, 40.0 + n * 9);
          final foot = 206.0 + n * 15;
          draw(
            Path()
              ..moveTo(-20.0 + n * 8, down)
              ..lineTo(x, down)
              ..cubicTo(190.0 + n * 14, down, foot, 70.0 + n * 8, foot, 118.0 + n * 6)
              ..lineTo(foot, 270),
          );
        }
      case 'columns':
        for (var n = 0; n < 29; n++) {
          final high = 40.0 + n * 5 + ((n * 37) % 11) * 7;
          block(3.0 + n * 14, 262 - high, 6, high + 20, 3);
        }
      case 'crates':
        for (var n = 0; n < 20; n++) {
          for (var up = 0; up < 2 + n ~/ 3 + ((n * 7) % 4); up++) {
            block(4.0 + n * 20, 242.0 - up * 20, 14, 14, 4);
          }
        }
      case 'threads':
        for (var n = 0; n < 12; n++) {
          final (from, to) = (34.0 + n * 19, 240.0 - ((n * 7) % 12) * 19);
          draw(
            Path()
              ..moveTo(-10, from)
              ..cubicTo(150, from, 230, to, 410, to),
          );
        }
      case 'seal':
        for (var n = 0; n < 9; n++) {
          canvas.drawCircle(const Offset(306, 206), 26.0 + n * 24, line);
        }
      case 'circuit':
        for (var n = 0; n < 8; n++) {
          final (x, y) = (70.0 + n * 22, 46.0 + n * 26);
          final (step, last) = (n.isOdd ? 26.0 : -26.0, 300.0 + (n % 3) * 27);
          final back = n.isOdd ? -20.0 : 20.0;
          draw(
            Path()
              ..moveTo(-10, y)
              ..lineTo(x, y)
              ..lineTo(x + 26, y + step)
              ..lineTo(last, y + step)
              ..lineTo(last + 20, y + step + back)
              ..lineTo(410, y + step + back),
          );
          point(x, y, 3.4);
          point(last + 20, y + step + back, 3.4);
        }
      case 'swarm':
        for (var row = 0; row < 12; row++) {
          for (var n = 0; n < 20; n++) {
            point(8.0 + n * 20 + (row % 2) * 10, 24.0 + row * 20, 1 + ((row * n + n) % 5) * 0.62);
          }
        }
      case 'branches':
        for (var n = 0; n < 11; n++) {
          draw(
            Path()
              ..moveTo(-10, 150)
              ..cubicTo(120, 150, 150, 150.0 + (n - 5) * 4, 410, 150.0 + (n - 5) * 27),
          );
        }
      case 'weave':
        for (var n = 0; n < 9; n++) {
          canvas
            ..drawLine(Offset(-20.0 + n * 54, 270), Offset(120.0 + n * 54, -10), line)
            ..drawLine(Offset(-120.0 + n * 54, -10), Offset(20.0 + n * 54, 270), line);
        }
      case 'grid':
        for (var n = 0; n < 11; n++) {
          canvas.drawLine(Offset(n * 40, -10), Offset(n * 40, 270), line);
          if (n < 7) canvas.drawLine(Offset(-10, 20.0 + n * 40), Offset(410, 20.0 + n * 40), line);
        }
      default:
        for (var n = 0; n < 10; n++) {
          draw(
            Path()
              ..moveTo(-10, 70.0 + n * 19)
              ..cubicTo(90, 22.0 + n * 21, 170, 136.0 + n * 13, 410, 34.0 + n * 20),
          );
        }
    }
    canvas.restore();
  }

  @override
  bool shouldRepaint(_Pattern old) => old.name != name || old.ink != ink || old.isRight != isRight;
}
