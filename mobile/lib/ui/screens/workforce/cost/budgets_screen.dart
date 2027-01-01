/// The budgets of an office: the one that waits for a yes, measured against what the whole office may spend, with its
/// answer beside it; what is left of those in force, all of them against the same day of the month, each open to its
/// terms; those of before, and how one is asked for. A yes is given to what was read: the budget stands above the
/// button, and its fingerprint goes along.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/cost_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../academy/led_list.dart' show InFoot, LedPair;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/further_pages.dart';
import '../parts/moments.dart';
import '../workforce_page.dart';
import 'budget_form.dart';
import 'cost_parts.dart';
import 'cost_words.dart';

class BudgetsScreen extends StatelessWidget {
  const BudgetsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.costs.budgets',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, office) {
      final costs = CostRepository(office.desk);

      return [
        AsyncSection<Json>(
          rows: 6,
          panel: true,
          load: costs.budgets,
          builder: (context, now) => _Budgets(now, costs: costs),
        ),
        FurtherPages(
          const ['workforce.costs', 'workforce.costs.lines', 'workforce.costs.load'],
          office: office,
          auth: auth,
          filters: filters,
        ),
      ];
    },
  );
}

class _Budgets extends StatelessWidget {
  const _Budgets(this.now, {required this.costs});

  final Json now;
  final CostRepository costs;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final may = listOfActs(now);
    final (waiting, inForce, before) = (
      rowsOf(now['waiting']),
      rowsOf(now['in_force']),
      rowsOf(now['before']),
    );
    PageAct ask([Json? before]) =>
        _ask(context, costs, atOnce: may.contains('ask_and_approve'), before: before);
    final begin = may.contains('ask') ? ask() : null;
    // What the whole office may spend in a month is the measure of one that waits.
    final ofOffice = [
      for (final one in inForce)
        if (one['scope'] == 'office') mapOf(one['in_dollars'])['month'],
    ].nonNulls.firstOrNull;

    Widget waits(Cuts? grip) => _Waiting(waiting, costs: costs, ofOffice: ofOffice, grip: grip);
    Widget holds(Cuts? grip) => _InForce(
      inForce,
      costs: costs,
      grip: grip,
      begin: begin,
      change: begin == null ? null : ask,
    );
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (waiting.isEmpty)
          if (inForce.isEmpty)
            Tile(
              rank: Rank.lead,
              child: Blank(
                title: costSay(strings, 'budgets.none'),
                sign: Signs.wallet,
                act: begin == null ? null : IntrinsicWidth(child: ActBar(first: begin)),
              ),
            )
          else
            holds(null)
        else if (isWide)
          Sides([holds(null), Aside(waits(null))])
        else
          LedPair(above: waits, below: holds),
        if (before.isNotEmpty)
          RowPanel(
            children: [
              FoldRow(
                name: costSay(strings, 'budgets.before'),
                figureText: '${before.length}',
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (final one in before)
                      FoldRow(
                        name: _nameOf(strings, one),
                        about: together(strings, [
                          costSay(strings, 'budgets.states.${one['state']}'),
                          if (one['ended_at'] case final at?) dayOf(context, at),
                        ]),
                        figureText: _amounts(context, one).firstOrNull,
                        within: (context) => Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          spacing: Space.two,
                          children: [
                            // The first stands in the row itself.
                            for (final amount in _amounts(context, one).skip(1))
                              Text(amount, style: context.type.bodyMedium),
                            _Terms(one),
                          ],
                        ),
                      ),
                  ],
                ),
              ),
            ],
          ),
      ],
    );
  }
}

String _nameOf(Strings strings, Json budget) =>
    isolated(inLanguage(strings, budget['name'], budget['name_ar']) ?? '');

/// How much it allows, over each time it allows something for: the month first.
List<String> _amounts(BuildContext context, Json budget, {Set<String> told = const {}}) => [
  for (final window in const ['month', 'day', 'run'])
    if (!told.contains(window))
      if (mapOf(budget['money'])[window] case final Object amount)
        costSay(Strings.of(context), 'budgets.amount', {
          'amount': amountSaid(context, amount, budget['currency']),
          'window': costSay(Strings.of(context), 'windows.$window'),
        }),
];

/// What waits for a yes. Lime is for whoever can give it now.
class _Waiting extends StatelessWidget {
  const _Waiting(this.waiting, {required this.costs, this.ofOffice, this.grip});

  final List<Json> waiting;
  final CostRepository costs;
  final Object? ofOffice;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: waiting.any((one) => listOfActs(one).contains('approve')) ? Rank.signal : Rank.usual,
    grip: grip,
    child: Builder(
      builder: (context) {
        final acts = _actsOn(context, waiting.first, costs, ofOffice: ofOffice);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Headline(costSay(Strings.of(context), 'budgets.waiting')),
            BudgetRow(waiting.first, ofOffice: ofOffice, isTold: true, isWhole: false),
            if (acts.isNotEmpty)
              ActBar(first: acts.first, others: acts.sublist(1), isEven: acts.length == 2),
            for (final one in waiting.skip(1))
              FoldRow(
                name: _nameOf(Strings.of(context), one),
                figureText: _amounts(context, one).firstOrNull,
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.three,
                  children: [
                    BudgetRow(one, ofOffice: ofOffice, isTold: true, isNamed: true),
                    if (_actsOn(context, one, costs, ofOffice: ofOffice) case [
                      final first,
                      ...final others,
                    ])
                      ActBar(first: first, others: others, isEven: others.length == 1, firm: false),
                  ],
                ),
              ),
            // The next piece grips in beside it.
            InFoot(grip, child: _Asked(waiting.first)),
          ],
        );
      },
    ),
  );
}

/// What is left of each budget in force, the one nearest its end first, on bars that share the line of today. A budget
/// opens under its own bar to what it allows, whom it pays and what can be done with it.
class _InForce extends StatelessWidget {
  const _InForce(this.budgets, {required this.costs, this.grip, this.begin, this.change});

  final List<Json> budgets;
  final CostRepository costs;
  final Cuts? grip;

  /// Setting or asking for another.
  final PageAct? begin;
  final PageAct Function(Json before)? change;

  /// The limit a budget is drawn by: its month.
  static Json? _drawnOf(Json budget) =>
      rowsOf(budget['standing'])
          .where((one) => isOfTheMonth(one) && one['taken'] != null)
          .firstOrNull;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        String t(String key, [Map<String, Object?>? args]) => costSay(strings, key, args);
        final rows = [for (final one in budgets) (one, _drawnOf(one))];
        final drawn = [
          for (final row in rows)
            if (row.$2 != null) row,
        ]..sort((one, other) => sizeOf(other.$2!['share']).compareTo(sizeOf(one.$2!['share'])));
        final days = {for (final (_, one) in drawn) one!['begins_again']};

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                t('budgets.inForce'),
                about: days.length == 1
                    ? t('limits.opensAgain', {'day': dayOf(context, days.first)})
                    : null,
              ),
            ),
            if (budgets.isEmpty)
              ProseText(t('budgets.none'), style: context.type.bodyMedium)
            else
              const SizedBox(height: Space.one),
            for (final (index, (one, limit)) in drawn.indexed)
              FoldRow(
                name: _nameOf(strings, one),
                figure: Text(
                  limit!['state'] == 'used_up'
                      ? t('limits.overWord')
                      : t('limits.leftWord', {'amount': limitWhole(context, limit, limit['left'])}),
                  style: (index == 0 ? FigureSize.head : FigureSize.row).words(context),
                ),
                beneath: _bar(context, limit, isNamed: index == 0, saysDay: days.length > 1),
                within: (context) => _within(context, one, drawn: limit),
              ),
            for (final (one, limit) in rows)
              if (limit == null)
                FoldRow(
                  name: _nameOf(strings, one),
                  figureText: _amounts(context, one).firstOrNull,
                  within: (context) => _within(context, one),
                ),
            if (drawn.any((row) => sizeOf(row.$2!['estimated']) > 0)) const EstimatedKey(),
            if (begin case final act?)
              Padding(
                padding: const EdgeInsets.only(top: Space.two),
                child: ActBar(first: act, firm: false),
              ),
          ],
        );
      },
    ),
  );

  Widget _bar(BuildContext context, Json limit, {required bool isNamed, required bool saysDay}) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'limits.$key', args);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        LimitBar(
          used: sizeOf(limit['taken']),
          limit: sizeOf(limit['limit']),
          estimated: sizeOf(limit['estimated']),
          state: limit['state'],
          today: monthGone(limit['begins_again']),
          isNamed: isNamed,
          high: isNamed ? 28 : 16,
        ),
        ProseText(
          [
            '${limitSaid(context, limit, limit['taken'], isBare: true)} '
                '${t('ofAll', {'limit': limitSaid(context, limit, limit['limit'])})}',
            if (limit['state'] == 'near') amidLine(t('near')),
            if (saysDay) amidLine(t('opensAgain', {'day': dayOf(context, limit['begins_again'])})),
          ].join(strings.isArabic ? '، ' : ', '),
          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
        ),
      ],
    );
  }

  Widget _within(BuildContext context, Json one, {Json? drawn}) {
    final acts = [..._actsOn(context, one, costs), ?change?.call(one)];
    final besides = [
      for (final limit in rowsOf(one['standing']))
        if (drawn == null || limit['window'] != 'month' || limit['unit'] != drawn['unit']) limit,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        BudgetRow(
          one,
          isTold: true,
          isNamed: true,
          // What is left says how much is allowed already, where that is written in the same money.
          told: {
            if (one['currency'] == 'USD')
              for (final limit in rowsOf(one['standing']))
                if ((limit['unit'] ?? 'money') == 'money') '${limit['window']}',
          },
          besides: besides,
        ),
        if (acts.isNotEmpty) ActBar(first: acts.first, others: acts.sublist(1), firm: false),
      ],
    );
  }
}

/// Asking for a budget, or setting it in one step for whoever may approve what they ask for.
PageAct _ask(BuildContext context, CostRepository costs, {required bool atOnce, Json? before}) {
  final strings = Strings.of(context);
  String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'budgets.$key', args);
  final words = atOnce ? 'now' : 'ask';

  return askAct(
    t(before == null ? words : 'change'),
    title: before == null ? null : t('changeThis'),
    // Whose it is and what it allows now, for whoever writes the new amount.
    record: before == null
        ? null
        : together(strings, [
            _nameOf(strings, before),
            if (_amounts(context, before).firstOrNull case final amount?)
              amidLine(t('nowIs', {'amount': amount})),
          ]),
    body: [t('${words}Body'), if (before != null) t('changeBody')].join(' '),
    action: t('${words}Act'),
    held: budgetHeld(before),
    mayWait: const {'day_money', 'run_money', 'provider', 'limits', 'until'},
    // Some of them are set and some may be: neither what can be added nor what is there.
    waitsUnder: strings('workforce.phone.cost.otherTerms'),
    // Whose a budget is stays as it is when it is changed: the line of the rest says it.
    usual: {
      if (before != null) ...['scope', 'target'],
      'when_near',
    },
    asks: () async {
      final choices = await costs.choices();

      return (answers) {
        final all = budgetAsks(strings, choices, answers);

        return before == null
            ? all
            : [
                ...all.where((ask) => ask.name == 'month_money'),
                ...all.where((ask) => ask.name != 'month_money'),
              ];
      };
    },
    send: (answers) => costs.ask(budgetSaid(answers), now: atOnce),
    done: t(atOnce ? 'set' : 'asked'),
  );
}

/// One budget in full, as it is read before it is answered: for which work, how much and how much of the month of the
/// whole office that is, whom it pays, what holds beside the money, why it was asked for and by whom, and who decided.
class BudgetRow extends StatelessWidget {
  const BudgetRow(
    this.budget, {
    super.key,
    this.ofOffice,
    this.isTold = false,
    this.isNamed = false,
    this.isWhole = true,
    this.told = const {},
    this.besides = const [],
  });

  /// Who asked for it is said here as well, and not further down.
  final bool isWhole;

  final Json budget;

  /// What the whole office may spend in a month, in dollars: the measure of one that waits.
  final Object? ofOffice;

  /// It stands under a heading that says how it stands.
  final bool isTold;

  /// Its name stands over it already.
  final bool isNamed;

  /// Over which times the amount is told elsewhere.
  final Set<String> told;

  /// Limits that hold now and have no bar over it.
  final List<Json> besides;

  static const _news = {'waiting': News.watch, 'in_force': News.good, 'refused': News.critical};

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final month = mapOf(budget['in_dollars'])['month'];
    final isMeasured = budget['scope'] != 'office' && sizeOf(ofOffice) > 0 && month != null;
    final amounts = _amounts(context, budget, told: told);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (!isNamed) NameText(_nameOf(strings, budget), style: context.type.titleMedium),
        if (!isTold)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: NewsMark(
              costSay(strings, 'budgets.states.${budget['state']}'),
              news: _news['${budget['state']}'] ?? News.calm,
            ),
          ),
        for (final (index, amount) in amounts.indexed)
          Text(
            amount,
            style: index == 0
                ? (isNamed ? FigureSize.row : FigureSize.high).words(context)
                : context.type.bodyMedium,
          ),
        if (isMeasured) ...[
          PlannedBar(sizeOf(month), of: sizeOf(ofOffice)),
          ProseText(
            costSay(strings, 'budgets.ofOffice', {
              'amount': amountSaid(context, month, 'USD'),
              'limit': amountSaid(context, ofOffice, 'USD'),
            }),
            style: context.type.bodySmall,
          ),
        ],
        if (besides.isNotEmpty) LimitLines(besides, isNamed: true),
        _Terms(budget, isWhole: isWhole),
      ],
    );
  }
}

/// What a budget says beside its amount, a line for each question.
class _Terms extends StatelessWidget {
  const _Terms(this.budget, {this.isWhole = true});

  final Json budget;

  /// Who asked for it and who decided is said here as well.
  final bool isWhole;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'budgets.$key', args);
    final dollars = mapOf(budget['in_dollars']);
    final pays = [
      for (final one in rowsOf(budget['paid_sources']))
        isolated(inLanguage(strings, one['name'], one['name_ar']) ?? ''),
    ];
    final cannot = mapOrNull(budget['cannot_begin']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (cannot != null)
          ProseText(
            inLanguage(
                  strings,
                  cannot['en'] ?? cannot['text'],
                  cannot['ar'] ?? cannot['text_ar'],
                ) ??
                '',
            style: context.type.titleSmall,
          ),
        if (budget['because'] case final String because when because.isNotEmpty) QuoteText(because),
        for (final line in [
          pays.isEmpty ? t('paysNothing') : t('pays', {'sources': formatsOf(context).list(pays)}),
          if (budget['currency'] != 'USD' && dollars['rate_on'] != null)
            t('inUsd', {
              'amount': amountSaid(context, dollars['month'], 'USD', digits: 2),
              'day': dayOf(context, dollars['rate_on']),
            }),
          ...limitsSaid(context, budget['limits']),
          [
            costSay(strings, 'whenNear.${budget['when_near']}'),
            budget['until'] == null
                ? t('noEnd')
                : t('until', {'day': dayOf(context, budget['until'])}),
          ].join(' '),
        ])
          ProseText(line, style: context.type.bodyMedium),
        if (isWhole) _Asked(budget),
      ],
    );
  }
}

/// Who asked for a budget, who decided on it and when it ended.
class _Asked extends StatelessWidget {
  const _Asked(this.budget);

  final Json budget;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'budgets.$key', args);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final (who, at, words) in const [
          ('asked_by', 'asked_at', 'askedBy'),
          ('decided_by', 'decided_at', 'decidedBy'),
        ])
          if (budget[who] case final String name)
            ProseText(
              t(words, {'name': isolated(name), 'day': dayOf(context, budget[at])}),
              style: quiet,
            ),
        if (budget['ended_at'] case final at?)
          ProseText(t('endedAt', {'day': dayOf(context, at)}), style: quiet),
      ],
    );
  }
}

/// What the server lets this reader do with one budget.
List<PageAct> _actsOn(BuildContext context, Json budget, CostRepository costs, {Object? ofOffice}) {
  final may = listOfActs(budget);
  final id = idOf(budget['id']);
  PageAct act(String what, Future<void> Function(String? note) send) {
    String t(String key) => costSay(Strings.of(context), 'budgets.$key');
    final isAnswer = what == 'approve' || what == 'refuse';

    return askAct(
      t(what),
      title: t('${what}Title'),
      about: id,
      body: [t('${what}Body'), if (what == 'approve') t('moved')].join(' '),
      danger: what == 'refuse' || what == 'end',
      head: [BudgetRow(budget, ofOffice: budget['state'] == 'waiting' ? ofOffice : null)],
      asks: () async =>
          (_) => [if (isAnswer) noteAsk('note', t('note'), required: false)],
      send: (answers) => send(switch ('${answers['note'] ?? ''}'.trim()) {
        '' => null,
        final words => words,
      }),
      done: t('done.$what'),
    );
  }

  return [
    if (may.contains('approve'))
      act('approve', (note) => costs.answer(budget, yes: true, note: note)),
    if (may.contains('refuse'))
      act('refuse', (note) => costs.answer(budget, yes: false, note: note)),
    if (may.contains('withdraw')) act('withdraw', (_) => costs.withdraw(id)),
    if (may.contains('end')) act('end', (_) => costs.end(id)),
  ];
}
