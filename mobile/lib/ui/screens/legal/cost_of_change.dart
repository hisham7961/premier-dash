/// What changed rules would come to for one company, below the figure for all of it: each tax that
/// moves, each rule, and the changes nobody can put an amount on with the reason.
///
/// The last list is as much an answer as the figure. A changed limit or penalty has an unknown cost,
/// and without its line the figure above would read as the whole of it.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../kit/kit.dart';
import '../../widgets/figure_text.dart' show isolateFiguresInProse;
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show SmallWords;
import 'law_pieces.dart' show IfAny;
import 'legal_rates.dart';

/// What the figures of a change were worked out on: recorded sales, or records of more kinds.
String costScope(BuildContext context, Json figure) {
  final onSales = rowsOf(figure['taxes']).every((tax) => tax['on_sales'] == true);

  return Strings.of(context)(onSales ? 'legal.change.costOver' : 'legal.change.costOn', {
    'period': _span(context, figure['period']) ?? '',
  });
}

String? _span(BuildContext context, Object? period) =>
    formatsOf(context).range(mapOf(period)['from'] as String?, mapOf(period)['to'] as String?);

/// Under the figure for all of it, or with it: [whose] says what it would cost whom, and then the
/// figure leads on black.
class CostParts extends StatelessWidget {
  const CostParts(this.figure, {super.key, this.rules = const {}, this.whose});

  /// `figure` of `/legal/changes/{id}/impact`, or of one company of a version's impact.
  final Json figure;

  /// The rules as the page around it names them, by version.
  final Map<String, Json> rules;
  final String? whose;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final taxes = rowsOf(figure['taxes']);
    final moves = rowsOf(figure['rules']);
    final without = rowsOf(figure['without_an_amount']);
    // One tax that moves is the figure itself: its two amounts are drawn under it and not told again.
    final isOne =
        whose != null &&
        taxes.length == 1 &&
        ['now', 'then'].every((key) => Metric.from(taxes.first[key]).isAvailable) &&
        '${Metric.from(taxes.first['difference']).decimal}' ==
            '${Metric.from(figure['total']).decimal}';
    final parts = <Widget>[
      if (taxes.isNotEmpty && !isOne) _taxes(context, strings, taxes),
      if (moves.isNotEmpty) _rules(strings, moves, taxes),
      if (without.isNotEmpty) _without(strings, without),
    ];
    final law = switch (figure['law_of']) {
      final String day => strings('legal.change.costLaw', {'day': formatsOf(context).date(day)}),
      _ => null,
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.six,
      children: [
        if (whose case final name?)
          LeadFigure(
            label: name,
            metric: Metric.from(figure['total']),
            answer: [
              if (isOne)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Builder(
                      builder: (context) =>
                          ProseText(_taxed(strings, taxes.first), style: context.type.titleSmall),
                    ),
                    _NowThen(taxes.first),
                  ],
                ),
            ],
            scope: [
              Builder(builder: (_) => SmallWords([costScope(context, figure), law])),
            ],
          )
        else if (law != null)
          SmallWords([law]),
        ...parts,
      ],
    );
  }

  static String _taxed(Strings strings, Json tax) => strings('legal.change.costTaxIn', {
    'tax': named(inLanguage(strings, tax['label'], tax['label_ar'])),
    'place': named(nameOf(strings, tax['place'])),
  });

  /// Each tax that moves: what it is now over what it would come to, all of them on one scale.
  Widget _taxes(BuildContext context, Strings strings, List<Json> taxes) {
    final ofOnePeriod = {for (final tax in taxes) _span(context, tax['period'])}.length < 2;
    final most = [
      0.0,
      for (final tax in taxes)
        for (final key in const ['now', 'then']) ?_length(Metric.from(tax[key])),
    ].reduce(math.max);

    return _Part(
      title: strings('legal.change.difference'),
      children: (context) => [
        for (final tax in taxes)
          EntryRow(
            name: _taxed(strings, tax),
            about: ofOnePeriod ? null : _span(context, tax['period']),
            figure: Figure(Metric.from(tax['difference']), signed: true),
            beneath: _NowThen(tax, most: most),
          ),
      ],
    );
  }

  /// Each rule by what becomes of its words, the amount it applies to and what that comes to.
  Widget _rules(Strings strings, List<Json> moves, List<Json> taxes) {
    final onSales = taxes.every((tax) => tax['on_sales'] == true);

    return _Part(
      title: strings('legal.law.title'),
      about: moves.any((rule) => rule['by_itself'] == true)
          ? strings('legal.change.costAlone')
          : null,
      children: (context) => [
        for (final rule in moves)
          () {
            final (base, difference) = (Metric.from(rule['base']), Metric.from(rule['difference']));

            return EntryRow(
              name: _nameOf(strings, rule),
              // A rule of a country about the taxes of its parts moves several of them.
              about: [
                if (moves.where((one) => one['rule_version_id'] == rule['rule_version_id']).length >
                    1)
                  if (nameOf(strings, rule['place']) case final String place) named(place),
                _wording(strings, rule),
              ].join('\n'),
              figure: Figure(difference, signed: true),
              beneath: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  FigureRow(
                    start: Text(
                      strings(onSales ? 'legal.change.base' : 'legal.change.costBase'),
                      style: context.type.bodySmall,
                    ),
                    end: Figure(base, size: FigureSize.dense),
                  ),
                  SmallWords(
                    _notes(strings, [
                      (strings('legal.change.difference'), difference),
                      (strings(onSales ? 'legal.change.base' : 'legal.change.costBase'), base),
                    ]),
                  ),
                ],
              ),
            );
          }(),
      ],
    );
  }

  /// The changes that have no amount, under the reason they share. Never a nought.
  Widget _without(Strings strings, List<Json> without) {
    final reasons = {for (final rule in without) saidOf(strings, rule['why']) ?? ''};
    final shared = reasons.length == 1 && without.length > 1 ? reasons.first : null;

    return _Part(
      title: strings('legal.change.costWithout'),
      about: shared,
      children: (context) => [
        for (final rule in without)
          EntryRow(
            name: _nameOf(strings, rule),
            about: [
              if (shared == null) saidOf(strings, rule['why']) ?? '',
              saidOf(strings, rule['move']) ?? '',
            ].where((line) => line.isNotEmpty).join('\n').ifAny,
          ),
      ],
    );
  }

  String _nameOf(Strings strings, Json rule) => isolated(
    titleIn(strings, rules['${rule['rule_version_id']}']) ??
        titleIn(strings, rule) ??
        '${rule['rule_key']}',
  );

  /// Why a figure is not there, or what it was worked out from.
  static List<String> _notes(Strings strings, List<(String, Metric)> figures) => [
    for (final note in figureNotes(figures, strings)) note.named(strings),
  ];

  static double? _length(Metric metric) =>
      metric.isAvailable ? double.tryParse('${metric.decimal}')?.abs() : null;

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

/// One part of what is behind the figure, that grips into the figure where it is the first.
class _Part extends StatelessWidget {
  const _Part({required this.title, this.about, required this.children});

  final String title;
  final String? about;
  final List<Widget> Function(BuildContext context) children;

  @override
  Widget build(BuildContext context) => Tile(
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Headline(title, about: about),
          ...children(context),
        ],
      ),
    ),
  );
}

/// What a tax is and what it would come to, the second hatched since it has not happened. An amount that is not there has
/// its reason and no bar, which would read as a nought.
class _NowThen extends StatelessWidget {
  const _NowThen(this.tax, {this.most});

  final Json tax;
  final double? most;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final amounts = [
      for (final (word, key, isNotYet) in const [
        ('legal.change.costNow', 'now', false),
        ('legal.change.costThen', 'then', true),
      ])
        (name: strings(word), metric: Metric.from(tax[key]), isNotYet: isNotYet),
    ];
    final reach = most ?? amounts.map((one) => CostParts._length(one.metric) ?? 0).reduce(math.max);

    return InHue(
      (hues) => hues.coral,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final one in amounts)
            if (one.metric.isAvailable)
              Bars(
                [Bar(one.name, one.metric.decimal, isNotYet: one.isNotYet)],
                measure: Measure(currency: one.metric.currency, decimals: one.metric.decimals),
                most: reach,
              )
            else
              FigureRow(
                start: Text(one.name, style: context.type.bodyMedium),
                end: Figure(one.metric, size: FigureSize.dense),
              ),
          SmallWords(
            CostParts._notes(strings, [
              for (final one in amounts) (one.name, one.metric),
              (strings('legal.change.difference'), Metric.from(tax['difference'])),
            ]),
          ),
        ],
      ),
    );
  }
}
