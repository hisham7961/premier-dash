/// What one record of several companies is, drawn: uses of capital running through the sum there was, the cash of each
/// company against what is asked of it, and what each gives and gets.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show formatsOf;
import '../parts/said.dart';
import 'group_words.dart';
import 'records_screens.dart' show TiedCompanies;

/// One use of capital in its place.
class InOrder {
  const InOrder({
    required this.title,
    required this.state,
    required this.figure,
    this.place,
    this.need,
    this.lines = const [],
    this.onTap,
  });

  final String title;
  final Object? state;

  /// What it takes, as it is written, and as a length where it is known.
  final Widget figure;
  final double? need;
  final num? place;
  final List<String?> lines;
  final VoidCallback? onTap;
}

/// Uses of capital in the order they come: each begins where the one before it ended, so that the sum is seen running
/// out. What does not fit runs past the mark where the sum ends; what waits takes nothing of it and is open.
class RunsOut extends StatelessWidget {
  const RunsOut(this.rows, {super.key, required this.available});

  final List<InOrder> rows;

  /// What there is, as the server sends it. Null where nobody named a sum.
  final Object? available;

  /// One far over the sum is cut off, or it would make a hair of all the others.
  static const _atMost = 1.5;

  @override
  Widget build(BuildContext context) {
    final sum = double.tryParse('$available') ?? 0;
    var at = 0.0;
    final from = [
      for (final one in rows)
        () {
          final begins = at;
          if (one.state == 'fits') at += one.need ?? 0;
          return begins;
        }(),
    ];
    final end = [for (final (index, one) in rows.indexed) from[index] + (one.need ?? 0)]
        .fold(0.0, math.max);
    final scale = sum > 0 ? math.max(sum, math.min(end, sum * _atMost)) : end;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final (index, one) in rows.indexed)
          EntryRow(
            lead: one.place == null ? null : _Place(one.place!),
            name: isolated(one.title),
            state: NewsMark(
              placeTold(context, one.state, available),
              news: switch (one.state) {
                'too_much' || 'blocked' || 'not_beside' => News.critical,
                'waits_for' || 'waits_in_a_circle' || 'need_not_known' => News.watch,
                _ => News.calm,
              },
            ),
            about: one.lines.nonNulls.where((line) => line.isNotEmpty).join('\n'),
            figure: one.figure,
            beneath: one.need == null || scale <= 0
                ? null
                : ExcludeSemantics(
                    child: Bullet(
                      value: math.min(from[index] + one.need!, scale),
                      from: math.min(from[index], scale),
                      of: scale,
                      goal: sum > 0 && scale > sum ? sum : null,
                      isNotYet: one.state != 'fits',
                      color: switch (one.state) {
                        'fits' => context.hues.azure.hue,
                        'too_much' || 'blocked' || 'not_beside' => context.hues.coral.hue,
                        _ => context.hues.amber.hue,
                      },
                    ),
                  ),
            goesOn: one.onTap != null,
            onTap: one.onTap,
          ),
      ],
    );
  }
}

/// Which place it has: the number alone, and whole for whoever hears the page.
class _Place extends StatelessWidget {
  const _Place(this.place);

  final num place;

  @override
  Widget build(BuildContext context) => Semantics(
    label: told(context, 'phone.place', {'n': formatsOf(context).count(place)}),
    child: ExcludeSemantics(
      child: SizedBox(
        width: Space.six,
        child: Text(
          formatsOf(context).count(place),
          style: FigureSize.high.style(context),
          textDirection: TextDirection.ltr,
          textAlign: TextAlign.center,
        ),
      ),
    ),
  );
}

/// The cash one company has, as its books say, or why they do not.
class CashNow {
  CashNow(Json row) : _now = mapOf(row['cash_now']);

  final Json _now;

  Json? get _figure => _now['state'] == 'told' ? mapOrNull(_now['figure']) : null;

  /// Two accounts stay two amounts.
  List<(String?, Metric)> get books => switch (_figure) {
    null => const [],
    final figure when rowsOf(figure['parts']).isEmpty => [(null, Metric.from(figure['metric']))],
    final figure => [
      for (final part in rowsOf(figure['parts']))
        ('${part['name'] ?? ''}', Metric.from(part['metric'])),
    ],
  };

  List<(String?, Metric)> get known => [
    for (final book in books)
      if (book.$2.isAvailable) book,
  ];

  /// What the cash is called, with its day.
  String called(BuildContext context) => switch (mapOf(_figure?['days'])['end']) {
    final String day => told(context, 'scenario.cashOn', {'day': formatsOf(context).date(day)}),
    _ => told(context, 'scenario.cash'),
  };

  /// What it is called with why it is not known. Null where it is.
  String? unknown(BuildContext context) => switch (_why(context)) {
    final why? => '${bare(called(context))}: $why',
    _ => null,
  };

  /// The same words where no amount follows them.
  static String bare(String words) => words.replaceFirst(RegExp(r'[:：]\s*$'), '');

  String? _why(BuildContext context) => known.isNotEmpty
      ? null
      : _figure == null
      ? sentenceOf(Strings.of(context), _now['said']) ?? notKnown(context)
      : metricTold(context, _figure!['metric']);
}

/// The cash of one company over what all that is chosen takes of it at its deepest, on the scale of its own currency.
class CarriesIt extends StatelessWidget {
  const CarriesIt(this.row, {super.key, required this.name, this.saysWhy = true});

  /// Why its cash is not known is said elsewhere, for several at once.
  final bool saysWhy;

  final Json row;
  final String name;

  @override
  Widget build(BuildContext context) {
    final cash = CashNow(row);
    final together = rowsOf(row['together']);
    final said = cash.called(context);
    const bare = CashNow.bare;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Text(name, style: context.type.titleMedium),
        for (final all in together)
          if (Metric.from(all['need']) case final need when need.isAvailable)
            if ([
                  for (final (of, metric) in cash.known)
                    if (metric.currency == need.currency) (of, metric),
                ]
                case final own when own.isNotEmpty)
              InHue(
                (hues) => hues.azure,
                child: Bars([
                  for (final (of, metric) in own)
                    Bar(of == null ? bare(said) : isolated(of), metric.decimal),
                  Bar(told(context, 'scenario.most'), need.decimal, isNotYet: true),
                ], measure: Measure(currency: need.currency, decimals: need.decimals)),
              )
            else
              _Alone(told(context, 'scenario.most'), need),
        for (final (of, metric) in cash.known)
          if (!together.any((all) {
            final need = Metric.from(all['need']);

            return need.isAvailable && need.currency == metric.currency;
          }))
            _Alone(of == null ? bare(said) : isolated(of), metric),
        // Only a sum was said for these, so nothing is added up: each stands with what it takes.
        if (together.isEmpty)
          for (final it in rowsOf(row['options']))
            if (Metric.from(it['need']) case final need when need.isAvailable)
              _Alone(isolated('${mapOf(it['option'])['title']}'), need),
        // One account that did not answer is not left out where another did.
        for (final note in figureNotes(
          [
            if (cash.known.isNotEmpty)
              for (final (of, metric) in cash.books)
                (of == null ? bare(said) : isolated(of), metric),
          ],
          Strings.of(context),
          basis: true,
        ))
          Text(
            note.all ? note.text : '${formatsOf(context).list(note.labels)}: ${note.text}',
            style: context.type.bodySmall,
          ),
        if (saysWhy)
          if (cash.unknown(context) case final why?) Text(why, style: context.type.bodySmall),
        if (rowsOf(row['options']).isEmpty)
          Text(told(context, 'scenario.nothing'), style: context.type.bodySmall),
      ],
    );
  }
}

/// A figure with nothing beside it that it could be held against.
class _Alone extends StatelessWidget {
  const _Alone(this.name, this.metric);

  final String name;
  final Metric metric;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Text(name, style: context.type.bodySmall),
      Figure(metric, size: FigureSize.high),
    ],
  );
}

/// What each of them brings and what comes back to it, under its name on the thread they share. More than two, or large
/// letters, stand under each other.
class GivesAndGets extends StatelessWidget {
  const GivesAndGets(this.sides, this.companies, {super.key});

  final List<Json> sides;
  final List<Json> companies;

  @override
  Widget build(BuildContext context) {
    final called = calledIn(context, companies);
    final isBeside = sides.length == 2 && MediaQuery.textScalerOf(context).scale(10) <= 12.5;
    Widget line(Json side, String key) {
      final words = typed(side[key]);

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            spacing: Space.one,
            children: [
              ExcludeSemantics(
                child: Icon(
                  key == 'gives' ? Signs.north : Signs.south,
                  size: 16,
                  color: (key == 'gives' ? context.hues.coral : context.hues.teal).hue,
                ),
              ),
              Flexible(child: Text(told(context, 'together.$key'), style: context.type.bodySmall)),
            ],
          ),
          words == null
              ? Text(told(context, 'together.notWritten'), style: context.type.bodySmall)
              : NameText(isolated(words), style: context.type.titleSmall),
        ],
      );
    }

    if (!isBeside) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          for (final side in sides)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Text(called(side['company_id']), style: context.type.titleMedium),
                line(side, 'gives'),
                line(side, 'gets'),
              ],
            ),
        ],
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        TiedCompanies([
          for (final side in sides)
            for (final of in companies)
              if ('${of['id']}' == '${side['company_id']}') of,
        ]),
        for (final key in const ['gives', 'gets'])
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.four,
            children: [for (final side in sides) Expanded(child: line(side, key))],
          ),
      ],
    );
  }
}
