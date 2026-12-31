/// The time from the moment it is gone to the moment work goes on, with each step planted on it at the minute it is to be
/// done by. The time is whole where a trial showed that the plan works, and hatched as long as nobody tried it. A step that
/// would come after work goes on again is coral. A step without a time stands only in the list under it.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import 'back_in_time.dart';
import 'keep_parts.dart';

typedef _Flag = ({int at, double place, int row, bool isLate});

class FirstHours extends StatelessWidget {
  const FirstHours(this.steps, {super.key, required this.back, required this.isTried});

  final List<Json> steps;
  final int? back;
  final bool isTried;

  static const _disc = 26.0;
  static const _way = 22.0;

  static int? _minutes(Json step) =>
      step['within_minutes'] == null || idOf(step['within_minutes']) <= 0
      ? null
      : idOf(step['within_minutes']);

  static bool isFor(List<Json> steps, int? back) =>
      (back ?? 0) > 0 || steps.any((one) => _minutes(one) != null);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final planted = [
      for (final (at, one) in steps.indexed)
        if (_minutes(one) case final minutes?) (at: at, minutes: minutes),
    ]..sort((one, other) => one.minutes.compareTo(other.minutes));
    final told = [for (final one in planted) one.minutes, if ((back ?? 0) > 0) back!];
    final (least, most) = (told.reduce(math.min) / 3, told.reduce(math.max));
    double placeOf(int minutes) => math.log(minutes / least) / math.log(most / least);

    return ExcludeSemantics(
      child: LayoutBuilder(
        builder: (context, room) {
          final scale = MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.4);
          final disc = scale.scale(_disc);
          final ends = <double>[];
          final flags = <_Flag>[
            for (final one in planted)
              () {
                final x = placeOf(one.minutes) * (room.maxWidth - disc / 2);
                var row = ends.indexWhere((end) => x - end >= disc + 4);
                if (row == -1) {
                  row = ends.length;
                  ends.add(x);
                } else {
                  ends[row] = x;
                }

                return (
                  at: one.at,
                  place: x / room.maxWidth,
                  row: row,
                  isLate: back != null && one.minutes > back!,
                );
              }(),
          ];
          final over = ends.length * (disc + 4) + (ends.isEmpty ? 0 : 8);

          return CustomPaint(
            painter: _Hours(
              context,
              flags,
              disc: disc,
              over: over,
              end: (back ?? 0) > 0 ? placeOf(back!) : 1,
              look: back == null
                  ? null
                  : isTried
                  ? true
                  : false,
              names: (
                keepSay(strings, 'gone'),
                back == null ? null : keepSay(strings, 'back'),
                [
                  for (final (key, minutes) in ringsOfTime)
                    if (minutes > least * 1.4 && minutes < most * 0.98)
                      (keepSay(strings, 'rings.$key'), placeOf(minutes)),
                ],
              ),
            ),
            size: Size(room.maxWidth, over + _way + 6 + scale.scale(TypeStep.zero) * 1.3),
          );
        },
      ),
    );
  }
}

class _Hours extends Painted {
  _Hours(
    super.context,
    this.flags, {
    required this.disc,
    required this.over,
    required this.end,
    required this.look,
    required this.names,
  });

  final List<_Flag> flags;
  final double disc;
  final double over;
  final double end;

  /// Whole, hatched, or an outline where no time was agreed.
  final bool? look;
  final (String, String?, List<(String, double)>) names;

  @override
  List<Object?> get drawn => [...flags, disc, end, look, names.$1, names.$2, ...names.$3];

  @override
  void paint(Canvas canvas, Size size) {
    const high = FirstHours._way;
    RRect lane(double to, [double less = 0]) => RRect.fromLTRBR(
      less,
      over + less,
      to * size.width - less,
      over + high - less,
      const Radius.circular(Corner.small),
    );
    final teal = hues.teal.hue;
    canvas.drawRRect(lane(1), Paint()..color = shades.up);
    switch (look) {
      case true:
        canvas.drawRRect(lane(end), Paint()..color = teal);
      case false:
        canvas.drawRRect(lane(end), Paint()..color = teal.withValues(alpha: 0.22));
        hatch(canvas, lane(end), color: teal);
      case null:
        canvas.drawRRect(
          lane(end, 0.75),
          Paint()
            ..color = teal
            ..style = PaintingStyle.stroke
            ..strokeWidth = 1.5,
        );
    }
    for (final (_, place) in names.$3) {
      canvas.drawLine(
        Offset(place * size.width, over),
        Offset(place * size.width, over + high),
        Paint()
          ..color = shades.tile
          ..strokeWidth = 2,
      );
    }
    // The stems first, so that no stem lies over a number.
    for (final flag in flags) {
      final x = flag.place * size.width;
      canvas.drawLine(
        Offset(x, _middleOf(flag)),
        Offset(x, over + high),
        Paint()
          ..color = shades.text
          ..strokeWidth = 2,
      );
    }
    for (final flag in flags) {
      final hue = flag.isLate ? hues.coral : hues.teal;
      final at = Offset(flag.place * size.width, _middleOf(flag));
      canvas.drawCircle(at, disc / 2, Paint()..color = hue.hue);
      words(canvas, '${flag.at + 1}', at - Offset(0, line / 2), color: hue.on, isStrong: true);
    }
    final foot = over + high + 5;
    var free = words(canvas, names.$1, Offset(0, foot), align: TextAlign.left) + 10;
    final last = names.$2 != null && end > 0.9 ? size.width - 56 : size.width;
    for (final (name, place) in names.$3) {
      final x = place * size.width;
      if (x - 22 < free || x + 22 > last) continue;
      free = x + words(canvas, name, Offset(x, foot)) / 2 + 10;
    }
    if (names.$2 case final back? when end > 0.9) {
      words(canvas, back, Offset(size.width, foot), align: TextAlign.right);
    }
  }

  double _middleOf(_Flag flag) => over - 8 - disc / 2 - flag.row * (disc + 4);
}
