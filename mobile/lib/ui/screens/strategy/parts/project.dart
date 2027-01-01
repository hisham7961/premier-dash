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
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/forecast.dart';
import '../../../widgets/primitives.dart';
import 'charts.dart' show Swing;
import 'lights.dart';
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
/// the server only filled up with is left out. What was worked out from it at a rate ([isWorkedOut]) has no places of its
/// own: it takes those of its currency, unless nothing would be left of it.
String? amountSaid(Strings strings, Object? amount, Object? currency, {bool isWorkedOut = false}) {
  final number = amount == null ? null : Decimal.tryParse('$amount');
  if (number == null) return null;
  final written = '$amount'.contains('.') ? '$amount'.replaceFirst(RegExp(r'0+$'), '') : '$amount';
  final places = placesOfCurrency(currency);
  final isSeen = (num.tryParse('$amount') ?? 0).abs() * math.pow(10, places) >= 1;
  final decimals = isWorkedOut && isSeen ? places : math.max(places, placesOf(written));

  return named(
    '${const MoneyFormat().format(number, decimals: decimals)} '
            '${currency ?? ''}'
        .trim(),
  );
}

/// The figure of a way in one of its three cases: `worst`, `base` or `best`.
Json figureIn(Json? way, String its, Object? measure) =>
    mapOf(mapOf(mapOf(mapOf(way?['cases'])[its])['figures'])['$measure']);

/// How a figure of a way is written: money, a share of what was put in, or months.
Measure measureOf(Object? measure, Object? currency) => switch (measure) {
  'irr' || 'roi' => const Measure(unit: '%'),
  'payback_months' => const Measure(),
  _ => Measure(currency: '${currency ?? ''}', decimals: placesOfCurrency(currency)),
};

/// The figures of a plan, in the order they are read.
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

/// What is left at the end leads, as planned, worse and better on one scale; hatched, for none of it has happened. Every
/// other figure is a row: as it is planned, and under it where it comes to in the two other cases. Nothing is swiped, so
/// that no case is out of sight. What the figures rest on, and what would change them, comes last.
class ProjectFigures extends StatelessWidget {
  const ProjectFigures(this.figures, {super.key, this.title, this.about});

  /// `{currency, starts_on, months, cases, sensitivity, discount_rate, rests_on, counts_as_nought, …}`.
  final Json figures;

  /// The name of the rows under what is left in the end, and what is said once for all of them.
  final String? title;
  final String? about;

  static const _cases = ['base', 'worst', 'best'];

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
      for (final line in projectLines.keys)
        if (cases.any((one) => figureIn(figures, one, line).isNotEmpty)) line,
    ];
    final levers = rowsOf(figures['sensitivity']);
    final leads = lines.firstOrNull == 'net_cash';
    // The first of what is missing stands with the figure it makes less sure. All of it is behind the fold.
    final gaps = gapsOfProject(strings, figures).take(2);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (leads)
          Tile(
            title: t('figures.net_cash'),
            about: t('figures.net_cashNote'),
            beside: EstimateMark(strings('metric.estimate')),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Bars([
                  for (final key in cases) _bar(context, strings, key),
                ], measure: measureOf('net_cash', figures['currency'])),
                quietly(context, [..._missing(strings, cases, 'net_cash'), ...gaps]),
              ],
            ),
          ),
        RowPanel(
          title: title ?? (leads ? null : t('cases.${cases.firstOrNull ?? 'base'}')),
          about: about,
          children: [
            for (final line in lines)
              if (line != 'net_cash') _line(context, strings, cases, line),
            FoldRow(
              name: strings('strategy.chances.phone.paper.how'),
              within: (context) => quietly(context, notesOfProject(strings, figures)),
            ),
            if (levers.isNotEmpty)
              FoldRow(name: t('sensitivity'), within: (_) => ProjectLevers(figures)),
          ],
        ),
      ],
    );
  }

  Bar _bar(BuildContext context, Strings strings, String key) {
    final value = Decimal.tryParse('${figureIn(figures, key, 'net_cash')['value']}');

    return Bar(
      strings('strategy.parts.project.cases.$key'),
      value,
      isNotYet: true,
      news: value != null && value.negative ? context.hues.coral.hue : null,
      about: switch (mapOf(mapOf(mapOf(figures['cases'])[key])['case'])['why']) {
        final String why when why.isNotEmpty => isolated(why),
        _ => null,
      },
    );
  }

  /// Why the plan has none, and where one of the other cases has none: each reason once, with the cases it is about
  /// where it is not all of them. A line that [tells] which one is not known leads a single reason itself.
  List<String> _missing(Strings strings, List<String> cases, String line, {bool tells = false}) {
    final notes = figureNotes([
      for (final key in cases)
        if (figureIn(figures, key, line) case final one when one.isNotEmpty)
          (strings('strategy.parts.project.cases.$key'), Metric.from(one)),
    ], strings);

    return [for (final note in notes) tells && notes.length == 1 ? note.text : note.said(strings)];
  }

  Widget _line(BuildContext context, Strings strings, List<String> cases, String line) {
    final formats = Formats(strings.locale.languageCode);
    final metric = Metric.from(figureIn(figures, cases.first, line));
    final measure = measureOf(line, figures['currency']);
    final about = strings.or('strategy.parts.project.figures.${line}Note', '');
    String said(String key) =>
        switch (Decimal.tryParse('${figureIn(figures, key, line)['value']}')) {
          null => strings('strategy.parts.notKnown'),
          final value => isolated(measure.write(value)),
        };
    final others = cases.skip(1).toList();
    final differ = others.any((key) => said(key) != said(cases.first));

    return EntryRow(
      name: strings('strategy.parts.project.figures.$line'),
      about: line == 'lowest_cash' && metric.isAvailable && metric.meta['month'] is String
          ? isolated(formats.bucket(metric.meta['month'] as String, 'month'))
          : null,
      figure: Figure(metric, kind: projectLines[line]!, marked: false),
      beneath: quietly(context, [
        if (differ)
          for (final key in others) '${strings('strategy.parts.project.cases.$key')}: ${said(key)}',
        ..._missing(strings, cases, line, tells: true),
        if (metric.isAvailable && about.isNotEmpty) about,
      ]),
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
    ...gapsOfProject(strings, figures),
  ];
}

/// What the plan leaves out and counts as nought, and that its cases do not lie as they should: no figure of it is firmer
/// than that.
List<String> gapsOfProject(Strings strings, Json figures) => [
  for (final one in rowsOf(figures['counts_as_nought']))
    ?inLanguage(strings, one['said'], one['said_ar']),
  if (figures['cases_in_order'] == false) strings('strategy.parts.project.notInOrder'),
];

/// What would change the outcome most: each thing alone, as the stretch the result moves over, all of them on one scale,
/// so that the longest is the one to look after. Coral lies under the plan, teal over it. How far it may go until nothing
/// is left stands at the end of the row, what each step comes to under it.
class ProjectLevers extends StatelessWidget {
  const ProjectLevers(this.figures, {super.key});

  final Json figures;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final levers = rowsOf(figures['sensitivity']);
    final base = figureIn(figures, 'base', 'net_cash')['value'];
    final planned = amountSaid(strings, base, figures['currency']);
    final all = [
      for (final lever in levers) ..._amounts(lever),
      if (base != null) ?double.tryParse('$base'),
    ];
    final scale = all.isEmpty ? null : (all.reduce(math.min), all.reduce(math.max));
    final isSaidOnce =
        levers.length > 1 &&
        levers.every((lever) => Metric.from(lever['net_cash_is_nought_at']).isAvailable);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        quietly(context, [
          strings('strategy.parts.project.sensitivityNote'),
          if (planned != null) '${strings('strategy.parts.project.cases.base')}: $planned',
        ]),
        if (isSaidOnce)
          // Over the column it speaks of. Whoever hears a row hears it with the figure there.
          ExcludeSemantics(
            child: Padding(
              // As far in as the figures end, beside the sign that opens a row.
              padding: const EdgeInsetsDirectional.only(top: Space.two, end: Space.five),
              child: Text(
                strings('strategy.parts.project.noughtAt'),
                style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                textAlign: TextAlign.end,
              ),
            ),
          ),
        for (final lever in levers)
          _lever(context, strings, lever, scale, double.tryParse('$base'), isSaidOnce: isSaidOnce),
      ],
    );
  }

  /// What is left at the end after each of its steps, as far as it is known.
  static List<double> _amounts(Json lever) => [
    for (final step in rowsOf(lever['steps']))
      if (mapOf(step['net_cash'])['value'] case final value?) ?double.tryParse('$value'),
  ];

  Widget _lever(
    BuildContext context,
    Strings strings,
    Json lever,
    (double, double)? scale,
    double? planned, {
    required bool isSaidOnce,
  }) {
    final nought = Metric.from(lever['net_cash_is_nought_at']);
    final noughtAt = strings('strategy.parts.project.noughtAt');
    final amounts = _amounts(lever);

    return FoldRow(
      name: strings('strategy.parts.project.levers.${lever['lever']}'),
      figure: isSaidOnce
          ? Text(
              changeText(nought.raw),
              semanticsLabel: '$noughtAt ${changeText(nought.raw)}',
              style: EntryRow.figureStyle(context),
              textDirection: TextDirection.ltr,
              maxLines: 1,
            )
          : null,
      figureText: nought.isAvailable ? changeText(nought.raw) : null,
      under: nought.isAvailable && !isSaidOnce ? noughtAt : null,
      about: nought.isAvailable ? null : strings('strategy.parts.project.noNought'),
      beneath: amounts.isEmpty || scale == null
          ? null
          : ExcludeSemantics(
              child: Swing(amounts, scale: scale, planned: planned),
            ),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final step in rowsOf(lever['steps']))
            FigureRow(
              start: Text(changeText(step['change_percent'])),
              end: Figure(Metric.from(step['net_cash']), marked: false),
            ),
          quietly(context, {
            for (final note in figureNotes([
              for (final step in rowsOf(lever['steps']))
                (changeText(step['change_percent']), Metric.from(step['net_cash'])),
            ], strings))
              note.said(strings),
          }),
        ],
      ),
    );
  }
}

/// The money that has come together, month by month, and in a sentence where it is lowest.
class ProjectCash extends StatelessWidget {
  const ProjectCash(
    this.figures, {
    super.key,
    this.title,
    this.note,
    this.how = const [],
    this.isWithin = false,
  });

  /// The figures of a plan. What is drawn is the case that is planned.
  final Json figures;
  final String? title;
  final String? note;

  /// How it is worked out, sentence by sentence.
  final List<String> how;

  /// It stands in a piece that says the lowest and the last sum itself: the drawing alone, on that ground.
  final bool isWithin;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final small = Theme.of(context).textTheme.bodySmall;
    // Month nought is the start itself and has no month of its own: what is spent then is in the first sum.
    final months = [
      for (final month in rowsOf(mapOf(mapOf(figures['cases'])['base'])['months']))
        if ('${month['month'] ?? ''}'.isNotEmpty) month,
    ];
    final known = [
      for (final month in months)
        if (month['cash_so_far'] != null) month,
    ];
    final unknown = months.where((one) => one['cash_so_far'] == null).firstOrNull;
    String month(Json one) => isolated(formats.bucket(one['month'] as String?, 'month'));
    String? sum(Json one) => amountSaid(strings, one['cash_so_far'], figures['currency']);
    double at(Json one) => double.parse('${one['cash_so_far']}');

    final drawn = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        if (known.isEmpty)
          ProseText(strings('strategy.parts.notKnown'))
        else ...[
          if (isWithin)
            const SizedBox.shrink()
          else if (known.reduce((one, other) => at(other) < at(one) ? other : one)
              case final lowest)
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
              waitsForFinger: isWithin,
              atRest: isWithin && how.isNotEmpty ? ProseText(how.join(' '), style: small) : null,
              forecast: Forecast.from({
                'data': {
                  'history': [
                    for (final one in known)
                      // A plan is no measurement: each month of it is somebody's estimate.
                      {'bucket': one['month'], 'value': one['cash_so_far'], 'state': 'estimated'},
                  ],
                },
                'meta': {
                  'grain': 'month',
                  'currency': figures['currency'],
                  'currency_decimals': placesOfCurrency(figures['currency']),
                },
              }),
            ),
          if (!isWithin || known.length < 2)
            for (final words in how) ProseText(words, style: small),
        ],
      ],
    );

    return isWithin ? drawn : SectionCard(title: title, subtitle: note, child: drawn);
  }
}
