/// What runs into what: the bills of the way into what they are shared out by, the costs into whose they are.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../kit/kit.dart';

/// How sure a thread is: a rule holds, nobody said anything, or it waits for a yes.
enum ThreadLook { firm, usual, open }

class Thread {
  const Thread(this.key, this.name, {this.about, this.says, this.look = ThreadLook.firm});

  /// What is chosen when it is pressed.
  final String key;
  final String name;

  /// Under the name, small.
  final String? about;

  /// What is heard of it beside its name and where it runs.
  final String? says;
  final ThreadLook look;
}

/// Where threads come together.
class ThreadEnd {
  const ThreadEnd(this.name, this.hue, this.threads, {this.about, this.goesOn = false});

  final String name;
  final String? about;
  final HueStep Function(Spectrum hues) hue;
  final List<Thread> threads;

  /// What comes together here is divided and goes on to several.
  final bool goesOn;
}

/// Names at the edge the reader begins at, each on its thread to what it belongs to. A thread is whole where a rule holds, thin where
/// nobody said anything and broken where it waits. The one that is chosen stays and the others step back. A thread that
/// is only the usual one is not pressed and stands closer.
class Threads extends StatelessWidget {
  const Threads(this.ends, {super.key, required this.chosen, required this.onChoose});

  final List<ThreadEnd> ends;
  final String? chosen;
  final ValueChanged<String> onChoose;

  static const _press = 44.0;
  static const _close = 26.0;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [for (final end in ends) _end(context, end, room.maxWidth)],
    ),
  );

  Widget _end(BuildContext context, ThreadEnd end, double wide) {
    final (type, shades) = (context.type, context.shades);
    final hue = end.hue(context.hues);
    final scaler = MediaQuery.textScalerOf(context);
    // Large letters take from the threads what a long word needs to stay whole.
    final isLarge = scaler.scale(10) > 12.5;
    final named = wide * (isLarge ? 0.42 : 0.44);
    final ended = wide * (isLarge ? 0.44 : 0.32);
    final way = Directionality.of(context);
    TextStyle style(Thread one) => one.look == ThreadLook.usual
        ? type.bodySmall!.copyWith(color: shades.text2)
        : type.bodyMedium!.copyWith(color: shades.text);
    double high(String words, TextStyle style, double wide) => (TextPainter(
      text: TextSpan(text: words, style: style),
      textDirection: way,
      textScaler: scaler,
    )..layout(maxWidth: wide)).height;

    final heights = [
      for (final one in end.threads)
        math.max(
          one.look == ThreadLook.usual ? _close : _press,
          high(one.name, style(one), named) +
              (one.about == null ? 0 : high(one.about!, type.bodySmall!, named)) +
              Space.two,
        ),
    ];
    final all = heights.fold(0.0, (sum, one) => sum + one);
    final isAway = chosen != null && !end.threads.any((one) => one.key == chosen);

    Widget row(Thread one, double tall) {
      final words = Container(
        height: tall,
        alignment: AlignmentDirectional.centerStart,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(one.name, style: style(one)),
            if (one.about case final about?)
              Text(about, style: type.bodySmall!.copyWith(color: shades.text2)),
          ],
        ),
      );
      final heard = [one.name, end.name, ?one.says].join('. ');
      if (one.look == ThreadLook.usual) {
        return Semantics(label: heard, container: true, excludeSemantics: true, child: words);
      }

      return Semantics(
        label: heard,
        button: true,
        selected: one.key == chosen,
        container: true,
        excludeSemantics: true,
        onTap: () => onChoose(one.key),
        child: InkWell(
          borderRadius: BorderRadius.circular(Corner.small),
          onTap: () => onChoose(one.key),
          child: words,
        ),
      );
    }

    return Row(
      children: [
        SizedBox(
          width: named,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final (at, one) in end.threads.indexed)
                Opacity(
                  opacity: chosen == null || chosen == one.key ? 1 : 0.6,
                  child: row(one, heights[at]),
                ),
            ],
          ),
        ),
        Expanded(
          child: ExcludeSemantics(
            child: CustomPaint(
              size: Size(double.infinity, all),
              painter: _Threads(
                context,
                end,
                heights,
                hue,
                chosen: chosen,
                isTurned: way == TextDirection.rtl,
              ),
            ),
          ),
        ),
        SizedBox(
          width: ended,
          child: ExcludeSemantics(
            child: Padding(
              padding: const EdgeInsetsDirectional.only(start: Space.two),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    end.name,
                    style: (isLarge ? type.bodyMedium : type.titleSmall)!.copyWith(
                      color: isAway ? shades.text3 : shades.text,
                    ),
                  ),
                  if (end.about case final about?)
                    Text(about, style: type.bodySmall!.copyWith(color: shades.text2)),
                ],
              ),
            ),
          ),
        ),
      ],
    );
  }
}

class _Threads extends Painted {
  _Threads(
    super.context,
    this.end,
    this.heights,
    this.hue, {
    required this.chosen,
    required this.isTurned,
  });

  final ThreadEnd end;
  final List<double> heights;
  final HueStep hue;
  final String? chosen;
  final bool isTurned;

  @override
  List<Object?> get drawn => [end, ...heights, hue, chosen, isTurned];

  @override
  void paint(Canvas canvas, Size size) {
    double x(double at) => isTurned ? size.width - at : at;
    final (from, to) = (4.0, size.width - (end.goesOn ? 20 : 8));
    final middle = size.height / 2;
    var top = 0.0;
    for (final (at, one) in end.threads.indexed) {
      final y = top + heights[at] / 2;
      top += heights[at];
      final isBack = chosen != null && chosen != one.key;
      final colour = (one.look == ThreadLook.usual ? shades.text3 : hue.hue).withValues(
        alpha: isBack ? 0.3 : 1,
      );
      final line = Path()
        ..moveTo(x(from), y)
        ..cubicTo(
          x(from + (to - from) * 0.55),
          y,
          x(from + (to - from) * 0.45),
          middle,
          x(to),
          middle,
        );
      final brush = Paint()
        ..color = colour
        ..style = PaintingStyle.stroke
        ..strokeCap = StrokeCap.round
        ..strokeWidth = switch (one.look) {
          ThreadLook.firm => chosen == one.key ? 4.5 : 3,
          ThreadLook.usual => 1.2,
          ThreadLook.open => 2,
        };
      if (one.look == ThreadLook.open) {
        for (final part in line.computeMetrics()) {
          for (var gone = 0.0; gone < part.length; gone += 9) {
            canvas.drawPath(part.extractPath(gone, math.min(gone + 4, part.length)), brush);
          }
        }
      } else {
        canvas.drawPath(line, brush);
      }
      canvas.drawCircle(
        Offset(x(from), y),
        one.look == ThreadLook.usual ? 2 : 4,
        Paint()..color = colour,
      );
    }
    final isAway = chosen != null && !end.threads.any((one) => one.key == chosen);
    final isSaid = end.threads.any((one) => one.look == ThreadLook.firm);
    canvas.drawCircle(
      Offset(x(to), middle),
      7,
      Paint()..color = (isSaid ? hue.hue : shades.text3).withValues(alpha: isAway ? 0.3 : 1),
    );
    if (!end.goesOn) return;
    for (final off in const [-9.0, 0.0, 9.0]) {
      final tip = Offset(x(to + 18), middle + off);
      final brush = Paint()
        ..color = (isSaid ? hue.hue : shades.text3).withValues(alpha: isAway ? 0.3 : 1)
        ..strokeCap = StrokeCap.round
        ..strokeWidth = 2;
      canvas.drawLine(Offset(x(to), middle), tip, brush);
      canvas.drawCircle(tip, 2, brush);
    }
  }
}
