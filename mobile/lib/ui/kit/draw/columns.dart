/// Columns along time: one amount for each day, week or month, followed by the finger.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../theme/app_theme.dart';
import '../figure.dart';
import 'drawing.dart';

class Columns extends StatefulWidget {
  const Columns(
    this.plots, {
    super.key,
    required this.says,
    this.measure = const Measure(),
    this.chosen,
    this.onChoose,
    this.guide,
    this.high = 148,
    this.hasReadout = true,
    this.hasTable = true,
    this.goodIsUp,
    this.waitsForFinger = false,
    this.atRest,
    this.isTable,
    this.runsUpToNow = false,
  });

  final List<Plot> plots;

  /// The last place is the one that runs now, and stands out until another is chosen.
  final bool runsUpToNow;

  /// What is drawn, for whoever hears the page.
  final String says;
  final Measure measure;

  /// The one the page has chosen. Null leaves the choice to the drawing, which begins at the last one
  /// that is known; where that is nought, the highest is read and none is chosen.
  final int? chosen;
  final ValueChanged<int>? onChoose;

  /// A line across: a plan, an average. Its name stands at its end.
  final (String, Decimal)? guide;
  final double high;

  /// False where the page itself writes the figure of the chosen one.
  final bool hasReadout;
  final bool hasTable;

  /// Colours what is below nothing: true where that is worse, false where it is better.
  final bool? goodIsUp;

  /// Nothing is chosen until the finger chooses: the page shows the whole until then.
  final bool waitsForFinger;

  /// Stands in the place of the readout until the finger chooses: the name of what is drawn.
  final Widget? atRest;

  /// Whether it stands as a table, where the page has the button for it. Null leaves both to the drawing.
  final bool? isTable;

  @override
  State<Columns> createState() => _ColumnsState();
}

class _ColumnsState extends State<Columns> {
  int? _own;

  int? get _chosen {
    final chosen = widget.waitsForFinger
        ? widget.chosen ?? (widget.onChoose == null ? _own : null)
        : widget.chosen ?? _own ?? _lastKnown(widget.plots);

    return chosen == null || chosen >= widget.plots.length ? null : chosen;
  }

  static int? _lastKnown(List<Plot> plots) {
    final at = plots.lastIndexWhere((one) => one.value != null && !one.isNotYet);

    // A day of nought that has only begun is not what the course has to say.
    return at < 0 || plots[at].at == 0 ? null : at;
  }

  void _choose(int index) {
    setState(() => _own = index);
    widget.onChoose?.call(index);
  }

  @override
  Widget build(BuildContext context) {
    final plots = widget.plots;
    final chosen = _chosen;
    final measure = widget.measure;

    return Drawing(
      says: widget.says,
      hasTable: widget.hasTable,
      isTable: widget.isTable,
      rows: plots.every((one) => one.value == null)
          ? const []
          : [
              for (final one in plots)
                (
                  one.said(Strings.of(context)),
                  one.value == null
                      ? Strings.of(context)('metric.unavailable')
                      : measure.write(one.value),
                ),
            ],
      readout: !widget.hasReadout
          ? widget.atRest
          : chosen == null
          ? widget.atRest ??
                (widget.waitsForFinger ? null : Readout.atRest(context, plots, measure))
          : Readout(
              plots[chosen].said(Strings.of(context)),
              plots[chosen].value == null
                  ? Text(
                      Strings.of(context)('metric.unavailable'),
                      style: context.type.bodyMedium?.copyWith(color: context.shades.text3),
                    )
                  : measure.digits(plots[chosen].value, size: FigureSize.head),
            ),
      child: plots.isEmpty
          ? const SizedBox.shrink()
          : Finger(
              count: plots.length,
              chosen: chosen,
              onChoose: _choose,
              child: Builder(
                builder: (context) {
                  final painter = _Columns(
                    context,
                    plots: plots,
                    chosen: chosen,
                    guide: widget.guide,
                    measure: measure,
                    goodIsUp: widget.goodIsUp,
                    now: widget.runsUpToNow && (plots.last.at ?? 0) > 0 ? plots.length - 1 : null,
                  );

                  return SizedBox(
                    height: widget.high + painter.line + 8,
                    width: double.infinity,
                    child: CustomPaint(painter: painter),
                  );
                },
              ),
            ),
    );
  }
}

class _Columns extends Painted {
  _Columns(
    super.context, {
    required this.plots,
    required this.chosen,
    required this.guide,
    required this.measure,
    required this.goodIsUp,
    required this.now,
  });

  final List<Plot> plots;
  final int? chosen;

  /// The place that stands now: the last one, where the course runs up to today.
  final int? now;
  final (String, Decimal)? guide;
  final Measure measure;
  final bool? goodIsUp;

  @override
  List<Object?> get drawn => [...plots, chosen, guide, now];

  /// The place whose figure stands over it.
  int? get _told => switch (chosen ?? now) {
    final at? when plots[at].value != null && (plots[at].at ?? 0) > 0 => at,
    _ => null,
  };

  @override
  List<(Rect, String)> heard(Size size) {
    final slot = size.width / plots.length;

    return [
      for (final (index, one) in plots.indexed)
        (
          Rect.fromLTWH(index * slot, 0, slot, size.height),
          '${one.whole}: ${measure.write(one.value)}',
        ),
    ];
  }

  @override
  void paint(Canvas canvas, Size size) {
    final high = size.height - line - 8;
    final line_ = guide == null ? null : double.parse('${guide!.$2}');
    final values = [for (final one in plots) one.at ?? 0, ?line_];
    final (top, foot) = (
      math.max(0.0, values.reduce(math.max)),
      math.min(0.0, values.reduce(math.min)),
    );
    final span = top == foot ? 1.0 : top - foot;
    // Room for the figure over the highest of all, for it may have to stand over that one too.
    final head = _told == null ? 1.0 : line + 24;
    double y(double value) => head + (top - value) / span * (high - head - 1);
    final slot = size.width / plots.length;
    final gap = plots.length > 45 ? 1.0 : math.min(6.0, slot * 0.18);
    final wide = math.max(1.0, slot - gap);

    canvas.drawRect(Rect.fromLTWH(0, y(0) - 0.5, size.width, 1), Paint()..color = shades.line);
    for (final (index, one) in plots.indexed) {
      final value = one.at;
      if (value == null || value == 0) continue;
      final (left, isUp) = (index * slot + gap / 2, value > 0);
      final box = isUp
          ? Rect.fromLTRB(left, math.min(y(value), y(0) - 3), left + wide, y(0))
          : Rect.fromLTRB(left, y(0), left + wide, math.max(y(value), y(0) + 3));
      final round = Radius.circular(math.min(math.min(wide / 2, 14), box.height));
      final square = Radius.circular(math.min(wide / 4, 5));
      final area = isUp
          ? RRect.fromRectAndCorners(
              box,
              topLeft: round,
              topRight: round,
              bottomLeft: square,
              bottomRight: square,
            )
          : RRect.fromRectAndCorners(
              box,
              bottomLeft: round,
              bottomRight: round,
              topLeft: square,
              topRight: square,
            );
      final stands = index == chosen || chosen == null && index == now;
      if (one.isHatched && !(stands && one.isPartial)) {
        notYet(canvas, area, color: index == chosen ? shades.accentInk : own.hue);
      } else if (stands) {
        bone(canvas, area);
      } else {
        column(
          canvas,
          area,
          isDown: !isUp,
          strength: chosen == null ? 1 : 0.92,
          hue: isUp || goodIsUp == null
              ? null
              : goodIsUp!
              ? hues.coral
              : hues.teal,
        );
      }
    }
    if (line_ != null) {
      dashes(canvas, Offset(0, y(line_)), Offset(size.width, y(line_)), shades.text3);
      final name = '${guide!.$1} ${measure.brief(guide!.$2)}';
      final isAtTop = y(line_) < line + 4;
      words(
        canvas,
        name,
        Offset(size.width - 4, isAtTop ? y(line_) + 4 : y(line_) - line - 4),
        align: TextAlign.right,
        hasPlate: true,
      );
    }
    if (_told case final at?) {
      final words = measure.brief(plots[at].value!);
      final (point, plate) = (Offset((at + 0.5) * slot, y(plots[at].at!) - 9), bubbleWidth(words));
      // It hangs over its neighbours as well, and covers none of them: it stands clear of the highest it spans.
      final left = (point.dx - plate / 2).clamp(0.0, math.max(0.0, size.width - plate)).toDouble();
      var clear = point.dy;
      for (final (index, one) in plots.indexed) {
        final (from, to) = (index * slot + gap / 2, index * slot + gap / 2 + wide);
        if (to < left - 2 || from > left + plate + 2 || (one.at ?? 0) <= 0) continue;
        clear = math.min(clear, y(one.at!) - 9);
      }
      bubble(canvas, words, point, widest: size.width, clear: clear);
    }
    _names(canvas, size, slot, high);
  }

  /// As many names as there is room for, and always the one that is chosen.
  void _names(Canvas canvas, Size size, double slot, double high) {
    final widest = plots.map((one) => widthOf(one.label)).reduce(math.max) + 11;
    final step = math.max(1, (widest / slot).ceil());
    final top = high + 8;
    double middle(int index, double width) =>
        ((index + 0.5) * slot).clamp(width / 2, math.max(width / 2, size.width - width / 2));

    final own = chosen ?? now;
    final (from, to) = own == null
        ? (-1.0, -1.0)
        : () {
            final width = widthOf(plots[own].label) + 8;
            final at = middle(own, width);

            return (at - width / 2, at + width / 2);
          }();
    // The last name is pushed in from the edge, and may reach the one before it.
    var free = double.infinity;
    for (var index = plots.length - 1; index >= 0; index -= step) {
      if (index == own) continue;
      final width = widthOf(plots[index].label) + 4;
      final at = middle(index, width);
      if (at + width / 2 > free || at + width / 2 > from && at - width / 2 < to) continue;
      free = at - width / 2 - 4;
      words(canvas, plots[index].label, Offset(at, top));
    }
    if (own != null) {
      final width = widthOf(plots[own].label) + 8;
      words(
        canvas,
        plots[own].label,
        Offset(middle(own, width), top),
        color: shades.text,
        isStrong: true,
      );
    }
  }
}

/// The same amounts without words, small beside the figure they lead to.
class Spark extends StatelessWidget {
  const Spark(this.values, {super.key, this.width = 72, this.height = 28, this.says = ''});

  final List<double?> values;
  final double width;
  final double height;
  final String says;

  @override
  Widget build(BuildContext context) => Semantics(
    label: says.isEmpty ? null : says,
    child: SizedBox(
      width: width,
      height: height,
      child: CustomPaint(painter: _Spark(context, values)),
    ),
  );
}

class _Spark extends Painted {
  _Spark(super.context, this.values);

  final List<double?> values;

  @override
  List<Object?> get drawn => values;

  @override
  void paint(Canvas canvas, Size size) {
    final known = values.nonNulls;
    if (known.length < 2) return;
    final (top, foot) = (known.reduce(math.max), known.reduce(math.min));
    final span = top == foot ? 1.0 : top - foot;
    final slot = size.width / (values.length - 1);
    double y(double value) => 3 + (top - value) / span * (size.height - 6);
    final path = Path();
    var isOn = false;
    for (final (index, value) in values.indexed) {
      if (value == null) {
        isOn = false;
        continue;
      }
      isOn ? path.lineTo(index * slot, y(value)) : path.moveTo(index * slot, y(value));
      isOn = true;
    }
    canvas.drawPath(
      path,
      Paint()
        ..shader = own
            .run(Alignment.centerRight, Alignment.centerLeft)
            .createShader(Offset.zero & size)
        ..style = PaintingStyle.stroke
        ..strokeWidth = 2.4
        ..strokeJoin = StrokeJoin.round
        ..strokeCap = StrokeCap.round,
    );
    if (values.last case final last?) {
      canvas.drawCircle(Offset(size.width - 2, y(last)), 3.4, Paint()..color = shades.text);
    }
  }
}
