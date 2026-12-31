/// What leads a version of a budget: where the year of one that holds is going, or what one that does not hold would plan.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show today;
import '../views/figures.dart' show whyMissing;
import 'plan_parts.dart';
import 'year_against.dart';

Decimal? _amount(Object? said) => Decimal.tryParse('$said');

Measure _measureOf(Json one) =>
    Measure(currency: '${one['currency']}', decimals: (one['decimals'] as num?)?.toInt());

/// The period that runs, where the year has begun.
int? _nowIn(List<Json> periods) {
  final at = periods.lastIndexWhere((one) => '${one['start']}'.compareTo(today()) <= 0);

  return at < 0 ? null : at;
}

/// How much it is, large, and what it is under it.
class _Large extends StatelessWidget {
  const _Large(this.amount, this.name);

  final Metric amount;
  final String name;

  @override
  Widget build(BuildContext context) => MergeSemantics(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(name, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
        Figure(amount, size: FigureSize.lead),
      ],
    ),
  );
}

/// How the year is seen to end, its periods against what was planned for each, and what is bound already.
class WhereItGoes extends StatelessWidget {
  const WhereItGoes(this.one, this.told, {super.key, this.keep});

  final Json one;
  final Json told;
  final PageAct? keep;

  /// What this draws itself. Whatever else the server tells stands on the page as it comes.
  static const drawn = {'at_a_glance', 'course', 'periods'};

  /// What a year without periods is held against itself by. What is left of it may be less than nothing, and stands in words.
  static const _onOneScale = ['planned', 'actual', 'seen'];

  Json _block(String key) =>
      rowsOf(mapOf(told['data'])['blocks']).where((one) => one['key'] == key).firstOrNull ??
      const {};

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final tiles = [
      for (final one in rowsOf(_block('at_a_glance')['tiles']))
        (
          key: '${one['key']}',
          name: inWords(strings, one['title']),
          amount: Metric.from(mapOf(one['value'])),
        ),
    ];
    final leads = [
      for (final key in const ['seen', 'actual'])
        ...tiles.where((one) => one.key == key && one.amount.isAvailable),
    ].firstOrNull;
    final lines = {
      for (final line in rowsOf(_block('course')['lines']))
        '${line['key']}': rowsOf(line['values']),
    };
    final seen = lines['seen'] ?? const [];
    final planned = lines['planned'] ?? const [];
    final periods = rowsOf(one['periods']);
    final isDrawn = periods.length > 1 && seen.isNotEmpty;
    final rest = tiles.where((one) => one.key != leads?.key);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        if (leads != null) _Large(leads.amount, leads.name),
        if (isDrawn)
          YearAgainst(
            [
              for (final (at, one) in periods.indexed)
                (
                  plot: Plot(
                    formats.bucketShort('${one['start']}', 'month'),
                    _amount(seen.elementAtOrNull(at)?['value']),
                    whole: monthsOf(formats, one['start'], one['end']),
                    isEstimate: seen.elementAtOrNull(at)?['state'] != 'ok',
                  ),
                  against: _amount(planned.elementAtOrNull(at)?['value']),
                ),
            ],
            says: planWord(strings, 'byPeriod'),
            name: (one) => one.isEstimate
                ? tiles.where((one) => one.key == 'seen').firstOrNull?.name ??
                      planWord(strings, 'goes')
                : planWord(strings, 'happened'),
            against: planWord(strings, 'planned'),
            measure: _measureOf(one),
            opensOn: _nowIn(periods),
          )
        else if (tiles
                .where((one) => _onOneScale.contains(one.key) && one.amount.isAvailable)
                .length >
            1)
          Bars([
            for (final key in _onOneScale)
              for (final one in tiles)
                if (one.key == key && one.amount.isAvailable)
                  Bar(one.name, one.amount.decimal ?? Decimal.zero, isNotYet: one.key == 'seen'),
          ], measure: _measureOf(one)),
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            for (final one in rest)
              if (isDrawn || !_onOneScale.contains(one.key))
                NameAndFigure(
                  least: 0,
                  way: Directionality.of(context),
                  children: [
                    Text(one.name),
                    Figure(one.amount, size: FigureSize.row),
                  ],
                ),
          ],
        ),
        ...whyMissing(context, [for (final one in tiles) (one.name, one.amount)]),
        if (leads?.key != 'seen')
          ProseText(planWord(strings, 'goesMeans'), style: context.type.bodySmall),
        if (keep != null) ActBar(others: [keep!]),
      ],
    );
  }
}

/// What it asks of its year, each period against what holds for it now.
class WhatItPlans extends StatelessWidget {
  const WhatItPlans(this.one, {super.key});

  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final periods = rowsOf(one['periods']);
    final holds = rowsOf(one['versions']).any((its) => stateIn(its) == 'approved');
    final isHeld = periods.any((its) => its['holds'] is Map);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        _Large(amountIn(one, one['total']), planWord(strings, 'total')),
        if (periods.length > 1 || isHeld)
          YearAgainst(
            [
              for (final its in periods)
                (
                  plot: Plot(
                    formats.bucketShort('${its['start']}', 'month'),
                    _amount(its['amount']),
                    whole: monthsOf(formats, its['start'], its['end']),
                    isNotYet: stateIn(one) != 'replaced',
                  ),
                  against: _amount(mapOf(its['holds'])['amount']),
                ),
            ],
            says: planWord(strings, 'byPeriod'),
            name: (_) => planWord(strings, 'version', {'n': isolated('${one['number']}')}),
            against: planWord(strings, 'measuredAgainst'),
            measure: _measureOf(one),
            opensOn: _nowIn(periods),
          ),
        if (!holds) ProseText(planWord(strings, 'nothingHolds'), style: context.type.bodySmall),
      ],
    );
  }
}
