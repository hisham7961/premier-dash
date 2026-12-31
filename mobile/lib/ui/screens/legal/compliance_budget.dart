/// What legal and compliance costs were meant to come to in a year, what the books say they came to so
/// far, and what is still to be paid.
///
/// Every set of books has a budget of its own. What is still to be paid stands on the legal register for
/// the company as a whole, so it is said once beneath them and added to none. The rules are the web's
/// (`CostBudget.vue`).
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../account_pieces.dart' show saidBoth;
import 'act_sheet.dart';
import 'area_pieces.dart' show SmallWords, actsOf;
import 'compliance_pieces.dart';
import 'law_pieces.dart' show IfAny;

String _word(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('legal.compliance.cost.budget.$key', args);

class CostBudget extends StatefulWidget {
  const CostBudget(this.desk, {super.key});

  final ComplianceDesk desk;

  @override
  State<CostBudget> createState() => _CostBudgetState();
}

class _CostBudgetState extends State<CostBudget> {
  /// The year somebody chose. The server says which one it is until then.
  int? _year;

  ComplianceDesk get _desk => widget.desk;

  bool get _maySet => _desk.can('targets.manage');

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: ValueKey(_year),
    load: () => _desk.repository.costBudget(_year),
    rows: 3,
    builder: _read,
  );

  Widget _read(BuildContext context, Json read) {
    final strings = Strings.of(context);
    final answer = mapOf(read['data']);
    final books = rowsOf(answer['books']);

    return RowPanel(
      title: _word(strings, 'title'),
      about: _word(strings, 'about'),
      children: [
        if (books.isNotEmpty || listOf(mapOf(read['meta'])['years']).length > 1)
          Padding(
            padding: const EdgeInsets.only(top: Space.three),
            child: Semantics(
              label: _word(strings, 'year'),
              container: true,
              child: Segments<int>(
                isWide: true,
                choices: [
                  for (final year in listOf(mapOf(read['meta'])['years'])) (countOf(year), '$year'),
                ],
                chosen: countOf(answer['year']),
                onChoose: (year) => setState(() => _year = year),
              ),
            ),
          ),
        for (final book in books) ..._ofBook(context, answer, book, named: books.length > 1),
        if (mapOrNull(answer['expected']) case final expected?) _owed(context, expected),
        if (mapOrNull(answer['note']) case final note?) SmallWords([saidBoth(strings, note)]),
      ],
    );
  }

  /// One set of books. Whose it is stands over it where there are several.
  List<Widget> _ofBook(BuildContext context, Json answer, Json book, {required bool named}) {
    final strings = Strings.of(context);
    final budgets = rowsOf(book['budgets']);

    return [
      if (named)
        Padding(
          padding: const EdgeInsets.only(top: Space.four),
          child: NameText(
            isolated('${mapOf(book['company'])['name']}'),
            style: context.type.titleSmall,
          ),
        ),
      if (budgets.isEmpty) _without(context, answer, book),
      for (final budget in budgets) ...[
        _measured(context, answer, book, budget),
        if (rowsOf(budget['periods']) case final months when months.length > 1)
          FoldRow(
            name: _word(strings, 'byMonth'),
            about: _states(strings, months),
            within: (context) => _months(context, book, months),
          ),
      ],
      if (book['has_accounts'] != true) SmallWords([_word(strings, 'accountsAtDesk')]),
    ];
  }

  /// No budget was set: that is the answer, what was spent stands beside it, and the act fills it.
  Widget _without(BuildContext context, Json answer, Json book) {
    final strings = Strings.of(context);
    final spent = Metric.from(book['spent']);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: Space.four),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Text(_word(strings, 'none', {'year': answer['year']}), style: context.type.titleLarge),
          EntryRow(
            name: _word(strings, 'spent'),
            figure: Figure(spent),
            about: [
              for (final note in figureNotes([('', spent)], strings)) note.text,
            ].join('\n').ifAny,
          ),
          if (_maySet)
            actsOf(
              first: PageAct.asking(
                _word(strings, 'set'),
                (context) => _write(context, answer, book),
              ),
            ),
        ],
      ),
    );
  }

  /// What is left leads, over how much of the year's budget is gone and where the notice is sent.
  Widget _measured(BuildContext context, Json answer, Json book, Json budget) {
    final strings = Strings.of(context);
    final year = mapOf(budget['year']);
    final set = mapOrNull(budget['set']);
    // What two people agreed on has a version, and is changed by another one.
    final agreed = rowsOf(budget['periods']).where((one) => one['version'] != null).lastOrNull;
    final version = mapOrNull(agreed?['version']);
    final gone = Metric.from(year['consumption_percent']);
    final [planned, spent, left] = [
      for (final key in const ['budget', 'actual_to_date', 'remaining']) Metric.from(year[key]),
    ];
    final told = [
      (_word(strings, 'planned'), planned),
      (_word(strings, 'spent'), spent),
      (_word(strings, 'left'), left),
    ];
    final percent = double.tryParse('${gone.raw}') ?? 0;
    final alert = (set ?? agreed)?['alert_at_percent'];

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: Space.four),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(_word(strings, 'left'), style: context.type.bodySmall),
              Figure(left, size: FigureSize.high),
            ],
          ),
          if (gone.isAvailable)
            InHue(
              (hues) => percent >= 100
                  ? hues.coral
                  : percent >= (alert == null ? 100 : countOf(alert))
                  ? hues.amber
                  : hues.teal,
              child: Bullet(
                value: percent,
                of: percent > 100 ? percent : 100,
                goal: alert == null ? null : countOf(alert).toDouble(),
              ),
            )
          else
            const SizedBox(
              height: 12,
              child: Hatched(radius: BorderRadius.all(Radius.circular(Corner.mark))),
            ),
          Pairs([for (final (name, metric) in told.take(2)) (name, Figure(metric))]),
          SmallWords([
            if (gone.isAvailable) _word(strings, 'gone', {'share': isolated('${gone.raw}%')}),
            for (final note in figureNotes(told, strings)) note.text,
            if (version != null)
              switch (version['approved_at']) {
                final String at => strings('budgets.version', {
                  'number': version['number'],
                  'day': isolated(formatsOf(context).date(at.substring(0, 10))),
                }),
                _ => strings('budgets.versionWasThere', {'number': version['number']}),
              },
            set?['note'] as String?,
          ]),
          if (_maySet && set != null)
            actsOf(
              first: PageAct.asking(
                _word(strings, 'change'),
                (context) => _write(context, answer, book, set),
              ),
              others: [
                PageAct.asking(
                  _word(strings, 'remove'),
                  (context) => _remove(context, answer, book, set),
                ),
              ],
              firm: false,
            ),
        ],
      ),
    );
  }

  /// How the months stand, each state once with how many are in it.
  static String _states(Strings strings, List<Json> months) {
    final each = <String, int>{};
    for (final month in months) {
      final state = '${month['status']}';
      each[state] = (each[state] ?? 0) + 1;
    }

    return [
      for (final MapEntry(key: state, value: n) in each.entries)
        '${strings.or('budgets.status.$state', state)}: ${isolated('$n')}',
    ].join(strings.isArabic ? '، ' : ', ');
  }

  /// The months on one scale: what was spent, and a mark where the budget of the month was. A press changes that.
  Widget _months(BuildContext context, Json book, List<Json> months) {
    final strings = Strings.of(context);
    final hues = context.hues;
    final measure = Measure(
      currency: book['currency'] as String?,
      decimals: Metric.from(months.first['budget']).decimals,
    );

    return InHue(
      (hues) => hues.teal,
      child: Bars([
        for (final month in months)
          if ((Metric.from(month['budget']), Metric.from(month['actual'])) case (
            final planned,
            final spent,
          ))
            Bar(
              formatsOf(context).bucket('${mapOf(month['period'])['start']}', 'month'),
              spent.decimal,
              goal: planned.decimal,
              about: together(strings, [
                strings('legal.compliance.countOf', {
                  'what': _word(strings, 'planned'),
                  'n': isolated(measure.write(planned.decimal)),
                }),
                if (month['status'] != 'on_track')
                  strings.or('budgets.status.${month['status']}', '${month['status']}'),
              ]),
              news: switch (month['status']) {
                'over' => hues.coral.hue,
                'at_risk' => hues.amber.hue,
                _ => null,
              },
              onTap: _maySet && month['version'] == null
                  ? () => _writeMonth(context, book, month)
                  : null,
            ),
      ], measure: measure),
    );
  }

  Future<void> _writeMonth(BuildContext context, Json book, Json month) {
    final strings = Strings.of(context);

    return _desk.ask(
      context,
      title: _word(strings, 'changeMonth', {
        'month': formatsOf(context).bucket('${mapOf(month['period'])['start']}', 'month'),
      }),
      about: _whose(book),
      questions: [budgetAmount(strings, 'amountMonth')],
      held: budgetHeld(mapOrNull(month['set_in']), book['currency']),
      save: (sent) => _desk.repository.changeBudget(
        '${month['id']}',
        idOf(mapOf(book['company'])['id']),
        budgetPayload(sent),
      ),
    );
  }

  /// What the legal register still has to pay this year, for the company as a whole and added to no budget.
  Widget _owed(BuildContext context, Json expected) {
    final strings = Strings.of(context);
    final amount = Metric.from(expected['amount']);
    final count = countOf(expected['count']);

    // What the sum rests on is a sentence: it has the whole line under the row, and no column beside the figure.
    final notes = [
      for (final note in figureNotes([('', amount)], strings, basis: true)) note.text,
      for (final one in rowsOf(expected['left_out'])) saidBoth(strings, one),
    ];

    return EntryRow(
      name: _word(strings, 'owed', {'date': formatsOf(context).date('${expected['to']}')}),
      figure: Figure(amount),
      about: count > 0 ? strings.plural('legal.compliance.cost.budget.entries', count) : null,
      beneath: notes.isEmpty ? null : SmallWords(notes),
    );
  }

  /// [set] is what is written down already, or null for the first one.
  Future<void> _write(BuildContext context, Json answer, Json book, [Json? set]) {
    final strings = Strings.of(context);
    final company = idOf(mapOf(book['company'])['id']);
    final subject = mapOf(answer['subject']);

    return _desk.ask(
      context,
      title: _word(strings, set == null ? 'setFor' : 'change', {'year': answer['year']}),
      about: _whose(book),
      note: _word(strings, 'setNote'),
      questions: budgetQuestions(strings, cadence: set?['cadence'] as String?),
      held: budgetHeld(set, book['currency']),
      save: (sent) => set == null
          ? _desk.repository.setBudget(company, {
              ...budgetPayload(sent),
              'measure': subject['measure'],
              'scope': subject['scope'],
              'member_key': subject['member_key'],
              'period_type': 'year',
              'period_start': '${answer['year']}-01-01',
            })
          : _desk.repository.changeBudget(_at(set), company, budgetPayload(sent)),
      // A plan leaves alone the months somebody changed by hand, and that has to be said.
      done: (saved) {
        final kept = listOf(mapOf(saved['meta'])['kept']).length;

        return kept == 0
            ? strings('legal.compliance.saved')
            : strings.plural('legal.compliance.cost.budget.kept', kept);
      },
    );
  }

  Future<void> _remove(BuildContext context, Json answer, Json book, Json set) {
    final strings = Strings.of(context);

    return _desk.ask(
      context,
      title: _word(strings, 'remove'),
      about: '${_whose(book)} ${isolated('${answer['year']}')}',
      note: _word(strings, 'removeNote'),
      action: _word(strings, 'remove'),
      danger: true,
      questions: const [],
      save: (_) => _desk.repository.removeBudget(_at(set), idOf(mapOf(book['company'])['id'])),
    );
  }

  static String _whose(Json book) => isolated('${mapOf(book['company'])['name']}');

  /// One amount for the year, or a plan that wrote its months.
  static String _at(Json set) => set['via'] == 'plan' ? 'plans/${set['id']}' : '${set['id']}';
}
