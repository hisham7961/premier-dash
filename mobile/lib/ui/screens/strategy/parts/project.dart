/// What the feasibility engine made of a project: the plan, a worse and a better case, what the figures rest
/// on, and what would change them most. The same for a paper on going into a market, a paper on an
/// opportunity and a use of capital.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../core/money.dart' show Decimal, MoneyFormat;
import '../../../../l10n/strings.dart';
import '../../../../models/cross_border.dart' show percentText;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import 'compare.dart';
import 'said.dart';

/// How the lines of a plan are known, as `Verified 1, Quoted 2`.
String restsText(Strings strings, Object? restsOn) => Formats(strings.locale.languageCode).list([
  for (final MapEntry(key: basis, value: count) in mapOf(restsOn).entries)
    named('${strings('strategy.parts.project.bases.$basis')} $count'),
]);

/// A share that is added or taken away: `+20%`.
String changeText(Object? percent) => switch (Decimal.tryParse('$percent')) {
  null => '',
  final one => named(
    '${const MoneyFormat().format(one, decimals: placesOf(percent), signed: true)}%',
  ),
};

/// An amount inside a sentence, at the places its currency has and never fewer than were written. A nought
/// the server only filled up with is left out.
String? amountSaid(Strings strings, Object? amount, Object? currency) {
  final number = amount == null ? null : Decimal.tryParse('$amount');
  if (number == null) return null;
  final written = '$amount'.contains('.') ? '$amount'.replaceFirst(RegExp(r'0+$'), '') : '$amount';
  final places = const {'KWD', 'BHD', 'OMR', 'JOD', 'IQD', 'TND', 'LYD'}.contains(currency)
      ? 3
      : const {'JPY', 'KRW', 'VND'}.contains(currency)
      ? 0
      : 2;

  return named(
    '${const MoneyFormat().format(number, decimals: math.max(places, placesOf(written)))} '
            '${currency ?? ''}'
        .trim(),
  );
}

class ProjectFigures extends StatelessWidget {
  const ProjectFigures(this.figures, {super.key});

  /// `{currency, starts_on, months, cases, sensitivity, discount_rate, rests_on, counts_as_nought, …}`.
  final Json figures;

  /// What is planned comes first here: on a phone one card is in view at a time.
  static const _cases = ['base', 'worst', 'best'];
  static const _lines = {
    'net_cash': MetricKind.money,
    'lowest_cash': MetricKind.money,
    'payback_months': MetricKind.count,
    'npv': MetricKind.money,
    'irr': MetricKind.percent,
    'roi': MetricKind.percent,
    'profit': MetricKind.money,
    'break_even_revenue': MetricKind.money,
  };

  Object? _figure(String key, String line) =>
      mapOf(mapOf(mapOf(figures['cases'])[key])['figures'])[line];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.parts.project.$key', args);
    final cases = [
      for (final key in _cases)
        if (mapOf(figures['cases'])[key] != null) key,
    ];
    final lines = [
      for (final line in _lines.keys)
        if (cases.any((one) => _figure(one, line) != null)) line,
    ];
    final levers = rowsOf(figures['sensitivity']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        CompareCards(
          items: [
            for (final key in cases)
              Compared(
                title: t('cases.$key'),
                subtitle: switch (mapOf(mapOf(mapOf(figures['cases'])[key])['case'])['why']) {
                  final String why when why.isNotEmpty => isolated(why),
                  _ => null,
                },
                lines: [for (final line in lines) _line(strings, key, line)],
              ),
          ],
        ),
        SectionCard(child: SaidLines(_notes(strings), isQuiet: true)),
        if (levers.isNotEmpty)
          SectionCard(
            child: Folded(
              bare: true,
              title: t('sensitivity'),
              children: [
                ProseText(t('sensitivityNote'), style: Theme.of(context).textTheme.bodySmall),
                for (final lever in levers) _lever(context, strings, lever),
              ],
            ),
          ),
      ],
    );
  }

  ComparedLine _line(Strings strings, String key, String line) {
    final formats = Formats(strings.locale.languageCode);
    final label = strings('strategy.parts.project.figures.$line');
    final said = _figure(key, line);
    final metric = Metric.from(said);
    final about = strings.or('strategy.parts.project.figures.${line}Note', '');

    return ComparedLine(
      label,
      value: MetricText(metric, kind: _lines[line]!, strong: true),
      note: [
        if (line == 'lowest_cash' && metric.isAvailable)
          if (metric.meta['month'] case final String month) formats.bucket(month, 'month'),
        // Why this case has none, and not one of them somewhere.
        for (final note in figureNotes([(label, metric)], strings)) note.text,
        if (metric.isAvailable && about.isNotEmpty) about,
      ].join('\n'),
    );
  }

  List<String> _notes(Strings strings) {
    final formats = Formats(strings.locale.languageCode);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.parts.project.$key', args);
    final rate = mapOrNull(figures['discount_rate']);
    final rates = rowsOf(figures['rates']);

    return [
      if (figures['months'] case final num months)
        strings.plural('strategy.parts.project.runs', months.toInt(), {
          'from': isolated(formats.bucket(figures['starts_on'] as String?, 'month')),
        }),
      if (mapOf(figures['rests_on']).isNotEmpty)
        t('rests', {'of': restsText(strings, figures['rests_on'])}),
      rate == null
          ? t('noRate')
          : t('rate', {
              'percent': percentText(rate['percent']),
              'source': rate['source'] == null ? t('noSource') : named(rate['source']),
            }),
      if (rates.isNotEmpty)
        t('ratesOf', {
          'day': isolated(formats.date('${rates.first['on'] ?? figures['starts_on']}')),
        }),
      for (final one in rowsOf(figures['counts_as_nought']))
        ?inLanguage(strings, one['said'], one['said_ar']),
      if (figures['cases_in_order'] == false) t('notInOrder'),
    ];
  }

  Widget _lever(BuildContext context, Strings strings, Json lever) {
    final nought = Metric.from(lever['net_cash_is_nought_at']);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          Text(
            strings('strategy.parts.project.levers.${lever['lever']}'),
            style: Theme.of(context).textTheme.titleSmall,
          ),
          for (final step in rowsOf(lever['steps']))
            FigureRow(
              start: Text(changeText(step['change_percent'])),
              end: MetricText(Metric.from(step['net_cash'])),
            ),
          FigureRow(
            start: Text(strings('strategy.parts.project.noughtAt')),
            end: Text(
              nought.isAvailable
                  ? changeText(nought.raw)
                  : strings('strategy.parts.project.noNought'),
            ),
          ),
        ],
      ),
    );
  }
}
