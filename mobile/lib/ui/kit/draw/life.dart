/// The time something has existed, and what happened to it on the way.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../theme/app_theme.dart';
import 'drawing.dart';

/// From the day it began to the last day drawn as one lane, with a bead on every day something happened, those of one stretch
/// stood on each other. Where it should have been over by a day that passed ([late]) the lane is coral from there on. Where one day is looked at ([on]) the lane is whole up to it and hatched after, since what came later
/// had not happened then, and a stem on the signal stands on that day. Time runs from left to right in both languages.
class LifeLine extends StatelessWidget {
  const LifeLine({
    super.key,
    required this.from,
    required this.to,
    required this.starts,
    required this.ends,
    this.happened = const [],
    this.awaited = const [],
    this.on,
    this.late,
  });

  final DateTime from;
  final DateTime to;

  /// The first day and the last, in words.
  final String starts;
  final String ends;
  final List<DateTime> happened;

  /// Days inside it that have not come: a ring each, amber, where what happened is a full bead.
  final List<DateTime> awaited;
  final DateTime? on;

  /// The day it should have been over by: what lies after it is coral, with a stem where it begins.
  final DateTime? late;

  /// As high as the most that happened in one stretch.
  double _heightOf(double width, List<double> beads) {
    if (beads.isEmpty && awaited.isEmpty) return 44;
    var (last, high, most) = (-100.0, 0, 0);
    for (final one in beads) {
      final x = (one * width).clamp(_Life.bead, width - _Life.bead);
      high = x - last < _Life.bead * 2 + 1 ? high + 1 : 0;
      if (high == 0) last = x;
      most = math.max(most, high);
    }

    return (_Life.lane + 5 + (most + 1) * (_Life.bead * 2 + 2)).clamp(44, 84);
  }

  @override
  Widget build(BuildContext context) {
    final small = context.type.bodySmall?.copyWith(color: context.shades.text3);
    final words = Directionality.of(context);
    final days = math.max(1, to.difference(from).inDays);
    double at(DateTime day) => (day.difference(from).inDays / days).clamp(0, 1);

    // The lane is a drawing. The two days under it are words, and are heard.
    return MergeSemantics(
      child: Directionality(
        textDirection: TextDirection.ltr,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            LayoutBuilder(
              builder: (context, room) => CustomPaint(
                painter: _Life(
                  context,
                  [for (final day in happened) at(day)]..sort(),
                  [for (final day in awaited) at(day)]..sort(),
                  on == null ? null : at(on!),
                  late == null ? null : at(late!),
                ),
                size: Size(
                  double.infinity,
                  _heightOf(room.maxWidth, [for (final day in happened) at(day)]..sort()),
                ),
              ),
            ),
            // Neither takes the other's room: in large letters each of them breaks inside its own half.
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              spacing: Space.three,
              children: [
                Flexible(
                  child: Text(
                    starts,
                    textDirection: words,
                    textAlign: TextAlign.left,
                    style: small,
                  ),
                ),
                Flexible(
                  child: Text(ends, textDirection: words, textAlign: TextAlign.right, style: small),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _Life extends Painted {
  _Life(super.context, this.beads, this.rings, this.on, this.late);

  static const lane = 14.0;
  static const bead = 6.0;

  final List<double> beads;
  final List<double> rings;
  final double? on;
  final double? late;

  @override
  List<Object?> get drawn => [...beads, '', ...rings, on, late];

  @override
  void paint(Canvas canvas, Size size) {
    const round = Radius.circular(lane / 2);
    final top = on == null
        ? size.height - lane
        : (size.height - lane) / (beads.isEmpty && rings.isEmpty ? 2 : 1);
    final until = on == null ? size.width : (on! * size.width).clamp(lane, size.width);

    if (until < size.width) {
      notYet(
        canvas,
        RRect.fromLTRBR(until, top, size.width, top + lane, round),
        color: hues.mute.hue,
      );
    }
    canvas.drawRRect(RRect.fromLTRBR(0, top, until, top + lane, round), Paint()..color = own.hue);

    if (late case final day?) {
      final x = (day * size.width).clamp(2.0, size.width - lane);
      final owed = Paint()..color = hues.coral.hue;
      canvas.drawRRect(
        RRect.fromLTRBAndCorners(
          x,
          top,
          size.width,
          top + lane,
          topRight: round,
          bottomRight: round,
        ),
        owed,
      );
      canvas.drawRRect(
        RRect.fromLTRBR(x - 2, top - lane, x + 2, top + lane, const Radius.circular(2)),
        owed,
      );
    }

    var (last, high) = (-100.0, 0);
    for (final one in beads) {
      final x = (one * size.width).clamp(bead, size.width - bead);
      high = x - last < bead * 2 + 1 ? high + 1 : 0;
      if (high == 0) last = x;
      final y = top - bead - 5 - high * (bead * 2 + 2);
      if (y < bead) continue;
      canvas.drawCircle(Offset(last, y), bead, Paint()..color = own.hue);
    }

    for (final one in rings) {
      canvas.drawCircle(
        Offset((one * size.width).clamp(bead, size.width - bead), top - bead - 7),
        bead - 1,
        Paint()
          ..color = hues.amber.hue
          ..style = PaintingStyle.stroke
          ..strokeWidth = 2.5,
      );
    }

    if (on != null) {
      final x = until.clamp(2.0, size.width - 2);
      canvas.drawRRect(
        RRect.fromLTRBR(x - 2, 0, x + 2, size.height, const Radius.circular(2)),
        Paint()..color = hues.lime.hue,
      );
    }
  }
}
