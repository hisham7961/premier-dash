/// Objectives with their key results: where each began, where it stands, where it should be by now, what is
/// wanted and what the past alone leads to. The target and the forecast stand apart, because one is a wish
/// and the other an expectation.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../planning_decisions.dart' show typedIn;
import '../parts/asked_acts.dart';
import '../parts/figures.dart' show daysNamed;
import '../parts/said.dart';
import '../parts/statement.dart' show showEvidence;
import '../strategy_page.dart';
import 'plans_words.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'goals.$key', args);

/// The goals of one version as a list of cards, one for each objective.
class GoalCards extends StatelessWidget {
  const GoalCards({
    super.key,
    required this.objectives,
    required this.scorecard,
    required this.plan,
    required this.version,
    required this.desk,
    this.themes = const [],
    this.notes = false,
  });

  final List<Json> objectives;

  /// `{lines, withheld, note}`.
  final Json scorecard;
  final int plan;
  final Object? version;
  final PlansDesk desk;
  final List<Json> themes;

  /// Whether a count can be noted: on the version in force, by who prepares plans.
  final bool notes;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      for (final one in objectives) _objective(context, one),
      if (isWithheld(scorecard['withheld'])) PageNote(withheldNote(context)),
    ],
  );

  Widget _objective(BuildContext context, Json one) {
    final lines = [
      for (final line in rowsOf(scorecard['lines']))
        if (line['objective_key'] == one['key']) line,
    ];
    final theme = themes.where((it) => it['key'] == one['theme_key']).firstOrNull;

    return RowsCard(
      title: asSaid(one['name']) ?? '',
      note: [
        ?asSaid(one['why']),
        formatsOf(context).facts([
          if (theme != null) _t(context, 'theme', {'name': asSaid(theme['name'])}),
          switch (personOf(one['person'])) {
            final name? => _t(context, 'person', {'name': name}),
            null => _t(context, 'noPerson'),
          },
          if (dayOf(context, one['due_on']) case final day?)
            _t(context, 'by', {'day': isolated(day)}),
        ]),
      ].join('\n'),
      // What is kept back is said beneath them all, and is not taken for a goal nobody measures.
      empty: isWithheld(scorecard['withheld']) ? withheldNote(context) : _t(context, 'noResults'),
      rows: [for (final line in lines) _result(context, line)],
    );
  }

  Widget _result(BuildContext context, Json line) {
    final figure = sentence(context, line['figure']);
    String? amount(String key, {bool signed = false}) => figureOf(line[key], line, signed: signed);
    String? day(Object? on) => switch (dayOf(context, on)) {
      final said? => isolated(said),
      null => null,
    };

    return RowTile(
      title: asSaid(line['name']) ?? '',
      chips: [StateChip(codeSaid(context, line['state']), signalOfGoal(codeOf(line['state'])))],
      lines: [
        sentence(context, line['why_not_known']),
        if (figure != line['name']) figure,
        personOf(line['person']),
      ],
      acts: [if (notes && line['measure'] == 'counted') _count(context, line)],
      children: [
        // Where it stands now comes first, and where it began last.
        _place(context, 'actual', amount('actual'), [
          daysNamed(Strings.of(context), line['days']) ??
              day(rowsOf(line['readings']).lastOrNull?['on']),
          _reached(context, line),
          _trend(context, line),
          if (mapOrNull(line['later']) case final later?)
            if (figureOf(later['metric'], line) case final amount?)
              _t(context, 'later', {
                'amount': amount,
                'days': daysNamed(Strings.of(context), later['days']) ?? '',
              }),
        ]),
        _place(context, 'expected', amount('expected_now'), [
          if (amount('variance', signed: true) case final apart?)
            _t(context, 'variance', {'amount': apart}),
        ]),
        _place(context, 'target', amountOf(line['target'], line), [
          if (day(line['target_on']) case final on?) _t(context, 'by', {'day': on}),
        ]),
        _place(context, 'forecast', amount('forecast'), [
          if (amount('forecast_against_target', signed: true) case final apart?)
            _t(context, 'against', {'amount': apart}),
        ]),
        _place(context, 'baseline', amount('baseline'), [day(line['baseline_on'])]),
        // Why something is not known stays in view. How the rest was worked out is there to be opened.
        SaidLines([
          ?asSaid(line['note']),
          ...notesOf(Strings.of(context), _measured(context, line, isKnown: false)),
        ], isQuiet: true),
        if ([
              ?sentence(context, line['how_it_is_worked_out']),
              ...notesOf(Strings.of(context), _measured(context, line, isKnown: true)),
            ]
            case final said when said.isNotEmpty)
          Folded(
            title: Strings.of(context)('hint.workedOut'),
            bare: true,
            children: [SaidLines(said, isQuiet: true)],
          ),
        if (line['measure'] == 'metric')
          LinkLine(
            Strings.of(context)('strategy.parts.evidence.open'),
            () => showEvidence(
              context,
              load: () => desk.repository.evidence(plan, version, line['key']),
              what: '${line['name']}',
            ),
          ),
      ],
    );
  }

  /// Its figures that are known, or those that are not. One the server does not send at all is not known
  /// without a reason.
  List<(String, Metric)> _measured(BuildContext context, Json line, {required bool isKnown}) => [
    for (final (label, key) in const [
      ('actual', 'actual'),
      ('expected', 'expected_now'),
      ('forecast', 'forecast'),
      ('baseline', 'baseline'),
    ])
      if (line[key] != null)
        if (Metric.from(line[key]) case final its when its.isAvailable == isKnown)
          (_t(context, label), its),
  ];

  /// One of the five places of a goal, and what belongs to it beneath.
  Widget _place(BuildContext context, String key, String? value, List<String?> beneath) => FactRow(
    _t(context, key),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          value ?? notKnown(context),
          style: value == null ? null : Theme.of(context).textTheme.titleSmall,
        ),
        for (final line in beneath.nonNulls) PageNote(line),
      ],
    ),
  );

  String? _reached(BuildContext context, Json line) {
    final share = Metric.from(line['reached_percent']);
    if (!share.isAvailable) return null;

    return signOf(share.raw) < 0
        ? _t(context, 'fartherOff')
        : _t(context, 'reached', {
            'percent': isolated('${formatsOf(context).count(shareOf(share.raw)?.round())}%'),
          });
  }

  String? _trend(BuildContext context, Json line) {
    final change = figureOf(line['trend'], line, signed: true);
    if (change == null) return null;
    final better = line['is_getting_better'];

    return better == null || signOf(Metric.from(line['trend']).raw) == 0
        ? _t(context, 'trendFlat')
        : _t(context, better == true ? 'trendBetter' : 'trendWorse', {'change': change});
  }

  PageAct _count(BuildContext context, Json line) {
    String form(String key, [Map<String, Object?>? args]) => say(context, 'form.$key', args);

    return askAct(
      _t(context, 'count'),
      title: form('countTitle', {'name': asSaid(line['name'])}),
      action: form('noteIt'),
      asks: () async =>
          (_) => [
            FormAsk.words(
              'value',
              form('counted', {'unit': asSaid(line['unit']) ?? ''}),
              number: true,
              required: true,
            ),
            FormAsk.day('on', form('on'), required: true, to: Formats.toBusiness(DateTime.now())),
            noteAsk('note', form('note'), required: false),
          ],
      send: (answers) => desk.repository.noteCount(plan, {
        'key_result': line['key'],
        'value': typedIn(answers['value']),
        'on': answers['on'],
        'note': ?typedIn(answers['note']),
      }),
      done: form('noted'),
    );
  }
}

/// Everything the plans in force want, one plan after the other, with how each goal stands today.
class ObjectivesScreen extends StatelessWidget {
  const ObjectivesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.objectives',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final desk = PlansDesk(auth, filters, subject);

      return [
        PageNote(_t(context, 'pageSubtitle')),
        AsyncSection<List<Json>>(
          rows: 6,
          panel: true,
          load: desk.repository.objectives,
          builder: (context, plans) => plans.isEmpty
              ? NoPlans(_t(context, 'noPlans'), desk: desk)
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [for (final one in plans) ..._plan(context, one, desk)],
                ),
        ),
      ];
    },
  );

  List<Widget> _plan(BuildContext context, Json one, PlansDesk desk) {
    final plan = mapOf(one['plan']);
    final card = mapOf(one['scorecard']);
    final objectives = rowsOf(one['objectives']);

    return [
      PlanHead(plan, tab: 'goals', desk: desk),
      if (sentence(context, card['note']) case final note?) PageNote(note),
      if (objectives.isEmpty && !isWithheld(card['withheld'])) PageNote(_t(context, 'none')),
      GoalCards(
        objectives: objectives,
        scorecard: card,
        plan: (plan['id'] as num).toInt(),
        version: plan['version'],
        desk: desk,
      ),
    ];
  }
}

/// The name of a plan over what belongs to it, with the way to it.
class PlanHead extends StatelessWidget {
  const PlanHead(this.plan, {super.key, required this.tab, required this.desk});

  /// `{id, name, version}`.
  final Json plan;
  final String tab;
  final PlansDesk desk;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      Semantics(
        header: true,
        child: ProseText(asSaid(plan['name']) ?? '', style: Theme.of(context).textTheme.titleLarge),
      ),
      if (desk.tap(context, '/strategy/plans/${plan['id']}?tab=$tab') case final open?)
        LinkLine(say(context, 'toPlan'), open),
    ],
  );
}

/// No plan is in force, so there is nothing to follow, and where the plans are.
class NoPlans extends StatelessWidget {
  const NoPlans(this.words, {super.key, required this.desk});

  final String words;
  final PlansDesk desk;

  @override
  Widget build(BuildContext context) => SectionCard(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ProseText(words),
        if (desk.tap(context, '/strategy/plans') case final open?)
          LinkLine(say(context, 'toPlans'), open),
      ],
    ),
  );
}
