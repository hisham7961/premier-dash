/// What penalties would come to if they kept arriving as they have, or why nobody can say.
///
/// Arithmetic over amounts already recorded, and it says so beside the line: which method was used,
/// how far off it was on the months that are over, and the rules the amounts rest on. All of it is
/// the server's; this draws it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../data/risks_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/forecast.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/forecast.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'paper_pieces.dart';
import 'form_asks.dart';
import 'risk_words.dart';

/// Every month from the first to the last, with a break where nothing was recorded: a nought there
/// would say that the month cost nothing.
List<ForecastHistoryPoint> monthsOf(Json series) {
  final months = series.keys.toList()..sort();
  if (months.isEmpty) return const [];

  final out = <ForecastHistoryPoint>[];
  var [year, month] = [for (final part in months.first.split('-')) int.parse(part)];

  for (var at = months.first; at.compareTo(months.last) <= 0;) {
    out.add(ForecastHistoryPoint(bucket: '$at-01', value: '${series[at] ?? ''}'));
    (year, month) = month == 12 ? (year + 1, 1) : (year, month + 1);
    at = '$year-${'$month'.padLeft(2, '0')}';
  }

  return out;
}

class RiskForecast extends StatefulWidget {
  const RiskForecast(this.risks, {super.key});

  final RisksRepository risks;

  @override
  State<RiskForecast> createState() => _RiskForecastState();
}

class _RiskForecastState extends State<RiskForecast> {
  int _ahead = 3;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return SectionCard(
      title: strings('legal.risk.forecast'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ChoiceMenu<int>(
            label: strings('legal.risk.ahead'),
            value: _ahead,
            choices: [
              for (final months in const [3, 6, 12])
                (months, strings.plural('legal.risk.monthsAhead', months)),
            ],
            onChanged: (months) => setState(() => _ahead = months ?? _ahead),
          ),
          const SizedBox(height: 14),
          AsyncSection<Json>(
            key: ValueKey(_ahead),
            load: () => widget.risks.forecast(foundFrom('any', today()), today(), months: _ahead),
            rows: 1,
            panel: true,
            builder: (context, answer) => _Answer(answer),
          ),
        ],
      ),
    );
  }
}

class _Answer extends StatelessWidget {
  const _Answer(this.answer);

  /// `GET /legal/entities/{entity}/penalty-forecast`, its `data`.
  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final small = theme.textTheme.bodySmall;

    final projection = mapOf(answer['projection']);
    final (currency, places) = (
      answer['currency'] as String?,
      (answer['currency_decimals'] as num?)?.toInt() ?? 3,
    );
    final history = monthsOf(mapOf(answer['series']));
    final points = rowsOf(projection['points']);
    String? said(Json of, String key) => inLanguage(strings, of[key], of['${key}_ar']);
    String money(Object? amount) =>
        figureRun(formats.money(Decimal.tryParse(amount), decimals: places), currency: currency);

    final available = projection['available'] == true && points.isNotEmpty;
    final why = switch (answer) {
      {'exposure_withheld': true} => strings('legal.risk.forecastWithheld'),
      {'unavailable_reason': final String reason} => strings('metric.reason.$reason'),
      _ when history.isEmpty => strings('legal.risk.forecastNone'),
      _ =>
        said(projection, 'reason') ??
            said(projection, 'detail') ??
            strings('metric.reason.insufficient_history'),
    };

    final remarks = [
      if ((answer['unpriceable'] as num?)?.toInt() case final left? when left > 0)
        strings.plural('legal.risk.forecastUnpriced', left),
      if (listOf(answer['banded_buckets']) case final low when low.isNotEmpty)
        strings('legal.risk.forecastLow', {
          'months': formats.list([for (final at in low) formats.bucket('$at-01', 'month')]),
        }),
      ?said(projection, 'buckets_excluded_reason'),
    ];
    final rules = [for (final rule in rowsOf(answer['rules'])) ?said(rule, 'title')];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (!available)
          ProseText(why, style: theme.textTheme.bodyMedium)
        else ...[
          ForecastChart(
            forecast: Forecast(
              history: history,
              projection: Projection.from(projection),
              grain: 'month',
              currency: currency,
              currencyDecimals: places,
            ),
          ),
          const SizedBox(height: 6),
          Text(
            '${strings('legal.risk.forecastChart')} (${isolated(currency ?? '')})',
            style: small,
          ),
          const SizedBox(height: 10),
          // A chart on a handset has no room for its figures, so the months ahead are written out.
          for (final point in points) ...[
            const Divider(),
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 9),
              child: FigureRow(
                start: Text(
                  formats.bucket('${point['bucket']}', 'month'),
                  style: theme.textTheme.bodyMedium,
                ),
                end: Column(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    Text(
                      money(point['value']),
                      style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
                    ),
                    if (point['lower'] != null && point['upper'] != null)
                      Text(
                        strings('metric.rangeSpan', {
                          'low': money(point['lower']),
                          'high': money(point['upper']),
                        }),
                        style: small,
                      ),
                  ],
                ),
              ),
            ),
          ],
        ],
        for (final remark in remarks) ...[
          const SizedBox(height: 6),
          ProseText(remark, style: small),
        ],
        if (answer['exposure_withheld'] != true)
          _How(
            notes: [
              ?said(answer, 'caveat'),
              ?said(projection, 'methodology'),
              ?said(projection, 'interval_basis'),
              if (rules.isNotEmpty)
                strings('legal.risk.forecastRules', {'rules': formats.list(rules)}),
            ],
            methods: [
              for (final one in rowsOf(projection['considered']))
                (
                  name: [
                    ?said(one, 'label'),
                    if (one['method'] == projection['method'])
                      '(${strings('legal.risk.methodUsed')})',
                  ].join(' '),
                  error: switch (mapOf(one['accuracy'])['mae']) {
                    null => strings('legal.risk.notTested'),
                    final error => money(error),
                  },
                ),
            ],
          ),
      ],
    );
  }
}

/// How it was projected, and how far each method was off on the months that are over.
class _How extends StatelessWidget {
  const _How({required this.notes, required this.methods});

  final List<String> notes;
  final List<({String name, String error})> methods;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;

    return FoldedPart(
      title: strings('legal.risk.forecastHow'),
      inset: 0,
      children: [
        for (final note in notes)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: ProseText(note, style: small),
          ),
        if (methods.isNotEmpty)
          Text(
            strings('legal.risk.averageError'),
            style: small?.copyWith(fontWeight: FontWeight.w600),
          ),
        for (final (:name, :error) in methods)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 4),
            child: FigureRow(
              start: Text(name, style: small),
              end: Text(error, style: small),
            ),
          ),
      ],
    );
  }
}
