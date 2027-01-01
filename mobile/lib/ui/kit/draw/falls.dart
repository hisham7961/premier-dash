/// From one total to the next: what each step takes away or adds, as rows, so that every name can be
/// read and the finger meets a row and not a sliver.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../figure.dart';
import '../rows.dart';
import 'drawing.dart';

/// What a step of the fall is.
enum FallKind {
  /// The sum of all there was before it.
  total,

  /// Taken away or added, by its sign.
  step,

  /// Taken away, and nobody knows for what.
  unknown,

  /// The sum the whole is about.
  net,
}

class Fall {
  const Fall(this.name, this.value, {this.kind = FallKind.step, this.about, this.onOpen, this.hue});

  /// The hue of its matter, the same as in every other drawing of it. Null where it has none: what is taken away is
  /// coral then, and what is added teal.
  final HueStep Function(Spectrum hues)? hue;

  final String name;

  /// With its sign: what is taken away is below nothing. Null where it is not known.
  final Decimal? value;
  final FallKind kind;

  /// Under the name while the row is chosen.
  final String? about;
  final VoidCallback? onOpen;
}

class Falls extends StatefulWidget {
  const Falls(this.falls, {super.key, required this.says, this.measure = const Measure()});

  final List<Fall> falls;
  final String says;
  final Measure measure;

  @override
  State<Falls> createState() => _FallsState();
}

class _FallsState extends State<Falls> {
  int? _chosen;

  /// Where the second half is drawn larger, and how much: its first row and the times. A half that is
  /// small beside the first is drawn on a scale of its own, and says so.
  (int, double)? _lens(List<(double, double)> ends) {
    final falls = widget.falls;
    final most = ends.map((one) => math.max(one.$1.abs(), one.$2.abs())).fold(0.0, math.max);
    if (most == 0) return null;
    for (var index = 1; index < falls.length - 2; index++) {
      if (falls[index].kind != FallKind.total) continue;
      final rest = ends.skip(index + 1);
      if (rest.any((one) => one.$1 < 0 || one.$2 < 0)) return null;
      final largest = rest.map((one) => math.max(one.$1, one.$2)).fold(0.0, math.max);
      final times = largest == 0 ? 1.0 : most / largest;
      if (times >= 1.6) return (index + 1, times);
    }

    return null;
  }

  /// Where each bar begins and ends.
  List<(double, double)> _ends() {
    var at = 0.0;

    return [
      for (final one in widget.falls)
        () {
          final value = one.value == null ? 0.0 : double.parse('${one.value}');
          if (one.kind == FallKind.total || one.kind == FallKind.net) {
            at = value;

            return (0.0, value);
          }
          final from = at;
          at += value;

          return (from, at);
        }(),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (falls, ends, measure) = (widget.falls, _ends(), widget.measure);
    final lens = _lens(ends);
    final all = [
      0.0,
      for (final (from, to) in ends) ...[from, to],
    ];
    final (most, least) = (all.reduce(math.max), all.reduce(math.min));
    final short = [for (final one in falls) one.value == null ? '—' : measure.brief(one.value!)];

    // The rows have the names and the figures already, so they are the table too.
    return Drawing(
      says: widget.says,
      hasTable: false,
      rows: falls.every((one) => one.value == null)
          ? const []
          : [
              for (final one in falls)
                (
                  one.name,
                  one.value == null ? strings('metric.unavailable') : measure.write(one.value),
                ),
            ],
      child: LayoutBuilder(
        builder: (context, room) {
          final scale = MediaQuery.textScalerOf(context).scale(1).clamp(1.0, 1.6);
          final name = math.min(room.maxWidth * 0.36, 112 * scale);
          final figure = math.min(room.maxWidth * 0.24, 62 * scale);
          // In large letters a name beside its bar breaks into four lines: it stands over the bar instead.
          final isOver = scale > 1.3;

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final (index, one) in falls.indexed) ...[
                if (lens case (final from, final times) when from == index)
                  _Lens(strings('kit.lens', {'times': times.toStringAsFixed(1)})),
                _FallRow(
                  one,
                  ends: ends[index],
                  span: lens != null && index >= lens.$1 ? (0, most / lens.$2) : (least, most),
                  short: short[index],
                  whole: one.value == null ? strings('metric.unavailable') : null,
                  measure: measure,
                  nameWidth: isOver ? null : name,
                  figureWidth: figure,
                  isChosen: index == _chosen,
                  onTap: () => setState(() => _chosen = _chosen == index ? null : index),
                ),
              ],
            ],
          );
        },
      ),
    );
  }
}

class _Lens extends StatelessWidget {
  const _Lens(this.words);

  final String words;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 6),
    child: Row(
      spacing: Space.two,
      children: [
        Text(
          words,
          style: context.type.bodySmall?.copyWith(
            fontSize: TypeStep.zero,
            color: context.shades.text2,
          ),
        ),
        Expanded(
          child: SizedBox(height: 1, child: CustomPaint(painter: _Dash(context))),
        ),
      ],
    ),
  );
}

class _Dash extends Painted {
  _Dash(super.context);

  @override
  List<Object?> get drawn => const [];

  @override
  void paint(Canvas canvas, Size size) =>
      dashes(canvas, Offset.zero, Offset(size.width, 0), shades.edge);
}

class _FallRow extends StatelessWidget {
  const _FallRow(
    this.fall, {
    required this.ends,
    required this.span,
    required this.short,
    required this.whole,
    required this.measure,
    required this.nameWidth,
    required this.figureWidth,
    required this.isChosen,
    required this.onTap,
  });

  final Fall fall;
  final (double, double) ends;
  final (double, double) span;
  final String short;
  final String? whole;
  final Measure measure;

  /// Null where the name stands over its bar.
  final double? nameWidth;
  final double figureWidth;
  final bool isChosen;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final isSum = fall.kind == FallKind.total || fall.kind == FallKind.net;
    final name = Text(
      fall.name,
      style: context.type.bodySmall?.copyWith(
        color: isSum ? shades.text : shades.text2,
        fontWeight: fall.kind == FallKind.net
            ? FontWeight.w700
            : isSum
            ? FontWeight.w500
            : FontWeight.w400,
      ),
    );

    return Semantics(
      button: true,
      label: '${fall.name}: ${whole ?? measure.write(fall.value)}',
      onTap: onTap,
      child: ExcludeSemantics(
        child: RowTouch(
          onTap: onTap,
          padding: EdgeInsets.zero,
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: 2),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (nameWidth == null)
                  Padding(
                    padding: const EdgeInsets.only(top: Space.one),
                    child: name,
                  ),
                ConstrainedBox(
                  constraints: const BoxConstraints(minHeight: 40),
                  child: Row(
                    spacing: 10,
                    children: [
                      if (nameWidth case final width?) SizedBox(width: width, child: name),
                      Expanded(
                        child: SizedBox(
                          height: 26,
                          child: CustomPaint(
                            painter: _FallBar(
                              context,
                              ends: ends,
                              span: span,
                              kind: fall.value == null ? FallKind.unknown : fall.kind,
                              hue: fall.hue?.call(context.hues),
                              isStart: Directionality.of(context) == TextDirection.rtl,
                            ),
                          ),
                        ),
                      ),
                      SizedBox(
                        width: figureWidth,
                        child: FittedBox(
                          fit: BoxFit.scaleDown,
                          alignment: AlignmentDirectional.centerEnd,
                          child: Text(
                            inOwnOrder(short),
                            textDirection: TextDirection.ltr,
                            style: context.type.labelLarge?.copyWith(
                              fontFeatures: tabular,
                              color: fall.value == null ? shades.text3 : shades.text,
                            ),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
                if (isChosen)
                  Padding(
                    padding: const EdgeInsets.only(bottom: Space.two),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        if (whole case final words?)
                          Text(words, style: context.type.bodySmall)
                        else
                          measure.digits(fall.value, size: FigureSize.head),
                        if (fall.about case final about?)
                          Text(about, style: context.type.bodySmall?.copyWith(color: shades.text2)),
                        if (fall.onOpen case final open?)
                          TextButton(
                            onPressed: open,
                            style: TextButton.styleFrom(padding: EdgeInsets.zero),
                            child: Text(Strings.of(context)('kit.open')),
                          ),
                      ],
                    ),
                  ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _FallBar extends Painted {
  _FallBar(
    super.context, {
    required this.ends,
    required this.span,
    required this.kind,
    required this.isStart,
    this.hue,
  });

  final HueStep? hue;

  final (double, double) ends;
  final (double, double) span;
  final FallKind kind;

  /// Nothing stands at the right, and amounts grow to the left.
  final bool isStart;

  @override
  List<Object?> get drawn => [ends, span, kind, isStart, hue];

  @override
  void paint(Canvas canvas, Size size) {
    final (least, most) = span;
    final whole = most - least;
    if (whole == 0) return;
    double x(double value) {
      final at = (value - least) / whole * size.width;

      return isStart ? size.width - at : at;
    }

    final (from, to) = (x(ends.$1), x(ends.$2));
    if (least < 0) {
      canvas.drawRect(Rect.fromLTWH(x(0), 0, 1, size.height), Paint()..color = shades.edge);
    }
    final left = math.min(from, to);
    final wide = math.max((from - to).abs(), ends.$1 == ends.$2 ? 0.0 : 3.0);
    if (wide == 0) {
      if (kind == FallKind.unknown) {
        // Nobody knows how much, so it is drawn as wide as a mark and no wider.
        notYet(
          canvas,
          RRect.fromLTRBR(
            math.max(0, from - 9),
            2,
            math.min(size.width, from + 9),
            24,
            const Radius.circular(7),
          ),
        );
      }

      return;
    }
    final area = RRect.fromLTRBR(
      left,
      0,
      left + wide,
      size.height,
      Radius.circular(math.min(7, wide / 2)),
    );
    switch (kind) {
      case FallKind.unknown:
        notYet(canvas, area);
      case FallKind.net:
        lying(canvas, area, hue ?? hues.lime, isStart: isStart);
      case FallKind.total:
        lying(canvas, area, hue ?? own, isStart: isStart);
      case FallKind.step:
        lying(canvas, area, hue ?? (ends.$2 < ends.$1 ? hues.coral : hues.teal), isStart: isStart);
    }
  }
}
