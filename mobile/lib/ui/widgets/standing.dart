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

import 'package:material_ui/material_ui.dart';

import '../../core/money.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/segmentation.dart';
import '../../theme/app_theme.dart';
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

    return SectionCard(
      title: strings('segments.standing'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            customer.labelText(arabic),
            style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w500),
          ),
          const SizedBox(height: 2),
          Text(
            customer.ruleText(arabic),
            style: theme.textTheme.bodySmall?.copyWith(
              color: colors.muted,
              fontSize: TypeStep.zero,
            ),
          ),
          const SizedBox(height: 12),
          _Fact(
            label: strings('segments.recency'),
            value: strings.plural('payment.days', evidence.daysSinceOrder, {
              'count': formats.count(evidence.daysSinceOrder),
            }),
            notes: [
              strings('segments.score', {'score': '${customer.recency}'}),
              bandText(strings, formats, evidence.recencyBand),
            ],
          ),
          _Fact(
            label: strings('segments.frequency'),
            value: formats.count(evidence.orders),
            notes: [
              strings('segments.score', {'score': '${customer.frequency}'}),
              bandText(strings, formats, evidence.frequencyBand),
            ],
          ),
          _Fact(
            label: strings('segments.monetary'),
            // The one figure here with no column to name its currency, so it carries it.
            money: MoneyText(
              evidence.revenue,
              currency: evidence.currency,
              decimals: moneyDecimals([evidence.currencyDecimals]),
            ),
            notes: [
              strings('segments.score', {'score': '${customer.monetary}'}),
              bandText(strings, formats, evidence.monetaryBand),
            ],
          ),
          const SizedBox(height: 10),
          Text(
            strings('segments.windowNote', {
              'start': formats.date(window['start'] as String?),
              'end': formats.date(window['end'] as String?),
            }),
            style: theme.textTheme.bodySmall?.copyWith(
              color: colors.muted,
              fontSize: TypeStep.zero,
            ),
          ),
          const SizedBox(height: 8),
          _Caveat(strings('segments.caveat')),
        ],
      ),
    );
  }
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
    final best = delayText(context, strings, formats, behaviour.bestDays);
    final worst = delayText(context, strings, formats, behaviour.worstDays);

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

    return SectionCard(
      title: strings('payment.title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (behaviour.measured == 0)
            Text(
              strings('payment.nothingMeasured'),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            )
          else ...[
            if (behaviour.sufficient)
              Text(
                '${average.arrow} ${average.text}'.trim(),
                style: theme.textTheme.titleLarge?.copyWith(
                  fontWeight: FontWeight.w500,
                  color: average.tone,
                  fontFeatures: const [FontFeature.tabularFigures()],
                ),
              )
            else
              Text(
                strings('payment.insufficient', {'minimum': '${behaviour.minimumInvoices}'}),
                style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
            const SizedBox(height: 2),
            Text(
              strings.plural('payment.measured', behaviour.measured, {
                'count': formats.count(behaviour.measured),
              }),
              style: theme.textTheme.bodySmall?.copyWith(
                color: colors.muted,
                fontSize: TypeStep.zero,
              ),
            ),
            const SizedBox(height: 10),
            if (behaviour.sufficient)
              _Fact(label: strings('payment.medianDays'), value: median.text),
            _Fact(label: strings('payment.bestDays'), value: best.text),
            _Fact(label: strings('payment.worstDays'), value: worst.text),
            _Fact(
              label: strings('payment.onTime'),
              value: formats.count(behaviour.onTime),
              notes: ['${strings('payment.late')} ${formats.count(behaviour.late)}'],
            ),
          ],
          if (gaps.isNotEmpty) ...[
            const SizedBox(height: 8),
            for (final line in gaps)
              Padding(
                padding: const EdgeInsets.only(top: 2),
                child: Text(
                  line,
                  style: theme.textTheme.bodySmall?.copyWith(
                    color: colors.muted,
                    fontSize: TypeStep.zero,
                  ),
                ),
              ),
          ],
          const SizedBox(height: 8),
          _Caveat(behaviour.caveatText(strings.isArabic)),
          if (rangeNote != null && rangeNote!.isNotEmpty) _Caveat(rangeNote!),
        ],
      ),
    );
  }
}

/// The distribution, as one tappable row per segment: name, bar, count, revenue.
///
/// The rows keep the rule table's order rather than being sorted by size. The table runs from
/// the best customers to the lost ones, which is a story, and rows that stay put between
/// reads are far easier to scan than rows that reshuffle whenever somebody crosses a line.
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

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final arabic = strings.isArabic;
    final currency = segmentation.coverage.currency;
    // Segment revenue is folded into the currency the thresholds are declared in, so one
    // precision answers for the whole panel. Three before, which is the dinar's.
    final places = moneyDecimals([segmentation.coverage.currencyDecimals]);

    final widest = segmentation.segments.fold<int>(
      0,
      (most, row) => row.customers > most ? row.customers : most,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          strings('segments.windowNote', {
            'start': formats.date(segmentation.windowStart),
            'end': formats.date(segmentation.windowEnd),
          }),
          style: theme.textTheme.bodySmall?.copyWith(color: colors.muted, fontSize: TypeStep.zero),
        ),
        const SizedBox(height: 10),
        for (final row in segmentation.segments)
          InkWell(
            onTap: row.customers == 0 ? null : () => onChoose(row.id == chosen ? null : row.id),
            borderRadius: BorderRadius.circular(Corner.inner),
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 8),
              decoration: BoxDecoration(
                color: row.id == chosen
                    ? PremierColors.of(context).brand.withValues(alpha: 0.08)
                    : null,
                borderRadius: BorderRadius.circular(Corner.inner),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          row.labelText(arabic),
                          style: theme.textTheme.titleSmall?.copyWith(
                            color: row.customers == 0 ? colors.muted : null,
                          ),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                      Text(
                        formats.count(row.customers),
                        style: theme.textTheme.titleSmall?.copyWith(
                          fontFeatures: const [FontFeature.tabularFigures()],
                          color: row.customers == 0 ? colors.muted : null,
                        ),
                      ),
                      const SizedBox(width: 10),
                      // Still abbreviated. `MoneyFormat.compact` says of itself that it is
                      // "only ever for display beside the exact value" and there is no exact
                      // value on this row, which is the other half of FLT-011 — but this Row
                      // sits inside a horizontally unbounded box, so neither `Flexible` nor
                      // a `FittedBox` can be put around the figure without the layout failing
                      // to resolve (both were tried and both hang `standing_test`). Widening
                      // the row properly is a layout change, not a formatting one. What is
                      // fixed is the falsity: the abbreviation now rounds at the cut instead
                      // of dropping what is past it, so `23.9M` is the figure it abbreviates.
                      MoneyText(
                        row.revenue,
                        currency: currency,
                        decimals: places,
                        compact: true,
                        style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                      ),
                    ],
                  ),
                  const SizedBox(height: 5),
                  ProgressBar(
                    percent: widest == 0 || row.customers == 0
                        ? 0
                        : (row.customers / widest * 100).clamp(2, 100).toDouble(),
                    height: 6,
                  ),
                ],
              ),
            ),
          ),
        const SizedBox(height: 10),
        Text(
          strings('segments.coverage', {
            'scored': formats.count(segmentation.coverage.scored),
            'withOrders': formats.count(segmentation.coverage.withOrders),
          }),
          style: theme.textTheme.bodySmall?.copyWith(color: colors.muted, fontSize: TypeStep.zero),
        ),
        if (segmentation.coverage.noConvertibleRevenue > 0)
          Text(
            strings.plural('segments.excludedRevenue', segmentation.coverage.noConvertibleRevenue, {
              'count': formats.count(segmentation.coverage.noConvertibleRevenue),
            }),
            style: theme.textTheme.bodySmall?.copyWith(
              color: colors.muted,
              fontSize: TypeStep.zero,
            ),
          ),
        if (segmentation.coverage.noContactRecord > 0)
          Text(
            strings.plural('segments.excludedContact', segmentation.coverage.noContactRecord, {
              'count': formats.count(segmentation.coverage.noContactRecord),
            }),
            style: theme.textTheme.bodySmall?.copyWith(
              color: colors.muted,
              fontSize: TypeStep.zero,
            ),
          ),
        const SizedBox(height: 8),
        _Caveat(strings('segments.caveat')),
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

class _Fact extends StatelessWidget {
  const _Fact({required this.label, this.value, this.money, this.notes = const []});

  final String label;
  final String? value;
  final Widget? money;
  final List<String> notes;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: Text(label, style: theme.textTheme.bodySmall?.copyWith(color: colors.muted)),
          ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              money ??
                  Text(
                    value ?? '—',
                    style: theme.textTheme.titleSmall?.copyWith(
                      fontFeatures: const [FontFeature.tabularFigures()],
                    ),
                  ),
              for (final note in notes)
                Text(
                  note,
                  style: theme.textTheme.bodySmall?.copyWith(
                    color: colors.subtle,
                    fontSize: TypeStep.zero,
                  ),
                ),
            ],
          ),
        ],
      ),
    );
  }
}

class _Caveat extends StatelessWidget {
  const _Caveat(this.text);

  final String text;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);

    return Container(
      padding: const EdgeInsetsDirectional.only(start: 8),
      decoration: BoxDecoration(
        border: BorderDirectional(start: BorderSide(color: colors.subtle, width: 2)),
      ),
      child: Text(
        text,
        style: Theme.of(context).textTheme.bodySmall
            ?.copyWith(color: colors.muted, fontSize: TypeStep.zero),
      ),
    );
  }
}
