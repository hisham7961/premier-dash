/// What the approved rules could charge for a return or a tax that is late, a rule at a time.
///
/// Two rules on one delay are often alternatives, so they are not added up. What an authority has
/// charged is a fact and what a rule could charge is an estimate, and each says which it is.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'paper_pieces.dart';
import 'risk_words.dart' show termsInWords;
import 'tax_pieces.dart';

class LatenessPanels extends StatelessWidget {
  const LatenessPanels(this.answer, {super.key});

  /// The whole answer of `/tax-lateness`.
  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final data = mapOf(answer['data']);
    final late = rowsOf(data['late']);
    if (late.isEmpty) return const SizedBox.shrink();

    final meta = mapOf(answer['meta']);
    final word = inLanguage(strings, data['label'], data['label_ar']) ?? '';

    // Every row says whether it is a charge or what a rule could charge.
    return SupposedFigures(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final tax in late)
            Panel(
              title: strings('legal.taxLedger.late.title'),
              // The kind is of the tax that is late, and not of what a rule could charge for it.
              note: together(strings, [
                taxAndPlace(strings, tax),
                inLanguage(strings, mapOf(tax['kind'])['label'], mapOf(tax['kind'])['label_ar']),
              ]),
              rows: [
                for (final charge in rowsOf(tax['charged_by_an_authority'])) _Imposed(charge),
                for (final delay in rowsOf(tax['delays']))
                  if (rowsOf(delay['charges']) case final charges when charges.isNotEmpty)
                    for (final rule in charges) _Charge(delay, rule, word)
                  else
                    _NoCharge(delay),
              ],
            ),
          ExplainNotes([
            inLanguage(strings, meta['note'], meta['note_ar']),
            for (final tax in late)
              for (final delay in rowsOf(tax['delays']))
                for (final one in rowsOf(delay['rests_on']))
                  inLanguage(strings, one['en'], one['ar']),
            for (final rule in rowsOf(data['unplaced']))
              '${titleOf(strings, rule)}: ${inLanguage(strings, rule['why'], rule['why_ar'])}',
          ]),
        ],
      ),
    );
  }
}

/// A rule that would charge for this delay, and what it comes to so far.
class _Charge extends StatelessWidget {
  const _Charge(this.delay, this.rule, this.word);

  final Json delay;
  final Json rule;

  /// What an amount no authority has charged is called.
  final String word;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final colors = PremierColors.of(context);
    final figure = Metric.from(rule['figure']);
    final waits = [
      for (final gap in rowsOf(rule['waiting_for']))
        inLanguage(strings, gap['label'], gap['label_ar']) ??
            inLanguage(strings, gap['text'], gap['text_ar']) ??
            '${gap['input']}',
    ];

    return PanelRow(
      children: [
        ProseText(titleOf(strings, rule) ?? '', style: Theme.of(context).textTheme.bodyLarge),
        FigureRow(
          start: StatusChip(word, tone: colors.warning),
          end: MetricText(figure, strong: true),
        ),
        ...remarksOf(context, [
          strings('legal.taxLedger.late.since', {
            'what': inLanguage(strings, delay['label'], delay['label_ar']),
            'days': strings.plural('legal.shared.days', (delay['days_late'] as num?)?.toInt() ?? 0),
            'since': isolated(formats.date('${delay['since']}')),
            'until': isolated(formats.date('${delay['until']}')),
          }),
          termsInWords(strings, mapOrNull(rule['terms'])),
          if (rule['reached_the_cap'] != 'no') strings('legal.taxLedger.late.reachedCap'),
          if (waits.isNotEmpty)
            strings('legal.taxLedger.late.cannotSay', {'what': formats.list(waits)}),
          figure.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
        ]),
      ],
    );
  }
}

/// It is late, and no approved rule says what that costs. That is not nothing.
class _NoCharge extends StatelessWidget {
  const _NoCharge(this.delay);

  final Json delay;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return PanelRow(
      children: [
        FigureRow(
          start: ProseText(
            inLanguage(strings, delay['label'], delay['label_ar']) ?? '',
            style: Theme.of(context).textTheme.bodyLarge,
          ),
          end: Text(
            strings.plural('legal.shared.days', (delay['days_late'] as num?)?.toInt() ?? 0),
            style: Theme.of(context).textTheme.bodyMedium,
          ),
        ),
        ...remarksOf(context, [
          Metric.from(delay['why_none'])
              .refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
        ]),
      ],
    );
  }
}

class _Imposed extends StatelessWidget {
  const _Imposed(this.charge);

  final Json charge;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final figure = Metric.from(charge['figure']);

    return PanelRow(
      children: [
        ProseText(
          inLanguage(strings, charge['label'], charge['label_ar']) ?? '',
          style: Theme.of(context).textTheme.bodyLarge,
        ),
        FigureRow(
          start: StatusChip(
            strings('legal.taxLedger.late.imposed'),
            tone: PremierColors.of(context).negative,
          ),
          end: MetricText(figure, strong: true),
        ),
        ...remarksOf(context, [
          figure.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
        ]),
      ],
    );
  }
}
