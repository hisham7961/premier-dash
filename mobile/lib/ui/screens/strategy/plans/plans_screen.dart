/// The plans of a company: what is in force and what is being written, having a draft made from a question,
/// and laying two to four ways beside one another.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../planning_decisions.dart' show typedIn;
import '../parts/asked_acts.dart';
import '../parts/compare.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
import '../strategy_page.dart';
import 'plans_words.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'list.$key', args);

String _form(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'form.$key', args);

/// As many as the server lays beside one another.
const _most = 4;

class PlansScreen extends StatefulWidget {
  const PlansScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// `{'state': 'draft', 'words': 'shop', 'compare': '1,2'}` as a link names them.
  final Map<String, String> at;

  @override
  State<PlansScreen> createState() => _PlansScreenState();
}

class _PlansScreenState extends State<PlansScreen> {
  late List<int> _beside = {
    for (final one in (widget.at['compare'] ?? '').split(',')) ?int.tryParse(one),
  }.take(_most).toList();

  /// Whose plans they are: those of one company are not looked for in another.
  String? _company;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.plans',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final desk = PlansDesk(widget.auth, widget.filters, subject);
      final state = widget.at['state'];
      final company = subject.desk.at('');
      if (_company != null && _company != company) _beside = const [];
      _company = company;

      return [
        PageNote(_t(context, 'subtitle')),
        if (_beside.length > 1)
          SectionCard(
            title: say(context, 'compare.title'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 8,
              children: [
                LinkLine(_t(context, 'closeCompare'), () => setState(() => _beside = const [])),
                AsyncSection<Json>(
                  key: ValueKey(_beside.join(',')),
                  rows: 5,
                  load: () => desk.repository.compared(_beside),
                  builder: (context, compared) => PlansCompared(compared, desk: desk),
                ),
              ],
            ),
          ),
        CenterList(
          title: _t(context, 'title'),
          ask: desk.repository.plans,
          search: _t(context, 'search'),
          start: {if (planStates.contains(state)) 'state': state!, 'q': ?widget.at['words']},
          filters: [
            FormAsk.choice('state', _t(context, 'state'), [
              for (final one in planStates) (one, _t(context, 'states.$one'), null),
            ]),
          ],
          none: (_, {required isNarrowed}) => _t(context, isNarrowed ? 'noneFound' : 'none'),
          head: (rows, _) => rows.length < 2
              ? const SizedBox.shrink()
              : Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  child: LinkLine(_t(context, 'compare'), () => _choose(context, rows)),
                ),
          row: (one) => PlanRow(one, desk: desk),
        ),
        if (desk.mayPrepare)
          SectionCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 8,
              children: [
                PageNote(_t(context, 'beginOnTheWeb')),
                ActBar(firm: false, first: _question(context, desk)),
              ],
            ),
          ),
      ];
    },
  );

  /// Which are laid beside one another, out of those that are in view.
  Future<void> _choose(BuildContext context, List<Json> rows) async {
    List<int> chosen(Json answers) => [
      for (final one in rows)
        if (answers['${one['id']}'] == true) (one['id'] as num).toInt(),
    ];
    final last = '${rows.last['id']}';
    final beside = await showSheet<Object?>(
      context,
      FormSheet(
        title: _t(context, 'compareTitle'),
        body: _t(context, 'compareBody'),
        action: _t(context, 'compare'),
        held: {for (final id in _beside) '$id': true},
        asks: (_) => [
          for (final one in rows) FormAsk.yes('${one['id']}', asSaid(one['name']) ?? ''),
        ],
        // Said once, under the last of them.
        wrong: (name, answers) =>
            name == last && (chosen(answers).length < 2 || chosen(answers).length > _most)
            ? _t(context, 'compareRange')
            : null,
        send: (answers) async => chosen(answers),
      ),
    );
    if (beside is List<int> && mounted) setState(() => _beside = beside);
  }

  PageAct _question(BuildContext context, PlansDesk desk) {
    String form(String key) => _form(context, key);
    Object? made;

    return askAct(
      _t(context, 'question'),
      title: form('questionTitle'),
      body: form('questionBody'),
      action: form('makeDraft'),
      held: {'language': Strings.of(context).locale.languageCode},
      asks: () async {
        final material = await desk.repository.material();
        final figures = rowsOf(material['figures']);
        final places = {
          for (final one in rowsOf(material['markets']))
            if (mapOf(one['value'])['country'] case final String code) code,
        };

        return (answers) {
          final figure = figures.where((one) => one['id'] == answers['metric']).firstOrNull;

          return [
            FormAsk.words(
              'question',
              form('question'),
              hint: form('questionHint'),
              required: true,
              lines: 2,
            ),
            FormAsk.choice('metric', form('metric'), [
              for (final one in figures)
                ('${one['id']}', sentence(context, one['name']) ?? '', null),
            ], required: true),
            if (figure != null)
              FormAsk.choice('over', form('over'), [
                for (final span in listOf(figure['over'])) ('$span', form('spans.$span'), null),
              ], required: true),
            FormAsk.choice('how', form('how'), [
              for (final how in const ['times', 'percent', 'value']) (how, form('hows.$how'), null),
            ], required: true),
            FormAsk.words('by', form('by'), hint: form('byHint'), number: true, required: true),
            FormAsk.day(
              'until',
              form('until'),
              required: true,
              from: Formats.toBusiness(DateTime.now()),
            ),
            for (final code in places)
              FormAsk.yes(
                'in_$code',
                _form(context, 'inPlace', {'place': placeCalled(context, code)}),
              ),
            FormAsk.choice('language', form('language'), [
              ('ar', form('arabic'), null),
              ('en', form('english'), null),
            ], required: true),
          ];
        };
      },
      send: (answers) async => made = (await desk.repository.ask({
        for (final key in const ['question', 'metric', 'over', 'how', 'by', 'until', 'language'])
          key: typedIn(answers[key]),
        'countries': [
          for (final MapEntry(:key, :value) in answers.entries)
            if (key.startsWith('in_') && value == true) key.substring(3),
        ],
      }))['id'],
      done: form('draftMade'),
      after: () {
        if (context.mounted) desk.tap(context, '/strategy/plans/$made')?.call();
      },
    );
  }
}

/// A plan as its version in force tells it: what it is for, how its goals stand, what is late and what
/// waits for somebody.
class PlanRow extends StatelessWidget {
  const PlanRow(this.one, {super.key, required this.desk});

  final Json one;
  final PlansDesk desk;

  @override
  Widget build(BuildContext context) {
    final shown = mapOrNull(one['shown']);
    final sums = sumsOf(shown?['budget']);
    final results = [
      for (final result in rowsOf(one['results']))
        if ((shareOf(result['count']) ?? 0) > 0)
          '${codeSaid(context, result['state'])} ${isolated(countOf(context, result['count']))}',
    ];
    final late = shareOf(one['late']) ?? 0;

    return RowTile(
      title: asSaid(one['name']) ?? '',
      chips: [
        StateChip(codeSaid(context, one['state']), signalOfVersion(codeOf(one['state']))),
        if (one['waiting_version'] case final version?)
          StateChip(_t(context, 'waits', {'n': isolated('$version')}), Signal.warning),
        if (one['has_open_review'] == true) StateChip(_t(context, 'review'), Signal.warning),
        if ((shareOf(one['drafts']) ?? 0) > 0 && one['version_in_force'] != null)
          StateChip(_t(context, 'draft'), Signal.info),
        if (late > 0) StateChip(sayMany(context, 'list.late', late), Signal.danger),
      ],
      lines: [
        if (shown != null) ...[
          asSaid(shown['summary']),
          formatsOf(context).facts([
            lasts(context, shown['starts_on'], shown['ends_on']),
            personOf(shown['owner']) ?? _t(context, 'noOwner'),
            listed(context, [
              for (final code in listOf(shown['countries'])) placeCalled(context, code),
            ]),
          ]),
          formatsOf(context).facts([
            sayMany(context, 'list.objectives', shown['objectives']),
            sayMany(context, 'list.initiatives', shown['initiatives']),
          ]),
          if (shown['budget'] == null)
            _t(context, 'budgetWithheld')
          else if (listed(context, sums) case final all?)
            _t(context, 'budget', {'sums': all}),
        ],
        if (listed(context, results) case final all?) _t(context, 'results', {'of': all}),
        if (asSaid(mapOf(one['instead_of'])['name']) case final name?)
          _t(context, 'insteadOf', {'name': name}),
      ],
      onTap: desk.tap(context, '/strategy/plans/${one['id']}'),
    );
  }
}

/// Two to four ways beside one another: what each wants, costs, risks and gives up. Nothing is ranked, and
/// sums in different currencies are never added.
class PlansCompared extends StatelessWidget {
  const PlansCompared(this.compared, {super.key, required this.desk});

  /// `{plans, note}`.
  final Json compared;
  final PlansDesk desk;

  static String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      say(context, 'compare.$key', args);

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 10,
    children: [
      if (sentence(context, compared['note']) case final note?) PageNote(note),
      CompareCards(
        items: [
          for (final one in rowsOf(compared['plans']))
            Compared(
              title: asSaid(one['name']) ?? '',
              subtitle: _t(context, 'state.${one['state']}', {'n': isolated('${one['version']}')}),
              lines: [
                for (final (key, lines) in _lines(context, one))
                  ComparedLine(
                    _t(context, key),
                    value: Text(lines.isEmpty ? _t(context, 'notWritten') : lines.join('\n')),
                    note: key == 'budget' && sumsOf(one['budget']).length > 1
                        ? _t(context, 'budgetNote')
                        : null,
                  ),
              ],
              onTap: desk.tap(context, '/strategy/plans/${one['id']}'),
            ),
        ],
      ),
    ],
  );

  List<(String, List<String>)> _lines(BuildContext context, Json one) {
    final risks = mapOf(one['risks']);
    final high = shareOf(mapOf(risks['by_effect'])['high']) ?? 0;
    final assumptions = mapOf(one['assumptions']);
    final assumed = shareOf(assumptions['assumed']) ?? 0;
    final without = shareOf(one['work_without_a_budget']) ?? 0;
    final inTheWay = sentencesOf(Strings.of(context), one['in_the_way']);

    return [
      (
        'goals',
        [
          for (final goal in rowsOf(one['goals']))
            _t(context, 'goal', {
              'name': asSaid(goal['name']),
              'target':
                  amountOf(goal['target'], {
                    ...goal,
                    'measure': goal['metric'] == null ? 'counted' : 'metric',
                  }) ??
                  notKnown(context),
              'day': isolated(dayOf(context, goal['target_on']) ?? notKnown(context)),
            }),
        ],
      ),
      ('days', [?lasts(context, one['starts_on'], one['ends_on'])]),
      (
        'countries',
        [
          ?listed(context, [
            for (final code in listOf(one['countries'])) placeCalled(context, code),
          ]),
        ],
      ),
      (
        'budget',
        one['money_is_withheld'] == true
            ? [say(context, 'frame.budgetWithheld')]
            : [
                ...sumsOf(one['budget']),
                if (without > 0) sayMany(context, 'compare.without', without),
              ],
      ),
      (
        'work',
        [
          for (final work in rowsOf(one['work'])) ...[
            formatsOf(context).facts([
              asSaid(work['name']),
              if (dayOf(context, work['due_on']) case final day?) isolated(day),
            ]),
            for (final (key, words) in const [('base', 'leaves'), ('worst', 'atWorst')])
              if (mapOf(mapOf(work['cases'])[key]) case final its when its.isNotEmpty)
                '${_t(context, words)} ${_cash(context, mapOf(its['figures'])['net_cash'])}',
          ],
        ],
      ),
      (
        'risks',
        [
          sayMany(context, 'compare.riskCount', risks['count']),
          if (high > 0) _t(context, 'high', {'n': countOf(context, high)}),
        ],
      ),
      (
        'assumptions',
        [
          sayMany(context, 'compare.assumptionCount', assumptions['count']),
          if (assumed > 0) _t(context, 'assumed', {'n': countOf(context, assumed)}),
        ],
      ),
      (
        'law',
        [
          for (final MapEntry(key: country, value: standing) in mapOf(one['law']).entries)
            '${placeCalled(context, country)}: '
                '${sentence(context, mapOf(standing)['said']) ?? notKnown(context)}',
        ],
      ),
      ('trade_off', [?asSaid(one['trade_off'])]),
      ('in_the_way', inTheWay.isEmpty ? [_t(context, 'nothingInTheWay')] : inTheWay),
    ];
  }

  String _cash(BuildContext context, Object? figure) {
    final metric = Metric.from(figure);

    return figureOf(figure, const {}) ??
        metric.refusalText(
          Strings.of(context).isArabic,
          Strings.of(context).or,
          notKnown(context),
        ) ??
        notKnown(context);
  }
}
