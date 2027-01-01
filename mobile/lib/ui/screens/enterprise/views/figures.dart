/// A figure of a page told by the server, in the unit it is counted in, and what stands around it: how something
/// stands, how long it is beside others, and why it is missing. Nothing is worked out here.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/enterprise_view.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' show amidLines;
import '../../../../theme/app_theme.dart';
import '../../../kit/kit.dart'
    show Bullet, Caution, EstimateMark, Figure, News, Signs, Space, StateLine;
import '../../../widgets/figure_text.dart' show figureRun, isolateFigure;
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/metrics.dart' show MetricKind;
import '../../../widgets/primitives.dart';
import 'once_said.dart';

String groundSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.ground.$key', args);

String phoneSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.ground.phone.$key', args);

/// Units that are words and make a sentence of their figure.
const _inWords = {'minutes', 'hours', 'days', 'times'};

int _placesOf(Object? value) => '$value'.split('.').elementAtOrNull(1)?.length ?? 0;

/// Two places at most, and as many more as it takes for what is there not to read as nothing.
int _placesShown(Decimal amount, int places) {
  var shown = places.clamp(0, 2);
  while (!amount.isZero && amount.roundTo(shown).isZero) {
    shown++;
  }

  return shown;
}

/// One value in the unit [metric] is counted in.
String valueSaid(Strings strings, Object? value, Metric metric, {bool signed = false}) {
  final amount = Decimal.tryParse(value);
  if (amount == null) return strings('metric.unavailable');
  final unit = metric.meta['unit'];
  final places = Metric(state: MetricState.ok, raw: '$value').displayDecimals ?? 0;
  const format = MoneyFormat();

  if (metric.currency case final currency?) {
    return figureRun(
      format.format(amount, decimals: metric.decimals ?? _placesOf(value), signed: signed),
      currency: currency,
    );
  }
  final number = format.format(
    amount,
    // A difference of two shares is written as finely as they are.
    decimals: _placesShown(amount, unit == 'percentage_points' ? 2 : places),
    signed: signed,
  );
  if (unit == 'percent') return figureRun(number, percent: true);
  if (unit == 'percentage_points') return isolateFigure('$number ${strings('metric.pointsUnit')}');
  if (_inWords.contains(unit)) {
    final key = 'enterprise.ground.unit.$unit';
    final whole = places == 0 ? int.tryParse('$value'.split('.').first) : null;

    // Two and a half of something is no count, and takes the shape a language has for the rest.
    return whole == null
        ? strings(key, {'n': isolateFigure(number)})
        : strings.plural(key, whole, {'n': isolateFigure(number)});
  }

  return isolateFigure(number);
}

/// A figure in one line, for a list, a picture and whoever hears the page. Where there is none, two words say so.
String figureSaid(Strings strings, Metric? metric, {bool signed = false}) {
  if (metric == null) return groundSay(strings, 'notKnown');
  if (metric.isRange) {
    return strings('metric.rangeSpan', {
      'low': valueSaid(strings, metric.low, metric),
      'high': valueSaid(strings, metric.high, metric),
    });
  }
  if (!metric.isAvailable) return strings('metric.unavailable');
  final said = valueSaid(strings, metric.raw, metric, signed: signed);

  return metric.isEstimate ? '$said (${strings('metric.estimate')})' : said;
}

/// Over these figures the word of an estimate has been said, beside its mark: each of them carries the mark alone, and
/// says the word to whoever only hears the page.
class EstimateSaid extends InheritedWidget {
  const EstimateSaid({super.key, required super.child});

  static bool isOver(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<EstimateSaid>() != null;

  @override
  bool updateShouldNotify(EstimateSaid old) => false;
}

/// Whether all that is known of some figures is estimated, and there are several: then it is said once for all.
bool areEstimates(Iterable<Metric?> figures) {
  final known = figures.where((one) => one?.isAvailable ?? false);

  return known.length > 1 && known.every((one) => one!.isEstimate);
}

/// One figure. An estimate carries its mark; why there is none is for the part around it to say.
class ViewFigure extends StatelessWidget {
  const ViewFigure(this.metric, {super.key, this.style, this.signed = false});

  final Metric? metric;
  final TextStyle? style;
  final bool signed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final metric = this.metric;
    final type =
        style ??
        Theme.of(context).textTheme.bodyMedium
            ?.copyWith(fontSize: TypeStep.two, fontWeight: FontWeight.w500);

    if (metric == null || (!metric.isAvailable && !metric.isRange)) {
      return Text(
        metric == null ? groundSay(strings, 'notKnown') : strings('metric.unavailable'),
        style: Theme.of(context).textTheme.bodyMedium
            ?.copyWith(color: PremierColors.of(context).muted),
      );
    }
    // The mark alone never stands on a line of its own; with its word it may go under the figure.
    Widget marked(Widget figure) => EstimateSaid.isOver(context)
        ? Row(
            mainAxisSize: MainAxisSize.min,
            spacing: Space.one,
            children: [
              Flexible(child: figure),
              EstimateMark(strings('metric.estimate'), isSignOnly: true),
            ],
          )
        : Wrap(
            spacing: Space.two,
            runSpacing: Space.one,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [figure, EstimateMark(strings('metric.estimate'))],
          );
    if (metric.currency != null && !metric.isRange) {
      final figure = Figure(
        metric.decimals == null
            ? Metric(
                state: metric.state,
                raw: metric.raw,
                currency: metric.currency,
                decimals: _placesOf(metric.raw),
              )
            : metric,
        kind: MetricKind.money,
        signed: signed,
        tone: type?.color,
        style: type,
        marked: false,
      );

      return metric.isEstimate ? marked(figure) : figure;
    }
    final figure = Text(
      metric.isRange
          ? figureSaid(strings, metric)
          : valueSaid(strings, metric.raw, metric, signed: signed),
      style: type,
    );

    return metric.isEstimate ? marked(figure) : figure;
  }
}

// ─── How something stands ───

/// A tone is a shape and a word beside its colour.
const _tones = {
  'good': (Signs.checkCircle, Signal.positive),
  'watch': (Signs.warning, Signal.warning),
  'act': (Signs.alert, Signal.danger),
  'unknown': (Signs.help, Signal.none),
};

/// How well a source carries an answer, as a tone.
const carries = {
  'verified': 'good',
  'complete': 'good',
  'partial': 'watch',
  'stale': 'watch',
  'estimated': 'watch',
  'conflicting': 'act',
  'unavailable': 'unknown',
};

/// How grave a finding is, in the words the guardians have for it.
const _grave = {'critical': 'act', 'high': 'act', 'medium': 'watch'};

/// The shape of a tone, for where its colour is that of the ground.
IconData? signOf(String? tone) => _tones[tone]?.$1;

Signal signalOf(String? tone) => _tones[tone]?.$2 ?? Signal.none;
Signal signalOfGravity(String severity) => signalOf(_grave[severity]);

Color? toneColor(BuildContext context, String? tone) {
  final colors = PremierColors.of(context);

  return switch (signalOf(tone)) {
    Signal.positive => colors.positive,
    Signal.warning => colors.warning,
    Signal.danger => colors.negative,
    _ => null,
  };
}

/// The shape of a tone beside what it is about, with its word for whoever hears the page. Nothing for one nobody
/// judged, or that this app does not know.
class ToneMark extends StatelessWidget {
  const ToneMark(this.tone, {super.key});

  final String? tone;

  @override
  Widget build(BuildContext context) {
    final mark = _tones[tone];
    if (mark == null) return const SizedBox.shrink();

    return Semantics(
      label: groundSay(Strings.of(context), 'tone.$tone'),
      child: ExcludeSemantics(
        child: UprightIcon(
          mark.$1,
          size: 18,
          color: toneColor(context, tone) ?? PremierColors.of(context).muted,
        ),
      ),
    );
  }
}

// ─── How long something is ───

/// The longest of some figures, for bars that are drawn beside one another.
double longestOf(Iterable<Metric?> figures) =>
    [0.0, for (final one in figures) ?placeOf(one)?.abs()].reduce((a, b) => a > b ? a : b);

/// A bar from [from] to [to], both shares of its whole length. It repeats the figure beside it and says nothing by
/// itself. An estimate is hatched, and without a figure its place is empty and no short bar.
class LengthBar extends StatelessWidget {
  const LengthBar({
    super.key,
    this.from = 0,
    required this.to,
    this.color,
    this.isEstimate = false,
  });

  /// As long as [metric] is beside [longest].
  LengthBar.of(Metric metric, double longest, {super.key, this.color})
    : from = 0,
      isEstimate = metric.isEstimate,
      to = switch (placeOf(metric)) {
        null => null,
        final place => longest == 0 ? 0 : (place.abs() / longest).clamp(0, 1),
      };

  final double from;
  final double? to;
  final Color? color;
  final bool isEstimate;

  @override
  Widget build(BuildContext context) => Bullet(
    value: from == 0 ? to : math.max(from, to ?? from),
    from: from == 0 ? 0 : math.min(from, to ?? from),
    of: 1,
    color: color,
    isNotYet: isEstimate,
  );
}

// ─── Why something is missing ───

/// Beyond these the others are counted: a reason that is true of forty rows is not a list of forty names.
const _named = 3;

/// Why some figures of a part are missing, and what the estimated ones rest on: each reason once, with what it is
/// about. Without [isOfEstimates] only why they are missing, and what a range is.
List<Widget> whyMissing(
  BuildContext context,
  List<(String, Metric?)> figures, {
  bool isOfEstimates = true,
}) {
  final strings = Strings.of(context);
  final small = Theme.of(context).textTheme.bodySmall;

  return [
    for (final note in figureNotes(
      [
        for (final (label, metric) in figures)
          if (metric != null) (label, metric),
      ],
      strings,
      basis: isOfEstimates,
    ))
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (!note.all)
            ProseText(
              _aboutSome(strings, note.labels),
              style: small?.copyWith(
                color: PremierColors.of(context).text,
                fontWeight: FontWeight.w500,
              ),
            ),
          ProseText(onceSaid(note.text, isArabic: strings.isArabic), style: small),
        ],
      ),
  ];
}

/// The same in one line that opens, for the foot of a list: reasons are read once, and not before the rows.
List<Widget> whyLine(BuildContext context, List<(String, Metric?)> figures) {
  final strings = Strings.of(context);
  final notes = figureNotes(
    [
      for (final (label, metric) in figures)
        if (metric != null) (label, metric),
    ],
    strings,
    basis: true,
  );

  if (notes.isEmpty) return const [];
  final known = [for (final (_, metric) in figures) ?metric];
  final states = [
    if (known.any((one) => !one.isAvailable && !one.isRange)) strings('metric.unavailable'),
    if (known.any((one) => one.isEstimate)) strings('metric.estimate'),
    if (known.any((one) => one.isRange)) strings('metric.range'),
  ];

  return [
    StateLine([
      Caution(
        title: amidLines(states).join(groundSay(strings, 'apart')),
        body: '',
        points: [
          for (final note in notes)
            [
              if (!note.all) '${_aboutSome(strings, note.labels)}:',
              onceSaid(note.text, isArabic: strings.isArabic),
            ].join(' '),
        ],
        news: News.calm,
        sign: Signs.help,
      ),
    ], isInPiece: true),
  ];
}

String _aboutSome(Strings strings, List<String> labels) {
  final names = labels.toSet().map(isolated).toList();
  final rest = names.length - _named;

  return rest > 0
      ? strings.plural('enterprise.ground.andMore', rest, {
          'names': names.take(_named).join(groundSay(strings, 'apart')),
        })
      : Formats(strings.locale.languageCode).list(names);
}
