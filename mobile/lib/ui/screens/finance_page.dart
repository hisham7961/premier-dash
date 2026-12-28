/// Finance: from the revenue to what is left of it, the cash and where it is going, and who owes whom.
///
/// The waterfall and the statement under it say the same figures twice on purpose: the first is read in a glance,
/// the second is the one an accountant takes. Every figure but the plan of the cash comes from one answer.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/freshness.dart';
import '../../models/json.dart';
import '../../models/metric.dart';
import '../../models/planning.dart';
import '../../models/segmentation.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/metric_hint.dart';
import '../widgets/metrics.dart' show FreshnessBanners;
import '../widgets/own_page.dart';
import '../widgets/primitives.dart' show ProseText, isolated;
import '../widgets/standing.dart';
import '../widgets/states.dart';
import 'account_kinds_screen.dart';
import 'cash_flow_screen.dart';
import 'customers_screen.dart';
import 'legal/legal_modules.dart';
import 'legal/market_pieces.dart' show Rights;

class FinancePage extends StatelessWidget {
  const FinancePage({
    super.key,
    required this.data,
    required this.meta,
    required this.auth,
    required this.filters,
    this.onRetry,
  });

  final Map<String, dynamic> data;
  final AnalyticsMeta meta;
  final AuthController auth;
  final FiltersController filters;

  /// Where the phone has no connection.
  final VoidCallback? onRetry;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final earned = {...mapOf(data['revenue']), ...mapOf(data['profitability'])};
    final working = mapOf(data['working_capital']);
    final ageing = mapOf(working['receivables_ageing']);

    return PageBody(
      cautions: FreshnessBanners.cautionsOf(strings, meta.freshness),
      pieces: [
        if (onRetry case final retry?)
          StateBlock(state: LoadState.offline, onRetry: () async => retry()),
        if (earned.isNotEmpty)
          Section(
            strings('finance.profitability'),
            _Earned(earned: earned, data: data, meta: meta, auth: auth, filters: filters),
            isNamed: false,
          ),
        if (data['cash'] is Map)
          Section(
            strings('finance.cash'),
            _Cash(cash: mapOf(data['cash']), answer: data, auth: auth, filters: filters),
            isNamed: false,
          ),
        if (working.isNotEmpty)
          Section(
            strings('finance.workingCapital'),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (ageing.isNotEmpty) _Ages(ages: ageing),
                _Owed(working: working),
              ],
            ),
            isNamed: false,
          ),
        // Settlement history answers "who makes me wait", which the ages above cannot: a customer can
        // owe nothing today and still have taken sixty days over every invoice they ever paid. It is not
        // scoped to the period, so it loads itself once rather than on every filter change.
        if (auth.user?.closedPart('finance', 'latePayers') == null)
          Section(
            strings('payment.slowest'),
            _SlowPayers(auth: auth, filters: filters),
            isNamed: false,
          )
        else
          ClosedSection(auth: auth, page: 'finance', part: 'latePayers'),
        // The way in for whoever works with tax and has nothing to do in the compliance center.
        if (auth.opens(LegalModule.tax))
          RowSheet(
            children: [
              EntryRow(
                name: strings('admin.tax.title'),
                goesOn: true,
                onTap: () => openPage<void>(context, LegalModule.tax.screen(auth, filters)),
              ),
            ],
          ),
      ],
    );
  }
}

/// What is left of the revenue: the figure, the way down to it, and the statement.
class _Earned extends StatelessWidget {
  const _Earned({
    required this.earned,
    required this.data,
    required this.meta,
    required this.auth,
    required this.filters,
  });

  final Map<String, dynamic> earned;
  final Map<String, dynamic> data;
  final AnalyticsMeta meta;
  final AuthController auth;
  final FiltersController filters;

  Metric _of(String key) => Metric.from(earned[key]);

  /// Nearly every company has no expense of a kind not known, and is shown no figure for it.
  bool get _hasUnknown => !(_of('unclassified_expenses').decimal?.isZero ?? true);

  /// The revenue the profit was worked out from is the one of the books.
  List<Fall> _falls(Strings strings) {
    Fall? one(String key, FallKind kind, {bool isTaken = false}) {
      if (earned[key] == null) return null;
      final value = _of(key).isAvailable ? _of(key).decimal : null;

      return Fall(
        strings('kpi.$key'),
        isTaken && value != null ? -value : value,
        kind: kind,
        about: _of(key).basisText(strings.isArabic, strings.or, strings('metric.estimate')),
      );
    }

    return [
      ?one('ledger_revenue', FallKind.total),
      ?one('cost_of_sales', FallKind.step, isTaken: true),
      ?one('gross_profit', FallKind.total),
      ?one('operating_expenses', FallKind.step, isTaken: true),
      ?one('operating_profit', FallKind.total),
      if (_hasUnknown) ?one('unclassified_expenses', FallKind.unknown, isTaken: true),
      ?one('net_profit', FallKind.net),
    ];
  }

  /// The figure over the way to it, gripping into each other where the words are not too large for half a line.
  static Widget _gripping(
    BuildContext context,
    Widget Function(Cuts? grip) lead,
    Widget Function(Cuts? grip)? below,
  ) => below == null
      ? lead(null)
      : Gripping.isFor(context)
      ? Gripping(above: lead, below: below)
      : Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [lead(null), below(null)],
        );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final net = _of('net_profit');
    final before = mapOf(data['comparison']);
    final falls = _falls(strings);
    const kinds = {
      'gross_profit': LineKind.sum,
      'operating_profit': LineKind.sum,
      'net_profit': LineKind.total,
    };
    final profit = mapOf(data['profitability']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        _gripping(
          context,
          (grip) => LeadTile(
            name: strings('kpi.net_profit'),
            about: Formats(strings.locale.languageCode).range(meta.start, meta.end),
            hint: const MetricHint(metricKey: 'net_profit', size: 18),
            metric: net,
            grip: grip,
            moved: before['net_profit'] == null
                ? null
                : Moved(MetricSeries.from(before['net_profit'])),
          ),
          falls.length < 3
              ? null
              : (grip) => Tile(
                  grip: grip,
                  matter: (hues) => hues.violet,
                  padding: Tile.room.copyWith(top: grip == null ? null : 0),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.three,
                    children: [
                      BesideGrip(grip, child: Headline(strings('finance.toProfit'))),
                      Falls(
                        falls,
                        says: strings('finance.toProfit'),
                        measure: Measure(
                          currency: net.currency ?? meta.reportingCurrency,
                          decimals: net.displayDecimals ?? 3,
                        ),
                      ),
                    ],
                  ),
                ),
        ),
        Statement(
          title: strings('finance.statement'),
          currency: meta.reportingCurrency,
          lines: [
            for (final (title, lines) in [
              (strings('finance.revenue'), mapOf(data['revenue'])),
              (strings('finance.profitability'), profit),
            ])
              if (lines.isNotEmpty) ...[
                StatementLine(title, kind: LineKind.head),
                for (final key in lines.keys)
                  if (key != 'unclassified_expenses' || _hasUnknown)
                    StatementLine(
                      strings('kpi.$key'),
                      figures: [_of(key)],
                      kind: kinds[key] ?? LineKind.line,
                      mark: MetricHint(metricKey: key),
                      onOpen: explains(context, key),
                      about: _of(key)
                          .refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
                    ),
              ],
          ],
          foot: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Basis([for (final key in earned.keys) (strings('kpi.$key'), _of(key))]),
              if (_hasUnknown && auth.opensPage('account-kinds'))
                Act(
                  strings('accountKinds.give'),
                  onPressed: () =>
                      openPage<void>(context, AccountKindsScreen(auth: auth, filters: filters)),
                ),
            ],
          ),
        ),
      ],
    );
  }
}

/// What is there, what came in, and the balance ahead by the documents that exist, with the least it comes to.
class _Cash extends StatelessWidget {
  const _Cash({
    required this.cash,
    required this.answer,
    required this.auth,
    required this.filters,
  });

  final Map<String, dynamic> cash;

  /// The figures it stands beside. Others ask the plan again.
  final Object answer;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final now = Metric.from(cash['cash_position']);
    final mayPlan = auth.opensPage('cash-flow');
    String? why(Metric metric) =>
        metric.refusalText(strings.isArabic, strings.or, strings('metric.unavailable'));

    return Tile(
      block: (hues) => hues.azure,
      title: strings('kpi.cash_position'),
      beside: const MetricHint(metricKey: 'cash_position', size: 18),
      openSays: strings('cashFlow.title'),
      onOpen: mayPlan
          ? (tile) => growPage<void>(tile, CashFlowScreen(auth: auth, filters: filters))
          : null,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Figure(now, size: FigureSize.high),
            if (why(now) case final words?) Text(words, style: context.type.bodySmall),
            if (mayPlan) ...[
              const SizedBox(height: Space.four),
              AsyncSection<CashStatement>(
                beside: answer,
                shape: const Shape(height: 150, radius: Corner.inner),
                load: () => auth.planning.cashFlow(filters.analyticsQuery),
                builder: (context, plan) => _Ahead(plan),
              ),
            ],
            const SizedBox(height: Space.two),
            for (final MapEntry(:key, :value) in cash.entries)
              if (key != 'cash_position') ...[
                const Divider(),
                EntryRow(
                  name: strings('kpi.$key'),
                  mark: MetricHint(metricKey: key),
                  onTap: explains(context, key),
                  about: why(Metric.from(value)),
                  figure: Figure(Metric.from(value)),
                ),
              ],
            Basis([
              for (final MapEntry(:key, :value) in cash.entries)
                (strings('kpi.$key'), Metric.from(value)),
            ]),
          ],
        ),
      ),
    );
  }
}

/// The balance over the days that come, none of which has happened.
class _Ahead extends StatelessWidget {
  const _Ahead(this.plan);

  final CashStatement plan;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    /// Nothing is known to have happened on the first day of a week or a month: it is said of the whole of it.
    String when(String? first, String onDay, String inWeek, String inMonth) => strings(
      switch (plan.grain) {
        'week' => inWeek,
        'month' => inMonth,
        _ => onDay,
      },
      {
        'date': isolated(
          plan.grain == 'month' ? formats.bucket(first, 'month') : formats.date(first ?? ''),
        ),
      },
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(strings('finance.ahead'), style: context.type.labelLarge),
        Text(
          strings('cashFlow.chartPeriod', {
            'from': isolated(formats.date(plan.asOf ?? '')),
            'to': isolated(formats.date(plan.to ?? '')),
          }),
          style: quiet,
        ),
        if (plan.buckets.length > 1) ...[
          const SizedBox(height: Space.two),
          Balance(
            [
              for (final one in plan.buckets)
                Day(
                  formats.bucketShort(one.bucket, plan.grain),
                  one.closing.isAvailable ? one.closing.decimal : null,
                  whole: formats.bucket(one.bucket, plan.grain),
                  isNotYet: true,
                ),
            ],
            says: strings('cashFlow.shortfallChartTitle'),
            measure: Measure(currency: plan.currency, decimals: plan.currencyDecimals ?? 3),
          ),
        ],
        const SizedBox(height: Space.two),
        NewsMark(
          plan.firstShortfall == null
              ? strings('cashFlow.noShortfall')
              : when(
                  plan.firstShortfall,
                  'cashFlow.shortfallOn',
                  'cashFlow.shortfallInWeek',
                  'cashFlow.shortfallInMonth',
                ),
          news: plan.hasShortfall ? News.critical : News.good,
          isQuiet: true,
          size: TypeStep.one,
        ),
        EntryRow(
          name: strings('cashFlow.minimumLabel'),
          about: plan.minimumOn == null
              ? null
              : when(
                  plan.minimumOn,
                  'cashFlow.minimumOn',
                  'cashFlow.minimumInWeek',
                  'cashFlow.minimumInMonth',
                ),
          figure: Figure(plan.minimumCash),
        ),
        // What a balance ahead is not. The server writes it.
        if (plan.notActualCashText(strings.isArabic) case final words?)
          ProseText(words, style: quiet),
      ],
    );
  }
}

/// What is owed to the business against what it owes, on one scale.
class _Owed extends StatelessWidget {
  const _Owed({required this.working});

  final Map<String, dynamic> working;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final named = [
      for (final MapEntry(:key, :value) in working.entries)
        if (key != 'receivables_ageing') (key, strings('kpi.$key'), Metric.from(value)),
    ];
    final known = named.map((one) => one.$3).where((one) => one.isAvailable).firstOrNull;

    return Tile(
      title: strings('finance.workingCapital'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Bars([
            for (final (key, name, metric) in named)
              Bar(
                name,
                metric.isAvailable ? metric.decimal : null,
                mark: MetricHint(metricKey: key),
                isNotYet: metric.isEstimate,
                news: key == 'receivables' ? context.shades.outflow : context.shades.text3,
                about: metric.refusalText(
                  strings.isArabic,
                  strings.or,
                  strings('metric.unavailable'),
                ),
              ),
          ], measure: Measure(currency: known?.currency, decimals: known?.displayDecimals ?? 3)),
          Basis([for (final (_, name, metric) in named) (name, metric)]),
        ],
      ),
    );
  }
}

/// What is owed to the business by how long it has been due: a block in the colour of what is late, the oldest the
/// strongest on it.
class _Ages extends StatelessWidget {
  const _Ages({required this.ages});

  final Map<String, dynamic> ages;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final total = Metric.from(ages['total']);
    final parts = [
      for (final MapEntry(:key, :value) in ages.entries)
        if (key != 'total') (key, Metric.from(value)),
    ];
    return Tile(
      block: (hues) => hues.coral,
      title: strings('finance.ageing'),
      beside: const MetricHint(metricKey: 'receivables_ageing', size: 18),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (ages['total'] != null)
              Semantics(
                label: strings('kpi.total'),
                child: Figure(total, size: FigureSize.high),
              ),
            const SizedBox(height: Space.three),
            Pillars(
              [
                for (final (key, metric) in parts)
                  Pillar(
                    strings.or('aging.$key', key),
                    metric.isAvailable ? metric.decimal : null,
                    (hues) => switch (key) {
                      'current' => hues.sky,
                      'overdue_90_plus' => hues.lime,
                      _ => hues.violet,
                    },
                  ),
              ],
              says: strings('finance.ageing'),
              unknown: strings('metric.unavailable'),
              high: 120,
            ),
            const SizedBox(height: Space.two),
            for (final (at, (key, metric)) in parts.indexed) ...[
              if (at > 0) const Divider(),
              EntryRow(
                name: strings.or('aging.$key', key),
                about: switch (metric.meta['records']) {
                  final int count => strings.plural('finance.invoiceCount', count),
                  _ => null,
                },
                figure: Figure(metric),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

/// The customers who take longest to settle, each with the figures behind the average.
class _SlowPayers extends StatelessWidget {
  const _SlowPayers({required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final company = filters.query['company_id'];
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text3);

    // A part of a page that scrolls, asked for anew where another company was chosen.
    return AsyncSection<SlowPayers>(
      key: ValueKey(company),
      title: strings('payment.slowest'),
      load: () => auth.records.paymentBehaviour({'company_id': ?company}),
      builder: (context, payers) {
        if (!payers.isAvailable || payers.rows.isEmpty) {
          return Tile(
            title: strings('payment.slowest'),
            child: Text(
              strings(payers.isAvailable ? 'payment.rankEmpty' : 'payment.notPermitted'),
              style: quiet,
            ),
          );
        }

        return RowSheet(
          title: strings('payment.slowest'),
          foot: Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.three),
            child: ProseText(
              [
                if (payers.excludedTooFew > 0)
                  strings.plural('payment.excludedTooFew', payers.excludedTooFew, {
                    'count': formats.count(payers.excludedTooFew),
                  }),
                payers.caveatText(strings.isArabic),
              ].join(' '),
              style: quiet,
            ),
          ),
          children: [for (final payer in payers.rows) _row(context, payer, formats)],
        );
      },
    );
  }

  Widget _row(BuildContext context, SlowPayer payer, Formats formats) {
    final strings = Strings.of(context);
    final name = payer.name ?? '—';
    final average = delayText(context, strings, formats, num.tryParse(payer.averageDays));

    // One line of meta rather than a second delay phrase per fact: the figure beside it
    // already says "late", so the worst case only needs its day count. A worst case that
    // is still early keeps the full wording, because there the direction is the news.
    final worst = payer.worstDays < 0
        ? delayText(context, strings, formats, payer.worstDays).text
        : strings.plural('payment.days', payer.worstDays, {
            'count': formats.count(payer.worstDays),
          });

    return EntryRow(
      name: name,
      about: strings('payment.rowSummary', {
        'invoices': formats.count(payer.invoices),
        'onTime': formats.count(payer.onTime),
        'worst': worst,
      }),
      figure: Text(
        '${average.arrow} ${average.text}'.trim(),
        // Every row in a list of the slowest payers is late, so colouring them all says nothing. The
        // colour is kept for the row that is not late, which is the one worth noticing.
        style: context.type.labelLarge?.copyWith(
          color: average.tone == context.shades.outflow || average.tone == context.shades.critical
              ? null
              : average.tone,
          fontFeatures: tabular,
        ),
      ),
      onTap: auth.opensPage('customer')
          ? () => openPage<void>(
              context,
              CustomerDetailScreen(auth: auth, filters: filters, id: payer.id, title: name),
            )
          : null,
    );
  }
}
