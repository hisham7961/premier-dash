/// The budgets of an office: those that wait to be approved, those in force with what is left of them, those of
/// before, and how one is asked for. A yes is given to what was read: the budget stands above the button, and
/// its fingerprint goes along.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/cost_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/further_pages.dart';
import '../parts/moments.dart';
import '../workforce_page.dart';
import 'budget_form.dart';
import 'cost_parts.dart';
import 'cost_words.dart';

class BudgetsScreen extends StatefulWidget {
  const BudgetsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<BudgetsScreen> createState() => _BudgetsScreenState();
}

class _BudgetsScreenState extends State<BudgetsScreen> {
  final _foot = FootActs();

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.costs.budgets',
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
      final strings = Strings.of(context);
      final costs = CostRepository(office.desk);
      String t(String key) => costSay(strings, 'budgets.$key');

      return [
        AsyncSection<Json>(
          rows: 6,
          panel: true,
          load: costs.budgets,
          builder: (context, now) {
            final may = listOfActs(now);
            final atOnce = may.contains('ask_and_approve');
            final (waiting, before) = (rowsOf(now['waiting']), rowsOf(now['before']));
            PageAct ask([Json? before]) => _ask(context, costs, atOnce: atOnce, before: before);

            return SaysItsActs(
              _foot,
              acts: [if (may.contains('ask')) ask()],
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  if (waiting.isNotEmpty)
                    RowsCard(
                      title: t('waiting'),
                      rows: [for (final one in waiting) BudgetRow(one, costs: costs)],
                    ),
                  RowsCard(
                    title: t('inForce'),
                    empty: t('none'),
                    rows: [
                      for (final one in rowsOf(now['in_force']))
                        BudgetRow(one, costs: costs, change: may.contains('ask') ? ask(one) : null),
                    ],
                  ),
                  if (before.isNotEmpty)
                    Card(
                      clipBehavior: Clip.antiAlias,
                      child: Folded(
                        title: t('before'),
                        flush: true,
                        children: [for (final one in before) BudgetRow(one)],
                      ),
                    ),
                ],
              ),
            );
          },
        ),
        FurtherPages(
          const ['workforce.costs', 'workforce.costs.lines', 'workforce.costs.load'],
          office: office,
          auth: widget.auth,
          filters: widget.filters,
        ),
      ];
    },
  );
}

/// Asking for a budget, or setting it in one step for whoever may approve what they ask for.
PageAct _ask(BuildContext context, CostRepository costs, {required bool atOnce, Json? before}) {
  final strings = Strings.of(context);
  String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'budgets.$key', args);
  final words = atOnce ? 'now' : 'ask';

  return askAct(
    t(before == null ? words : 'change'),
    title: before == null
        ? null
        : t('changeTitle', {
            'name': isolated(inLanguage(strings, before['name'], before['name_ar']) ?? ''),
          }),
    body: [t('${words}Body'), if (before != null) t('changeBody')].join(' '),
    action: t('${words}Act'),
    held: budgetHeld(before),
    asks: () async {
      final choices = await costs.choices();

      return (answers) => budgetAsks(strings, choices, answers);
    },
    send: (answers) => costs.ask(budgetSaid(answers), now: atOnce),
    done: t(atOnce ? 'set' : 'asked'),
  );
}

/// One budget in full: for which work, how much, whom it pays, what is left of it, who asked for it and who
/// decided.
class BudgetRow extends StatelessWidget {
  const BudgetRow(this.budget, {super.key, this.costs, this.change});

  final Json budget;

  /// Null where it is only read: among those of before, and over the question about it.
  final CostRepository? costs;

  /// Putting another in its place.
  final PageAct? change;

  static const _signals = {
    'waiting': Signal.warning,
    'in_force': Signal.positive,
    'refused': Signal.danger,
  };

  List<String> _lines(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'budgets.$key', args);
    final dollars = mapOf(budget['in_dollars']);
    final pays = [
      for (final one in rowsOf(budget['paid_sources']))
        isolated(inLanguage(strings, one['name'], one['name_ar']) ?? ''),
    ];

    return [
      pays.isEmpty ? t('paysNothing') : t('pays', {'sources': formatsOf(context).list(pays)}),
      if (budget['currency'] != 'USD' && dollars['rate_on'] != null)
        t('inUsd', {
          'amount': amountSaid(context, dollars['month'], 'USD', digits: 2),
          'day': dayOf(context, dollars['rate_on']),
        }),
      ...limitsSaid(context, budget['limits']),
      costSay(strings, 'whenNear.${budget['when_near']}'),
      budget['until'] == null ? t('noEnd') : t('until', {'day': dayOf(context, budget['until'])}),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'budgets.$key', args);
    final money = mapOf(budget['money']);
    final standing = rowsOf(budget['standing']);
    final acts = costs == null ? const <PageAct>[] : [..._acts(context), ?change];
    final cannot = mapOrNull(budget['cannot_begin']);

    return RowTile(
      title: isolated(inLanguage(strings, budget['name'], budget['name_ar']) ?? ''),
      chips: [
        StateChip(t('states.${budget['state']}'), _signals['${budget['state']}'] ?? Signal.none),
      ],
      children: [
        for (final window in const ['month', 'day', 'run'])
          if (money[window] case final Object amount)
            ProseText(
              t('amount', {
                'amount': amountSaid(context, amount, budget['currency']),
                'window': costSay(strings, 'windows.$window'),
              }),
              style: window == 'month' ? theme.titleSmall : theme.bodyMedium,
            ),
        for (final line in _lines(context)) QuietLine(line),
        if (costs != null && standing.isNotEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 6),
            child: LimitLines(standing, isNamed: true),
          ),
        if (budget['because'] case final String because when because.isNotEmpty) QuoteText(because),
        for (final (who, at, words) in const [
          ('asked_by', 'asked_at', 'askedBy'),
          ('decided_by', 'decided_at', 'decidedBy'),
        ])
          if (budget[who] case final String name)
            QuietLine(t(words, {'name': isolated(name), 'day': dayOf(context, budget[at])})),
        if (budget['ended_at'] case final at?) QuietLine(t('endedAt', {'day': dayOf(context, at)})),
        if (cannot != null)
          ProseText(
            inLanguage(
                  strings,
                  cannot['en'] ?? cannot['text'],
                  cannot['ar'] ?? cannot['text_ar'],
                ) ??
                '',
          ),
        if (acts.isNotEmpty)
          ActBar(
            firm: listOfActs(budget).contains('approve'),
            first: acts.first,
            others: acts.sublist(1),
          ),
      ],
    );
  }

  List<PageAct> _acts(BuildContext context) {
    final (strings, may, costs) = (Strings.of(context), listOfActs(budget), this.costs!);
    final id = idOf(budget['id']);
    PageAct act(String what, Future<void> Function(String? note) send) {
      String t(String key) => costSay(strings, 'budgets.$key');
      final isAnswer = what == 'approve' || what == 'refuse';

      return askAct(
        t(what),
        title: t('${what}Title'),
        about: id,
        body: [t('${what}Body'), if (what == 'approve') t('moved')].join(' '),
        danger: what == 'refuse' || what == 'end',
        head: [BudgetRow(budget)],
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
}
