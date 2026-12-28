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
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../account_pieces.dart' show saidBoth;
import 'act_sheet.dart';
import 'compliance_pieces.dart';
import 'tax_pieces.dart' show AmountLine, remarksOf;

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

    return RowsCard(
      title: _word(strings, 'title'),
      note: _word(strings, 'about'),
      head: [
        ChoiceMenu<int>(
          label: _word(strings, 'year'),
          value: countOf(answer['year']),
          choices: [
            for (final year in listOf(mapOf(read['meta'])['years'])) (countOf(year), '$year'),
          ],
          onChanged: (year) => setState(() => _year = year),
        ),
      ],
      rows: [
        for (final book in rowsOf(answer['books'])) ..._ofBook(context, answer, book),
        if (mapOrNull(answer['expected']) case final expected?) _owed(context, expected),
        if (mapOrNull(answer['note']) case final note?)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
            child: ProseText(saidBoth(strings, note), style: Theme.of(context).textTheme.bodySmall),
          ),
      ],
    );
  }

  List<Widget> _ofBook(BuildContext context, Json answer, Json book) {
    final strings = Strings.of(context);
    final company = '${mapOf(book['company'])['name']}';
    final budgets = rowsOf(book['budgets']);
    final spent = Metric.from(book['spent']);
    final accounts = book['has_accounts'] == true ? null : _word(strings, 'accountsAtDesk');

    if (budgets.isEmpty) {
      return [
        RowTile(
          title: company,
          children: [
            AmountLine(_word(strings, 'spent'), spent),
            ...remarksOf(context, [
              for (final note in figureNotes([('', spent)], strings)) note.text,
              accounts,
              _word(strings, 'none', {'year': answer['year']}),
            ]),
            if (_maySet)
              ActBar(
                first: PageAct.asking(
                  _word(strings, 'set'),
                  (context) => _write(context, answer, book),
                ),
              ),
          ],
        ),
      ];
    }

    return [
      for (final budget in budgets) ...[
        RowTile(title: company, children: _measured(context, answer, book, budget, accounts)),
        if (rowsOf(budget['periods']) case final months when months.length > 1)
          Folded(
            title: _word(strings, 'byMonth'),
            flush: true,
            children: [for (final month in months) _ofMonth(context, book, month)],
          ),
      ],
    ];
  }

  List<Widget> _measured(
    BuildContext context,
    Json answer,
    Json book,
    Json budget,
    String? accounts,
  ) {
    final strings = Strings.of(context);
    final year = mapOf(budget['year']);
    final set = mapOrNull(budget['set']);
    // What two people agreed on has a version, and is changed by another one.
    final agreed = rowsOf(budget['periods']).where((one) => one['version'] != null).lastOrNull;
    final version = mapOrNull(agreed?['version']);
    final gone = Metric.from(year['consumption_percent']);
    final figures = [
      (_word(strings, 'planned'), Metric.from(year['budget'])),
      (_word(strings, 'spent'), Metric.from(year['actual_to_date'])),
      (_word(strings, 'left'), Metric.from(year['remaining'])),
    ];

    return [
      for (final (label, metric) in figures) AmountLine(label, metric),
      if (gone.isAvailable) ...[
        ProgressBar(
          percent: _percentOf(gone),
          tone: _toneOf(context, _percentOf(gone), set ?? agreed),
        ),
        ...remarksOf(context, [
          _word(strings, 'gone', {'share': isolated('${gone.raw}%')}),
        ]),
      ],
      ...remarksOf(context, [
        for (final note in figureNotes(figures, strings)) note.text,
        accounts,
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
        ActBar(
          first: PageAct.asking(
            _word(strings, 'change'),
            (context) => _write(context, answer, book, set),
          ),
          others: [
            PageAct.asking(_word(strings, 'remove'), (context) => _remove(context, book, set)),
          ],
          firm: false,
        ),
    ];
  }

  static double _percentOf(Metric gone) => double.tryParse('${gone.raw}') ?? 0;

  static Color? _toneOf(BuildContext context, double percent, Json? set) {
    final colors = PremierColors.of(context);

    if (percent >= 100) return colors.negative;

    return percent >= (set == null ? 100 : countOf(set['alert_at_percent']))
        ? colors.warning
        : null;
  }

  Widget _ofMonth(BuildContext context, Json book, Json month) {
    final strings = Strings.of(context);
    final name = formatsOf(context).bucket('${mapOf(month['period'])['start']}', 'month');

    return RowTile(
      title: name,
      chips: [
        StateChip(
          strings.or('budgets.status.${month['status']}', '${month['status']}'),
          switch (month['status']) {
            'on_track' => Signal.positive,
            'at_risk' => Signal.warning,
            'over' => Signal.danger,
            _ => Signal.none,
          },
        ),
      ],
      acts: [
        if (_maySet && month['version'] == null)
          PageAct.asking(
            strings('legal.compliance.revise'),
            (context) => _desk.ask(
              context,
              title: _word(strings, 'changeMonth', {'month': name}),
              questions: [budgetAmount(strings, 'amountMonth')],
              held: budgetHeld(mapOrNull(month['set_in']), book['currency']),
              save: (sent) => _desk.repository.changeBudget(
                '${month['id']}',
                idOf(mapOf(book['company'])['id']),
                budgetPayload(sent),
              ),
            ),
          ),
      ],
      children: [
        AmountLine(_word(strings, 'planned'), Metric.from(month['budget'])),
        AmountLine(_word(strings, 'spent'), Metric.from(month['actual'])),
      ],
    );
  }

  Widget _owed(BuildContext context, Json expected) {
    final strings = Strings.of(context);
    final amount = Metric.from(expected['amount']);
    final count = countOf(expected['count']);

    return RowTile(
      title: _word(strings, 'owed', {'date': formatsOf(context).date('${expected['to']}')}),
      figure: MetricText(amount),
      lines: [
        if (count > 0) strings.plural('legal.compliance.cost.budget.entries', count),
        for (final note in figureNotes([('', amount)], strings, basis: true)) note.text,
        for (final one in rowsOf(expected['left_out'])) saidBoth(strings, one),
      ],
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

  Future<void> _remove(BuildContext context, Json book, Json set) {
    final strings = Strings.of(context);

    return _desk.ask(
      context,
      title: _word(strings, 'remove'),
      note: _word(strings, 'removeNote'),
      action: _word(strings, 'remove'),
      danger: true,
      questions: const [],
      save: (_) => _desk.repository.removeBudget(_at(set), idOf(mapOf(book['company'])['id'])),
    );
  }

  /// One amount for the year, or a plan that wrote its months.
  static String _at(Json set) => set['via'] == 'plan' ? 'plans/${set['id']}' : '${set['id']}';
}
