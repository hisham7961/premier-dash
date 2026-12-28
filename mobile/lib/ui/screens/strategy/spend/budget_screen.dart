/// What research may take and cost, and what it took: of one company, or of several beside one another.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../data/strategy/budget_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/figures.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show FoldedPart;
import '../parts/said.dart' show shareOf;
import '../parts/ways.dart';
import '../strategy_links.dart';
import '../strategy_page.dart';
import 'budgets_part.dart';
import 'pauses_part.dart';
import 'spend_words.dart';

const _units = ['pages', 'searches', 'renders', 'bytes', 'seconds'];
const _windows = ['run', 'day', 'month'];

class BudgetScreen extends StatelessWidget {
  const BudgetScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.budget',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final repository = BudgetRepository(subject.desk);

      return [
        if (subject.isOfAGroup)
          AsyncSection<List<Json>>(load: repository.beside, panel: true, builder: _beside)
        else
          AsyncSection<Json>(
            load: repository.budget,
            rows: 8,
            panel: true,
            builder: (context, now) => _ofOne(context, now, repository),
          ),
        AsyncSection<Json>(
          load: repository.everyCompany,
          panel: true,
          builder: (context, now) => _EveryCompany(now, repository: repository),
        ),
        if (auth.user?.can('ai.manage') == true)
          AsyncSection<List<Json>>(
            load: repository.advice,
            panel: true,
            builder: (context, rows) => _Advice(rows, repository: repository),
          ),
      ];
    },
  );

  Widget _ofOne(BuildContext context, Json now, BudgetRepository repository) {
    final money = mapOf(now['money']);
    final wasSpent = (shareOf(mapOf(money['spent'])['value']) ?? 0) > 0;
    final budgets = BudgetsPart(now, repository: repository);
    final hasBudgets = budgets.isNotEmpty;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        PausesPart(
          mapOf(now['pauses']),
          repository: repository,
          mayManage: mapOf(now['may'])['manage'] == true,
        ),
        _lead(context, now),
        if (money['is_allowed'] == true || wasSpent)
          FigureStrip(
            basis: true,
            figures: [
              for (final key in const ['spent', 'reported', 'estimated', 'held', 'expected'])
                StripFigure(told(context, 'figures.$key'), Metric.from(money[key])),
            ],
          ),
        if (hasBudgets) budgets,
        _use(context, now),
        // It speaks of the limits above it.
        if (!hasBudgets) budgets,
        if (wasSpent) _days(context, now),
      ],
    );
  }

  /// What is left to spend, in the money of the providers and beside it in the company's own.
  Widget _lead(BuildContext context, Json now) {
    final money = mapOf(now['money']);
    if (money['is_allowed'] != true) {
      return LeadFigure(
        label: told(context, 'lead.paid'),
        statement: told(context, 'lead.nothing'),
        answer: [ProseText(told(context, 'lead.nothingNote'))],
      );
    }

    final (left, own) = (money['left'], money['left_here'] ?? money['spent_here']);
    final here = mapOf(own);

    return LeadFigure(
      label: told(context, left == null ? 'lead.noLimit' : 'lead.left'),
      metric: Metric.from(left ?? money['spent']),
      answer: [
        if (left != null && money['limit'] != null)
          ProseText(
            told(context, 'lead.leftNote', {
              'limit': amountOf(context, mapOf(money['limit'])),
              'days': countOf(context, now['days_left']),
            }),
          ),
        if (own != null)
          ProseText(
            here['state'] == 'ok'
                ? told(context, 'lead.here', {'amount': amountOf(context, here)})
                : told(context, 'lead.noRateHere', {
                    'currency': isolated(
                      '${listOf(mapOf(now['choices'])['currencies']).lastOrNull}',
                    ),
                  }),
          ),
      ],
    );
  }

  /// What research may take besides money and what it took. Each part says its first line while it is folded.
  Widget _use(BuildContext context, Json now) {
    final units = rowsOf(now['units']);
    // The one that is used up, if one is: it is why nothing more is read.
    final first =
        units.where((one) => mapOf(one['month'])['left'] == 0).firstOrNull ?? units.firstOrNull;
    final counted = mapOf(now['told']);
    final works = rowsOf(now['by_module']);

    final parts = [
      (
        title: told(context, 'limits.title'),
        said: first == null
            ? null
            : '${told(context, 'units.${first['unit']}')}: ${_of(context, first['unit'], first['month'])}',
        open: mapOf(first?['month'])['left'] == 0,
        children: _limits(context, units),
      ),
      (
        title: told(context, 'told.title'),
        said: counted.isEmpty
            ? null
            : '${told(context, 'told.${counted.keys.last}')}: ${countOf(context, counted.values.last)}',
        open: false,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final MapEntry(:key, :value) in counted.entries)
                  FactRow(told(context, 'told.$key'), value: countOf(context, value)),
              ],
            ),
          ),
        ],
      ),
      (
        title: told(context, 'work.title'),
        said: works.isEmpty ? told(context, 'work.none') : nameHere(context, works.first['module']),
        open: false,
        children: [
          for (final one in works)
            RowTile(
              title: nameHere(context, one['module']),
              figure: MetricText(Metric.from(one['cost'])),
              children: [
                for (final key in const ['calls', 'tokens', 'pages', 'searches'])
                  FactRow(told(context, 'work.$key'), value: countOf(context, one[key])),
              ],
            ),
        ],
      ),
      (
        title: told(context, 'sources.title'),
        said: told(context, 'sources.note'),
        open: false,
        children: [
          for (final one in rowsOf(now['sources'])) _source(context, one),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 14),
            child: WaysOut(rowsOf(now['ways']), auth: auth, filters: filters),
          ),
        ],
      ),
    ];

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        children: [
          for (final (index, part) in parts.indexed) ...[
            if (index > 0) const Divider(),
            FoldedPart(
              key: ValueKey(part.title),
              title: part.title,
              said: part.said,
              rows: true,
              open: part.open,
              children: part.children,
            ),
          ],
        ],
      ),
    );
  }

  Widget _source(BuildContext context, Json one) {
    final rests = shareOf(one['rests_seconds']) ?? 0;
    final (signal, state) = switch (one) {
      {'key': 'free'} => (Signal.positive, told(context, 'sources.free')),
      {'is_on': false} => (Signal.none, told(context, 'sources.off')),
      _ when rests > 0 => (
        Signal.danger,
        told(context, 'sources.rests', {'minutes': countOf(context, (rests / 60).ceil())}),
      ),
      {'is_allowed': true} => (Signal.positive, told(context, 'sources.allowed')),
      _ => (Signal.none, told(context, 'sources.notAllowed')),
    };

    return RowTile(
      title: isolated(nameHere(context, one)),
      figure: one['cost'] == null ? null : MetricText(Metric.from(one['cost'])),
      chips: [StateChip(state, signal)],
      children: [
        FactRow(told(context, 'sources.calls'), value: countOf(context, one['calls'])),
        if (one['last_used_on'] case final String day)
          FactRow(told(context, 'sources.last'), value: formatsOf(context).date(day)),
        FactRow(
          told(context, 'sources.failures'),
          value: countOf(context, one['failures']),
          quiet: one['failures'] == null,
        ),
      ],
    );
  }

  Widget _days(BuildContext context, Json now) {
    final days = rowsOf(now['by_day']);
    final spent = mapOf(mapOf(now['money'])['spent']);
    if (days.isEmpty) return const SizedBox.shrink();

    final most = days.reduce(
      (one, other) => (shareOf(other['cost']) ?? 0) > (shareOf(one['cost']) ?? 0) ? other : one,
    );
    final formats = formatsOf(context);

    return SectionCard(
      title: told(context, 'days.title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          ProseText(
            told(context, 'phone.days', {
              'amount': amountOf(context, spent),
              'from': formats.date('${days.first['day']}'),
              'most': amount(
                context,
                most['cost'],
                spent['currency'],
                places: spent['decimals'] as int?,
              ),
              'day': formats.date('${most['day']}'),
            }),
          ),
          Semantics(
            label: told(context, 'days.label'),
            child: TrendChart(
              points: [
                for (final day in days) {'bucket': day['day'], 'value': day['cost']},
              ],
              currency: '${spent['currency']}',
              decimals: spent['decimals'] as int?,
              grain: 'day',
              partialFrom: days.length - 1,
            ),
          ),
        ],
      ),
    );
  }

  Widget _beside(BuildContext context, List<Json> rows) => RowsCard(
    title: told(context, 'beside.title'),
    note: told(context, 'beside.note'),
    rows: [
      for (final one in rows)
        RowTile(
          title: isolated(nameHere(context, one['company'])),
          chips: [
            switch (one) {
              {'is_paused': true} => StateChip(told(context, 'beside.paused'), Signal.warning),
              _ when (shareOf(one['waiting']) ?? 0) > 0 => StateChip(
                told(context, 'beside.waiting'),
                Signal.warning,
              ),
              {'is_allowed': true} => StateChip(told(context, 'beside.works'), Signal.positive),
              _ => StateChip(told(context, 'beside.freeOnly'), Signal.none),
            },
          ],
          onTap: centerTap(
            context,
            '/strategy/budget?entity=${mapOf(one['company'])['id']}',
            auth: auth,
            filters: filters,
          ),
          children: [
            FactRow(told(context, 'beside.spent'), child: MetricText(Metric.from(one['spent']))),
            if (one['left'] != null)
              FactRow(told(context, 'beside.left'), child: MetricText(Metric.from(one['left']))),
            FactRow(told(context, 'beside.pages'), value: _of(context, 'pages', one['pages'])),
          ],
        ),
    ],
  );
}

String _of(BuildContext context, Object? unit, Object? window) {
  final row = mapOf(window);
  final taken = amountIn(context, unit, row['taken']);

  return row['most'] == null
      ? taken
      : told(context, 'limits.of', {'taken': taken, 'most': amountIn(context, unit, row['most'])});
}

/// What may be taken in kind, whether it costs anything or not.
List<Widget> _limits(BuildContext context, List<Json> units) {
  final strings = Strings.of(context);
  // By which method they are expected, said once under them. Each has a first day of its own, so one can
  // be too young while the others are estimated: only where none is, it is said why.
  String? method, reason;
  final rows = <Widget>[];
  for (final one in units) {
    final (unit, month, expected) = (one['unit'], mapOf(one['month']), mapOf(one['expected']));
    final isUnknown = expected['state'] == 'unavailable';
    final (left, taken, most) = (month['left'], shareOf(month['taken']), shareOf(month['most']));
    method ??= inLanguage(strings, expected['basis'], expected['basis_ar']);
    if (isUnknown) reason ??= inLanguage(strings, expected['detail'], expected['detail_ar']);
    rows.add(
      RowTile(
        title: told(context, 'units.$unit'),
        chips: [
          if (left == 0)
            StateChip(
              '${told(context, 'limits.left')}: ${amountIn(context, unit, left)}',
              Signal.danger,
            ),
        ],
        children: [
          if (taken != null && most != null && most > 0)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 6),
              child: ProgressBar(percent: taken / most * 100, height: 6),
            ),
          FactRow(told(context, 'limits.month'), value: _of(context, unit, month)),
          if (left != null && left != 0)
            FactRow(told(context, 'limits.left'), value: amountIn(context, unit, left)),
          FactRow(told(context, 'limits.day'), value: _of(context, unit, one['day'])),
          if (one['run_most'] != null)
            FactRow(told(context, 'limits.run'), value: amountIn(context, unit, one['run_most'])),
          FactRow(
            told(context, 'limits.expected'),
            value: amountIn(context, unit, isUnknown ? null : expected['value']),
            quiet: isUnknown,
          ),
        ],
      ),
    );
  }

  final small = Theme.of(context).textTheme.bodySmall;
  Widget note(String said) => Padding(
    padding: const EdgeInsets.fromLTRB(16, 4, 16, 12),
    child: ProseText(said, style: small),
  );

  return [
    note(told(context, 'limits.note')),
    ...rows,
    if (method ?? reason case final said?) note(said),
  ];
}

/// The limits and ceilings that hold for every company, for whoever minds them.
class _EveryCompany extends StatelessWidget {
  const _EveryCompany(this.now, {required this.repository});

  final Json now;
  final BudgetRepository repository;

  @override
  Widget build(BuildContext context) {
    final may = mapOf(now['may']);
    final ceilings = rowsOf(now['ceilings']);
    final mayAdminister = may['administer'] == true;
    if (!mayAdminister && ceilings.isEmpty) return const SizedBox.shrink();

    final isPaused = now['pause'] != null;
    String everybody(String key) => told(context, 'everybody.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: everybody('limits'),
          note: everybody('limitsNote'),
          rows: [
            for (final unit in _units)
              RowTile(
                title: told(context, 'units.$unit'),
                lines: [
                  '${everybody('most')}: ${together(Strings.of(context), [for (final window in _windows) '${amountIn(context, unit, mapOf(mapOf(now['free_limits'])[unit])[window])} ${told(context, 'windows.$window')}'])}',
                ],
              ),
          ],
          foot: [
            if (mayAdminister)
              ActBar(
                firm: isPaused,
                first: isPaused
                    ? goOnAct(
                        told(context, 'still.goOnAll'),
                        () => repository.pauseEveryCompany(null),
                      )
                    : pauseAct(
                        told(context, 'still.pauseAll'),
                        title: told(context, 'still.pauseAll'),
                        send: (what, because) =>
                            repository.pauseEveryCompany(what, because: because),
                      ),
              ),
            if (mayAdminister || may['set_ceilings'] == true)
              ProseText(
                told(context, 'phone.limitsOnTheWeb'),
                style: Theme.of(context).textTheme.bodySmall,
              ),
          ],
        ),
        if (may['set_ceilings'] == true || ceilings.isNotEmpty)
          RowsCard(
            title: everybody('ceilings'),
            note: everybody('ceilingsNote'),
            empty: everybody('noCeiling'),
            rows: [
              for (final one in ceilings)
                RowTile(
                  title: isolated('${one['name']}'),
                  chips: [
                    StateChip(
                      everybody(one['is_on'] == true ? 'on' : 'off'),
                      one['is_on'] == true ? Signal.positive : Signal.none,
                    ),
                  ],
                  children: [
                    FactRow(
                      everybody('companies'),
                      value: one['reaches_all'] == true
                          ? everybody('all')
                          : formatsOf(context).list([
                              for (final company in listOf(one['companies']))
                                isolated(nameHere(context, company)),
                            ]),
                    ),
                    FactRow(everybody('bound'), value: _bound(context, one)),
                    if (one['module'] != null)
                      FactRow(everybody('module'), value: nameHere(context, one['module'])),
                    if (one['because'] case final String because)
                      FactRow(everybody('because'), value: isolated(because)),
                  ],
                ),
            ],
          ),
      ],
    );
  }

  String _bound(BuildContext context, Json one) => formatsOf(context).list([
    if (one['month_usd'] != null) amount(context, one['month_usd'], 'USD', places: 2),
    if (one['month_pages'] != null)
      told(context, 'everybody.pagesOf', {'count': countOf(context, one['month_pages'])}),
  ]);
}

/// Which model is asked first for each kind of work, and which one the benchmark would ask.
class _Advice extends StatelessWidget {
  const _Advice(this.rows, {required this.repository});

  final List<Json> rows;
  final BudgetRepository repository;

  List<Widget> _side(BuildContext context, String key, Object? side) {
    if (side == null) return const [];
    final one = mapOf(side);
    final share = mapOf(one['quality'])['share'];

    return [
      FactRow(told(context, 'advice.$key'), value: isolated(nameHere(context, one))),
      if (shareOf(share) != null)
        Text(
          told(context, 'advice.right', {
            'share': isolated(
              '${formatsOf(context).decimal(Decimal.tryParse('$share'), places: 1)}%',
            ),
            'answers': countOf(context, one['answers']),
          }),
          style: Theme.of(context).textTheme.bodySmall,
        ),
      if (one['measured_on'] case final String day)
        Text(
          told(context, 'advice.measuredOn', {'date': formatsOf(context).date(day)}),
          style: Theme.of(context).textTheme.bodySmall,
        ),
    ];
  }

  @override
  Widget build(BuildContext context) => RowsCard(
    title: told(context, 'advice.title'),
    note: told(context, 'advice.note'),
    empty: Strings.of(context)('state.empty'),
    rows: [
      for (final one in rows)
        RowTile(
          title: nameHere(context, one['profile']),
          lines: [
            if (listOf(one['better_in']) case final better when better.isNotEmpty)
              formatsOf(context)
                  .list([for (final key in better) told(context, 'advice.better_in.$key')])
            else
              inLanguage(Strings.of(context), one['said'], one['said_ar']),
          ],
          children: [
            ..._side(context, 'now', one['now']),
            ..._side(context, 'proposed', one['proposed']),
            if (mapOf(one['proposed'])['id'] case final model?)
              ActBar(
                firm: false,
                first: PageAct.asking(told(context, 'advice.accept'), (context) async {
                  final done = await showSheet<bool>(
                    context,
                    FormSheet(
                      title: told(context, 'advice.acceptTitle', {
                        'model': isolated(nameHere(context, one['proposed'])),
                      }),
                      body: told(context, 'advice.acceptBody'),
                      action: told(context, 'advice.accept'),
                      send: (_) async {
                        await repository.askFirst(mapOf(one['profile'])['id'], model);

                        return true;
                      },
                    ),
                  );
                  if (done == true && context.mounted) {
                    await settledOn(context, told(context, 'advice.accepted'));
                  }
                }),
              ),
          ],
        ),
    ],
  );
}
