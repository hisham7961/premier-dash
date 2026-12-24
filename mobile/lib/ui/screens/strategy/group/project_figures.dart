/// What the feasibility engine made of a project: the plan beside a better and a worse case, what the figures
/// rest on, and what each lever would change. The cases stand side by side and are never drawn into one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../parts/compare.dart';
import '../parts/said.dart';
import 'group_words.dart';

class ProjectFigures extends StatelessWidget {
  const ProjectFigures(this.figures, {super.key});

  /// `{currency, starts_on, months, cases, sensitivity?, discount_rate, rests_on, counts_as_nought, …}`.
  final Json figures;

  static const _lines = <(String, MetricKind)>[
    ('net_cash', MetricKind.money),
    ('lowest_cash', MetricKind.money),
    ('payback_months', MetricKind.count),
    ('npv', MetricKind.money),
    ('irr', MetricKind.percent),
    ('roi', MetricKind.percent),
    ('profit', MetricKind.money),
    ('break_even_revenue', MetricKind.money),
  ];

  static const _explained = {'net_cash', 'lowest_cash', 'npv'};

  Json _case(String key) => mapOf(mapOf(figures['cases'])[key]);

  Object? _figure(String key, String line) => mapOf(_case(key)['figures'])[line];

  @override
  Widget build(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => told(context, 'project.$key', args);
    final cases = [
      for (final key in const ['worst', 'base', 'best'])
        if (_case(key).isNotEmpty) key,
    ];
    final lines = [
      for (final line in _lines)
        if (cases.any((key) => _figure(key, line.$1) != null)) line,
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
                title: t('cases.$key'),
                subtitle: switch (mapOf(_case(key)['case'])['why']) {
                  final String why when why.isNotEmpty => isolated(why),
                  _ => null,
                },
                lines: [
                  for (final (line, kind) in lines)
                    ComparedLine(
                      t('figures.$line'),
                      value: MetricText(Metric.from(_figure(key, line)), kind: kind, strong: true),
                      note: [
                        if (line == 'lowest_cash')
                          ?monthTold(context, mapOf(mapOf(_figure(key, line))['meta'])['month']),
                        if (_explained.contains(line)) t('figures.${line}Note'),
                      ].join(Strings.of(context).isArabic ? '، ' : '. ').orNull,
                    ),
                ],
              ),
          ],
        ),
        SaidLines(_notes(context, cases), isQuiet: true),
        if (levers.isNotEmpty)
          Folded(
            title: t('sensitivity'),
            children: [
              ProseText(t('sensitivityNote'), style: Theme.of(context).textTheme.bodySmall),
              for (final one in levers) _lever(context, one),
            ],
          ),
      ],
    );
  }

  /// Said once beneath, whichever cases it is true of.
  List<String> _notes(BuildContext context, List<String> cases) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => told(context, 'project.$key', args);
    final (rests, rate, rates) = (
      mapOf(figures['rests_on']),
      mapOrNull(figures['discount_rate']),
      rowsOf(figures['rates']),
    );

    return [
      if (figures['months'] case final int months)
        toldOf(context, 'project.runs', months, {
          'from': monthTold(context, figures['starts_on']) ?? notKnown(context),
        }),
      if (rests.isNotEmpty)
        t('rests', {
          'of': formats.list([
            for (final MapEntry(key: basis, value: count) in rests.entries)
              '${t('bases.$basis')} ${formats.count(shareOf(count))}',
          ]),
        }),
      if (rate == null)
        t('noRate')
      else
        t('rate', {
          'percent': valueText(strings, rate['percent'], 'percent'),
          'source': switch (rate['source']) {
            final String from when from.isNotEmpty => isolated(from),
            _ => t('noSource'),
          },
        }),
      if (rates.isNotEmpty)
        t('ratesOf', {'day': formats.date((rates.first['on'] ?? figures['starts_on']) as String?)}),
      for (final key in cases)
        for (final (line, _) in _lines)
          if (_figure(key, line) case final figure?)
            ?Metric.from(figure).refusalText(strings.isArabic, strings.or, notKnown(context)),
      for (final one in rowsOf(figures['counts_as_nought']))
        ?inLanguage(strings, one['said'], one['said_ar']),
      if (figures['cases_in_order'] == false) t('notInOrder'),
    ];
  }

  Widget _lever(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final nought = Metric.from(one['net_cash_is_nought_at']);
    String by(Object? change) {
      final share = shareOf(change) ?? 0;

      return isolated('${share > 0 ? '+' : ''}${valueText(strings, change, 'percent') ?? ''}');
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const SizedBox(height: 10),
        Text(
          told(context, 'project.levers.${one['lever']}'),
          style: Theme.of(context).textTheme.titleSmall,
        ),
        for (final step in rowsOf(one['steps']))
          FactRow(by(step['change_percent']), child: MetricText(Metric.from(step['net_cash']))),
        FactRow(
          told(context, 'project.noughtAt'),
          value: nought.isAvailable ? by(nought.raw) : told(context, 'project.noNought'),
          quiet: !nought.isAvailable,
        ),
      ],
    );
  }
}

extension on String {
  String? get orNull => isEmpty ? null : this;
}
