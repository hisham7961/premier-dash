/// Two to five scenarios side by side, line by line.
///
/// Nothing here is ranked: fewer duties may only mean a place with fewer rules on file, which is why
/// what is not known stands beside what is.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/planning_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'expansion_words.dart' show dayOf, namesOf, wordsOf;
import 'paper_pieces.dart';
import 'scenario_screen.dart';
import 'scenario_words.dart';

class ScenarioCompareScreen extends StatelessWidget {
  const ScenarioCompareScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.ids,
  });

  final AuthController auth;
  final FiltersController filters;
  final List<int> ids;

  Widget _scenario(int id) => ScenarioScreen(auth: auth, filters: filters, id: id);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return SupposedFigures(
      child: RecordPage<Json>(
        title: strings('legal.scenario.title'),
        load: () => ScenarioRepository(auth.api).sideBySide(ids),
        words: () async => const {},
        notFound: (
          title: strings('legal.scenario.side.gone'),
          body: strings('legal.scenario.notHereBody'),
        ),
        open: _scenario,
        regions: (context, beside, _) => [
          RecordHead(
            title: strings('legal.scenario.side.title'),
            lines: [strings('legal.scenario.side.subtitle')],
          ),
          Panel(
            title: strings('legal.scenario.many'),
            rows: [
              for (final one in rowsOf(beside['scenarios']))
                _Compared(one, onTap: () => openPage<void>(context, _scenario(idOf(one['id'])))),
            ],
          ),
          ..._lines(strings, beside),
        ],
      ),
    );
  }

  static Metric _metricOf(Object? cell) => cell is num ? counted(cell) : Metric.from(cell);

  /// The lines in their order, those that count one thing together under its name. One nobody has an
  /// answer to is named once, beneath, and not drawn for each of them.
  List<Widget> _lines(Strings strings, Json beside) {
    final lines = rowsOf(beside['rows']);
    final names = [for (final one in rowsOf(beside['scenarios'])) '${one['name']}'];
    String label(Json line) => wordsOf(strings, line, 'label') ?? '';
    bool isAnswered(Json line) =>
        listOf(line['cells']).map(_metricOf).any((metric) => metric.isAvailable || metric.isRange);

    final blocks = <(Object? group, List<Json> lines)>[];
    for (final line in lines.where(isAnswered)) {
      if (blocks.isEmpty || blocks.last.$1 != line['group']) blocks.add((line['group'], []));
      blocks.last.$2.add(line);
    }

    final notes = [
      for (final line in lines.where(isAnswered)) ...[
        for (final note in figureNotes([
          for (final (at, cell) in listOf(line['cells']).indexed) (names[at], _metricOf(cell)),
        ], strings))
          strings('legal.scenario.side.missing', {
            'what': label(line),
            'scenarios': namesOf(strings, note.labels),
            'why': note.text,
          }),
        if (wordsOf(strings, line, 'why_not') case final why?) '${label(line)}: $why',
      ],
      if (lines.where((line) => !isAnswered(line)).toList() case final silent
          when silent.isNotEmpty)
        strings('legal.scenario.side.nowhere', {
          'lines': namesOf(strings, [for (final line in silent) label(line)]),
        }),
    ];

    return [
      for (final (group, members) in blocks)
        if (mapOf(mapOf(beside['groups'])['$group']) case final said)
          Panel(
            title:
                inLanguage(strings, said['en'], said['ar']) ?? strings('legal.scenario.side.line'),
            rows: [for (final line in members) _Line(line, label: label(line), names: names)],
          ),
      NoteBox(lines: [...notes, ?wordsOf(strings, beside, 'note')]),
    ];
  }
}

class _Compared extends StatelessWidget {
  const _Compared(this.scenario, {required this.onTap});

  final Json scenario;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return PanelRow(
      onTap: onTap,
      children: [
        Text(
          written('${scenario['name']}'),
          style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
        ),
        Text(
          together(strings, [
            wordsOf(strings, scenario, 'scenario_type_label'),
            placesOf(strings, scenario),
          ]),
          style: theme.textTheme.bodyMedium,
        ),
        Text(
          strings('legal.scenario.side.rulesOf', {
            'date': dayOf(strings, mapOf(scenario['definition'])['as_of']),
          }),
          style: theme.textTheme.bodySmall,
        ),
      ],
    );
  }
}

/// One line, with the answer of each scenario beside its whole name.
class _Line extends StatelessWidget {
  const _Line(this.line, {required this.label, required this.names});

  final Json line;
  final String label;
  final List<String> names;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final kind = line['kind'] == 'count' ? MetricKind.count : MetricKind.money;

    return PanelRow(
      children: [
        Text(label, style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w600)),
        for (final (at, cell) in listOf(line['cells']).indexed)
          FigureRow(
            start: Text(written(names[at]), style: theme.textTheme.bodyMedium),
            end: MetricText(
              ScenarioCompareScreen._metricOf(cell),
              kind: kind,
              style: theme.textTheme.bodyLarge,
            ),
          ),
      ],
    );
  }
}
