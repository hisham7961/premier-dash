/// The plans of a company: what is in force and what is being written, having a draft made from a question,
/// and laying two to four ways beside one another.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show ActBar, PageAct;
import '../../planning_decisions.dart' show typedIn;
import '../parts/asked_acts.dart';
import '../office/brief_points.dart' show PointLight;
import '../parts/listing.dart';
import '../parts/nothing_yet.dart';
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import '../strategy_page.dart';
import 'first_page.dart';
import 'plans_drawn.dart';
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

  /// What leads and the list under it both begin with the first page of all plans.
  final _firstPage = FirstPage();

  /// The company has no plan at all: one piece says so and begins the first, in place of an empty list.
  bool _hasNone = false;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.plans',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final desk = PlansDesk(widget.auth, widget.filters, subject);
      final state = widget.at['state'];
      final company = subject.desk.at('');
      if (_company != null && _company != company) _beside = const [];
      _company = company;

      return [
        // On a tablet all plans stand beside what leads.
        Sides([
          if (_beside.length > 1)
            AsyncSection<Json>(
              key: ValueKey(_beside.join(',')),
              shape: const LeadShape(),
              load: () => desk.repository.compared(_beside),
              builder: (context, compared) => PlansCompared(
                compared,
                desk: desk,
                onClose: () => setState(() => _beside = const []),
              ),
            )
          else
            // What leads is the whole company's, however the list under it is narrowed.
            AsyncSection<Json>(
              shape: const LeadShape(),
              load: () async {
                final answer = await _firstPage.of(company, desk.repository.plans, const {}, 1);
                final hasNone =
                    rowsOf(answer['data']).isEmpty && mapOf(answer['meta'])['withheld'] != true;
                if (mounted && hasNone != _hasNone) setState(() => _hasNone = hasNone);

                return answer;
              },
              builder: (context, answer) => _hasNone
                  ? NothingYet(
                      _t(context, 'none'),
                      more: desk.mayPrepare ? _t(context, 'beginOnTheWeb') : null,
                      begins: desk.mayPrepare ? _question(context, desk) : null,
                    )
                  : PlansLead(rowsOf(answer['data']), desk: desk),
            ),
          if (!_hasNone)
            Aside(
              CenterList(
                title: _t(context, 'title'),
                ask: (filters, page) =>
                    _firstPage.of(company, desk.repository.plans, filters, page),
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
                    : Align(
                        alignment: AlignmentDirectional.centerStart,
                        child: WordLink.on(
                          _t(context, 'compare'),
                          onPressed: () => _choose(context, rows),
                        ),
                      ),
                row: (one) => PlanRow(one, desk: desk),
                together: (rows, _) => PlansInTime(rows, desk: desk),
              ),
            ),
          if (desk.mayPrepare && !_hasNone)
            Tile(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
                  PageNote(_t(context, 'beginOnTheWeb')),
                  ActBar(firm: false, first: _question(context, desk)),
                ],
              ),
            ),
        ]),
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

/// Two to four ways beside one another: what each wants, costs, risks and gives up. Nothing is ranked, and
/// sums in different currencies are never added.
class PlansCompared extends StatelessWidget {
  const PlansCompared(this.compared, {super.key, required this.desk, required this.onClose});

  /// `{plans, note}`.
  final Json compared;
  final PlansDesk desk;
  final VoidCallback onClose;

  static String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      say(context, 'compare.$key', args);

  @override
  Widget build(BuildContext context) {
    final plans = rowsOf(compared['plans']);
    final hues = [context.hues.sky, context.hues.violet, context.hues.teal, context.hues.amber];
    final said = [for (final one in plans) Map.fromEntries(_lines(context, one))];

    /// Its light and its name: which of them an answer belongs to.
    Widget named(BuildContext context, int at) => Row(
      spacing: Space.two,
      children: [
        PointLight(hues[at % hues.length]),
        Expanded(
          child: Text(
            asSaid(plans[at]['name']) ?? '',
            style: context.type.bodySmall,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
          ),
        ),
      ],
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Tile(
          rank: Rank.lead,
          title: _t(context, 'title'),
          child: Builder(
            builder: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final (at, one) in plans.indexed)
                  EntryRow(
                    name: asSaid(one['name']) ?? '',
                    lead: PointLight(hues[at % hues.length]),
                    about: beside(Strings.of(context), [
                      _t(context, 'state.${one['state']}', {'n': isolated('${one['version']}')}),
                      ?lasts(context, one['starts_on'], one['ends_on']),
                    ]),
                    beneath: PlanSpan(one, among: plans, hue: hues[at % hues.length]),
                    goesOn: true,
                    onTap: desk.tap(context, '/strategy/plans/${one['id']}'),
                  ),
                const SizedBox(height: Space.two),
                if (sentence(context, compared['note']) case final note?) PageNote(note),
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: WordLink(say(context, 'list.closeCompare'), onPressed: onClose),
                ),
              ],
            ),
          ),
        ),
        // One question at a time, and what each of them answers to it.
        for (final key in _asked)
          Tile(
            title: _t(context, key),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                for (final at in plans.indexed.map((one) => one.$1))
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.one,
                    children: [
                      named(context, at),
                      ProseText(switch (said[at][key]) {
                        final lines? when lines.isNotEmpty => lines.join('\n'),
                        _ => _t(context, 'notWritten'),
                      }),
                      if (key == 'budget' && sumsOf(plans[at]['budget']).length > 1)
                        PageNote(_t(context, 'budgetNote')),
                    ],
                  ),
              ],
            ),
          ),
      ],
    );
  }

  /// When each begins and ends is drawn over them.
  static const _asked = [
    'goals',
    'budget',
    'in_the_way',
    'work',
    'risks',
    'assumptions',
    'countries',
    'law',
    'trade_off',
  ];

  List<MapEntry<String, List<String>>> _lines(BuildContext context, Json one) {
    final risks = mapOf(one['risks']);
    final high = shareOf(mapOf(risks['by_effect'])['high']) ?? 0;
    final assumptions = mapOf(one['assumptions']);
    final assumed = shareOf(assumptions['assumed']) ?? 0;
    final without = shareOf(one['work_without_a_budget']) ?? 0;
    final inTheWay = sentencesOf(Strings.of(context), one['in_the_way']);

    return [
      MapEntry('goals', [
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
      ]),
      MapEntry('countries', [
        ?listed(context, [for (final code in listOf(one['countries'])) placeCalled(context, code)]),
      ]),
      MapEntry(
        'budget',
        one['money_is_withheld'] == true
            ? [say(context, 'frame.budgetWithheld')]
            : [
                ...sumsOf(one['budget']),
                if (without > 0) sayMany(context, 'compare.without', without),
              ],
      ),
      MapEntry('work', [
        for (final work in rowsOf(one['work'])) ...[
          formatsOf(context).facts([
            asSaid(work['name']),
            if (dayOf(context, work['due_on']) case final day?) isolated(day),
          ]),
          for (final (key, words) in const [('base', 'leaves'), ('worst', 'atWorst')])
            if (mapOf(mapOf(work['cases'])[key]) case final its when its.isNotEmpty)
              '${_t(context, words)} ${_cash(context, mapOf(its['figures'])['net_cash'])}',
        ],
      ]),
      MapEntry('risks', [
        sayMany(context, 'compare.riskCount', risks['count']),
        if (high > 0) _t(context, 'high', {'n': countOf(context, high)}),
      ]),
      MapEntry('assumptions', [
        sayMany(context, 'compare.assumptionCount', assumptions['count']),
        if (assumed > 0) _t(context, 'assumed', {'n': countOf(context, assumed)}),
      ]),
      MapEntry('law', [
        for (final MapEntry(key: country, value: standing) in mapOf(one['law']).entries)
          '${placeCalled(context, country)}: '
              '${sentence(context, mapOf(standing)['said']) ?? notKnown(context)}',
      ]),
      MapEntry('trade_off', [?asSaid(one['trade_off'])]),
      MapEntry('in_the_way', inTheWay.isEmpty ? [_t(context, 'nothingInTheWay')] : inTheWay),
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
