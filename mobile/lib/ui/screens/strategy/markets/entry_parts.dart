/// A paper on going into a market, as a row of a list and as one of its versions.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/coded.dart';
import '../parts/project.dart';
import '../parts/said.dart';
import 'market_desk.dart';

/// What it needs at its lowest point and what it brings back. None of them approves anything.
class EntryRow extends StatelessWidget {
  const EntryRow(this.desk, this.entry, {super.key});

  final MarketDesk desk;
  final Json entry;

  @override
  Widget build(BuildContext context) {
    final told = mapOf(entry['told']);
    final held = sentencesOf(desk.strings, entry['in_the_way']);
    final open = (entry['asks_open'] as num?)?.toInt();
    final figures = [
      ('lowest', 'lowest_cash', MetricKind.money),
      ('net', 'net_cash', MetricKind.money),
      ('back', 'payback_months', MetricKind.count),
    ];

    return RowTile(
      title: isolated('${entry['name']}'),
      chips: [
        StateChip(
          desk.label(entry['state']) ?? '',
          held.isNotEmpty ? Signal.warning : signalOfCode(wordOf(entry['state'])),
        ),
      ],
      lines: [
        desk.formats.facts([
          desk.name(entry['market']),
          desk.t('entries.version', {
            'n': desk.count(entry['version']),
            'day': desk.day(entry['changed_at']),
          }),
        ]),
        if (held.isNotEmpty) ...[desk.t('entries.heldNow'), ...held],
      ],
      onTap: desk.tap(context, '/strategy/expansion/${entry['id']}'),
      children: [
        for (final (label, key, kind) in figures)
          FigureRow(
            start: Text(desk.t('entries.$label'), style: Theme.of(context).textTheme.bodySmall),
            end: MetricText(Metric.from(told[key]), kind: kind),
          ),
        for (final note in figureNotes([
          for (final (label, key, _) in figures) (desk.t('entries.$label'), Metric.from(told[key])),
        ], desk.strings))
          ProseText(
            note.all ? note.text : '${desk.names(note.labels)}: ${note.text}',
            style: Theme.of(context).textTheme.bodySmall,
          ),
        if (open != null)
          FigureRow(
            start: Text(desk.t('entries.open'), style: Theme.of(context).textTheme.bodySmall),
            end: Text(
              open > 0 ? desk.many('entries.openAsks', open) : desk.t('entries.allSettled'),
            ),
          ),
      ],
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
