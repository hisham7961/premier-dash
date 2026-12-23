/// Money somebody expects before any document shows it: entered by hand, and in the forecast once it
/// is approved.
///
/// A plan is answered here or in the list of approvals, and it is one request either way. What was
/// refused, taken back or has passed is folded away and can still be read. The rules are the web's
/// (`PlannedCash.vue` in `resources/js/components/planning`).
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../models/planning.dart';
import '../../models/records.dart' show Company;
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/company_chip.dart';
import '../widgets/primitives.dart';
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
    final quiet = Theme.of(context).textTheme.bodySmall;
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

    return Panel(
      title: strings('cashFlow.assumptionsTitle'),
      note: strings('cashFlow.assumptionsSubtitle'),
      rows: [
        if (plans.isEmpty)
          PanelRow(
            children: [
              ProseText(
                [
                  strings('cashFlow.noAssumptions'),
                  if (mayPlan) strings('cashFlow.planned.hint'),
                ].join(' '),
                style: Theme.of(context).textTheme.bodyMedium,
              ),
            ],
          ),
        for (final plan in [...those(waits), ...those(counts)])
          PanelRow(
            key: ValueKey(plan['id']),
            children: [_plan(context, plan, mayTakeOut: mayPlan && counts(plan))],
          ),
        if (over.isNotEmpty)
          FoldedPart(
            title: strings('cashFlow.planned.over', {
              'n': isolated(formatsOf(context).count(over.length)),
            }),
            children: [
              for (final (at, plan) in over.indexed) ...[
                if (at > 0) const Divider(height: 24),
                _plan(context, plan),
              ],
            ],
          ),
      ],
      foot: mayPlan || here != null
          ? Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 10,
              children: [
                if (mayPlan && widget.filters.available.isNotEmpty)
                  ActRow(
                    [RecordAct.asking(strings('cashFlow.planned.add'), () => _enter(meta))],
                    done: (_) {
                      sayDone(context, strings('cashFlow.planned.sent'));

                      return widget.onChanged();
                    },
                  ),
                if (here != null) ProseText(here, style: quiet),
              ],
            )
          : null,
    );
  }

  /// One plan: what it is and how much, where it stands, and what this reader may do about it.
  Widget _plan(BuildContext context, Json plan, {bool mayTakeOut = false}) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final quiet = theme.textTheme.bodySmall;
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
        FigureRow(
          start: Text(label, style: theme.textTheme.titleSmall),
          end: MoneyText(
            plan['amount'],
            currency: '${plan['currency']}',
            decimals: (plan['currency_decimals'] as num?)?.toInt(),
            style: theme.textTheme.titleSmall,
          ),
        ),
        Wrap(
          spacing: 8,
          runSpacing: 4,
          children: [
            StatusChip(
              strings('cashFlow.status.$status'),
              tone: switch (status) {
                'proposed' => colors.info,
                'approved' => colors.positive,
                'rejected' => colors.negative,
                _ => null,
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
            onAnswered: widget.onChanged,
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
              sayDone(context, strings('cashFlow.planned.takenOut'));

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
