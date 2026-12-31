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
import '../../../../models/forecast.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/forecast.dart';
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

/// How finely an amount in this currency is written.
int placesOfCurrency(Object? currency) =>
    const {'KWD', 'BHD', 'OMR', 'JOD', 'IQD', 'TND', 'LYD'}.contains(currency)
    ? 3
    : const {'JPY', 'KRW', 'VND'}.contains(currency)
    ? 0
    : 2;

/// An amount inside a sentence, at the places its currency has and never fewer than were written. A nought
/// the server only filled up with is left out.
String? amountSaid(Strings strings, Object? amount, Object? currency) {
  final number = amount == null ? null : Decimal.tryParse('$amount');
  if (number == null) return null;
  final written = '$amount'.contains('.') ? '$amount'.replaceFirst(RegExp(r'0+$'), '') : '$amount';
  final places = placesOfCurrency(currency);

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
      spacing: Space.two,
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
        SectionCard(child: SaidLines(notesOfProject(strings, figures), isQuiet: true)),
        if (levers.isNotEmpty)
          SectionCard(
            child: Folded(bare: true, title: t('sensitivity'), children: [ProjectLevers(figures)]),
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
}

/// What the figures of a plan rest on, sentence by sentence.
List<String> notesOfProject(Strings strings, Json figures) {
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
      t('ratesOf', {'day': isolated(formats.date('${rates.first['on'] ?? figures['starts_on']}'))}),
    for (final one in rowsOf(figures['counts_as_nought']))
      ?inLanguage(strings, one['said'], one['said_ar']),
    if (figures['cases_in_order'] == false) t('notInOrder'),
  ];
}

/// What would change the outcome most: each thing alone, a step at a time, and where nothing is left.
class ProjectLevers extends StatelessWidget {
  const ProjectLevers(this.figures, {super.key});

  final Json figures;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ProseText(
          strings('strategy.parts.project.sensitivityNote'),
          style: Theme.of(context).textTheme.bodySmall,
        ),
        for (final lever in rowsOf(figures['sensitivity'])) _lever(context, strings, lever),
      ],
    );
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

/// The money that has come together, month by month, and in a sentence where it is lowest.
class ProjectCash extends StatelessWidget {
  const ProjectCash(this.figures, {super.key, required this.title, this.note, this.how = const []});

  /// The figures of a plan. What is drawn is the case that is planned.
  final Json figures;
  final String title;
  final String? note;

  /// How it is worked out, sentence by sentence.
  final List<String> how;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final small = Theme.of(context).textTheme.bodySmall;
    // Month nought is the start itself and has no month of its own: what is spent then is in the first sum.
    final months = [
      for (final month in rowsOf(mapOf(mapOf(figures['cases'])['base'])['months']))
        if (month['month'] != null) month,
    ];
    final known = [
      for (final month in months)
        if (month['cash_so_far'] != null) month,
    ];
    final unknown = months.where((one) => one['cash_so_far'] == null).firstOrNull;
    String month(Json one) => isolated(formats.bucket(one['month'] as String?, 'month'));
    String? sum(Json one) => amountSaid(strings, one['cash_so_far'], figures['currency']);
    double at(Json one) => double.parse('${one['cash_so_far']}');

    return SectionCard(
      title: title,
      subtitle: note,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          if (known.isEmpty)
            ProseText(strings('strategy.parts.notKnown'))
          else ...[
            if (known.reduce((one, other) => at(other) < at(one) ? other : one) case final lowest)
              ProseText(
                strings('strategy.parts.project.phone.cashSays', {
                  'month': month(lowest),
                  'amount': sum(lowest),
                  'last': month(known.last),
                  'end': sum(known.last),
                }),
              ),
            if (unknown != null)
              ProseText(
                strings('strategy.parts.project.phone.cashUnknown', {'month': month(unknown)}),
              ),
            if (known.length > 1)
              ForecastChart(
                forecast: Forecast.from({
                  'data': {
                    'history': [
                      for (final one in known)
                        // A plan is no measurement: each month of it is somebody's estimate.
                        {'bucket': one['month'], 'value': one['cash_so_far'], 'state': 'estimated'},
                    ],
                  },
                  'meta': const {'grain': 'month'},
                }),
              ),
            for (final words in how) ProseText(words, style: small),
          ],
        ],
      ),
    );
  }
}
