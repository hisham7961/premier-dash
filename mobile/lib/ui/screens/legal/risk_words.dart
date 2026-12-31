/// How the risk register and the case file put their records into words and colours on a handset.
///
/// The rules are the web's (`legalRisk.js` and `penaltyTerms.js` in `resources/js/lib`). A colour
/// here only ever repeats the word beside it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart' show mapOf;
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'legal_rates.dart';
import 'period_words.dart';

/* What each menu of the register offers, the gravest or the surest first. */
const severities = ['critical', 'high', 'medium', 'low', 'none'];
const likelihoods = ['almost_certain', 'likely', 'possible', 'unlikely', 'rare'];
const standings = ['possible', 'established', 'determined'];
const evidenceKinds = [
  'document',
  'transaction',
  'filing_receipt',
  'correspondence',
  'calculation',
  'external_reference',
];

/// Where a person says a thing comes from. The assistant's own mark is not theirs to give.
const evidenceSources = ['observed', 'asserted', 'verified'];

/// The ways a risk can be over. Each needs a second person.
const waysToClose = ['resolved', 'accepted', 'withdrawn'];

/// The first day of each stretch a reader may look back over, counted from [today] as the business
/// writes it. `any` is older than any record here.
String foundFrom(String stretch, String today) {
  final [year, month, _] = [for (final part in today.split('-')) int.parse(part)];
  String first(int year, int month) => '$year-${'$month'.padLeft(2, '0')}-01';

  return switch (stretch) {
    'year' => first(year, 1),
    'quarter' => first(year, (month - 1) ~/ 3 * 3 + 1),
    'months12' => first(year - 1, month),
    _ => '2000-01-01',
  };
}

/// "Kuwait, found on 3 Nov 2026".
String whereAndWhen(Strings strings, Json risk) {
  final date = isolated(Formats(strings.locale.languageCode).date('${risk['detected_on'] ?? ''}'));
  final place = inLanguage(strings, risk['jurisdiction'], risk['jurisdiction_ar']);

  return place == null
      ? strings('legal.risk.foundOn', {'date': date})
      : strings('legal.risk.foundIn', {'place': place, 'date': date});
}

/// A risk by its title, or that its title names somebody this reader may not see.
String riskTitle(Strings strings, Json risk) => switch (titleOf(strings, risk)) {
  null => strings('legal.risk.titleWithheld'),
  final title => written(title),
};

/// The day the law gives a risk, and that it has gone where the server says so.
String? deadlineWords(Strings strings, Json risk) => risk['statutory_deadline'] == null
    ? null
    : together(strings, [
        '${strings('legal.risk.deadline')}: '
            '${isolated(Formats(strings.locale.languageCode).date('${risk['statutory_deadline']}'))}',
        if (risk['is_overdue'] == true) strings('legal.risk.passed'),
      ]);

/// What one risk costs, or null where nobody has an amount for it or this reader may not see it.
Metric? penaltyOf(Json risk) =>
    risk['exposure_withheld'] == true || mapOf(risk['penalty'])['currency'] == null
    ? null
    : Metric.from(mapOf(risk['penalty'])['figure']);

/// What the amount rests on. One worked out from a rule carries the mark of an estimate already; the others need a word.
String? basisWords(Strings strings, Json risk) => switch (mapOf(risk['penalty'])['basis']) {
  null || 'expected' => null,
  final basis => strings('legal.risk.penaltyBasis.$basis'),
};

/// A figure inside a sentence of ours. One known only between two bounds shows both.
String amountIn(Strings strings, Object? metric) {
  final figure = metric is Metric ? metric : Metric.from(metric);
  final formats = Formats(strings.locale.languageCode);
  String written(Object? value) => figureRun(
    formats.money(Decimal.tryParse(value), decimals: figure.displayDecimals ?? 3),
    currency: figure.currency,
  );

  if (figure.isRange) {
    return strings('metric.rangeSpan', {'low': written(figure.low), 'high': written(figure.high)});
  }

  return figure.decimal == null ? strings('metric.unavailable') : written(figure.raw);
}

/// What a penalty rule charges, in one line: "100.000 KWD for each month, no more than
/// 1,200.000 KWD". The figures are the server's; this only puts words around them.
String? termsInWords(Strings strings, Json? terms) {
  if (terms == null) return null;

  final charge = terms['charge'] == 'amount'
      ? amountIn(strings, terms['amount_figure'])
      : strings('legal.risk.terms.shareOf', {
          'share': percentOf(terms['percentage']),
          'base':
              inLanguage(strings, terms['charged_on_label'], terms['charged_on_label_ar']) ??
              strings('legal.risk.terms.unsaidBase'),
        });
  final often = chargeText(strings, charge, terms['per']);

  return terms['cap'] == null
      ? often
      : strings('legal.risk.terms.upTo', {
          'charge': often,
          'cap': terms['cap_figure'] == null
              ? percentOf(terms['cap'])
              : amountIn(strings, terms['cap_figure']),
        });
}

/// Something the rule turns on is open, so only an authority's own decision confirms it as it stands.
bool ruleIsOpen(Json risk) {
  final about = mapOf(risk['applicability']);

  return about['rule'] != null && about['answer'] != 'matched';
}

/// How loudly a severity is said. The word stands with the colour everywhere.
Color? severityTone(BuildContext context, Object? severity) =>
    toneColor(context, switch (severity) {
      'critical' => Urgency.danger,
      'high' => Urgency.warning,
      'medium' => Urgency.info,
      _ => null,
    });

/// How bad a risk is, how sure anybody is of it, and that the assistant only proposed it.
class RiskMarks extends StatelessWidget {
  const RiskMarks(this.risk, {super.key});

  final Json risk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (severity, standing) = (risk['severity'], risk['determination']);

    return Wrap(
      spacing: 6,
      runSpacing: 6,
      children: [
        if (severity != null)
          StatusChip(
            strings('legal.risk.severity.$severity'),
            tone: severityTone(context, severity),
          ),
        if (risk['is_proposal'] == true)
          StatusChip(strings('legal.risk.proposed'), tone: PremierColors.of(context).brand)
        else if (standing != null)
          StatusChip(
            strings('legal.risk.determination.$standing'),
            tone: toneColor(context, switch (standing) {
              'determined' => Urgency.danger,
              'established' => Urgency.warning,
              _ => null,
            }),
          ),
      ],
    );
  }
}

/// What one risk costs, and what that figure rests on.
///
/// An amount this reader may not see is withheld by name, because a blank would read as nothing to
/// pay. One worked out from a rule carries the mark of an estimate already; the others need a word.
class PenaltyAmount extends StatelessWidget {
  const PenaltyAmount(this.risk, {super.key, this.labelled = false});

  final Json risk;

  /// Says what is missing where there is no amount, for a line nothing else names. An amount needs
  /// no name.
  final bool labelled;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final penalty = risk['penalty'];
    final said = switch (penalty) {
      _ when risk['exposure_withheld'] == true => strings('legal.risk.withheld'),
      {'currency': final Object? currency} when currency != null => null,
      _ => strings('legal.risk.noAmount'),
    };

    if (said != null) {
      return Text(
        labelled ? '${strings('legal.risk.penalty')}: $said' : said,
        style: labelled ? theme.textTheme.bodySmall : theme.textTheme.bodyMedium,
      );
    }

    final basis = (penalty as Map)['basis'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        MetricText(
          Metric.from(penalty['figure']),
          style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w500),
        ),
        if (basis != null && basis != 'expected')
          Text(strings('legal.risk.penaltyBasis.$basis'), style: theme.textTheme.bodySmall),
      ],
    );
  }
}

/// The day the law gives a risk, and that it has gone.
class LegalDeadline extends StatelessWidget {
  const LegalDeadline(this.risk, {super.key, this.labelled = true});

  final Json risk;

  /// Left out where the line it stands on is already named so.
  final bool labelled;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final day = risk['statutory_deadline'];
    final late = risk['is_overdue'] == true;

    return Text.rich(
      TextSpan(
        children: [
          if (labelled) TextSpan(text: '${strings('legal.risk.deadline')}: '),
          TextSpan(
            text: day == null
                ? strings('legal.risk.noDeadline')
                : isolated(formatsOf(context).date('$day')),
          ),
          if (day != null && late)
            TextSpan(
              text: '${strings.isArabic ? '،' : ','} ${strings('legal.risk.passed')}',
              style: TextStyle(
                color: PremierColors.of(context).negative,
                fontWeight: FontWeight.w500,
              ),
            ),
        ],
      ),
      // Beside facts that name themselves it is one more of them.
      style: labelled ? theme.textTheme.bodySmall : theme.textTheme.bodyLarge,
    );
  }
}
