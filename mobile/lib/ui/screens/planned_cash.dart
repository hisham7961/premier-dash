/// Money somebody expects before any document shows it: entered by hand, and in the forecast once it
/// is approved.
///
/// A plan is answered here or in the list of approvals, and it is one request either way. What was
/// refused, taken back or has passed is folded away and can still be read. The rules are the web's
/// (`PlannedCash.vue` in `resources/js/components/planning`).
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../models/planning.dart';
import '../../models/records.dart' show Company;
import '../../state/app_state.dart';
import '../widgets/company_chip.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart' show ProseText, isolated;
import '../widgets/states.dart';
import 'legal/act_sheet.dart';
import 'legal/form_asks.dart' show amountAsk, amountOf;
import 'legal/market_pieces.dart' show Rights;
import 'legal/paper_pieces.dart';
import 'planning_decisions.dart';

/// What was planned, as `GET /analytics/cash-flow/assumptions` has it.
typedef Plans = AsyncSectionState<Json>;

class PlannedCash extends StatefulWidget {
  const PlannedCash(
    this.statement, {
    super.key,
    required this.plans,
    required this.auth,
    required this.filters,
    required this.onChanged,
  });

  /// The statement on the page: its first day, the plans it leaves out, and the taxes a plan may pay.
  final CashStatement statement;

  /// By which the page asks for the plans again whenever it asks for its statement.
  final GlobalKey<Plans> plans;
  final AuthController auth;
  final FiltersController filters;

  /// Something is counted now that was not, or no longer.
  final Future<void> Function() onChanged;

  @override
  State<PlannedCash> createState() => _PlannedCashState();
}

/// Kept while it is scrolled out of sight, or it would be asked for each time a reader came back to it.
class _PlannedCashState extends State<PlannedCash> with AutomaticKeepAliveClientMixin {
  @override
  bool get wantKeepAlive => true;

  @override
  Widget build(BuildContext context) {
    super.build(context);

    return AsyncSection<Json>(
      key: widget.plans,
      title: Strings.of(context)('cashFlow.assumptionsTitle'),
      load: widget.auth.planning.plans,
      builder: _card,
    );
  }

  Widget _card(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall;
    final meta = mapOf(answer['meta']);
    final mayPlan = mapOf(meta['permissions'])['finance.plan_cash'] == true;
    final plans = rowsOf(answer['data']);
    final from = widget.statement.asOf ?? '';
    List<Json> those(bool Function(Json plan) wanted) => [
      for (final plan in plans)
        if (wanted(plan)) plan,
    ];
    bool waits(Json plan) => plan['status'] == 'proposed';
    bool counts(Json plan) =>
        plan['status'] == 'approved' && '${plan['expected_on']}'.compareTo(from) >= 0;
    final over = those((plan) => !waits(plan) && !counts(plan));
    final here = inLanguage(strings, meta['local_only'], meta['local_only_ar']);

    final waiting = those(waits);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        // What waits for an answer stands on the signal, with its answer.
        for (final plan in waiting)
          Tile(
            key: ValueKey(plan['id']),
            rank: Rank.signal,
            child: Builder(builder: (context) => _plan(context, plan)),
          ),
        Tile(
          title: strings('cashFlow.assumptionsTitle'),
          // Where nothing is planned, what can be planned says what these are: one paragraph and not two.
          about: plans.isEmpty && mayPlan ? null : strings('cashFlow.assumptionsSubtitle'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (plans.isEmpty)
                ProseText(
                  [
                    strings('cashFlow.noAssumptions'),
                    if (mayPlan) strings('cashFlow.planned.hint'),
                  ].join(' '),
                  style: context.type.bodyMedium,
                ),
              for (final plan in those(counts))
                KeyedSubtree(
                  key: ValueKey(plan['id']),
                  child: _plan(context, plan, mayTakeOut: mayPlan),
                ),
              if (over.isNotEmpty)
                FoldRow(
                  name: strings('cashFlow.planned.over', {
                    'n': isolated(formatsOf(context).count(over.length)),
                  }),
                  within: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.five,
                    children: [for (final plan in over) _plan(context, plan)],
                  ),
                ),
              if (mayPlan && widget.filters.available.isNotEmpty)
                ActRow(
                  [RecordAct.asking(strings('cashFlow.planned.add'), () => _enter(meta))],
                  done: (_) {
                    toast(context, strings('cashFlow.planned.sent'));

                    return widget.onChanged();
                  },
                ),
              if (here != null) ProseText(here, style: quiet),
            ],
          ),
        ),
      ],
    );
  }

  /// One plan: what it is and how much, where it stands, and what this reader may do about it.
  Widget _plan(BuildContext context, Json plan, {bool mayTakeOut = false}) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall;
    final planning = widget.auth.planning;
    final status = '${plan['status']}';
    final waiting = mapOrNull(plan['waiting']);
    final label = isolated('${plan['label']}');
    String day(Object? on) => isolated(formatsOf(context).date('$on'));

    // A plan that says which tax it pays is left out where the statement counts that tax.
    final leftOut = widget.statement.countedAsTaxes
        .where((one) => one['id'] == plan['id'])
        .firstOrNull;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        NameAndFigure(
          least: 0,
          way: Directionality.of(context),
          children: [
            Text(label, style: context.type.titleSmall),
            Digits(
              Decimal.tryParse('${plan['amount']}'),
              currency: '${plan['currency']}',
              decimals: (plan['currency_decimals'] as num?)?.toInt(),
              style: context.type.titleSmall,
            ),
          ],
        ),
        Wrap(
          spacing: 8,
          runSpacing: 4,
          children: [
            NewsMark(
              strings('cashFlow.status.$status'),
              news: switch (status) {
                'proposed' => News.watch,
                'rejected' => News.critical,
                _ => News.calm,
              },
            ),
            ...companyRowChip(widget.filters, (plan['company_id'] as num?)?.toInt()),
          ],
        ),
        for (final line in [
          strings(plan['direction'] == 'inflow' ? 'cashFlow.planned.in' : 'cashFlow.planned.out', {
            'when': day(plan['expected_on']),
          }),
          if (leftOut != null) ?inLanguage(strings, leftOut['why'], leftOut['why_ar']),
          if (plan['decided_at'] case final at?)
            strings('legal.approval.closed.$status${plan['decided_by'] == null ? 'Plain' : ''}', {
              'who': named(plan['decided_by']),
              'when': day(at),
            }),
        ])
          ProseText(line, style: quiet),
        if (plan['note'] case final note?) QuoteText('$note'),
        if (waiting != null)
          WaitingRequest(
            waiting,
            send: (how, note) => planning.decidePlan(
              idOf(plan['id']),
              status: switch (how) {
                'approved' => 'approved',
                'refused' => 'rejected',
                _ => 'withdrawn',
              },
              note: note,
              seenDigest: how == 'withdrawn' ? null : '${waiting['payload_digest']}',
            ),
            onChanged: widget.onChanged,
          ),
        if (plan['decision_note'] case final note?) QuoteText('$note'),
        if (mayTakeOut)
          ActRow(
            [
              RecordAct.asking(
                strings('cashFlow.planned.takeOut'),
                () => FormSheet(
                  title: strings('cashFlow.planned.takeOut'),
                  action: strings('cashFlow.planned.takeOut'),
                  body: label,
                  send: (_) => planning.decidePlan(idOf(plan['id']), status: 'withdrawn'),
                ),
                quiet: true,
              ),
            ],
            done: (_) {
              toast(context, strings('cashFlow.planned.takenOut'));

              return widget.onChanged();
            },
          ),
      ],
    );
  }

  /// Enters another one for one of the companies on view.
  Widget _enter(Json meta) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final filters = widget.filters;
    final companies = [
      for (final one in filters.available)
        if (filters.companyIds.isEmpty || filters.companyIds.contains(one.id)) one,
    ];
    final currencies = {for (final one in companies) ?one.currency};
    final today = Formats.toBusiness(DateTime.now());
    Object? companyOf(Json answers) =>
        companies.length == 1 ? companies.first.id : answers['company'];

    // The taxes on this page that a plan of one company may be the payment of.
    List<Json> taxesOf(Json answers) => [
      if (answers['direction'] == 'outflow' && widget.auth.may('legal.view'))
        for (final tax in rowsOf(widget.statement.taxes?['items']))
          if ('${tax['company_id']}' == '${companyOf(answers)}') tax,
    ];
    String taxName(Json tax) {
      final period = mapOf(tax['period']);

      return strings('cashFlow.tax.named', {
        'what': strings('cashFlow.tax.item', {
          'tax': named(inLanguage(strings, tax['label'], tax['label_ar'])),
          'place': named(inLanguage(strings, tax['place'], tax['place_ar'])),
        }),
        'period': formats.range('${period['from']}', '${period['to']}') ?? '',
      });
    }

    return FormSheet(
      title: strings('cashFlow.planned.add'),
      action: strings('cashFlow.planned.send'),
      body: strings(
        meta['needs_somebody_else'] == true
            ? 'cashFlow.planned.waitsForSomebodyElse'
            : 'cashFlow.planned.waits',
      ),
      asks: (answers) => [
        if (companies.length > 1)
          FormAsk.choice('company', strings('cashFlow.planned.company'), [
            for (final Company(:id, :displayName) in companies)
              ('$id', isolated(displayName), null),
          ], required: true),
        FormAsk.choice('direction', strings('cashFlow.planned.direction'), [
          for (final way in const ['inflow', 'outflow'])
            (way, strings('cashFlow.planned.$way'), null),
        ], required: true),
        FormAsk.words('label', strings('cashFlow.planned.label'), required: true),
        amountAsk(
          strings,
          'amount',
          strings('cashFlow.planned.amount'),
          required: true,
          currency: currencies.length == 1 ? currencies.first : '',
        ),
        FormAsk.day(
          'expected_on',
          strings('cashFlow.planned.on'),
          required: true,
          from: DateTime.utc(today.year, today.month, today.day),
        ),
        if (taxesOf(answers) case final taxes when taxes.isNotEmpty)
          FormAsk.choice('pays_for', strings('cashFlow.planned.tax'), [
            for (final tax in taxes) ('${tax['key']}', taxName(tax), null),
          ], hint: strings('cashFlow.planned.taxHint')),
        FormAsk.words('note', strings('cashFlow.planned.note'), lines: 3),
      ],
      // What the last company owes is nothing the next one can pay.
      settle: (name, answers) {
        if (name == 'company' || name == 'direction') answers.remove('pays_for');
      },
      send: (answers) => widget.auth.planning.plan({
        'company': int.parse('${companyOf(answers)}'),
        'direction': answers['direction'],
        'label': typedIn(answers['label']),
        ...amountOf(answers, 'amount', 'amount_currency'),
        'expected_on': answers['expected_on'],
        'pays_for': ?answers['pays_for'],
        'note': ?typedIn(answers['note']),
      }),
    );
  }
}
