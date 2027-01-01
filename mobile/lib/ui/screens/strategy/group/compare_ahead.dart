/// The months to come of each company by itself, carried on from its own past: what the last of them comes to beside
/// its name, its months on one line under it, and the whole drawing with its bounds where it is opened.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/forecast.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/forecast.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../parts/charts.dart' show MonthsRun;
import '../parts/said.dart';
import 'compare_regions.dart' show rowsWithout;
import 'group_words.dart';

class WhatTheyExpect extends StatelessWidget {
  const WhatTheyExpect(this.answer, {super.key, this.company, required this.picks});

  final Json answer;
  final Object? company;

  /// Which figure, and how far.
  final List<ScopePick> picks;

  /// How many months of the past stand beside those to come: enough to see a year come round again.
  static const _past = 18;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final called = calledIn(context, answer.scope['companies']);
    final data = mapOf(answer['data']);
    final all = rowsOf(data['companies']);
    final open = company ?? all.where((one) => one['state'] == 'told').firstOrNull?['company_id'];
    // The day up to which all of them are known is said once.
    final until = {for (final one in all) ?one['until']};
    String upTo(Object? day) =>
        told(context, 'compare.until', {'day': formatsOf(context).date('$day')});
    List<String> about(Json one) => [
      if (until.length > 1 && one['until'] != null) upTo(one['until']),
      ...sentencesOf(strings, one['why_not_added']),
    ];

    return RowPanel(
      title: told(context, 'compare.ahead'),
      about: told(context, 'compare.aheadNote'),
      foot: until.length == 1
          ? Text(
              upTo(until.single),
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            )
          : null,
      children: [
        Padding(
          padding: const EdgeInsets.only(top: Space.two),
          child: ScopeLine(picks),
        ),
        for (final one in all)
          for (final line in rowsOf(one['lines']))
            _line(
              context,
              line,
              data['title'],
              name: called(one['company_id']),
              isOpen: one['company_id'] == open,
              also: about(one),
            ),
        ...rowsWithout([
          for (final one in all)
            if (one['state'] != 'told' || rowsOf(one['lines']).isEmpty)
              (
                called(one['company_id']),
                [
                  // What a line says of its company stands here where there is no line to say it.
                  if (rowsOf(one['lines']).isEmpty) ...about(one),
                  if (one['state'] != 'told' || about(one).isEmpty)
                    sentenceOf(strings, one['said']) ??
                        Metric.from(one['metric'])
                            .refusalText(strings.isArabic, strings.or, notKnown(context)) ??
                        told(context, 'compare.notAhead'),
                ].join('\n'),
              ),
        ], context),
      ],
    );
  }

  Widget _line(
    BuildContext context,
    Json line,
    Object? title, {
    required String name,
    required bool isOpen,
    required List<String> also,
  }) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final outlook = mapOf(line['outlook']);
    final points = rowsOf(outlook['points']);
    final history = rowsOf(outlook['history']);
    final past = history.skip(history.length > _past ? history.length - _past : 0).toList();
    final (places, last) = (line['decimals'] as int? ?? 2, points.lastOrNull);
    final projection = Projection.from({...mapOf(outlook['projection']), 'points': points});
    final doubted = mapOrNull(line['doubted']);
    final book = switch (line['book']) {
      final String book when book.isNotEmpty => isolated(book),
      _ => null,
    };
    String amount(Object? value) => amountTold(context, value, line['currency'], places: places);
    final why = [
      if (doubted != null)
        toldOf(context, 'compare.doubted', shareOf(doubted['count'])?.toInt() ?? 0, {
          'basis': inLanguage(strings, doubted['basis'], doubted['basis_ar']) ?? '',
        }),
      if (!projection.available) ?projection.reasonText(arabic),
      if (line['metric'] != null)
        ?Metric.from(line['metric']).refusalText(arabic, strings.or, notKnown(context)),
    ];
    if (last == null) {
      return EntryRow(name: name, about: [?book, ...also, ...why].join('\n'));
    }
    double at(Json point) => (shareOf(point['value']) ?? 0).toDouble();

    return FoldRow(
      key: ValueKey(('ahead', name, book, isOpen)),
      name: name,
      about: [?book, ?monthTold(context, last['bucket'])].join(arabic ? '، ' : ', '),
      figure: MetricText(
        Metric.from({
          'state': 'estimated',
          'value': last['value'],
          'currency': line['currency'],
          'decimals': places,
        }),
        strong: true,
      ),
      isOpen: isOpen,
      isBeneathKept: false,
      beneath: InHue(
        (hues) => hues.teal,
        child: ExcludeSemantics(
          child: MonthsRun([for (final one in past) at(one)], [for (final one in points) at(one)]),
        ),
      ),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          ProseText(
            [
              ?sentenceOf(strings, title),
              if (last['lower'] != null && last['upper'] != null)
                told(context, 'compare.between', {
                  'low': amount(last['lower']),
                  'high': amount(last['upper']),
                }),
            ].join('. '),
            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
          ),
          InHue(
            (hues) => hues.teal,
            child: ForecastChart(
              forecast: Forecast(
                history: [for (final point in past) ForecastHistoryPoint.from(point)],
                projection: projection,
                grain: '${outlook['grain'] ?? 'month'}',
                currency: line['currency'] as String?,
                currencyDecimals: places,
              ),
            ),
          ),
          SaidLines([...also, ...why], isQuiet: true),
          if (projection.available)
            FoldRow(
              name: told(context, 'phone.method'),
              within: (context) => SaidLines([
                projection.methodName(arabic),
                projection.methodologyText(arabic),
                projection.intervalText(arabic),
                projection.caveatText(arabic),
              ], isQuiet: true),
            ),
        ],
      ),
    );
  }
}
