/// What was paid for, call by call. The days of the month lead, each call on its day and as high as what it came to,
/// with the one nobody has billed gripping into them; a row says for what and by whom and opens to the rest.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/cost_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/choice_menu.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../legal/searched_list.dart' show PagedRows;
import '../../strategy/parts/words.dart' show countOf;
import '../academy/led_list.dart' show InFoot, LedPair;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/faced_row.dart' show usualOf;
import '../parts/further_pages.dart';
import '../parts/moments.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'calls_of_month.dart';
import 'cost_drawings.dart';
import 'cost_words.dart';

const _states = costParts;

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
    hasSides: true,
    regions: (context, office) {
      final costs = CostRepository(office.desk);
      final narrowed = office.stillFor(_narrowed);

      return [
        AsyncSection<Json>(
          key: ValueKey('$narrowed'),
          rows: 6,
          panel: true,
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
    final months = monthsOf(period);
    final may = listOfActs(meta);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ScopeLine([
          ScopePick(
            label: costSay(strings, 'month'),
            value: monthSaid(context, period['month']),
            onTap: () async {
              final month = await showChoiceSheet<String>(
                context,
                title: costSay(strings, 'month'),
                value: '${period['month']}',
                choices: [for (final one in months) (one, monthSaid(context, one), null)],
              );
              if (month != null && mounted) _set('month', month == period['now'] ? null : month);
            },
          ),
          ScopePick(
            label: t('state'),
            value: _narrowed['state'] == null ? t('state') : t('states.${_narrowed['state']}'),
            onClear: _narrowed['state'] == null ? null : () => _set('state', null),
            onTap: () async {
              final state = await showChoiceSheet<String>(
                context,
                title: t('state'),
                value: _narrowed['state'] ?? '',
                choices: [
                  ('', t('anyState'), null),
                  for (final one in _states) (one, t('states.$one'), null),
                ],
              );
              if (state != null && mounted) _set('state', state);
            },
          ),
          for (final one in only)
            ScopePick(
              label: costSay(strings, 'ways.${one['what']}'),
              value: t('only', {
                'what': costSay(strings, 'ways.${one['what']}'),
                'name': costCalled(strings, '${one['what']}', one['of'], one),
              }),
              onTap: _all,
              onClear: _all,
            ),
        ]),
        if (only.isNotEmpty)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink(t('all'), onPressed: _all),
          ),
        PagedRows(
          first: answer,
          page: (page) => costs.lines(office.stillFor(_narrowed), page),
          line: (_) => const SizedBox.shrink(),
          empty: Tile(
            rank: Rank.lead,
            child: Blank(title: t('none'), sign: Signs.receipt),
          ),
          row: (row) => const SizedBox.shrink(),
          together: (rows) => _Calls(
            rows,
            total: meta['total'] as int? ?? rows.length,
            month: '${period['month']}',
            billOf: (row) => may.contains('bill') && row['takes_a_bill'] == true
                ? _bill(context, costs, row, mayBeLess: may.contains('bill_less'))
                : null,
            workOf: (order) => workforceLink(
              context,
              '/workforce/work/$order?office=${office.desk.office}',
              auth: widget.auth,
              filters: widget.filters,
            ),
          ),
        ),
      ],
    );
  }

  void _all() =>
      setState(() => _narrowed = {..._narrowed}..removeWhere((name, _) => costWays.contains(name)));

  PageAct _bill(BuildContext context, CostRepository costs, Json row, {required bool mayBeLess}) {
    String t(String key) => costSay(Strings.of(context), 'lines.$key');
    final isMended = row['billed_at'] != null;

    return askAct(
      t(isMended ? 'mend' : 'bill'),
      title: t('billTitle'),
      record:
          costNamed(Strings.of(context), 'order', row['order']) ??
          costSay(Strings.of(context), 'none.order'),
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

/// The calls that are here: on the days of the month, the one without a bill beside them, and one after another.
class _Calls extends StatefulWidget {
  const _Calls(
    this.rows, {
    required this.total,
    required this.month,
    required this.billOf,
    required this.workOf,
  });

  final List<Json> rows;
  final int total;
  final String month;

  /// Null where this reader can enter none, or the call takes none.
  final PageAct? Function(Json row) billOf;
  final VoidCallback? Function(Object? order) workOf;

  @override
  State<_Calls> createState() => _CallsState();
}

class _CallsState extends State<_Calls> {
  int? _day;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'lines.$key', args);
    final rows = widget.rows;
    final open = [
      for (final one in rows)
        if (one['takes_a_bill'] == true && one['billed_at'] == null) one,
    ];
    // Who was paid is said once, where nearly every row says the same.
    final usual = rows.length < 4 ? null : usualOf<String>([for (final one in rows) _paid(one)]);
    final source = rows.length < 4 ? null : usualOf<String>([for (final one in rows) _source(one)]);
    final digits = digitsFor([for (final one in rows) one['amount']]);
    final shown = [
      for (final one in rows)
        if (_day == null || dayOfCall(context, one) == _day) one,
    ];

    Widget lead(Cuts? grip) => Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Headline(t('days')),
            Text(
              strings.plural('workforce.cost.lines.calls', widget.total),
              style: FigureSize.lead.words(context),
            ),
            CallsOfMonth(
              rows,
              month: widget.month,
              day: _day,
              onDay: (day) => setState(() => _day = day),
              high: open.isEmpty ? 148 : 104,
            ),
            InFoot(
              grip,
              child: PartsKey({
                for (final part in costParts)
                  part: rows.where((one) => one['state'] == part).length,
              }),
            ),
          ],
        ),
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (open.isEmpty)
          lead(null)
        else
          LedPair(
            isBeside: true,
            above: lead,
            // The oldest of them first: its bill is the likeliest to be there.
            below: (grip) => _NoBill(
              open.last,
              all: open.length,
              digits: digits,
              bill: widget.billOf(open.last),
              grip: grip,
            ),
          ),
        RowPanel(
          title: _day == null
              ? t('noun')
              : dayOf(context, '${widget.month}-${'$_day'.padLeft(2, '0')}'),
          beside: _day == null
              ? null
              : WordLink(t('all'), onPressed: () => setState(() => _day = null)),
          foot: usual == null && source == null && rows.length >= widget.total
              ? null
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.one,
                  children: [
                    if (usual != null) QuietLine(t('usual', {'name': usual})),
                    if (source != null) QuietLine(t('usualSource', {'name': source})),
                    if (rows.length < widget.total)
                      QuietLine(
                        costSay(strings, 'waits.some', {
                          'shown': countOf(context, rows.length),
                          'all': countOf(context, widget.total),
                        }),
                      ),
                  ],
                ),
          children: [
            for (final one in shown)
              _row(context, one, usual: usual, source: source, digits: digits),
          ],
        ),
      ],
    );
  }

  String _paid(Json row) {
    final strings = Strings.of(context);

    return together(strings, [
      costNamed(strings, 'provider', row['provider']) ?? costSay(strings, 'none.provider'),
      costNamed(strings, 'model', row['model']),
    ]);
  }

  String? _source(Json row) => costNamed(Strings.of(context), 'source', row['source']);

  Widget _row(
    BuildContext context,
    Json row, {
    required String? usual,
    required String? source,
    required int digits,
  }) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'lines.$key', args);
    final order = mapOrNull(row['order']);
    final toWork = order == null ? null : widget.workOf(order['id']);
    final bill = widget.billOf(row);
    final its = math.max(digits, digitsFor([row['amount'], row['expected']]));
    final [took, ...known] = [
      together(strings, [
        strings.plural('workforce.cost.lines.calls', row['calls'] as int? ?? 0),
        if (row['tokens'] case final int tokens)
          strings.plural('workforce.cost.lines.tokens', tokens)
        else
          amidLine(t('tokensUnknown')),
      ]),
      together(strings, [
        if (_paid(row) != usual) _paid(row),
        costNamed(strings, 'skill', row['skill']),
        if (_source(row) != source) _source(row),
      ]),
      if (row['state'] == 'charged' && sizeOf(row['expected']) != sizeOf(row['amount']))
        t('expected', {'amount': amountSaid(context, row['expected'], 'USD', digits: its)}),
      if (row['billed_at'] case final at?) t('billedAt', {'day': dayOf(context, at)}),
      if (row['receipt'] case final receipt?) t('receipt', {'receipt': isolated('$receipt')}),
    ];

    return FoldRow(
      name: costNamed(strings, 'order', order) ?? costSay(strings, 'none.order'),
      about: together(strings, [
        costNamed(strings, 'deployment', row['deployment']) ?? costSay(strings, 'none.deployment'),
        formatsOf(context).momentInList(row['at'] as String?),
      ]),
      // Charged is what an amount is unless a word says otherwise.
      state: row['state'] == 'charged'
          ? null
          : NewsMark(
              t('states.${row['state']}'),
              news: row['state'] == 'estimated' ? News.watch : News.calm,
            ),
      figure: DollarText(row['amount'], digits: digits, style: context.type.titleSmall),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final line in [took, ...known])
            if (line.isNotEmpty) ProseText(line, style: context.type.bodyMedium),
          if (bill != null) ActBar(first: bill, firm: false),
          if (toWork != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(strings('workforce.parts.worksOn.openWork'), onPressed: toWork),
            ),
        ],
      ),
    );
  }
}

/// A call nobody has billed: its estimate, for what it was, and the bill entered where it stands.
class _NoBill extends StatelessWidget {
  const _NoBill(
    this.row, {
    required this.all,
    required this.digits,
    required this.bill,
    required this.grip,
  });

  final Json row;
  final int all;
  final int digits;
  final PageAct? bill;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: bill == null ? Rank.usual : Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final open = costSay(strings, 'lines.open');

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                open,
                about: all > 1 ? strings.plural('workforce.cost.lines.calls', all) : null,
              ),
            ),
            Text(
              amountSaid(context, row['amount'], 'USD', digits: digits),
              style: FigureSize.high.words(context),
            ),
            NameText(
              costNamed(strings, 'order', row['order']) ?? costSay(strings, 'none.order'),
              style: context.type.titleMedium,
            ),
            ProseText(
              together(strings, [
                costSay(strings, 'lines.states.${row['state']}'),
                costNamed(strings, 'deployment', row['deployment']),
                dayOf(context, row['at']),
              ]),
              style: context.type.bodyMedium,
            ),
            if (bill case final act?) ActBar(first: act),
          ],
        );
      },
    ),
  );
}
