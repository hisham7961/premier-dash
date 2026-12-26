/// The lines of the one ledger for an office and one month, narrowed as a link says, and the bill of a call
/// that has none. A call without a price is said to be not known.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/cost_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/choice_menu.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/searched_list.dart' show PagedRows;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/further_pages.dart';
import '../parts/moments.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'cost_words.dart';

const _states = {'charged': Signal.positive, 'estimated': Signal.warning, 'held': Signal.info};

class CostLinesScreen extends StatefulWidget {
  const CostLinesScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// What a link narrowed it to: `month`, `state`, and `of_department` and its like, which are told from the
  /// filters of the center by their beginning.
  final Map<String, String> start;

  @override
  State<CostLinesScreen> createState() => _CostLinesScreenState();
}

class _CostLinesScreenState extends State<CostLinesScreen> {
  late Map<String, String> _narrowed = {
    for (final name in const ['month', 'state']) name: ?widget.start[name],
    for (final way in costWays) way: ?widget.start['of_$way'],
  };

  void _set(String name, String? value) => setState(
    () => _narrowed = {..._narrowed}
      ..remove(name)
      ..addAll({if (value != null && value.isNotEmpty) name: value}),
  );

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.costs.lines',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) {
      final costs = CostRepository(office.desk);
      final narrowed = office.stillFor(_narrowed);

      return [
        AsyncSection<Json>(
          key: ValueKey('$narrowed'),
          rows: 6,
          load: () => costs.lines(narrowed, 1),
          builder: (context, answer) => _lines(context, office, costs, answer),
        ),
        FurtherPages(
          const ['workforce.costs', 'workforce.costs.budgets', 'workforce.costs.load'],
          office: office,
          auth: widget.auth,
          filters: widget.filters,
        ),
      ];
    },
  );

  Widget _lines(BuildContext context, OfficeSubject office, CostRepository costs, Json answer) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'lines.$key', args);
    final meta = mapOf(answer['meta']);
    final period = mapOf(meta['period']);
    final only = rowsOf(meta['narrowed']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: [
        ChoiceMenu<String>(
          label: costSay(strings, 'month'),
          value: '${period['month']}',
          choices: [for (final month in monthsOf(period)) (month, monthSaid(context, month))],
          onChanged: (month) => _set('month', month == period['now'] ? null : month),
        ),
        ChoiceMenu<String>(
          label: t('state'),
          value: _narrowed['state'] ?? '',
          choices: [('', t('anyState')), for (final one in _states.keys) (one, t('states.$one'))],
          onChanged: (state) => _set('state', state),
        ),
        if (only.isNotEmpty)
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              for (final one in only)
                ProseText(
                  t('only', {
                    'what': costSay(strings, 'ways.${one['what']}'),
                    'name': costCalled(strings, '${one['what']}', one['of'], one),
                  }),
                ),
              TextButton(
                onPressed: () => setState(
                  () =>
                      _narrowed = {..._narrowed}..removeWhere((name, _) => costWays.contains(name)),
                ),
                child: Text(t('all')),
              ),
            ],
          ),
        Card(
          clipBehavior: Clip.antiAlias,
          child: PagedRows(
            first: answer,
            page: (page) => costs.lines(office.stillFor(_narrowed), page),
            empty: Padding(padding: const EdgeInsets.all(16), child: ProseText(t('none'))),
            row: (row) => _line(context, office, costs, row, listOfActs(meta)),
          ),
        ),
      ],
    );
  }

  Widget _line(
    BuildContext context,
    OfficeSubject office,
    CostRepository costs,
    Json row,
    Set<String> may,
  ) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'lines.$key', args);
    final digits = digitsFor([row['amount'], row['expected']]);
    final order = mapOrNull(row['order']);
    final mayBill = may.contains('bill') && row['takes_a_bill'] == true;

    return RowTile(
      title: costNamed(strings, 'order', order) ?? costSay(strings, 'none.order'),
      figure: DollarText(row['amount'], digits: digits),
      onTap: order == null || mayBill
          ? null
          : workforceLink(
              context,
              '/workforce/work/${order['id']}?office=${office.desk.office}',
              auth: widget.auth,
              filters: widget.filters,
            ),
      chips: [
        StateChip(t('states.${row['state']}'), _states[row['state']] ?? Signal.none),
        Text(momentOf(context, row['at']), style: Theme.of(context).textTheme.bodySmall),
      ],
      lines: [
        costNamed(strings, 'deployment', row['deployment']) ?? costSay(strings, 'none.deployment'),
        together(strings, [
          costNamed(strings, 'provider', row['provider']) ?? costSay(strings, 'none.provider'),
          costNamed(strings, 'model', row['model']),
          costNamed(strings, 'skill', row['skill']),
          costNamed(strings, 'source', row['source']),
        ]),
        together(strings, [
          strings.plural('workforce.cost.lines.calls', row['calls'] as int? ?? 0),
          if (row['tokens'] case final int tokens)
            strings.plural('workforce.cost.lines.tokens', tokens)
          else
            t('tokensUnknown'),
        ]),
        if (row['state'] == 'charged' && sizeOf(row['expected']) != sizeOf(row['amount']))
          t('expected', {'amount': amountSaid(context, row['expected'], 'USD', digits: digits)}),
        together(strings, [
          if (row['billed_at'] case final at?) t('billedAt', {'day': dayOf(context, at)}),
          if (row['receipt'] case final receipt?) t('receipt', {'receipt': isolated('$receipt')}),
        ]),
      ],
      children: [
        if (mayBill)
          ActBar(
            firm: false,
            first: _bill(context, costs, row, mayBeLess: may.contains('bill_less')),
          ),
      ],
    );
  }

  PageAct _bill(BuildContext context, CostRepository costs, Json row, {required bool mayBeLess}) {
    String t(String key) => costSay(Strings.of(context), 'lines.$key');
    final isMended = row['billed_at'] != null;

    return askAct(
      t(isMended ? 'mend' : 'bill'),
      title: t('billTitle'),
      about: row['id'],
      body: [t(isMended ? 'mendBody' : 'billBody'), if (!mayBeLess) t('less')].join(' '),
      action: t('billAct'),
      asks: () async =>
          (_) => [
            FormAsk.words('amount', t('billAmount'), required: true, number: true),
            FormAsk.words('receipt', t('billReceipt'), required: true),
          ],
      send: (answers) => costs.bill(
        idOf(row['id']),
        amount: '${answers['amount']}'.trim(),
        receipt: '${answers['receipt']}'.trim(),
      ),
      done: t('billed'),
    );
  }
}
