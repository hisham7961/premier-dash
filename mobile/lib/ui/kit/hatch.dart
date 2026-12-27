/// Solid happened. Hatched did not: plan, forecast, estimate, not known.
library;

import 'package:material_ui/material_ui.dart';

import '../../theme/app_theme.dart';

/// A ground of slanted lines, for a box.
class Hatched extends StatelessWidget {
  const Hatched({
    super.key,
    this.radius = BorderRadius.zero,
    this.step = 7,
    this.color,
    this.child,
  });

  final BorderRadius radius;
  final double step;
  final Color? color;
  final Widget? child;

  @override
  Widget build(BuildContext context) => CustomPaint(
    painter: _Hatching(
      radius: radius.resolve(Directionality.of(context)),
      step: step,
      color: color ?? context.shades.edge,
    ),
    child: child,
  );
}

class _Hatching extends CustomPainter {
  const _Hatching({required this.radius, required this.step, required this.color});

  final BorderRadius radius;
  final double step;
  final Color color;

  @override
  void paint(Canvas canvas, Size size) =>
      hatch(canvas, radius.toRRect(Offset.zero & size), color: color, step: step);

  @override
  bool shouldRepaint(_Hatching old) =>
      old.color != color || old.step != step || old.radius != radius;
}

/// Fills [area] with slanted lines, as every painter of the kit does it.
void hatch(Canvas canvas, RRect area, {required Color color, double step = 7}) {
  if (area.isEmpty) return;
  final line = Paint()
    ..color = color
    ..strokeWidth = 1.4;
  final (box, tall) = (area.outerRect, area.height);
  canvas
    ..save()
    ..clipRRect(area);
  for (var x = box.left - tall + step / 2; x < box.right; x += step) {
    canvas.drawLine(Offset(x, box.bottom), Offset(x + tall, box.top), line);
  }
  canvas.restore();
}
