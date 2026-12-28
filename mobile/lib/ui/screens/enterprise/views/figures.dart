/// A figure of a page told by the server, in the unit it is counted in, and what stands around it: how something
/// stands, how long it is beside others, and why it is missing. Nothing is worked out here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/enterprise_view.dart';
import '../../../../models/metric.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/figure_text.dart' show figureRun, isolateFigure;
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/metrics.dart' show MetricKind, MetricText;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart' show StateChip;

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
    if (metric.currency != null && !metric.isRange) {
      return MetricText(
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
        style: type,
      );
    }
    final figure = Text(
      metric.isRange
          ? figureSaid(strings, metric)
          : valueSaid(strings, metric.raw, metric, signed: signed),
      style: type,
    );

    return metric.isEstimate
        ? Wrap(
            spacing: 8,
            runSpacing: 4,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [figure, StatusChip(strings('metric.estimate'))],
          )
        : figure;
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

/// How well a source stands, in the words of the server's list and in ours for one that is new.
StateChip coveredChip(Strings strings, String state) => StateChip(
  carries.containsKey(state)
      ? groundSay(strings, 'covered.$state')
      : phoneSay(strings, 'unknownState'),
  signalOf(carries[state]),
);

// ─── How long something is ───

/// The longest of some figures, for bars that are drawn beside one another.
double longestOf(Iterable<Metric?> figures) =>
    [0.0, for (final one in figures) ?placeOf(one)?.abs()].reduce((a, b) => a > b ? a : b);

/// A bar from [from] to [to], both shares of its whole length. It repeats the figure beside it and says nothing by
/// itself. Without a figure its place is an empty outline and no short bar.
class LengthBar extends StatelessWidget {
  const LengthBar({super.key, this.from = 0, required this.to, this.color});

  /// As long as [metric] is beside [longest].
  LengthBar.of(Metric metric, double longest, {super.key, this.color})
    : from = 0,
      to = switch (placeOf(metric)) {
        null => null,
        final place => longest == 0 ? 0 : (place.abs() / longest).clamp(0, 1),
      };

  final double from;
  final double? to;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);

    return ExcludeSemantics(
      child: SizedBox(
        height: 8,
        width: double.infinity,
        child: CustomPaint(
          painter: _Length(
            from: from,
            to: to,
            ink: color ?? colors.brand,
            track: colors.subtle.withValues(alpha: 0.16),
            outline: colors.subtle,
            isMirrored: Directionality.of(context) == TextDirection.rtl,
          ),
        ),
      ),
    );
  }
}

class _Length extends CustomPainter {
  const _Length({
    required this.from,
    required this.to,
    required this.ink,
    required this.track,
    required this.outline,
    required this.isMirrored,
  });

  final double from;
  final double? to;
  final Color ink;
  final Color track;
  final Color outline;
  final bool isMirrored;

  @override
  void paint(Canvas canvas, Size size) {
    const round = Radius.circular(Corner.mark);
    final whole = Offset.zero & size;
    final end = to;
    if (end == null) {
      // Broken, so that it is not read as a bar without anything in it.
      final line = Paint()
        ..color = outline
        ..strokeWidth = 1;
      for (var x = 0.0; x < size.width; x += 8) {
        canvas.drawLine(
          Offset(x, size.height / 2),
          Offset((x + 4).clamp(0, size.width), size.height / 2),
          line,
        );
      }

      return;
    }
    canvas.drawRRect(RRect.fromRectAndRadius(whole, round), Paint()..color = track);
    final (low, high) = from < end ? (from, end) : (end, from);
    if (high == 0 && low == 0) return;
    // The smallest thing there is still leaves a mark.
    final wide = ((high - low) * size.width).clamp(2.0, size.width);
    final left = (low * size.width).clamp(0.0, size.width - wide);
    canvas.drawRRect(
      RRect.fromRectAndRadius(
        Rect.fromLTWH(isMirrored ? size.width - left - wide : left, 0, wide, size.height),
        round,
      ),
      Paint()..color = ink,
    );
  }

  @override
  bool shouldRepaint(_Length old) =>
      from != old.from || to != old.to || ink != old.ink || isMirrored != old.isMirrored;
}

// ─── Why something is missing ───

/// Beyond these the others are counted: a reason that is true of forty rows is not a list of forty names.
const _named = 3;

/// Why some figures of a part are missing, and what the estimated ones rest on: each reason once, with what it is
/// about.
List<Widget> whyMissing(BuildContext context, List<(String, Metric?)> figures) {
  final strings = Strings.of(context);
  final small = Theme.of(context).textTheme.bodySmall;
  final formats = Formats(strings.locale.languageCode);
  String about(List<String> labels) {
    final names = labels.toSet().map(isolated).toList();
    final rest = names.length - _named;

    return rest > 0
        ? strings.plural('enterprise.ground.andMore', rest, {
            'names': names.take(_named).join(groundSay(strings, 'apart')),
          })
        : formats.list(names);
  }

  return [
    for (final note in figureNotes(
      [
        for (final (label, metric) in figures)
          if (metric != null) (label, metric),
      ],
      strings,
      basis: true,
    ))
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (!note.all)
            ProseText(
              about(note.labels),
              style: small?.copyWith(
                color: PremierColors.of(context).text,
                fontWeight: FontWeight.w500,
              ),
            ),
          ProseText(note.text, style: small),
        ],
      ),
  ];
}
