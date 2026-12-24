/// What the feasibility engine made of a piece of work or a use of capital: the plan, a worse and a better
/// case, what the figures rest on, and what would change them most.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../parts/compare.dart';
import '../parts/said.dart' show SaidLines;
import 'plans_words.dart';

const projectLines = {
  'net_cash': MetricKind.money,
  'lowest_cash': MetricKind.money,
  'payback_months': MetricKind.count,
  'npv': MetricKind.money,
  'irr': MetricKind.percent,
  'roi': MetricKind.percent,
  'profit': MetricKind.money,
  'break_even_revenue': MetricKind.money,
};

class Calculation extends StatelessWidget {
  const Calculation(this.figures, {super.key});

  /// `{currency, starts_on, months, cases, sensitivity, discount_rate, rests_on, counts_as_nought, …}`.
  final Json figures;

  Json _case(String key) => mapOf(mapOf(figures['cases'])[key]);

  Object? _figure(String key, String line) => mapOf(_case(key)['figures'])[line];

  @override
  Widget build(BuildContext context) {
    // What is planned comes first: on a phone one card is in view at a time.
    final cases = [
      for (final key in const ['base', 'worst', 'best'])
        if (_case(key).isNotEmpty) key,
    ];
    final lines = [
      for (final line in projectLines.keys)
        if (cases.any((one) => _figure(one, line) != null)) line,
    ];
    final levers = rowsOf(figures['sensitivity']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: [
        CompareCards(
          items: [
            for (final key in cases)
              Compared(
                title: say(context, 'project.cases.$key'),
                subtitle: asSaid(mapOf(_case(key)['case'])['why']),
                lines: [for (final line in lines) _line(context, key, line)],
              ),
          ],
        ),
        SaidLines(_notes(context), isQuiet: true),
        if (levers.isNotEmpty)
          Folded(
            bare: true,
            title: say(context, 'project.sensitivity'),
            children: [
              PageNote(say(context, 'project.sensitivityNote')),
              for (final lever in levers) _lever(context, lever),
            ],
          ),
      ],
    );
  }

  ComparedLine _line(BuildContext context, String key, String line) {
    final label = say(context, 'project.figures.$line');
    final metric = Metric.from(_figure(key, line));

    return ComparedLine(
      label,
      value: MetricText(metric, kind: projectLines[line]!, strong: true),
      note: beneath([
        if (line == 'lowest_cash' && metric.isAvailable)
          if (metric.meta['month'] case final String month)
            isolated(formatsOf(context).bucket(month, 'month')),
        // Why this case has none, and not one of them somewhere.
        for (final note in figureNotes([(label, metric)], Strings.of(context))) note.text,
        if (metric.isAvailable && const {'net_cash', 'lowest_cash', 'npv'}.contains(line))
          say(context, 'project.figures.${line}Note'),
      ]),
    );
  }

  List<String> _notes(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final rate = mapOrNull(figures['discount_rate']);
    final rates = rowsOf(figures['rates']);

    return [
      if (figures['months'] case final num months)
        sayMany(context, 'project.runs', months, {
          'from': isolated(formats.bucket('${figures['starts_on']}', 'month')),
        }),
      if (mapOf(figures['rests_on']) case final rests when rests.isNotEmpty)
        say(context, 'project.rests', {
          'of': formats.list([
            for (final MapEntry(key: basis, value: count) in rests.entries)
              '${say(context, 'project.bases.$basis')} ${isolated('$count')}',
          ]),
        }),
      rate == null
          ? say(context, 'project.noRate')
          : say(context, 'project.rate', {
              'percent': shareIn(context, rate['percent']),
              'source': asSaid(rate['source']) ?? say(context, 'project.noSource'),
            }),
      if (rates.isNotEmpty)
        say(context, 'project.ratesOf', {
          'day': isolated(
            dayOf(context, rates.first['on'] ?? figures['starts_on']) ?? notKnown(context),
          ),
        }),
      for (final one in rowsOf(figures['counts_as_nought']))
        ?inLanguage(strings, one['said'], one['said_ar']),
      if (figures['cases_in_order'] == false) say(context, 'project.notInOrder'),
    ];
  }

  Widget _lever(BuildContext context, Json lever) {
    final nought = Metric.from(lever['net_cash_is_nought_at']);
    final steps = [
      for (final step in rowsOf(lever['steps']))
        (signedShare(context, step['change_percent']), Metric.from(step['net_cash'])),
    ];

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          Text(
            say(context, 'project.levers.${lever['lever']}'),
            style: Theme.of(context).textTheme.titleSmall,
          ),
          for (final (change, cash) in steps) FigureRow(start: Text(change), end: MetricText(cash)),
          SaidLines(notesOf(Strings.of(context), steps), isQuiet: true),
          FigureRow(
            start: Text(say(context, 'project.noughtAt')),
            end: Text(
              nought.isAvailable
                  ? signedShare(context, nought.raw)
                  : say(context, 'project.noNought'),
            ),
          ),
        ],
      ),
    );
  }
}
