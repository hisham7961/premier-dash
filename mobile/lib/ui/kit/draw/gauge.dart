/// One measure against its goal on half a circle, and pieces of work as dots.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import 'drawing.dart';

class Gauge extends StatelessWidget {
  const Gauge({
    super.key,
    required this.value,
    required this.written,
    this.least = 0,
    this.most = 100,
    this.goal,
    this.goalSays,
    this.name,
    this.color,
    this.wide = 148,
    this.isNotYet = false,
  });

  /// Null where it was not measured.
  final double? value;

  /// The figure as the page writes it, in the middle of the arc.
  final String written;

  /// Where the scale begins and ends, both written at its feet.
  final double least;
  final double most;

  final double? goal;

  /// The goal in words, under the figure.
  final String? goalSays;
  final String? name;
  final Color? color;
  final double wide;

  /// Too few were measured for it to hold.
  final bool isNotYet;

  @override
  Widget build(BuildContext context) => Semantics(
    container: true,
    label: [?name, written, ?goalSays].join(', '),
    child: ExcludeSemantics(
      child: SizedBox(
        width: wide,
        child: Column(
          children: [
            SizedBox(
              height: wide / 2 + 18,
              width: wide,
              child: Stack(
                alignment: Alignment.bottomCenter,
                children: [
                  Positioned.fill(child: CustomPaint(painter: _Gauge(this, context))),
                  Padding(
                    padding: const EdgeInsets.only(bottom: 16),
                    child: SizedBox(
                      width: wide * 0.62,
                      child: FittedBox(
                        fit: BoxFit.scaleDown,
                        child: Text(
                          inOwnOrder(written),
                          textDirection: TextDirection.ltr,
                          style: context.type.headlineMedium?.copyWith(
                            fontFeatures: tabular,
                            fontSize: wide < 120 ? TypeStep.four : null,
                            color: value == null ? context.shades.text3 : null,
                          ),
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
            if (name != null)
              Text(
                name!,
                textAlign: TextAlign.center,
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
            if (goalSays != null)
              Text(
                goalSays!,
                textAlign: TextAlign.center,
                style: context.type.bodySmall?.copyWith(
                  fontSize: TypeStep.zero,
                  color: context.shades.text3,
                ),
              ),
          ],
        ),
      ),
    ),
  );
}

class _Gauge extends Painted {
  _Gauge(this.of, super.context);

  final Gauge of;

  @override
  List<Object?> get drawn => [of.value, of.goal, of.least, of.most, of.color, of.isNotYet];

  @override
  void paint(Canvas canvas, Size size) {
    final middle = Offset(size.width / 2, size.width / 2);
    final radius = size.width / 2 - 8;
    double turn(double value) =>
        ((value - of.least) / (of.most - of.least)).clamp(0.0, 1.0) * math.pi;
    final arc = Rect.fromCircle(center: middle, radius: radius);
    final pen = Paint()
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..strokeWidth = 11;
    canvas.drawArc(arc, math.pi, math.pi, false, pen..color = hues.track);
    if (of.value case final value?) {
      final done = turn(value);
      final hue = of.color == null ? own : hueOf(of.color!);
      pen.shader = LinearGradient(colors: [hue.deep, hue.hue, hue.lit]).createShader(arc);
      if (of.isNotYet) {
        for (var at = 0.0; at < done; at += 0.12) {
          canvas.drawArc(arc, math.pi + at, math.min(0.05, done - at), false, pen);
        }
      } else {
        canvas.drawArc(arc, math.pi, math.max(done, 0.001), false, pen);
      }
    }
    if (of.goal case final goal?) {
      final at = math.pi + turn(goal);
      final way = Offset(math.cos(at), math.sin(at));
      canvas.drawLine(
        middle + way * (radius - 8),
        middle + way * (radius + 7),
        Paint()
          ..color = shades.text
          ..strokeWidth = 2
          ..strokeCap = StrokeCap.round,
      );
    }
    String foot(double value) => value == value.roundToDouble() ? '${value.round()}' : '$value';
    words(
      canvas,
      foot(of.least),
      Offset(8, middle.dy + 6),
      align: TextAlign.center,
      color: shades.text3,
    );
    words(
      canvas,
      foot(of.most),
      Offset(size.width - 8, middle.dy + 6),
      align: TextAlign.right,
      color: shades.text3,
    );
  }
}

/// Pieces that can be counted: done, under way and not begun, a dot for each.
class Dots extends StatelessWidget {
  const Dots({
    super.key,
    required this.done,
    required this.of,
    this.isUnderWay = 0,
    this.says = '',
    this.most = 120,
  });

  final int done;
  final int isUnderWay;
  final int of;
  final String says;

  /// More than this are not counted by anybody: a dot then stands for several, and [says] has the figures.
  final int most;

  @override
  Widget build(BuildContext context) {
    final each = math.max(1, (of / most).ceil());
    final all = (of / each).ceil();

    return Semantics(
      label: says.isEmpty ? null : says,
      child: LayoutBuilder(
        builder: (context, room) {
          final across = math.max(1, (room.maxWidth / 14).floor());

          return SizedBox(
            width: math.min(room.maxWidth, all * 14),
            height: (all / across).ceil() * 14.0,
            child: CustomPaint(
              painter: _Dots(
                context,
                all: all,
                done: (done / each).round(),
                under: (isUnderWay / each).round(),
                isStart: Directionality.of(context) == TextDirection.rtl,
              ),
            ),
          );
        },
      ),
    );
  }
}

class _Dots extends Painted {
  _Dots(
    super.context, {
    required this.all,
    required this.done,
    required this.under,
    required this.isStart,
  });

  final int all;
  final int done;
  final int under;
  final bool isStart;

  @override
  List<Object?> get drawn => [all, done, under, isStart];

  @override
  void paint(Canvas canvas, Size size) {
    final across = math.max(1, (size.width / 14).floor());
    for (var index = 0; index < all; index++) {
      final column = index % across;
      final x = 7 + column * 14.0;
      final at = Offset(isStart ? size.width - x : x, 7 + (index ~/ across) * 14.0);
      if (index < done) {
        canvas.drawCircle(
          at,
          5.4,
          Paint()..shader = own.run().createShader(Rect.fromCircle(center: at, radius: 5.4)),
        );
      } else if (index < done + under) {
        canvas
          ..drawCircle(at, 5, Paint()..color = own.lit.withValues(alpha: 0.35))
          ..drawCircle(at, 2.2, Paint()..color = own.lit);
      } else {
        canvas.drawCircle(
          at,
          4.4,
          Paint()
            ..color = shades.edge
            ..style = PaintingStyle.stroke
            ..strokeWidth = 1.2,
        );
      }
    }
  }
}
