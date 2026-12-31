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
import '../parts/coded.dart';
import '../parts/lights.dart';
import '../parts/project.dart';
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import 'market_desk.dart';

/// What it brings in the end stands at its end, how it stands before its name; under it what it needs at its lowest point,
/// when that is back, and what holds it. None of them approves anything.
class EntryRow extends StatelessWidget {
  const EntryRow(this.desk, this.entry, {super.key});

  final MarketDesk desk;
  final Json entry;

  @override
  Widget build(BuildContext context) {
    final told = mapOf(entry['told']);
    final held = sentencesOf(desk.strings, entry['in_the_way']);
    final open = (entry['asks_open'] as num?)?.toInt();
    String label(String key) => desk.t('entries.$key');
    final net = Metric.from(told['net_cash']);
    final others = [
      ('lowest', 'lowest_cash', Metric.from(told['lowest_cash'])),
      ('back', 'payback_months', Metric.from(told['payback_months'])),
    ];
    final state = desk.label(entry['state']) ?? '';
    // What a plan comes to is worked out and not measured: the word stands beside the name of the figure.
    String? supposed(Metric metric) =>
        metric.isEstimate ? amidLine(desk.strings('metric.estimate')) : null;

    // The lists it stands in let their rows run from edge to edge.
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: Space.four),
      child: kit.EntryRow(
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
        about: beside(desk.strings, [state, desk.name(entry['market'])]),
        figure: Figure(net, marked: false),
        under: beside(desk.strings, [label('net'), ?supposed(net)]),
        beneath: quietly(context, [
          if (held.isNotEmpty) ...[label('heldNow'), ...held],
          for (final (key, which, metric) in others)
            if (metric.isAvailable)
              desk.says(
                label(key),
                beside(desk.strings, [
                  isolated(
                    measureOf(which, metric.currency).write(Decimal.tryParse('${metric.raw}')),
                  ),
                  ?supposed(metric),
                ]),
              ),
          for (final note in figureNotes([
            (label('net'), net),
            for (final (key, _, metric) in others) (label(key), metric),
          ], desk.strings))
            note.all ? note.text : '${desk.names(note.labels)}: ${note.text}',
          if (open != null)
            desk.says(
              label('open'),
              open > 0 ? desk.many('entries.openAsks', open) : label('allSettled'),
            ),
          desk.t('entries.version', {
            'n': desk.count(entry['version']),
            'day': desk.day(entry['changed_at']),
          }),
        ]),
        onTap: desk.tap(context, '/strategy/expansion/${entry['id']}'),
        goesOn: true,
      ),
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
