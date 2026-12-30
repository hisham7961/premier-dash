/// The gate an operation runs at, drawn: it passes, passes with a mark, waits before it for a person, or ends there.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../kit.dart';

/// How far an operation comes. The drawing says it by its shape, the hue repeats it.
enum AtGate {
  passes,
  marked,
  waits,
  ends;

  /// What goes ahead is in order, a mark is to be watched, a person is asked, and what ends there is refused.
  HueStep hue(Spectrum hues) => switch (this) {
    passes => hues.teal,
    marked => hues.amber,
    waits => hues.orchid,
    ends => hues.coral,
  };

  bool get isStopped => this == waits || this == ends;
}

/// One operation at the gate, as large as an answer. [isTried] sets it on its line where it came to, and [isPlan] draws
/// what would hold and does not hold yet.
class Gate extends StatelessWidget {
  const Gate(this.at, {super.key, this.isTried = false, this.isPlan = false, this.high = 72});

  final AtGate at;
  final bool isTried;
  final bool isPlan;
  final double high;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(
      painter: _Gate(context, at, count: isTried ? 1 : 0, isPlan: isPlan, isLane: false),
      size: Size(double.infinity, high),
    ),
  );
}

/// The same as a mark before a name. [says] is its word for whoever hears the page, where no word stands beside it.
class GateMark extends StatelessWidget {
  const GateMark(this.at, {super.key, this.isPlan = false, this.says});

  final AtGate at;
  final bool isPlan;
  final String? says;

  @override
  Widget build(BuildContext context) => Semantics(
    label: says,
    excludeSemantics: true,
    child: CustomPaint(
      painter: _Gate(context, at, count: 0, isPlan: isPlan, isLane: true),
      size: const Size(Space.six, 26),
    ),
  );
}

/// Words with their line at the gate beside them. Lanes that stand under each other share one post, and whoever waits
/// stands before it, a bead each. Without an answer ([at]) the post alone runs on beside the words.
class GateLane extends StatelessWidget {
  const GateLane(this.at, {super.key, this.count = 0, this.wide = 108, required this.child});

  final AtGate? at;
  final int count;
  final double wide;
  final Widget child;

  @override
  Widget build(BuildContext context) => CustomPaint(
    painter: _Gate(context, at, count: count, isPlan: false, isLane: true, wide: wide),
    child: Padding(
      padding: EdgeInsetsDirectional.only(end: wide + Space.four),
      child: child,
    ),
  );
}

class _Gate extends Painted {
  _Gate(
    super.context,
    this.at, {
    required this.count,
    required this.isPlan,
    required this.isLane,
    this.wide,
  }) : isRight = Directionality.of(context) == TextDirection.rtl;

  /// Where the post stands, along the way.
  static const _post = 0.7;

  /// More than these are a figure and no queue.
  static const _most = 5;

  final AtGate? at;
  final int count;
  final bool isPlan;
  final bool isLane;
  final double? wide;
  final bool isRight;

  @override
  List<Object?> get drawn => [at, count, isPlan, isLane, wide, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    final long = wide ?? size.width;
    // Along the way of reading, from where the operation begins.
    double x(double along) => isRight ? long - along : size.width - long + along;
    final middle = size.height / 2;
    final thick = isLane ? 6.0 : size.height * 0.34;
    final post = isLane ? 6.0 : 14.0;
    final gate = long * _post;
    final hue = at?.hue(hues).hue ?? shades.text3;

    RRect bar(double from, double to, double top, double bottom, [double? round]) =>
        RRect.fromRectAndRadius(
          Rect.fromLTRB(math.min(x(from), x(to)), top, math.max(x(from), x(to)), bottom),
          Radius.circular(round ?? math.min((to - from).abs(), bottom - top) / 2),
        );

    void fill(RRect shape) => isPlan
        ? hatch(canvas, shape, color: hue, step: isLane ? 4 : 7)
        : canvas.drawRRect(shape, Paint()..color = hue);

    final stands = at?.isStopped ?? false;
    final open = Paint()..color = shades.text.withValues(alpha: 0.18);
    if (at == null) {
      canvas.drawRRect(bar(gate, gate + post, 0, size.height, 0), open);

      return;
    }

    if (!stands) {
      // The post is parted where the line goes through it.
      final room = isLane ? thick * 1.6 : thick / 2 + 5;
      canvas
        ..drawRRect(bar(gate, gate + post, 0, middle - room, isLane ? 0 : null), open)
        ..drawRRect(bar(gate, gate + post, middle + room, size.height, isLane ? 0 : null), open);
      fill(bar(0, long, middle - thick / 2, middle + thick / 2));
      if (at == AtGate.marked) {
        final mark = Offset(x(gate + post / 2), middle);
        canvas
          ..drawCircle(mark, thick * (isLane ? 1.1 : 0.62), Paint()..color = shades.tile)
          ..drawCircle(mark, thick * (isLane ? 0.75 : 0.4), Paint()..color = hue);
      }
    } else {
      fill(bar(0, gate - (isLane ? 0 : 3), middle - thick / 2, middle + thick / 2));
      final whole = bar(gate, gate + post, 0, size.height, isLane ? 2 : null);
      if (at == AtGate.waits) {
        // It may still open.
        canvas.drawRRect(whole, Paint()..color = hue.withValues(alpha: 0.28));
        hatch(canvas, whole, color: hue, step: 6);
      } else {
        fill(whole);
      }
    }

    final beads = math.min(count, _most);
    final round = isLane ? 6.5 : thick * 0.5 + 4;
    for (var one = 0; one < beads; one++) {
      final along = stands
          ? gate - round - (isLane ? 3 : 1) - one * (round * 2 + 3)
          : long - round - 2 - one * (round * 2 + 3);
      if (along < round) break;
      canvas
        ..drawCircle(Offset(x(along), middle), round + 2, Paint()..color = shades.tile)
        ..drawCircle(Offset(x(along), middle), round, Paint()..color = shades.text);
    }
  }
}
