/// A paper on going into a market, as a row of a list and as one of its versions.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice, EntryRow;
import '../../../kit/rows.dart' as kit show EntryRow;
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/charts.dart' show CashDip;
import '../parts/coded.dart';
import '../parts/lights.dart';
import '../parts/project.dart';
import '../parts/said.dart';
import '../parts/words.dart' show PartsBelow, beside;
import 'market_desk.dart';

/// How far below and above nought the papers of one currency go, so that those that stand under each other are drawn on
/// one scale.
(double, double) reachOf(List<Json> entries, Object? currency) {
  var (low, high) = (0.0, 0.0);
  for (final entry in entries) {
    if (entry['currency'] != currency) continue;
    for (final key in const ['lowest_cash', 'net_cash']) {
      final value = shareOf(mapOf(mapOf(entry['told'])[key])['value'])?.toDouble() ?? 0;
      if (value < low) low = value;
      if (value > high) high = value;
    }
  }

  return (low, high);
}

/// Why a figure of a paper is missing, by the figure it is about where that is not all of them.
List<String> _whyMissing(MarketDesk desk, Json entry) {
  final told = mapOf(entry['told']);

  return [
    for (final note in figureNotes([
      for (final (label, key) in const [
        ('net', 'net_cash'),
        ('lowest', 'lowest_cash'),
        ('back', 'payback_months'),
      ])
        (desk.t('entries.$label'), Metric.from(told[key])),
    ], desk.strings))
      // The sentence about the money coming back names what it is about itself.
      note.all || mapOf(mapOf(told['payback_months'])['meta'])['why'] == 'never_within_the_plan'
          ? note.text
          : '${desk.names(note.labels)}: ${note.text}',
  ];
}

/// Papers under each other in one piece, on one scale for each currency. What all of them lack for the same reason is said
/// once over them.
class EntryRows extends StatelessWidget {
  const EntryRows(
    this.desk,
    this.entries, {
    super.key,
    this.title,
    this.foot,
    this.isWithin = false,
  });

  final MarketDesk desk;
  final List<Json> entries;
  final String? title;
  final Widget? foot;

  /// They stand on the page of their market, which names it.
  final bool isWithin;

  @override
  Widget build(BuildContext context) {
    final shared = entries.length < 2
        ? const <String>{}
        : entries
              .map((entry) => _whyMissing(desk, entry).toSet())
              .reduce((one, other) => one.intersection(other));

    return RowPanel(
      title: title,
      foot: PartsBelow(spacing: Space.one, [
        for (final said in [desk.t('entries.isDrawn'), ...shared])
          ProseText(said, style: context.type.bodySmall),
        ?foot,
      ]),
      children: [
        for (final entry in entries)
          EntryRow(
            desk,
            entry,
            reach: reachOf(entries, entry['currency']),
            isWithin: isWithin,
            isSaid: shared,
          ),
      ],
    );
  }
}

/// A paper as a row: what is left in the end at its end, under it the money from nought to its lowest with a stroke at
/// what is left, and then what holds it. None of them approves anything.
class EntryRow extends StatelessWidget {
  const EntryRow(
    this.desk,
    this.entry, {
    super.key,
    this.reach,
    this.isWithin = false,
    this.isSaid = const {},
  });

  final MarketDesk desk;
  final Json entry;

  /// Said over all of them already.
  final Set<String> isSaid;

  /// What those beside it share. Alone it is drawn on its own.
  final (double, double)? reach;

  /// It stands on the page of its market, which names it.
  final bool isWithin;

  @override
  Widget build(BuildContext context) {
    final told = mapOf(entry['told']);
    final held = sentencesOf(desk.strings, entry['in_the_way']);
    final open = (entry['asks_open'] as num?)?.toInt();
    String label(String key) => desk.t('entries.$key');
    final (net, lowest, back) = (
      Metric.from(told['net_cash']),
      Metric.from(told['lowest_cash']),
      Metric.from(told['payback_months']),
    );
    final state = desk.label(entry['state']) ?? '';
    // What a plan comes to is worked out and not measured: the word stands beside the name of the figure.
    String? supposed(Metric metric) =>
        metric.isEstimate ? amidLine(desk.strings('metric.estimate')) : null;
    String figure(String key, String which, Metric metric) => desk.says(
      label(key),
      beside(desk.strings, [
        isolated(measureOf(which, metric.currency).write(Decimal.tryParse('${metric.raw}'))),
        ?supposed(metric),
      ]),
    );
    final (least, last) = (shareOf(lowest.raw)?.toDouble(), shareOf(net.raw)?.toDouble());

    return kit.EntryRow(
      name: isolated('${entry['name']}'),
      lead: PointLight(
        held.isNotEmpty
            ? context.hues.amber
            : switch (signalOfCode(wordOf(entry['state']))) {
                Signal.positive => context.hues.teal,
                Signal.danger => context.hues.coral,
                Signal.warning => context.hues.amber,
                Signal.info => context.hues.sky,
                Signal.none => null,
              },
      ),
      about: beside(desk.strings, [
        state,
        if (!isWithin) desk.name(entry['market']),
        amidLine(
          desk.t('entries.version', {
            'n': desk.count(entry['version']),
            'day': desk.formats.dayInList(entry['changed_at'] as String?),
          }),
        ),
      ]),
      figure: Figure(net, marked: false),
      under: beside(desk.strings, [label('net'), ?supposed(net)]),
      beneath: PartsBelow(spacing: Space.two, [
        if (least != null && last != null)
          CashDip(lowest: least, net: last, reach: reach ?? reachOf([entry], entry['currency'])),
        quietly(context, [
          if (held.isNotEmpty) ...[label('heldNow'), ...held],
          if (lowest.isAvailable) figure('lowest', 'lowest_cash', lowest),
          if (back.isAvailable) figure('back', 'payback_months', back),
          for (final why in _whyMissing(desk, entry))
            if (!isSaid.contains(why)) why,
          if (open != null)
            desk.says(
              label('open'),
              open > 0 ? desk.many('entries.openAsks', open) : label('allSettled'),
            ),
        ]),
      ]),
      onTap: desk.tap(context, '/strategy/expansion/${entry['id']}'),
      goesOn: true,
    );
  }
}

/// What one version says: its figures case by case, the money month by month, every line of the plan with
/// what it is for and how it is known, and what would stop us.
class EntryPaper extends StatelessWidget {
  const EntryPaper(this.desk, this.version, {super.key});

  final MarketDesk desk;

  /// `{version, plan, figures, what_for, stops, note, activity, offer_keys}`.
  final Json version;

  String _t(String key, [Map<String, Object?>? args]) => desk.t('entry.$key', args);

  @override
  Widget build(BuildContext context) {
    final figures = mapOf(version['figures']);
    final whatFor = mapOf(version['what_for']);
    final facts = <(String, String?)>[
      ('form.activity', version['activity'] == null ? null : named(version['activity'])),
      (
        'form.offers',
        desk.names([for (final key in listOf(version['offer_keys'])) desk.offer(key)]),
      ),
      ('form.note', version['note'] == null ? null : named(version['note'])),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 2,
          children: [
            Semantics(
              header: true,
              child: Text(_t('figures'), style: Theme.of(context).textTheme.titleMedium),
            ),
            ProseText(_t('figuresNote'), style: Theme.of(context).textTheme.bodySmall),
          ],
        ),
        ProjectFigures(figures),
        ProjectCash(
          figures,
          title: _t('cash'),
          note: _t('cashTitle'),
          how: [_t('cashHow'), _t('cashEstimate')],
        ),
        RowsCard(
          title: _t('lines'),
          note: _t('linesNote'),
          most: 15,
          rows: [
            for (final line in rowsOf(mapOf(version['plan'])['lines']))
              RowTile(
                title: isolated('${line['name']}'),
                chips: [
                  StateChip(
                    desk.strings('strategy.parts.project.bases.${line['basis']}'),
                    signalOfCode(line['basis']),
                  ),
                ],
                lines: [
                  desk.span(line),
                  desk.formats.facts([
                    desk.label(whatFor[line['key']]),
                    desk.strings('strategy.parts.project.kinds.${line['kind']}'),
                  ]),
                  desk.says(
                    desk.t('numbers.source'),
                    line['source'] == null ? _t('noSource') : named(line['source']),
                  ),
                ],
              ),
          ],
        ),
        SectionCard(
          title: _t('stops'),
          subtitle: _t('stopsNote'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 6,
            children: [
              if (listOf(version['stops']).isEmpty)
                ProseText(_t('noStops'))
              else
                for (final stop in listOf(version['stops'])) ProseText(isolated('$stop')),
              for (final (label, value) in facts)
                if (value != null) FactRow(desk.t(label), value: value),
            ],
          ),
        ),
      ],
    );
  }
}
