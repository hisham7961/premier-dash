/// Two to five scenarios side by side, line by line.
///
/// Nothing here is ranked: fewer duties may only mean a place with fewer rules on file, which is why
/// what is not known stands beside what is.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../data/planning_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import 'expansion_words.dart' show dayOf, namesOf, wordsOf;
import 'paper_pieces.dart';
import 'place_parts.dart';
import 'scenario_screen.dart';
import 'scenario_tables.dart' show isKnown;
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
        // That nothing is ranked is said under the lines, with the reason why.
        title: strings('legal.scenario.side.title'),
        load: () => ScenarioRepository(auth.api).sideBySide(ids),
        words: () async => const {},
        notFound: (
          title: strings('legal.scenario.side.gone'),
          body: strings('legal.scenario.notHereBody'),
        ),
        open: _scenario,
        regions: (context, beside, _) => [
          _Beside(beside, onOpen: (id) => openPage<void>(context, _scenario(id))),
        ],
      ),
    );
  }
}

/// The hue each of them has on the page, so that its name is said once.
const _hues = <HueStep Function(Spectrum hues)>[_first, _second, _third, _fourth, _fifth];
HueStep _first(Spectrum hues) => hues.violet;
HueStep _second(Spectrum hues) => hues.sky;
HueStep _third(Spectrum hues) => hues.amber;
HueStep _fourth(Spectrum hues) => hues.orchid;
HueStep _fifth(Spectrum hues) => hues.teal;

/// The lines on which they differ on the black piece, and what reads the same in all of them once beside it.
class _Beside extends StatelessWidget {
  const _Beside(this.beside, {required this.onOpen});

  final Json beside;
  final void Function(int id) onOpen;

  List<Json> get _scenarios => rowsOf(beside['scenarios']);

  static Metric _metricOf(Object? cell) => cell is num ? counted(cell) : Metric.from(cell);
  static List<Metric> _cells(Json line) => [
    for (final cell in listOf(line['cells'])) _metricOf(cell),
  ];
  static bool _isAnswered(Json line) => _cells(line).any(isKnown);

  /// What a cell shows: two that show the same are the same, whatever stands behind them.
  static bool _isAlike(Json line) =>
      {for (final one in _cells(line)) (one.state, '${one.raw}', one.currency)}.length == 1;
  static MetricKind _kindOf(Json line) =>
      line['kind'] == 'count' ? MetricKind.count : MetricKind.money;
  static bool _isNought(Json line) => _cells(line).first.decimal?.isZero ?? false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final lines = rowsOf(beside['rows']);
    final answered = lines.where(_isAnswered).toList();
    final differing = [
      for (final line in answered)
        if (!_isAlike(line)) line,
    ];
    final same = [
      for (final line in answered)
        if (_isAlike(line)) line,
    ];
    final days = {for (final one in _scenarios) dayOf(strings, mapOf(one['definition'])['as_of'])};
    final why = _why(strings, answered, lines);

    // Line by line across the window: the more scenarios, the more of it they need. What is short follows it.
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        _differ(context, differing, hasOneDay: days.length == 1),
        Sides([
          _same(context, same, day: days.length == 1 ? days.single : null),
          if (why.isNotEmpty)
            Aside(
              Tile(
                padding: const EdgeInsets.symmetric(vertical: Space.two),
                child: PartOfPlace(
                  name: strings('legal.scenario.side.why'),
                  child: Padding(
                    padding: EdgeInsets.fromLTRB(Tile.room.left, 0, Tile.room.right, Space.three),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.three,
                      children: [
                        for (final one in why) ProseText(one, style: context.type.bodyMedium),
                      ],
                    ),
                  ),
                ),
              ),
            ),
        ]),
      ],
    );
  }

  String _label(Strings strings, Json line) => wordsOf(strings, line, 'label') ?? '';

  /// Each reason once, with the lines and the scenarios it holds for. A line nobody has an answer to is named last.
  List<String> _why(Strings strings, List<Json> answered, List<Json> lines) => [
    for (final line in answered) ...[
      for (final note in figureNotes([
        for (final (at, metric) in _cells(line).indexed) ('${_scenarios[at]['name']}', metric),
      ], strings))
        strings('legal.scenario.side.missing', {
          'what': _label(strings, line),
          'scenarios': namesOf(strings, note.labels),
          'why': note.text,
        }),
      if (wordsOf(strings, line, 'why_not') case final why?) '${_label(strings, line)}: $why',
    ],
    if ([
          for (final line in lines)
            if (!_isAnswered(line)) _label(strings, line),
        ]
        case final silent when silent.isNotEmpty)
      strings('legal.scenario.side.nowhere', {'lines': namesOf(strings, silent)}),
  ];

  Widget _differ(BuildContext context, List<Json> lines, {required bool hasOneDay}) {
    final strings = Strings.of(context);
    Object? group;

    return Tile(
      title: strings('legal.scenario.side.differ'),
      rank: Rank.lead,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.five,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final (at, one) in _scenarios.indexed)
                  EntryRow(
                    lead: HueMark(_hues[at % _hues.length]),
                    name: written('${one['name']}'),
                    about: [
                      together(strings, [
                        wordsOf(strings, one, 'scenario_type_label'),
                        placesOf(strings, one),
                      ]),
                      if (!hasOneDay)
                        strings('legal.scenario.side.rulesOf', {
                          'date': dayOf(strings, mapOf(one['definition'])['as_of']),
                        }),
                    ].join('\n'),
                    goesOn: true,
                    onTap: () => onOpen(idOf(one['id'])),
                  ),
              ],
            ),
            if (lines.isEmpty)
              ProseText(
                strings('legal.scenario.side.noDifference'),
                style: context.type.titleLarge,
              ),
            for (final line in lines) ...[
              if (group != (group = line['group']) && group != null)
                if (mapOf(mapOf(beside['groups'])['$group']) case final said)
                  Text(
                    inLanguage(strings, said['en'], said['ar']) ??
                        strings('legal.scenario.side.line'),
                    style: context.type.bodySmall,
                  ),
              _line(context, strings, line),
            ],
            if (wordsOf(strings, beside, 'note') case final note?)
              ProseText(note, style: context.type.bodySmall),
          ],
        ),
      ),
    );
  }

  /// One line, each scenario by its hue: amounts of one currency on one scale, hatched for they are supposed, and counts
  /// as dots. Two stand beside each other, each always at its own side; of more, those that show the same share a row.
  Widget _line(BuildContext context, Strings strings, Json line) {
    final cells = _cells(line);
    final kind = _kindOf(line);
    final most = <String?, List<double>>{};
    if (kind == MetricKind.money) {
      for (final one in cells) {
        if (one.isAvailable) {
          most.putIfAbsent(one.currency, () => []).add((double.tryParse('${one.raw}') ?? 0).abs());
        }
      }
    }
    double? scaleOf(Metric one) => switch (most[one.currency]) {
      final sizes? when sizes.length > 1 && sizes.reduce(math.max) > 0 => sizes.reduce(math.max),
      _ => null,
    };
    final isPair =
        cells.length == 2 &&
        cells.every((one) => scaleOf(one) == null) &&
        MediaQuery.textScalerOf(context).scale(1) <= 1.2;
    final rows = <Object, List<int>>{};
    for (final (at, one) in cells.indexed) {
      rows.putIfAbsent(isPair ? at : (one.state, '${one.raw}', one.currency), () => []).add(at);
    }
    final each = [
      for (final those in rows.values)
        _Cell(
          name: namesOf(strings, [for (final at in those) written('${_scenarios[at]['name']}')]),
          hues: [for (final at in those) _hues[at % _hues.length]],
          metric: cells[those.first],
          kind: kind,
          most: scaleOf(cells[those.first]),
          isBeside: isPair,
        ),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Text(_label(strings, line), style: context.type.titleSmall),
        if (isPair)
          Row(
            spacing: Space.four,
            children: [for (final one in each) Expanded(child: one)],
          )
        else
          ...each,
      ],
    );
  }

  /// What is the same whichever is chosen. What none of them brings is named together.
  Widget _same(BuildContext context, List<Json> lines, {required String? day}) {
    final strings = Strings.of(context);
    final none = [
      for (final line in lines)
        if (_isNought(line)) _label(strings, line),
    ];

    return Tile(
      title: strings('legal.scenario.side.same'),
      block: (hues) => hues.sky,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            for (final line in lines)
              if (!_isNought(line))
                EntryRow(
                  name: _label(strings, line),
                  figure: Figure(_cells(line).first, kind: _kindOf(line), marked: false),
                ),
            if (none.isNotEmpty)
              ProseText(
                strings('legal.scenario.side.none', {'lines': namesOf(strings, none)}),
                style: context.type.bodyMedium,
              ),
            if (day != null)
              Pairs([(strings('legal.scenario.side.rulesAsked'), day)])
            else if (lines.isEmpty)
              ProseText(strings('legal.scenario.side.nothingSame'), style: context.type.bodyMedium),
          ],
        ),
      ),
    );
  }
}

/// The answer of one scenario on one line, or of those that answer the same, told by hue and heard by its name.
class _Cell extends StatelessWidget {
  const _Cell({
    required this.name,
    required this.hues,
    required this.metric,
    required this.kind,
    required this.most,
    this.isBeside = false,
  });

  final String name;
  final List<HueStep Function(Spectrum hues)> hues;
  final Metric metric;
  final MetricKind kind;

  /// The largest of the line, where all of them stand on one scale.
  final double? most;

  /// Its figure begins its column, and what is drawn of it follows.
  final bool isBeside;

  /// More of them are a figure and no row of dots.
  static const _dots = 24;

  @override
  Widget build(BuildContext context) {
    final size = double.tryParse('${metric.raw}');
    final count = kind == MetricKind.count && metric.isAvailable ? size?.round() ?? 0 : 0;

    final figure = Figure(metric, kind: kind, marked: false);

    return MergeSemantics(
      child: Semantics(
        label: name,
        child: Row(
          spacing: Space.three,
          children: [
            Row(
              mainAxisSize: MainAxisSize.min,
              spacing: Space.one,
              children: [for (final one in hues) HueMark(one)],
            ),
            if (isBeside) Flexible(flex: count > 0 ? 0 : 1, child: figure),
            Expanded(
              flex: isBeside && count == 0 ? 0 : 1,
              child: count > 0 && count <= _dots
                  ? CountDots([(name, count, hues.first)], says: '')
                  : most == null || !metric.isAvailable || kind == MetricKind.count
                  ? const SizedBox.shrink()
                  : Bullet(
                      value: (size ?? 0).abs(),
                      of: most!,
                      high: 20,
                      color: hues.first(context.hues).hue,
                      isNotYet: true,
                    ),
            ),
            if (!isBeside) figure,
          ],
        ),
      ),
    );
  }
}
