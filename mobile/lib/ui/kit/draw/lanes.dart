/// What was decided over what came of it elsewhere: two lanes of the same days, a bead on the upper one on the day it was
/// decided and a stem down to the lower one where somebody outside answered.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../theme/app_theme.dart';
import 'drawing.dart';

/// What the lower lane says of one bead: nothing was asked of it, it answered yes, it is waited for, it said no.
enum LaneAnswer { none, yes, awaited, no }

/// One day on the lanes.
class LaneBead {
  const LaneBead(this.on, {required this.isHeld, this.answer = LaneAnswer.none});

  final DateTime on;

  /// It stands. One that is only proposed is hatched.
  final bool isHeld;
  final LaneAnswer answer;
}

/// Two lanes of days, from left to right in both languages, with the years under them. The bead that is [chosen] stands on
/// the signal; a touch chooses the nearest.
class TwoLanes extends StatelessWidget {
  const TwoLanes(
    this.beads, {
    super.key,
    required this.above,
    required this.below,
    this.chosen,
    this.onChoose,
  });

  final List<LaneBead> beads;

  /// What each lane is, in words.
  final String above;
  final String below;
  final int? chosen;
  final ValueChanged<int>? onChoose;

  @override
  Widget build(BuildContext context) {
    final days = [for (final one in beads) one.on]..sort();
    final (from, to) = (days.first, days.last);
    final span = math.max(1, to.difference(from).inDays);
    // Room at both ends, so that the first and the last stand whole.
    double at(DateTime day) => 0.06 + 0.88 * day.difference(from).inDays / span;
    final small = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final way = Directionality.of(context);
    Widget says(String words) => Text(words, style: small);

    return ExcludeSemantics(
      child: LayoutBuilder(
        builder: (context, room) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            says(above),
            GestureDetector(
              behavior: HitTestBehavior.opaque,
              onTapDown: onChoose == null
                  ? null
                  : (touch) {
                      final x = touch.localPosition.dx / room.maxWidth;
                      var nearest = 0;
                      for (var one = 1; one < beads.length; one++) {
                        if ((at(beads[one].on) - x).abs() < (at(beads[nearest].on) - x).abs()) {
                          nearest = one;
                        }
                      }
                      onChoose!(nearest);
                    },
              child: CustomPaint(
                painter: _Lanes(context, [
                  for (final one in beads) (at(one.on), one.isHeld, one.answer),
                ], chosen),
                size: const Size(double.infinity, 128),
              ),
            ),
            says(below),
            Directionality(
              textDirection: TextDirection.ltr,
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      '${from.year}',
                      textDirection: way,
                      textAlign: TextAlign.left,
                      style: small,
                    ),
                  ),
                  if (to.year != from.year) Text('${to.year}', textDirection: way, style: small),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Lanes extends Painted {
  _Lanes(super.context, this.beads, this.chosen);

  final List<(double, bool, LaneAnswer)> beads;
  final int? chosen;

  @override
  List<Object?> get drawn => [...beads, chosen];

  @override
  void paint(Canvas canvas, Size size) {
    const lane = 4.0;
    const bead = 9.0;
    final low = size.height - 12;
    final high = size.height - 58;
    void line(double y, Color color) => canvas.drawRRect(
      RRect.fromLTRBR(0, y - lane / 2, size.width, y + lane / 2, const Radius.circular(lane)),
      Paint()..color = color,
    );
    line(high, hues.sky.hue.withValues(alpha: 0.55));
    line(low, shades.text.withValues(alpha: 0.16));

    // Those of neighbouring days stand on each other.
    final order = [for (var at = 0; at < beads.length; at++) at]
      ..sort((one, other) => beads[one].$1.compareTo(beads[other].$1));
    var (last, level) = (-100.0, 0);
    for (final at in order) {
      final (share, isHeld, answer) = beads[at];
      final own = share * size.width;
      level = own - last < bead * 2 + 2 ? math.min(level + 1, 2) : 0;
      if (level == 0) last = own;
      final x = last;
      final y = high - level * (bead * 2 + 3);
      final hue = switch (answer) {
        LaneAnswer.yes => hues.teal.hue,
        LaneAnswer.awaited => hues.amber.hue,
        LaneAnswer.no => hues.coral.hue,
        LaneAnswer.none => hues.sky.hue,
      };

      if (answer != LaneAnswer.none) {
        final stem = Paint()
          ..color = hue
          ..strokeWidth = 3;
        // One that was refused stops short of the lane, and one that is waited for reaches it broken.
        final end = answer == LaneAnswer.no ? low - 18 : low - 7;
        if (answer == LaneAnswer.awaited) {
          for (var from = high; from < end; from += 8) {
            canvas.drawLine(Offset(x, from), Offset(x, math.min(from + 4, end)), stem);
          }
          canvas.drawCircle(
            Offset(x, low),
            6,
            Paint()
              ..color = hue
              ..style = PaintingStyle.stroke
              ..strokeWidth = 2,
          );
        } else {
          canvas.drawLine(Offset(x, high), Offset(x, end), stem);
          if (answer == LaneAnswer.no) {
            canvas.drawLine(Offset(x - 9, end), Offset(x + 9, end), stem..strokeWidth = 4);
          } else {
            canvas.drawCircle(Offset(x, low), 7, Paint()..color = hue);
          }
        }
      }

      if (isHeld) {
        canvas.drawCircle(Offset(x, y), bead, Paint()..color = hues.sky.hue);
      } else {
        notYet(
          canvas,
          RRect.fromRectAndRadius(
            Rect.fromCircle(center: Offset(x, y), radius: bead),
            const Radius.circular(bead),
          ),
          color: hues.sky.hue,
        );
      }
      if (at == chosen) {
        canvas.drawCircle(
          Offset(x, y),
          bead + 4,
          Paint()
            ..color = hues.lime.hue
            ..style = PaintingStyle.stroke
            ..strokeWidth = 3,
        );
      }
    }
  }
}
