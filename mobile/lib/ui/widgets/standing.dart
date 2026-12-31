/// Where a customer stands, and how they settle — the same two panels the web shows.
///
/// Both carry their working. The segment prints the rule that produced it and the three
/// measurements behind the scores, so "At risk" can be argued with rather than only believed.
/// The settlement history prints the caveat the server sends in both languages, because the
/// one thing this must never become is a credit rating.
///
/// A delay is a direction, a word and a figure — never a colour alone. An owner who cannot
/// tell red from green, or who is reading a screenshot, gets the same answer.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../core/money.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/segmentation.dart';
import '../kit/kit.dart' hide Figure;
import 'primitives.dart';

/// A band written the way it reads: "up to 30", "over 1,000, up to 5,000", "241 and over".
String bandText(Strings strings, Formats formats, ScoreBand band) {
  final from = band.from == null ? null : formats.count(num.tryParse(band.from!) ?? 0);
  final to = band.to == null ? null : formats.count(num.tryParse(band.to!) ?? 0);

  if (from == null || (band.from == '0' && !band.fromExclusive)) {
    return strings('segments.bandUpTo', {'to': to ?? '—'});
  }

  if (to == null) {
    return band.fromExclusive
        ? strings('segments.bandOver', {'from': from})
        : strings('segments.bandFrom', {'from': from});
  }

  return strings(band.fromExclusive ? 'segments.bandBetweenExclusive' : 'segments.bandBetween', {
    'from': from,
    'to': to,
  });
}

/// A signed day count as a direction, a word and a figure.
({String arrow, String text, Color? tone}) delayText(
  BuildContext context,
  Strings strings,
  Formats formats,
  num? days,
) {
  if (days == null) return (arrow: '', text: '—', tone: null);

  final whole = days == days.roundToDouble();
  final size = whole ? formats.count(days.abs().round()) : days.abs().toStringAsFixed(1);

  if (days == 0) return (arrow: '', text: strings('payment.sameDay'), tone: null);

  return days < 0
      ? (
          arrow: '▲',
          text: strings('payment.daysEarly', {'count': size}),
          tone: PremierColors.of(context).positive,
        )
      : (
          arrow: '▼',
          text: strings('payment.daysLate', {'count': size}),
          tone: PremierColors.of(context).negative,
        );
}

/// The segment, the rule, and the evidence behind each score.
class SegmentCard extends StatelessWidget {
  const SegmentCard({super.key, required this.body});

  /// The `segment` object from the customer profile, which carries its own state.
  final Map<String, dynamic> body;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final colors = PremierColors.of(context);
    final arabic = strings.isArabic;
    final theme = Theme.of(context);
    final state = body['state'] as String? ?? 'unavailable';

    if (state == 'no_orders_in_window' || state == 'revenue_unavailable') {
      return SectionCard(
        title: strings('segments.standing'),
        child: Text(
          strings(
            state == 'no_orders_in_window' ? 'segments.noOrders' : 'segments.revenueUnavailable',
          ),
          style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
        ),
      );
    }

    if (state != 'ok') return const SizedBox.shrink();

    final customer = ScoredCustomer.from(body);
    final window = (body['window'] as Map?)?.cast<String, dynamic>() ?? const {};
    final evidence = customer.evidence;

    final measured = [
      (
        strings('segments.recency'),
        Text(
          strings.plural('payment.days', evidence.daysSinceOrder, {
            'count': formats.count(evidence.daysSinceOrder),
          }),
        ),
        customer.recency,
        evidence.recencyBand,
      ),
      (
        strings('segments.frequency'),
        Text(formats.count(evidence.orders)),
        customer.frequency,
        evidence.frequencyBand,
      ),
      (
        strings('segments.monetary'),
        // The one figure here with no column to name its currency, so it carries it.
        MoneyText(
          evidence.revenue,
          currency: evidence.currency,
          decimals: moneyDecimals([evidence.currencyDecimals]),
        ),
        customer.monetary,
        evidence.monetaryBand,
      ),
    ];

    return Tile(
      title: strings('segments.standing'),
      block: SegmentBars.hueOf(customer.segment),
      child: Builder(
        builder: (context) {
          final small = context.type.bodySmall?.copyWith(color: context.shades.text2);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(customer.labelText(arabic), style: context.type.headlineMedium),
              Text(customer.ruleText(arabic), style: small),
              const SizedBox(height: Space.three),
              for (final (name, value, score, band) in measured)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: Space.two),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.one,
                    children: [
                      Row(
                        spacing: Space.three,
                        children: [
                          Expanded(child: Text(name, style: context.type.titleSmall)),
                          DefaultTextStyle.merge(
                            style: context.type.titleSmall?.copyWith(fontFeatures: tabular),
                            child: value,
                          ),
                        ],
                      ),
                      Row(
                        spacing: Space.three,
                        children: [
                          _FiveDots(score),
                          Expanded(
                            child: Text(
                              '${strings('segments.score', {'score': '$score'})}${arabic ? '، ' : ', '}${bandText(strings, formats, band)}',
                              textAlign: TextAlign.end,
                              style: small,
                            ),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
              const SizedBox(height: Space.two),
              Text(
                strings('segments.windowNote', {
                  'start': formats.date(window['start'] as String?),
                  'end': formats.date(window['end'] as String?),
                }),
                style: small,
              ),
              Text(strings('segments.caveat'), style: small),
            ],
          );
        },
      ),
    );
  }
}

/// A score of five: as many whole dots as it holds, and the rest as rings of themselves.
class _FiveDots extends StatelessWidget {
  const _FiveDots(this.score);

  final int score;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Row(
      mainAxisSize: MainAxisSize.min,
      spacing: 5,
      children: [
        for (var at = 1; at <= 5; at++)
          SizedBox.square(
            dimension: 14,
            child: DecoratedBox(
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: at <= score ? context.shades.text : null,
                border: Border.all(color: context.shades.text, width: 1.5),
              ),
            ),
          ),
      ],
    ),
  );
}

/// How long this customer takes to settle, and what could not be measured.
class PaymentCard extends StatelessWidget {
  const PaymentCard({super.key, required this.body, this.rangeNote});

  final Map<String, dynamic> body;

  /// That these figures do not follow the period pill, in the reader's own language.
  ///
  /// `PaymentBehaviour::settlements()` carries no date predicate: it measures every settled
  /// invoice in the mirror, because a habit of paying late is not a fact about a month. The
  /// segment card right above this one prints its own window out loud, which invited a reader to
  /// take this card as following the pill.
  final String? rangeNote;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final behaviour = PaymentBehaviour.from(body);
    final arabic = strings.isArabic;

    if (!behaviour.isAvailable) {
      return SectionCard(
        title: strings('payment.title'),
        child: Text(
          strings('payment.notPermitted'),
          style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
        ),
      );
    }

    final average = delayText(context, strings, formats, num.tryParse(behaviour.averageDays ?? ''));
    final median = delayText(context, strings, formats, num.tryParse(behaviour.medianDays ?? ''));
    final earliest = delayText(context, strings, formats, behaviour.bestDays);
    final latest = delayText(context, strings, formats, behaviour.worstDays);

    final gaps = <String>[
      if (behaviour.stillOpen > 0)
        strings.plural('payment.stillOpen', behaviour.stillOpen, {
          'count': formats.count(behaviour.stillOpen),
        }),
      if (behaviour.noDueDate > 0)
        strings.plural('payment.noDueDate', behaviour.noDueDate, {
          'count': formats.count(behaviour.noDueDate),
        }),
      if (behaviour.settledWithoutPayment > 0)
        strings.plural('payment.settledWithoutPayment', behaviour.settledWithoutPayment, {
          'count': formats.count(behaviour.settledWithoutPayment),
        }),
      if (behaviour.noReconciliation > 0)
        strings.plural('payment.noReconciliation', behaviour.noReconciliation, {
          'count': formats.count(behaviour.noReconciliation),
        }),
    ];

    final small = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final best = behaviour.bestDays?.toDouble();
    final worst = behaviour.worstDays?.toDouble();

    return Tile(
      title: strings('payment.title'),
      about: behaviour.measured == 0
          ? null
          : strings.plural('payment.measured', behaviour.measured, {
              'count': formats.count(behaviour.measured),
            }),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (behaviour.measured == 0)
            Text(strings('payment.nothingMeasured'), style: small)
          else ...[
            if (behaviour.sufficient)
              Text(
                '${average.arrow} ${average.text}'.trim(),
                style: context.type.headlineMedium?.copyWith(
                  color: average.tone,
                  fontFeatures: tabular,
                ),
              ),
            if (behaviour.sufficient)
              Text('${strings('payment.medianDays')}: ${median.text}', style: small)
            else
              Text(
                strings('payment.insufficient', {'minimum': '${behaviour.minimumInvoices}'}),
                style: small,
              ),
            if (best != null && worst != null)
              _AroundDue(
                best: best,
                worst: worst,
                average: behaviour.sufficient ? double.tryParse(behaviour.averageDays ?? '') : null,
                due: strings('payment.dueDay'),
              ),
            // On time and late, one dot for each invoice that could be measured.
            if (behaviour.measured <= CountDots.most)
              CountDots([
                (strings('payment.onTime'), behaviour.onTime, (hues) => hues.teal),
                (strings('payment.late'), behaviour.late, (hues) => hues.coral),
              ], says: strings('payment.title')),
            Pairs([
              (strings('payment.bestDays'), earliest.text),
              (strings('payment.worstDays'), latest.text),
              (strings('payment.onTime'), formats.count(behaviour.onTime)),
              (strings('payment.late'), formats.count(behaviour.late)),
            ]),
          ],
          if (gaps.isNotEmpty) Text(gaps.join(arabic ? '، ' : ', '), style: small),
          Text(
            [
              behaviour.caveatText(arabic),
              if (rangeNote != null && rangeNote!.isNotEmpty) rangeNote!,
            ].join(' '),
            style: small,
          ),
        ],
      ),
    );
  }
}

/// How far from the due date they settle: the day it is due stands as a line, what came before it on one side and what
/// came after it on the other, and the average as a bead. Days run from left to right in both languages.
class _AroundDue extends StatelessWidget {
  const _AroundDue({required this.best, required this.worst, required this.due, this.average});

  final double best;
  final double worst;
  final double? average;
  final String due;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: SizedBox(
      height: MediaQuery.textScalerOf(context).scale(TypeStep.zero) * 1.4 + 26,
      width: double.infinity,
      child: CustomPaint(painter: _DuePainter(context, this)),
    ),
  );
}

class _DuePainter extends Painted {
  _DuePainter(super.context, this.of) : way = Directionality.of(context);

  final _AroundDue of;
  final TextDirection way;

  @override
  void paint(Canvas canvas, Size size) {
    final low = math.min(of.best, 0.0);
    final high = math.max(of.worst, 0.0);
    final wide = math.max(1.0, high - low);
    const edge = 8.0;
    double at(double day) => edge + (day - low) / wide * (size.width - edge * 2);
    final words = TextPainter(
      text: TextSpan(
        text: of.due,
        style: type.copyWith(color: shades.text2),
      ),
      textDirection: way,
      textScaler: scaler,
    )..layout();
    final middle = size.height - 10;
    void lane(double from, double to, Color color) => canvas.drawRRect(
      RRect.fromLTRBR(from, middle - 6, to, middle + 6, const Radius.circular(Corner.mark)),
      Paint()..color = color,
    );

    lane(0, size.width, hues.track);
    if (of.best < 0) lane(at(of.best) - 6, at(math.min(of.worst, 0)), hues.teal.hue);
    if (of.worst > 0) lane(at(math.max(of.best, 0)), at(of.worst) + 6, hues.coral.hue);
    canvas.drawRect(
      Rect.fromLTRB(at(0) - 1, middle - 14, at(0) + 1, size.height),
      Paint()..color = shades.text,
    );
    words.paint(canvas, Offset((at(0) - words.width / 2).clamp(0, size.width - words.width), 0));
    words.dispose();
    if (of.average case final day?) {
      canvas
        ..drawCircle(Offset(at(day), middle), 8, Paint()..color = shades.tile)
        ..drawCircle(Offset(at(day), middle), 5, Paint()..color = shades.text);
    }
  }

  @override
  List<Object?> get drawn => [of.best, of.worst, of.average, of.due, way];
}

/// The distribution: a line to a segment, and in it one dot for each customer, in the colour of what the segment asks for.
///
/// The lines keep the rule table's order rather than being sorted by size. The table runs from the best customers to the
/// lost ones, which is a story, and lines that stay put between reads are far easier to scan than lines that reshuffle
/// whenever somebody crosses a line. A segment nobody is in is named once, under them.
class SegmentBars extends StatelessWidget {
  const SegmentBars({
    super.key,
    required this.segmentation,
    required this.chosen,
    required this.onChoose,
  });

  final Segmentation segmentation;
  final String? chosen;
  final ValueChanged<String?> onChoose;

  /// Those a call can still bring back, the most valuable of them first.
  static const mayBeLost = {'cannot_lose', 'at_risk', 'needs_attention'};

  /// More of them than this in one segment are a bar and no field of dots.
  static const _dots = 60;

  static HueStep Function(Spectrum hues) hueOf(String id) => switch (id) {
    'cannot_lose' || 'at_risk' => (hues) => hues.coral,
    'needs_attention' => (hues) => hues.amber,
    'lost' || 'hibernating' => (hues) => hues.mute,
    _ => (hues) => hues.orchid,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final arabic = strings.isArabic;
    final shades = context.shades;
    final most = segmentation.segments.fold<int>(
      0,
      (most, row) => row.customers > most ? row.customers : most,
    );
    final none = [
      for (final row in segmentation.segments)
        if (row.customers == 0) row.labelText(arabic),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final row in segmentation.segments)
          if (row.customers > 0)
            Semantics(
              button: true,
              selected: row.id == chosen,
              label:
                  '${row.labelText(arabic)}: ${strings.plural('segments.customers', row.customers, {'count': formats.count(row.customers)})}',
              excludeSemantics: true,
              onTap: () => onChoose(row.id),
              child: Material(
                color: row.id == chosen ? Ground.raised(context) : const Color(0x00000000),
                borderRadius: BorderRadius.circular(Corner.small),
                clipBehavior: Clip.antiAlias,
                child: InkWell(
                  onTap: () => onChoose(row.id),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: Space.two, vertical: Space.two),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.one,
                      children: [
                        Row(
                          spacing: Space.two,
                          children: [
                            Expanded(
                              child: Text(row.labelText(arabic), style: context.type.titleSmall),
                            ),
                            Text(
                              formats.count(row.customers),
                              style: context.type.titleSmall?.copyWith(fontFeatures: tabular),
                            ),
                          ],
                        ),
                        InHue(
                          hueOf(row.id),
                          child: Builder(
                            builder: (context) => most > _dots
                                ? Bullet(
                                    value: row.customers.toDouble(),
                                    of: most.toDouble(),
                                    high: 8,
                                  )
                                : Wrap(
                                    spacing: 4,
                                    runSpacing: 4,
                                    children: [
                                      for (var at = 0; at < row.customers; at++)
                                        SizedBox.square(
                                          dimension: 10,
                                          child: DecoratedBox(
                                            decoration: BoxDecoration(
                                              color: InHue.of(context).hue,
                                              shape: BoxShape.circle,
                                            ),
                                          ),
                                        ),
                                    ],
                                  ),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
        for (final line in [
          if (none.isNotEmpty)
            strings('segments.nobodyIn', {'segments': none.join(arabic ? '، ' : ', ')}),
          strings('segments.windowNote', {
            'start': formats.date(segmentation.windowStart),
            'end': formats.date(segmentation.windowEnd),
          }),
        ])
          Padding(
            padding: const EdgeInsets.fromLTRB(Space.two, Space.two, Space.two, 0),
            child: Text(line, style: context.type.bodySmall?.copyWith(color: shades.text2)),
          ),
      ],
    );
  }
}

/// The thresholds and the ordered rule table, behind a disclosure.
///
/// Not on a settings screen: a label with no visible rule is an opinion, and the rule has to
/// be one tap from the label it produced.
class SegmentRulesPanel extends StatelessWidget {
  const SegmentRulesPanel({super.key, required this.segmentation});

  final Segmentation segmentation;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final arabic = strings.isArabic;
    final thresholds = segmentation.thresholds;

    return ExpansionTile(
      tilePadding: EdgeInsets.zero,
      childrenPadding: const EdgeInsets.only(bottom: 8),
      title: Text(strings('segments.howDecided'), style: theme.textTheme.titleSmall),
      children: [
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: Text(
            strings('segments.thresholdsIntro'),
            style: theme.textTheme.bodySmall?.copyWith(
              color: colors.muted,
              fontSize: TypeStep.zero,
            ),
          ),
        ),
        const SizedBox(height: 4),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: Text(
            segmentation.thresholdsAreDefault
                ? strings('segments.thresholdsDefault')
                : strings('segments.thresholdsCustom', {
                    'date': formats.date(thresholds.updatedAt),
                  }),
            style: theme.textTheme.bodySmall?.copyWith(
              color: colors.muted,
              fontSize: TypeStep.zero,
            ),
          ),
        ),
        const SizedBox(height: 4),
        for (final line in [
          if (segmentation.coverage.noConvertibleRevenue > 0)
            strings.plural('segments.excludedRevenue', segmentation.coverage.noConvertibleRevenue, {
              'count': formats.count(segmentation.coverage.noConvertibleRevenue),
            }),
          if (segmentation.coverage.noContactRecord > 0)
            strings.plural('segments.excludedContact', segmentation.coverage.noContactRecord, {
              'count': formats.count(segmentation.coverage.noContactRecord),
            }),
          strings('segments.caveat'),
        ])
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Text(
              line,
              style: theme.textTheme.bodySmall?.copyWith(
                color: colors.muted,
                fontSize: TypeStep.zero,
              ),
            ),
          ),
        const SizedBox(height: 8),
        for (var score = 5; score >= 1; score -= 1)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 3),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                SizedBox(
                  width: 26,
                  child: Text(
                    '$score',
                    style: theme.textTheme.titleSmall?.copyWith(
                      fontFeatures: const [FontFeature.tabularFigures()],
                    ),
                  ),
                ),
                Expanded(
                  child: Text(
                    [
                      '${strings('segments.recency')}: ${bandText(strings, formats, thresholds.band(thresholds.recencyCuts, score, descending: true, unit: 'days'))}',
                      '${strings('segments.frequency')}: ${bandText(strings, formats, thresholds.band(thresholds.frequencyCuts, score, descending: false, unit: 'orders'))}',
                      '${strings('segments.monetary')}: ${bandText(strings, formats, thresholds.band(thresholds.monetaryAmounts, score, descending: false, unit: thresholds.currency))}',
                    ].join('\n'),
                    style: theme.textTheme.bodySmall?.copyWith(
                      fontSize: TypeStep.zero,
                      height: 1.5,
                    ),
                  ),
                ),
              ],
            ),
          ),
        const Divider(height: 20),
        for (final rule in segmentation.rules)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 4),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Text(rule.labelText(arabic), style: theme.textTheme.titleSmall),
                    ),
                    Text(
                      rule.conditionText(arabic),
                      style: theme.textTheme.bodySmall?.copyWith(
                        color: colors.muted,
                        fontSize: TypeStep.zero,
                      ),
                    ),
                  ],
                ),
                Text(
                  rule.descriptionText(arabic),
                  style: theme.textTheme.bodySmall?.copyWith(
                    color: colors.muted,
                    fontSize: TypeStep.zero,
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }
}
