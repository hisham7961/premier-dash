/// What changed rules would come to for one company, below the figure for all of it: each tax that
/// moves, each rule, and the changes nobody can put an amount on with the reason.
///
/// The last list is as much an answer as the figure. A changed limit or penalty has an unknown cost,
/// and without its line the figure above would read as the whole of it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'legal_rates.dart';
import 'paper_pieces.dart';

/// What the figures of a change were worked out on: recorded sales, or records of more kinds.
String costScope(BuildContext context, Json figure) {
  final onSales = rowsOf(figure['taxes']).every((tax) => tax['on_sales'] == true);

  return Strings.of(context)(onSales ? 'legal.change.costOver' : 'legal.change.costOn', {
    'period': _span(context, figure['period']) ?? '',
  });
}

String? _span(BuildContext context, Object? period) =>
    formatsOf(context).range(mapOf(period)['from'] as String?, mapOf(period)['to'] as String?);

class CostParts extends StatelessWidget {
  const CostParts(this.figure, {super.key, this.rules = const {}});

  /// `figure` of `/legal/changes/{id}/impact`, or of one company of a version's impact.
  final Json figure;

  /// The rules as the page around it names them, by version.
  final Map<String, Json> rules;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final taxes = rowsOf(figure['taxes']);
    final onSales = taxes.every((tax) => tax['on_sales'] == true);
    final ofOnePeriod = {for (final tax in taxes) _span(context, tax['period'])}.length < 2;
    final moves = rowsOf(figure['rules']);
    final without = rowsOf(figure['without_an_amount']);

    String nameOfRule(Json rule) => isolated(
      titleIn(strings, rules['${rule['rule_version_id']}']) ??
          titleIn(strings, rule) ??
          '${rule['rule_key']}',
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (figure['law_of'] case final String day)
          ProseText(
            strings('legal.change.costLaw', {'day': formatsOf(context).date(day)}),
            style: small,
          ),
        for (final tax in taxes)
          FigureStrip(
            title: strings('legal.change.costTaxIn', {
              'tax': named(inLanguage(strings, tax['label'], tax['label_ar'])),
              'place': named(nameOf(strings, tax['place'])),
            }),
            subtitle: ofOnePeriod ? null : _span(context, tax['period']),
            figures: [
              StripFigure(strings('legal.change.costNow'), Metric.from(tax['now'])),
              StripFigure(strings('legal.change.costThen'), Metric.from(tax['then'])),
              StripFigure(
                strings('legal.change.difference'),
                Metric.from(tax['difference']),
                signed: true,
              ),
            ],
          ),
        for (final rule in moves)
          FigureStrip(
            title: nameOfRule(rule),
            // A rule of a country about the taxes of its parts moves several of them.
            subtitle: [
              if (moves.where((one) => one['rule_version_id'] == rule['rule_version_id']).length >
                  1)
                if (nameOf(strings, rule['place']) case final String place) named(place),
              _wording(strings, rule),
            ].join('\n'),
            figures: [
              StripFigure(
                strings(onSales ? 'legal.change.base' : 'legal.change.costBase'),
                Metric.from(rule['base']),
              ),
              StripFigure(
                strings('legal.change.difference'),
                Metric.from(rule['difference']),
                signed: true,
              ),
            ],
          ),
        if (moves.any((rule) => rule['by_itself'] == true))
          ProseText(strings('legal.change.costAlone'), style: small),
        if (without.isNotEmpty)
          Panel(
            title: strings('legal.change.costWithout'),
            rows: [
              for (final rule in without)
                PanelRow(
                  children: [
                    Text(nameOfRule(rule), style: Theme.of(context).textTheme.bodyLarge),
                    ProseText(saidOf(strings, rule['why']) ?? '', style: small),
                    if (saidOf(strings, rule['move']) case final move?) Text(move, style: small),
                  ],
                ),
            ],
          ),
      ],
    );
  }

  /// A rate that goes from one to another, or both wordings where more than the rate is said.
  static String _wording(Strings strings, Json rule) {
    final (was, becomes) = (rule['rate_now'], rule['rate_proposed']);
    final (saidNow, saidThen) = (
      saidOf(strings, rule['said_now']),
      saidOf(strings, rule['said_proposed']),
    );
    bool plain(String? said, Object? rate) => said == null || said == '$rate%';

    if (was != null &&
        becomes != null &&
        '$was' != '$becomes' &&
        plain(saidNow, was) &&
        plain(saidThen, becomes)) {
      return strings('legal.change.rateMove', {'now': percentOf(was), 'then': percentOf(becomes)});
    }

    String words(String? said, Object? rate) => said != null
        ? isolateFiguresInProse(said)
        : (rate == null ? strings('legal.change.costNone') : percentOf(rate));

    return strings('legal.change.costMove', {
      'now': words(saidNow, was),
      'then': words(saidThen, becomes),
    });
  }
}
