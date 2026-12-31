/// The periods of a budget as columns: whole is what happened or was said, hatched what is only seen to come, and a stroke
/// across each is what it is held against. The finger puts a period and both of its amounts over the drawing.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;

/// One of its periods. [against] is null where nothing is held against it.
typedef PeriodOf = ({Plot plot, Decimal? against});

class YearAgainst extends StatefulWidget {
  const YearAgainst(
    this.periods, {
    super.key,
    required this.says,
    required this.name,
    required this.against,
    required this.measure,
    this.opensOn,
  });

  final List<PeriodOf> periods;
  final String says;

  /// What a column is, and what the stroke across it is.
  final String Function(Plot one) name;
  final String against;
  final Measure measure;
  final int? opensOn;

  @override
  State<YearAgainst> createState() => _YearAgainstState();
}

class _YearAgainstState extends State<YearAgainst> {
  late int _at = (widget.opensOn ?? 0).clamp(0, widget.periods.length - 1);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final measure = widget.measure;
    final (:plot, :against) = widget.periods[_at.clamp(0, widget.periods.length - 1)];
    final unknown = strings('metric.unavailable');

    return Drawing(
      says: widget.says,
      rows: [
        for (final one in widget.periods)
          (
            one.plot.said(strings),
            [
              one.plot.value == null ? unknown : measure.write(one.plot.value),
              if (one.against != null) '${widget.against}: ${measure.write(one.against)}',
            ].join('\n'),
          ),
      ],
      readout: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            [plot.whole, widget.name(plot)].join(' · '),
            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
          ),
          if (plot.value == null)
            Text(unknown, style: context.type.titleMedium)
          else
            measure.digits(plot.value, size: FigureSize.head),
          if (against != null)
            Text(
              '${widget.against}: ${isolated(measure.write(against))}',
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
        ],
      ),
      child: Padding(
        padding: const EdgeInsets.only(top: Space.two),
        child: Finger(
          count: widget.periods.length,
          chosen: _at,
          onChoose: (at) => setState(() => _at = at),
          child: Builder(
            builder: (context) {
              final painter = _Periods(context, widget.periods, _at);

              return SizedBox(
                height: 112 + painter.line + 8,
                width: double.infinity,
                child: CustomPaint(painter: painter),
              );
            },
          ),
        ),
      ),
    );
  }
}

class _Periods extends Painted {
  _Periods(super.context, this.periods, this.chosen);

  final List<PeriodOf> periods;
  final int chosen;

  @override
  List<Object?> get drawn => [...periods, chosen];

  @override
  void paint(Canvas canvas, Size size) {
    final high = size.height - line - 8;
    final heights = [
      for (final one in periods) ...[one.plot.at ?? 0.0, _of(one.against)],
    ];
    final (top, foot) = (
      math.max(0.0, heights.reduce(math.max)),
      math.min(0.0, heights.reduce(math.min)),
    );
    final span = top == foot ? 1.0 : top - foot;
    double y(double value) => 3 + (top - value) / span * (high - 5);
    final slot = size.width / periods.length;
    final gap = math.min(6.0, slot * 0.18);

    canvas.drawRect(Rect.fromLTWH(0, y(0) - 0.5, size.width, 1), Paint()..color = shades.line);
    for (final (at, one) in periods.indexed) {
      final (left, right) = (at * slot + gap / 2, (at + 1) * slot - gap / 2);
      final value = one.plot.at;
      if (value != null && value != 0) {
        final isUp = value > 0;
        final area = RRect.fromRectAndRadius(
          isUp
              ? Rect.fromLTRB(left, math.min(y(value), y(0) - 3), right, y(0))
              : Rect.fromLTRB(left, y(0), right, math.max(y(value), y(0) + 3)),
          Radius.circular(math.min((right - left) / 3, Corner.small)),
        );
        if (one.plot.isHatched) {
          notYet(canvas, area, color: at == chosen ? shades.text : own.hue);
        } else if (at == chosen) {
          bone(canvas, area);
        } else {
          column(canvas, area, isDown: !isUp);
        }
      }
      if (one.against != null) {
        canvas.drawLine(
          Offset(left - gap / 2 + 1, y(_of(one.against))),
          Offset(right + gap / 2 - 1, y(_of(one.against))),
          Paint()
            ..color = shades.text
            ..strokeWidth = 2,
        );
      }
    }
    _names(canvas, size, slot, high + 8);
  }

  static double _of(Decimal? value) => value == null ? 0 : double.parse('$value');

  /// The one that is chosen, and of the others as many as have room.
  void _names(Canvas canvas, Size size, double slot, double top) {
    double middle(int at) {
      final half = widthOf(periods[at].plot.label) / 2 + 3;

      return ((at + 0.5) * slot).clamp(half, math.max(half, size.width - half));
    }

    final half = widthOf(periods[chosen].plot.label) / 2 + 10;
    var free = double.negativeInfinity;
    for (final (at, one) in periods.indexed) {
      final (x, own) = (middle(at), widthOf(one.plot.label) / 2 + 4);
      if (at == chosen || x - own < free || (x - middle(chosen)).abs() < half + own) continue;
      free = x + own + 8;
      words(canvas, one.plot.label, Offset(x, top));
    }
    words(
      canvas,
      periods[chosen].plot.label,
      Offset(middle(chosen), top),
      color: shades.text,
      isStrong: true,
    );
  }
}
