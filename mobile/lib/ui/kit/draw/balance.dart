/// The columns of the days — what came in and what went out on each — with the running balance stepped over them,
/// because nothing is known between two days. Nothing flows and no band is as thick as what it carries. What has not happened is dashed, and how far it may miss is hatched.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../theme/app_theme.dart';
import '../figure.dart';
import 'drawing.dart';

/// One day of the drawing: the balance at its end, and with it what moved and how far it may miss.
class Day extends Plot {
  const Day(
    super.label,
    super.value, {
    super.whole,
    super.isNotYet,
    super.isPartial,
    super.isEstimate,
    super.isMarked,
    this.came,
    this.went,
    this.low,
    this.high,
  });

  /// Both as they are, without a sign.
  final Decimal? came;
  final Decimal? went;
  final Decimal? low;
  final Decimal? high;
}

class Balance extends StatefulWidget {
  const Balance(
    this.days, {
    super.key,
    required this.says,
    this.measure = const Measure(),
    this.names,
    this.guide,
    this.high = 150,
    this.hasReadout = true,
    this.opensOn,
    this.waitsForFinger = false,
    this.atRest,
  });

  /// What is drawn moves by itself from day to day and is no balance: its last day is not its answer. Until a finger is
  /// on it, its highest day is read.
  final bool waitsForFinger;

  /// Stands in the place of the readout until a finger is on it, where it waits for one: what is to be known of the drawing.
  final Widget? atRest;

  /// The day that is read before a finger is on the drawing. The last one, unless what leads the page says it already.
  final int? opensOn;

  final List<Day> days;
  final String says;
  final Measure measure;

  /// What came in and what went out are called. Null where only the balance is drawn.
  final (String, String)? names;

  /// A line the balance is held against: the least that has to be there.
  final (String, Decimal)? guide;
  final double high;
  final bool hasReadout;

  @override
  State<Balance> createState() => _BalanceState();
}

class _BalanceState extends State<Balance> {
  int? _own;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final days = widget.days;
    final measure = widget.measure;
    final last = days.lastIndexWhere((one) => one.value != null);
    final chosen = (_own ?? widget.opensOn ?? (widget.waitsForFinger ? -1 : last)).clamp(
      -1,
      days.length - 1,
    );
    final day = chosen < 0 ? null : days[chosen];
    final names = widget.names;
    final moves = names != null && days.any((one) => one.came != null || one.went != null);

    String row(Day one) => [
      one.value == null ? strings('metric.unavailable') : measure.write(one.value),
      if (moves) ...[
        '${names.$1} ${measure.write(one.came)}',
        '${names.$2} ${measure.write(one.went)}',
      ],
    ].join('\n');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Drawing(
          says: widget.says,
          rows: last < 0 ? const [] : [for (final one in days) (one.said(strings), row(one))],
          readout: !widget.hasReadout
              ? null
              : day == null
              ? widget.atRest ?? Readout.atRest(context, days, measure)
              : Readout(
                  day.said(strings),
                  day.value == null
                      ? Text(strings('metric.unavailable'), style: context.type.bodyMedium)
                      : measure.digits(day.value, size: FigureSize.head),
                ),
          child: days.isEmpty
              ? const SizedBox.shrink()
              : Finger(
                  count: days.length,
                  chosen: chosen < 0 ? null : chosen,
                  onChoose: (index) => setState(() => _own = index),
                  child: Builder(
                    builder: (context) {
                      final painter = _Balance(
                        context,
                        days: days,
                        chosen: chosen,
                        guide: widget.guide,
                        measure: measure,
                        moves: moves,
                        names: names,
                        above: widget.high,
                      );

                      return SizedBox(
                        height: widget.high + (moves ? _Balance.below : 0) + painter.line + 8,
                        width: double.infinity,
                        child: CustomPaint(painter: painter),
                      );
                    },
                  ),
                ),
        ),
        if (moves)
          DrawingKey([
            (
              day?.came == null ? names.$1 : '${names.$1} ${measure.write(day!.came)}',
              context.shades.inflow,
            ),
            (
              day?.went == null ? names.$2 : '${names.$2} ${measure.write(day!.went)}',
              context.shades.outflow,
            ),
          ]),
      ],
    );
  }
}

class _Balance extends Painted {
  _Balance(
    super.context, {
    required this.days,
    required this.chosen,
    required this.guide,
    required this.measure,
    required this.moves,
    required this.names,
    required this.above,
  });

  static const double below = 64;

  final List<Day> days;
  final int chosen;
  final (String, Decimal)? guide;
  final Measure measure;
  final bool moves;
  final (String, String)? names;
  final double above;

  @override
  List<Object?> get drawn => [...days, chosen, guide];

  @override
  List<(Rect, String)> heard(Size size) {
    final slot = size.width / days.length;

    return [
      for (final (index, one) in days.indexed)
        (
          Rect.fromLTWH(index * slot, 0, slot, size.height),
          [
            '${one.whole}: ${measure.write(one.value)}',
            if (moves) '${names!.$1} ${measure.write(one.came)}',
            if (moves) '${names!.$2} ${measure.write(one.went)}',
          ].join(', '),
        ),
    ];
  }

  static double? _at(Decimal? value) => value == null ? null : double.parse('$value');

  @override
  void paint(Canvas canvas, Size size) {
    final slot = size.width / days.length;
    final floor = guide == null ? null : _at(guide!.$2);
    final all = [
      0.0,
      ?floor,
      for (final one in days) ...[?one.at, ?_at(one.low), ?_at(one.high)],
    ];
    final (top, foot) = (all.reduce(math.max), all.reduce(math.min));
    final span = top == foot ? 1.0 : top - foot;
    final head = line + 4;
    double y(double value) => head + (top - value) / span * (above - head - 2);

    // The most there was, written on its line, so that the height of the rest can be read.
    canvas.drawRect(Rect.fromLTWH(0, y(top), size.width, 1), Paint()..color = shades.line);
    if (top > 0) {
      words(
        canvas,
        measure.brief(Decimal.tryParse(top.toStringAsFixed(3))!),
        Offset(0, y(top) - line - 2),
        align: TextAlign.left,
      );
    }
    canvas.drawRect(
      Rect.fromLTWH(0, y(0), size.width, 1),
      Paint()..color = foot < 0 ? shades.edge : shades.line,
    );

    // Where nothing is left, by its name, and the least it comes to: without them a field of hatching has no height.
    if (foot < 0) {
      if (y(0) - y(top) > line * 1.4) {
        words(canvas, '0', Offset(0, y(0) - line - 2), align: TextAlign.left);
      }
      canvas.drawRect(Rect.fromLTWH(0, y(foot), size.width, 1), Paint()..color = shades.line);
    }

    _depth(canvas, slot, y);
    _missing(canvas, slot, y);
    _stepped(canvas, slot, y);

    if (foot < 0 && y(foot) - y(0) > line * 2) {
      words(
        canvas,
        measure.brief(Decimal.tryParse(foot.toStringAsFixed(3))!),
        Offset(0, y(foot) - line - 3),
        align: TextAlign.left,
        hasPlate: true,
        color: shades.text,
      );
    }
    if (floor != null) {
      dashes(canvas, Offset(0, y(floor)), Offset(size.width, y(floor)), shades.watch);
      words(
        canvas,
        '${guide!.$1} ${measure.brief(guide!.$2)}',
        Offset(size.width - 4, y(floor) - line - 4),
        align: TextAlign.right,
        hasPlate: true,
        color: shades.watch,
      );
    }
    if (moves) _moves(canvas, size, slot);
    for (final (index, one) in days.indexed) {
      if (!one.isMarked || one.at == null) continue;
      final at = Offset((index + 0.5) * slot, y(one.at!));
      canvas
        ..drawCircle(at, 5, Paint()..color = shades.tile)
        ..drawCircle(
          at,
          4,
          Paint()
            ..color = shades.watch
            ..style = PaintingStyle.stroke
            ..strokeWidth = 2,
        );
    }
    if (chosen >= 0) {
      final x = (chosen + 0.5) * slot;
      final foot = above + (moves ? below : 0);
      canvas.drawRect(Rect.fromLTWH(x - 0.5, head, 1, foot - head), Paint()..color = shades.edge);
      if (days[chosen].at case final value?) {
        canvas
          ..drawCircle(Offset(x, y(value)), 6, Paint()..color = shades.tile)
          ..drawCircle(Offset(x, y(value)), 4.5, Paint()..color = shades.bone);
      }
    }
    _names(canvas, size, slot);
  }

  /// What lies between the balance and nought: full where there is money, in the colour of what is short under it, and
  /// hatched where it has not happened or was worked out.
  void _depth(Canvas canvas, double slot, double Function(double) y) {
    for (final isShort in const [false, true]) {
      for (final isSupposed in const [false, true]) {
        final path = Path();
        for (final (index, one) in days.indexed) {
          final value = one.at;
          if (value == null || value == 0 || (value < 0) != isShort) continue;
          if ((one.isNotYet || one.isEstimate) != isSupposed) continue;
          path.addRect(
            Rect.fromLTRB(
              index * slot,
              math.min(y(0), y(value)),
              (index + 1) * slot + 0.4,
              math.max(y(0), y(value)),
            ),
          );
        }
        final box = path.getBounds();
        if (box.isEmpty) continue;
        final hue = isShort ? hues.coral : own;
        canvas
          ..save()
          ..clipPath(path);
        if (isSupposed) {
          canvas.drawRect(box, Paint()..color = hue.hue.withValues(alpha: 0.16));
          final ink = Paint()
            ..color = hue.hue.withValues(alpha: 0.5)
            ..strokeWidth = 1.6;
          for (var x = box.left - box.height; x < box.right; x += 7) {
            canvas.drawLine(Offset(x, box.bottom), Offset(x + box.height, box.top), ink);
          }
        } else {
          final (near, far) = (hue.hue.withValues(alpha: 0.1), hue.hue.withValues(alpha: 0.6));
          canvas.drawRect(
            box,
            Paint()
              ..shader = LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                colors: isShort ? [near, far] : [far, near],
              ).createShader(box),
          );
        }
        canvas.restore();
      }
    }
  }

  /// How far a forecast may miss.
  void _missing(Canvas canvas, double slot, double Function(double) y) {
    final path = Path();
    var from = -1;
    for (final (index, one) in days.indexed) {
      final (low, high) = (_at(one.low), _at(one.high));
      if (low == null || high == null || low == high) continue;
      if (from < 0) from = index;
      path.addRect(Rect.fromLTRB(index * slot, y(high), (index + 1) * slot, y(low)));
    }
    if (from < 0) return;
    final box = path.getBounds();
    canvas
      ..save()
      ..clipPath(path);
    final ink = Paint()
      ..color = own.hue.withValues(alpha: 0.55)
      ..strokeWidth = 1.6;
    for (var x = box.left - box.height; x < box.right; x += 7) {
      canvas.drawLine(Offset(x, box.bottom), Offset(x + box.height, box.top), ink);
    }
    canvas.restore();
  }

  void _stepped(Canvas canvas, double slot, double Function(double) y) {
    final (solid, dashed) = (
      Paint()
        ..color = own.ink
        ..strokeWidth = 2.6
        ..strokeCap = StrokeCap.round,
      own.ink,
    );
    double? before;
    for (final (index, one) in days.indexed) {
      final value = one.at;
      if (value == null) {
        before = null;
        continue;
      }
      final (left, right, high) = (index * slot, (index + 1) * slot, y(value));
      if (one.isHatched) {
        if (before != null) {
          dashes(canvas, Offset(left, before), Offset(left, high), dashed, wide: 2.6);
        }
        dashes(canvas, Offset(left, high), Offset(right, high), dashed, wide: 2.6);
      } else {
        if (before != null) canvas.drawLine(Offset(left, before), Offset(left, high), solid);
        canvas.drawLine(Offset(left, high), Offset(right, high), solid);
      }
      before = high;
    }
  }

  void _moves(Canvas canvas, Size size, double slot) {
    final most = [
      1.0,
      for (final one in days) ...[?_at(one.came), ?_at(one.went)],
    ].reduce(math.max);
    final middle = above + 8 + (below - 8) / 2;
    final reach = (below - 12) / 2;
    final wide = math.max(1.0, slot - math.min(4.0, slot * 0.25));
    canvas.drawRect(Rect.fromLTWH(0, middle - 0.5, size.width, 1), Paint()..color = shades.line);
    for (final (index, one) in days.indexed) {
      final left = index * slot + (slot - wide) / 2;
      for (final (value, isIn) in [(_at(one.came), true), (_at(one.went), false)]) {
        if (value == null || value == 0) continue;
        final high = math.max(2.0, value.abs() / most * reach);
        final area = RRect.fromRectAndRadius(
          isIn
              ? Rect.fromLTRB(left, middle - 1 - high, left + wide, middle - 1)
              : Rect.fromLTRB(left, middle + 1, left + wide, middle + 1 + high),
          Radius.circular(math.min(3, wide / 3)),
        );
        final ink = isIn ? shades.inflow : shades.outflow;
        one.isHatched
            ? notYet(canvas, area, color: ink)
            : column(canvas, area, hue: hueOf(ink), isDown: !isIn, hasBead: false);
      }
    }
  }

  void _names(Canvas canvas, Size size, double slot) {
    final top = size.height - line;
    final count = math.max(2, (size.width / (widthOf(days.first.label) + 40)).floor());
    final step = math.max(1, (days.length / count).ceil());
    for (var index = 0; index < days.length; index += step) {
      final name = days[index].label;
      final half = widthOf(name) / 2;
      final double at = ((index + 0.5) * slot).clamp(half, math.max(half, size.width - half));
      if (index + step >= days.length && at + half > size.width) continue;
      words(canvas, name, Offset(at, top));
    }
  }
}
