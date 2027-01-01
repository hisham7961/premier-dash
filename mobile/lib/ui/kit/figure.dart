/// One part that writes a figure, wherever it stands.
///
/// Its digits run left to right and are fenced off from the words around them, in Arabic as in English. The
/// currency is quiet, what is not known is said in words, an estimate carries its mark. When the figure changes
/// it runs from the old one to the new one in 240 ms, never from zero, and a screen reader is told the new one
/// once.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../../theme/app_theme.dart';
import '../widgets/figure_text.dart';
import '../widgets/supposed_figures.dart';
import 'mark.dart';

/// What a metric counts, which decides how it is written.
enum MetricKind { money, count, percent }

/// How large a figure stands. From high on it is quiet after the point.
enum FigureSize {
  small(TypeStep.zero),
  dense(TypeStep.one),
  row(TypeStep.two),
  head(TypeStep.four),
  high(TypeStep.five),
  lead(TypeStep.six),
  hero(TypeStep.seven);

  const FigureSize(this.size);

  final double size;

  bool get leads => size >= TypeStep.five;

  TextStyle style(BuildContext context) => switch (this) {
    small => context.type.labelMedium!,
    dense => context.type.labelLarge!,
    row => context.type.titleSmall!,
    head => context.type.titleLarge!,
    high => context.type.headlineMedium!,
    lead => context.type.displaySmall!,
    hero => context.type.displayLarge!,
  };

  /// The same size for an answer of words: a state, a day, how far off it is. A line of Arabic keeps room for what
  /// stands over its letters, a damma on a hamza or a tanwin on an alif, clear of the line above it; digits stand closer.
  /// Its letters are not set closer: the signs that keep a figure in its order would take that room as well, the line
  /// would begin past the edge of what stands over it, and with digits in it it would be measured narrower than it is
  /// drawn, so that its last word fell onto a line of its own.
  TextStyle words(BuildContext context) {
    final type = style(context);

    return Strings.of(context).isArabic
        ? type.copyWith(height: leads ? _linesOfArabic : null, letterSpacing: 0)
        : type;
  }

  static const _linesOfArabic = 1.5;
}

/// A count or a quantity in digits, with the fraction it has: two and a half kilograms are no whole
/// number. A dash where there is no figure.
String quantityText(Metric metric, Formats formats) => metric.count != null
    ? formats.count(metric.count)
    : formats.decimal(metric.decimal, places: metric.displayDecimals ?? 0);

class Figure extends StatelessWidget {
  const Figure(
    this.metric, {
    super.key,
    this.kind = MetricKind.money,
    this.size = FigureSize.row,
    this.signed = false,
    this.tone,
    this.style,
    this.marked = true,
  });

  final Metric metric;
  final MetricKind kind;
  final FigureSize size;

  /// Writes a plus before what is above zero.
  final bool signed;
  final Color? tone;

  /// In place of the type of [size], for a part that has a style of its own.
  final TextStyle? style;

  /// Says beside the figure that it is an estimate. False where the part around it says so once for all.
  final bool marked;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final type = (style ?? size.style(context)).copyWith(color: tone);

    if (metric.isRange) {
      return Text(
        strings('metric.rangeSpan', {'low': _bound(metric.low), 'high': _bound(metric.high)}),
        style: type,
      );
    }
    if (!metric.isAvailable) {
      return Text(
        strings('metric.unavailable'),
        style: type.copyWith(
          color: context.shades.text3,
          fontSize: math.min(TypeStep.two, type.fontSize ?? TypeStep.two),
          fontWeight: FontWeight.w400,
          // Digits of a large size stand closer; these are words.
          letterSpacing: 0,
        ),
      );
    }

    final figure = FittedBox(
      fit: BoxFit.scaleDown,
      alignment: AlignmentDirectional.centerStart,
      child: switch (kind) {
        MetricKind.count => Digits(
          metric.decimal,
          written: quantityText(metric, Formats(strings.locale.languageCode)),
          decimals: metric.count != null ? 0 : metric.displayDecimals ?? 0,
          style: type,
        ),
        MetricKind.percent => Digits(
          metric.decimal,
          unit: '%',
          decimals: metric.displayDecimals,
          signed: signed,
          style: type,
        ),
        MetricKind.money => Digits(
          metric.decimal,
          currency: metric.currency,
          decimals: metric.displayDecimals ?? 3,
          signed: signed,
          style: type,
        ),
      },
    );
    if (!marked || !metric.isEstimate || SupposedFigures.areOver(context)) return figure;

    return Wrap(
      spacing: Space.two,
      runSpacing: Space.one,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [figure, EstimateMark(strings('metric.estimate'))],
    );
  }

  /// One end of a band, in a sentence, so it is a run of its own.
  String _bound(Object? value) {
    final amount = Decimal.tryParse(value);
    if (amount == null) return '—';

    return figureRun(
      const MoneyFormat().format(amount, decimals: metric.displayDecimals),
      currency: kind == MetricKind.money ? metric.currency : null,
      percent: kind == MetricKind.percent,
    );
  }
}

/// The digits themselves, their unit and their currency, as one run that nothing can pull apart.
class Digits extends StatefulWidget {
  const Digits(
    this.value, {
    super.key,
    this.written,
    this.currency,
    this.unit = '',
    this.decimals,
    this.signed = false,
    this.style,
    this.mayFold = false,
  });

  /// Its currency goes on the next line where there is no room for both, so that no digit is cut.
  final bool mayFold;

  /// Null is written as a dash, and a dash takes no unit.
  final Decimal? value;

  /// The figure as its page writes it, where that is not the plain way (`23.9M`, `1,204`).
  final String? written;
  final String? currency;
  final String unit;
  final int? decimals;
  final bool signed;
  final TextStyle? style;

  @override
  State<Digits> createState() => _DigitsState();
}

/// A digit that is not nought.
final _counts = RegExp('[1-9]');

class _DigitsState extends State<Digits> with SingleTickerProviderStateMixin {
  AnimationController? _run;
  Decimal? _from;

  @override
  void didUpdateWidget(Digits old) {
    super.didUpdateWidget(old);
    final (was, now) = (old.value, widget.value);
    if ('$was' == '$now') return;
    // Two currencies have no way between them, and neither has a figure that was not there.
    final hasWay = was != null && now != null && old.currency == widget.currency;
    if (!hasWay || MediaQuery.disableAnimationsOf(context)) {
      _run?.value = 1;
      return;
    }
    _from = was;
    (_run ??= AnimationController(
      vsync: this,
      duration: Time.base,
    )..addListener(() => setState(() {}))).forward(from: 0);
  }

  @override
  void dispose() {
    _run?.dispose();
    super.dispose();
  }

  String _write(Decimal value) =>
      const MoneyFormat().format(value, decimals: widget.decimals, signed: widget.signed);

  /// What stands between the two, at the same number of places.
  Decimal? _between() {
    final run = _run;
    if (run == null || !run.isAnimating || _from == null) return null;
    final (from, to) = (double.parse('$_from'), double.parse('${widget.value}'));
    final places = widget.decimals ?? widget.value!.scale;

    return Decimal.tryParse(
      (from + (to - from) * spring.transform(run.value)).toStringAsFixed(places),
    );
  }

  @override
  Widget build(BuildContext context) {
    final style = (widget.style ?? DefaultTextStyle.of(context).style).copyWith(
      fontFeatures: tabular,
    );
    final value = widget.value;
    final settled = value == null ? '—' : widget.written ?? _write(value);
    final passing = _between();
    final text = passing == null ? settled : _write(passing);
    final (unit, code) = (value == null ? '' : widget.unit, widget.currency);
    // A unit in Arabic is read after its figure, so it stands to the left of it: 84.6 نقطة.
    final isFromTheRight = readsFromTheRight(unit);
    final (before, after) = isFromTheRight ? ('\u2066', '\u2069') : ('', '');
    final size = style.fontSize ?? TypeStep.two;
    final quiet = context.shades.text3;
    final point = text.indexOf('.');
    // Where a figure leads, what is after the point stands back. Of less than one it is all there is: 0.03.
    final isUnderOne =
        point > 0 && !_counts.hasMatch(text.substring(0, point)) && _counts.hasMatch(text);
    final parts = size >= TypeStep.five && point > 0 && !isUnderOne
        ? [
            TextSpan(text: '$before${text.substring(0, point)}'),
            TextSpan(
              text: '${text.substring(point)}$after$unit',
              style: TextStyle(
                color: quiet,
                fontSize: math.max(TypeStep.two, size * 0.46),
                letterSpacing: 0,
              ),
            ),
          ]
        : [TextSpan(text: '$before$text$after$unit')];

    return Text.rich(
      TextSpan(
        children: [
          ...parts,
          if (code != null)
            TextSpan(
              text: ' $code',
              style: TextStyle(
                color: quiet,
                fontWeight: FontWeight.w400,
                fontSize: math.max(TypeStep.zero, math.min(TypeStep.one, size * 0.6)),
                letterSpacing: 0,
              ),
            ),
        ],
      ),
      style: style,
      textDirection: isFromTheRight ? TextDirection.rtl : TextDirection.ltr,
      // While it runs the reader is told where it goes, not each figure on the way.
      semanticsLabel: passing == null ? null : '$settled$unit${code == null ? '' : ' $code'}',
      maxLines: widget.mayFold ? null : 1,
      softWrap: widget.mayFold,
      // Folded it is as wide as its longer line, so that whoever sets it at an edge finds it there.
      textWidthBasis: widget.mayFold ? TextWidthBasis.longestLine : null,
    );
  }
}

/// How a figure moved: the way as a shape and a sign, better or worse as a colour, and since when in words.
class Delta extends StatelessWidget {
  const Delta(
    this.text, {
    super.key,
    required this.moved,
    this.good,
    this.since,
    this.size = TypeStep.one,
  });

  /// The movement as it is written, its sign and unit in it.
  final String text;

  /// 'up', 'down' or 'flat'.
  final String moved;

  /// Whether that is welcome; null where nobody said.
  final bool? good;
  final String? since;
  final double size;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final tone = switch (good) {
      true => shades.inflow,
      false => shades.outflow,
      null => shades.text2,
    };

    final change = Text.rich(
      TextSpan(
        children: [
          TextSpan(
            text:
                '${switch (moved) {
                  'up' => '▲',
                  'down' => '▼',
                  _ => '•',
                }} ',
            style: TextStyle(fontSize: size * 1.1, height: 1),
          ),
          TextSpan(text: text),
        ],
      ),
      style: TextStyle(
        color: tone,
        fontSize: size,
        fontWeight: FontWeight.w500,
        fontFeatures: tabular,
      ),
      textDirection: TextDirection.ltr,
    );
    if (since == null) return change;

    return Wrap(
      spacing: Space.two,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        change,
        Text(since!, style: context.type.bodySmall?.copyWith(color: shades.text3)),
      ],
    );
  }
}
