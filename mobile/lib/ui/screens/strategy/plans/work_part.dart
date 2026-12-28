/// The work of a plan in the order it can be done: who does it and by when, what it waits for and costs, how
/// far somebody said it is, and what the engine made of its calculation.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/adviser_acts.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../planning_decisions.dart' show typedIn;
import '../parts/asked_acts.dart';
import '../parts/listing.dart' show CenterTabs;
import '../parts/said.dart';
import '../strategy_page.dart';
import 'calculation.dart';
import 'goals_part.dart' show NoPlans, PlanHead;
import 'plans_words.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'work.$key', args);

String _form(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'form.$key', args);

class WorkRows extends StatelessWidget {
  const WorkRows(
    this.lines, {
    super.key,
    required this.title,
    required this.plan,
    required this.desk,
    required this.empty,
    this.note,
    this.themes = const [],
    this.objectives = const [],
    this.all,
    this.isWithheld = false,
    this.notes = false,
    this.today,
  });

  /// The lines of the roadmap, in their order.
  final List<Json> lines;
  final String title;
  final int plan;
  final PlansDesk desk;
  final String empty;
  final String? note;
  final List<Json> themes;
  final List<Json> objectives;

  /// Every line there is, where [lines] are only some: what one waits for can be among the others.
  final List<Json>? all;
  final bool isWithheld;

  /// Whether how far it is can be noted, and a task given for it.
  final bool notes;

  /// The day it is where the company is, as the server names it. It can be another than the one in Kuwait.
  final Object? today;

  @override
  Widget build(BuildContext context) => RowsCard(
    title: title,
    note: note,
    empty: isWithheld ? withheldNote(context) : empty,
    rows: [for (final line in lines) _row(context, line)],
    foot: [if (isWithheld && lines.isNotEmpty) PageNote(withheldNote(context))],
  );

  String? _names(BuildContext context, Object? keys, List<Json> among) => listed(context, [
    for (final key in listOf(keys))
      asSaid(among.where((one) => one['key'] == key).firstOrNull?['name']),
  ]);

  Widget _row(BuildContext context, Json line) {
    final step = mapOf(line['step']);
    final theme = themes.where((it) => it['key'] == line['theme_key']).firstOrNull;
    final serves = _names(context, line['objective_keys'], objectives);
    final waits = _names(context, line['waits_for'], all ?? lines);
    final means = listed(context, [for (final one in listOf(line['means'])) asSaid(one)]);
    final stones = rowsOf(line['milestones']);
    final conflicts = sentencesOf(Strings.of(context), line['conflicts']);

    return RowTile(
      title: asSaid(line['name']) ?? '',
      chips: [
        StateChip(codeSaid(context, step['state']), signalOfWork(codeOf(step['state']))),
        if (line['is_late'] == true) StateChip(_t(context, 'isLate'), Signal.danger),
      ],
      lines: [
        asSaid(line['what']),
        formatsOf(context).facts([
          lasts(context, line['starts_on'], line['due_on']) ?? _t(context, 'noDays'),
          personOf(line['person']) ?? _t(context, 'noPerson'),
          if (line['country'] != null) placeCalled(context, line['country']),
        ]),
        if (line['is_late'] == true)
          _t(context, 'late', {
            'day': isolated(dayOf(context, line['due_on']) ?? notKnown(context)),
          }),
        if (serves != null) _t(context, 'serves', {'names': serves}),
        if (theme != null) _t(context, 'theme', {'name': asSaid(theme['name'])}),
        if (waits != null) _t(context, 'waits', {'names': waits}),
        _cost(context, line),
        if (means != null) _t(context, 'means', {'names': means}),
        if (dayOf(context, step['on']) case final day?)
          formatsOf(context).facts([
            _t(context, 'noted', {'day': isolated(day)}),
            if (asSaid(step['by']) case final name?) _t(context, 'by', {'name': name}),
          ]),
      ],
      acts: [
        if (notes) ...[_step(context, line), _task(context, line)],
      ],
      children: [
        if (conflicts.isNotEmpty) SaidLines(line['conflicts'], isInTheWay: true),
        if (step['note'] case final String said when said.isNotEmpty) QuoteText(said),
        if (stones.isNotEmpty)
          Folded(
            bare: true,
            title: '${_t(context, 'milestones')} (${countOf(context, stones.length)})',
            children: [for (final stone in stones) _stone(context, line, stone)],
          ),
        if (mapOrNull(line['figures']) case final figures?)
          Folded(bare: true, title: _t(context, 'calculation'), children: [Calculation(figures)]),
      ],
    );
  }

  String _cost(BuildContext context, Json line) {
    if (line['money_is_withheld'] == true) return _t(context, 'moneyWithheld');
    final budget = mapOrNull(line['budget']);
    final amount = amountOf(budget?['amount'], budget ?? const {});
    if (budget == null || amount == null) return _t(context, 'noCost');
    final source = asSaid(budget['source']);

    return _t(context, source == null ? 'cost' : 'costFrom', {
      'amount': amount,
      'basis': codeSaid(context, budget['basis']),
      'source': source,
    });
  }

  Widget _stone(BuildContext context, Json line, Json stone) {
    final step = mapOf(stone['step']);
    final way = mapOrNull(stone['even_way']);
    final even = way == null ? null : figureOf(way['value'], mapOf(way['value']));

    return RowTile(
      title: asSaid(stone['name']) ?? '',
      chips: [
        if (step.isNotEmpty && codeOf(step['state']) != 'not_begun')
          StateChip(codeSaid(context, step['state']), signalOfWork(codeOf(step['state']))),
        if (stone['is_late'] == true) StateChip(_t(context, 'isLate'), Signal.danger),
      ],
      lines: [
        isolated(dayOf(context, stone['on']) ?? _t(context, 'noDays')),
        if (even != null) _t(context, 'evenWay', {'amount': even, 'name': asSaid(way!['of'])}),
        asSaid(step['note']),
      ],
      acts: [if (notes) _step(context, line, stone)],
    );
  }

  /// How far the work, or one milestone of it, is.
  PageAct _step(BuildContext context, Json line, [Json? stone]) {
    final state = codeOf(mapOf((stone ?? line)['step'])['state']);
    String form(String key, [Map<String, Object?>? args]) => _form(context, key, args);

    return askAct(
      _t(context, 'noteStep'),
      title: form('stepTitle', {'name': asSaid((stone ?? line)['name'])}),
      action: form('noteIt'),
      held: {'state': state == null || state == 'not_begun' ? 'underway' : state},
      asks: () async =>
          (answers) => [
            FormAsk.choice('state', form('state'), [
              for (final one in workStates) (one, say(context, 'workStates.$one'), null),
            ], required: true),
            FormAsk.day(
              'on',
              form('on'),
              required: true,
              to: dayIn(today) ?? Formats.toBusiness(DateTime.now()),
            ),
            noteAsk(
              'note',
              form('whatHappened'),
              hint: form('whatHappenedHint'),
              required: const {'held_up', 'dropped'}.contains(answers['state']),
            ),
          ],
      send: (answers) => desk.repository.noteStep(plan, {
        'initiative': line['key'],
        'milestone': ?stone?['key'],
        'state': answers['state'],
        'on': answers['on'],
        'note': ?typedIn(answers['note']),
      }),
      done: form('noted'),
    );
  }

  PageAct _task(BuildContext context, Json line) {
    String form(String key, [Map<String, Object?>? args]) => _form(context, key, args);

    return askAct(
      _t(context, 'giveTask'),
      title: form('taskTitle', {'name': asSaid(line['name'])}),
      action: form('give'),
      asks: () async {
        final people = rowsOf((await desk.repository.material())['people']);

        return (_) => [
          noteAsk('detail', form('taskDetail'), required: false),
          FormAsk.day(
            'target_on',
            form('dueOn'),
            hint: line['due_on'] == null ? null : form('taskDue'),
          ),
          FormAsk.choice('for', form('for'), peopleChoices(people)),
        ];
      },
      send: (answers) => desk.repository.giveTask(plan, {
        'initiative': line['key'],
        'detail': ?typedIn(answers['detail']),
        'target_on': ?answers['target_on'],
        'for': ?int.tryParse('${answers['for']}'),
      }),
      done: form('given'),
    );
  }
}

bool _isLate(Json line) =>
    line['is_late'] == true || rowsOf(line['milestones']).any((stone) => stone['is_late'] == true);

String? _stateOf(Json line) => codeOf(mapOf(line['step'])['state']);

final _which = <String, bool Function(Json line)>{
  'all': (_) => true,
  'open': (line) => !const {'done', 'dropped'}.contains(_stateOf(line)),
  'late': _isLate,
  'held': (line) => _stateOf(line) == 'held_up' || listOf(line['conflicts']).isNotEmpty,
};

/// All the work of the plans in force, one plan after the other: what is late, what is held up, and what
/// waits for what.
class InitiativesScreen extends StatefulWidget {
  const InitiativesScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.at = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `{'which': 'late'}` opens it on what is late.
  final Map<String, String> at;

  @override
  State<InitiativesScreen> createState() => _InitiativesScreenState();
}

class _InitiativesScreenState extends State<InitiativesScreen> {
  late String _chosen = _which.containsKey(widget.at['which']) ? widget.at['which']! : 'all';

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.initiatives',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final desk = PlansDesk(widget.auth, widget.filters, subject);

      return [
        PageNote(_t(context, 'pageSubtitle')),
        AsyncSection<List<Json>>(
          rows: 6,
          panel: true,
          load: desk.repository.initiatives,
          builder: (context, plans) => plans.isEmpty
              ? NoPlans(_t(context, 'noPlans'), desk: desk)
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    CenterTabs(
                      tabs: [for (final key in _which.keys) (key, _t(context, 'which.$key'))],
                      value: _chosen,
                      onChanged: (value) => setState(() => _chosen = value),
                    ),
                    for (final one in plans) ..._plan(context, one, desk),
                  ],
                ),
        ),
      ];
    },
  );

  List<Widget> _plan(BuildContext context, Json one, PlansDesk desk) {
    final plan = mapOf(one['plan']);
    final roadmap = mapOf(one['roadmap']);
    final all = rowsOf(roadmap['lines']);

    return [
      PlanHead(plan, tab: 'work', desk: desk),
      WorkRows(
        [...all.where(_which[_chosen]!)],
        all: all,
        title: _t(context, 'which.$_chosen'),
        plan: (plan['id'] as num).toInt(),
        desk: desk,
        themes: rowsOf(one['themes']),
        empty: _t(context, _chosen == 'all' ? 'none' : 'noneOfThese'),
        isWithheld: isWithheld(roadmap['withheld']),
        today: roadmap['today'],
      ),
    ];
  }
}
