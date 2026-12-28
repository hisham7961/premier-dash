/// Sales, finance and inventory.
///
/// Each reads one endpoint and lays its blocks out in the order a reader asks the questions:
/// how much, compared with what, split by whom.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/freshness.dart';
import '../../models/json.dart';
import '../../models/metric.dart';
import '../../models/segmentation.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../kit/panes.dart';
import '../kit/passage.dart';
import '../widgets/calendar.dart';
import '../widgets/company_chip.dart';
import '../widgets/metric_hint.dart';
import '../widgets/metrics.dart';
import '../widgets/primitives.dart';
import '../widgets/ranking.dart';
import '../widgets/standing.dart';
import '../widgets/states.dart';
import '../widgets/own_page.dart';
import 'account_kinds_screen.dart';
import 'customers_screen.dart';
import 'assistant_screen.dart';
import 'filter_sheet.dart';
import 'legal/act_sheet.dart' show openPage;
import 'legal/legal_modules.dart';
import 'legal/market_pieces.dart' show Rights;
import 'legal/paper_pieces.dart' show LinkText;
import 'search_screen.dart';

/// Shared plumbing: load on build, reload when a filter changes, show the banners first.
abstract class _AnalyticsScreen extends StatefulWidget {
  const _AnalyticsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;
}

abstract class _AnalyticsState<T extends _AnalyticsScreen> extends State<T> {
  final view = GlobalKey<AsyncViewState<Map<String, dynamic>>>();

  String get titleKey;

  Future<Map<String, dynamic>> fetch();

  List<Widget> blocks(BuildContext context, Map<String, dynamic> data, AnalyticsMeta meta);

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(reload);
  }

  @override
  void dispose() {
    widget.filters.removeListener(reload);
    super.dispose();
  }

  void reload() => view.currentState?.refresh();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(strings(titleKey)),
        actions: [
          SearchButton(auth: widget.auth, filters: widget.filters),
          FilterButton(filters: widget.filters),
          // §43: the assistant is reachable from every main tab, not only from a menu.
          AskButton(auth: widget.auth, filters: widget.filters),
        ],
      ),
      // §29's hints, at the figure rather than only in the index under More — for all three
      // screens at once, since all three lay their figures out through this. One request for
      // the catalogue; no marker where the reader's permissions leave a figure out of it.
      body: MetricDictionaryScope(
        load: () => widget.auth.analytics.definitionCatalogue(),
        reader: '${widget.auth.user?.id}',
        child: AsyncView<Map<String, dynamic>>(
          key: view,
          load: fetch,
          builder: (context, data, state) {
            final meta = AnalyticsMeta.from(data['meta']);
            return ListView(
              padding: pageRoom(context),
              children: [
                if (state == LoadState.offline)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 10),
                    child: StateBlock(state: LoadState.offline, onRetry: () async => reload()),
                  ),
                FreshnessBanners(meta.freshness),
                ...blocks(context, data, meta),
              ],
            );
          },
        ),
      ),
    );
  }
}

class SalesScreen extends _AnalyticsScreen {
  const SalesScreen({super.key, required super.auth, required super.filters});

  @override
  State<SalesScreen> createState() => _SalesState();
}

class _SalesState extends _AnalyticsState<SalesScreen> {
  @override
  String get titleKey => 'sales.title';

  @override
  Future<Map<String, dynamic>> fetch() => widget.auth.analytics.sales(widget.filters.query);

  @override
  List<Widget> blocks(BuildContext context, Map<String, dynamic> data, AnalyticsMeta meta) {
    final strings = Strings.of(context);
    final totals = (data['totals'] as Map?)?.cast<String, dynamic>() ?? const {};
    final comparison = (data['comparison'] as Map?)?.cast<String, dynamic>() ?? const {};
    final trend = (data['trend'] as Map?)?.cast<String, dynamic>() ?? const {};

    return [
      MetricGrid(
        children: [
          for (final entry in comparison.entries)
            Builder(
              builder: (context) {
                final series = MetricSeries.from(entry.value);
                return MetricTile(
                  label: strings('kpi.${entry.key}'),
                  metricKey: entry.key,
                  metric: series.current,
                  change: series,
                  previous: series.previous,
                  dense: true,
                );
              },
            ),
          for (final entry in totals.entries)
            if (!comparison.containsKey(entry.key))
              MetricTile(
                // Each figure by its own name. This said "Excluding tax" over every tile
                // but one, so the order count, the average order, the open quotations and
                // the units sold were all labelled as a money total.
                label: strings('kpi.${entry.key}'),
                metricKey: entry.key,
                metric: Metric.from(entry.value),
                dense: true,
              ),
        ],
      ),
      if ((trend['points'] as List?)?.isNotEmpty ?? false) ...[
        const SizedBox(height: 14),
        SectionCard(
          title: strings('dashboard.trend'),
          child: TrendChart(
            points: (trend['points'] as List)
                .whereType<Map>()
                .map((p) => p.cast<String, dynamic>())
                .toList(),
            currency: meta.reportingCurrency,
            decimals: meta.reportingCurrencyDecimals,
            grain: trend['granularity']?.toString(),
          ),
        ),
      ],
      /*
       * One ranking panel in place of the five fixed lists this screen used to carry.
       *
       * Those were the top five by revenue, by company, salesperson, brand, product and
       * customer, and nothing else: they could not be re-sorted, lengthened, ranked by
       * anything but revenue, or opened. Section 16 asks for rankings, drilldowns and
       * heatmaps on the existing screens rather than new modules, and section 9 for a
       * ranking by any of the headline figures over any business dimension. The panel
       * answers all of that from the same door the web asks, so the two clients rank
       * identically.
       */
      const SizedBox(height: 14),
      if (widget.auth.user?.closedPart('sales', 'analysis') != null)
        ClosedSection(auth: widget.auth, page: 'sales', part: 'analysis')
      else ...[
        RankingPanel(
          auth: widget.auth,
          filters: widget.filters,
          dimensions: _groupings,
          metrics: _rankable,
          storageKey: 'premier.sales.ranking',
        ),
        const SizedBox(height: 14),
        TradingCalendar(auth: widget.auth, filters: widget.filters),
      ],
    ];
  }

  /// What a ranking on this screen may be grouped by and ranked on. Both lists are filtered
  /// against the server's own catalogues before anything is offered, so a breakdown the
  /// mirror cannot supply or a figure this reader may not see never reaches the picker.
  static const _groupings = [
    'customer',
    'product',
    'brand',
    'category',
    'salesperson',
    'sales_team',
    'country',
    'customer_state',
    'city',
    'customer_kind',
    'company',
    'warehouse',
    'currency',
  ];

  static const _rankable = [
    'revenue',
    'qty_delivered',
    'order_count',
    'customer_count',
    'average_order_value',
    'gross_profit',
    'margin_percent',
    'average_selling_price',
    'discount_amount',
    'returned_value',
    'return_rate',
  ];
}

class FinanceScreen extends _AnalyticsScreen {
  const FinanceScreen({super.key, required super.auth, required super.filters});

  @override
  State<FinanceScreen> createState() => _FinanceState();
}

class _FinanceState extends _AnalyticsState<FinanceScreen> {
  @override
  String get titleKey => 'finance.title';

  @override
  Future<Map<String, dynamic>> fetch() => widget.auth.analytics.finance(widget.filters.query);

  @override
  List<Widget> blocks(BuildContext context, Map<String, dynamic> data, AnalyticsMeta meta) {
    final strings = Strings.of(context);
    final working = (data['working_capital'] as Map?)?.cast<String, dynamic>() ?? const {};
    final ageing = (working['receivables_ageing'] as Map?)?.cast<String, dynamic>() ?? const {};
    // Nearly every company has no expense of a kind not known, and is shown no figure for it.
    final unknown =
        (num.tryParse(
              '${mapOf(mapOf(data['profitability'])['unclassified_expenses'])['value'] ?? ''}',
            ) ??
            0) !=
        0;

    return [
      for (final (key, titleKey) in const [
        ('revenue', 'finance.revenue'),
        ('profitability', 'finance.profitability'),
        ('cash', 'finance.cash'),
      ])
        if (data[key] is Map) ...[
          SectionCard(
            title: strings(titleKey),
            child: MetricGrid(
              children: [
                for (final entry in (data[key] as Map).cast<String, dynamic>().entries)
                  if (entry.key != 'unclassified_expenses' || unknown)
                    MetricTile(
                      label: strings('kpi.${entry.key}'),
                      metricKey: entry.key,
                      metric: Metric.from(entry.value),
                      dense: true,
                    ),
              ],
            ),
          ),
          if (key == 'profitability' && unknown && widget.auth.opensPage('account-kinds'))
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: TextButton(
                onPressed: () => openPage<void>(
                  context,
                  AccountKindsScreen(auth: widget.auth, filters: widget.filters),
                ),
                child: Text(strings('accountKinds.give')),
              ),
            ),
          const SizedBox(height: 14),
        ],
      if (working.isNotEmpty)
        SectionCard(
          title: strings('finance.workingCapital'),
          child: MetricGrid(
            children: [
              for (final entry in working.entries)
                if (entry.key != 'receivables_ageing')
                  MetricTile(
                    label: strings('kpi.${entry.key}'),
                    metricKey: entry.key,
                    metric: Metric.from(entry.value),
                    dense: true,
                  ),
            ],
          ),
        ),
      if (ageing.isNotEmpty) ...[
        const SizedBox(height: 14),
        SectionCard(
          title: strings('finance.ageing'),
          subtitle: meta.reportingCurrency,
          // The buckets are rows rather than tiles, so the card carries the entry — the same
          // place the web puts it.
          metrics: const ['receivables_ageing'],
          child: Column(
            children: [
              for (final entry in ageing.entries)
                _AgeingRow(bucket: entry.key, metric: Metric.from(entry.value)),
            ],
          ),
        ),
      ],
      // Settlement history answers "who makes me wait", which the ageing buckets above
      // cannot: a customer can owe nothing today and still have taken sixty days over
      // every invoice they ever paid. It is not scoped to the period, so it loads itself
      // once rather than on every filter change.
      const SizedBox(height: 14),
      widget.auth.user?.closedPart('finance', 'latePayers') == null
          ? _SlowPayers(auth: widget.auth, filters: widget.filters)
          : ClosedSection(auth: widget.auth, page: 'finance', part: 'latePayers'),
      // The way in for whoever works with tax and has nothing to do in the compliance center.
      if (widget.auth.opens(LegalModule.tax)) ...[
        const SizedBox(height: 6),
        LinkText(
          strings('admin.tax.title'),
          onTap: () => openPage<void>(context, LegalModule.tax.screen(widget.auth, widget.filters)),
        ),
      ],
    ];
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
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    final company = filters.query['company_id'];

    // A part of a page that scrolls, asked for anew where another company was chosen.
    return AsyncSection<SlowPayers>(
      key: ValueKey(company),
      title: strings('payment.slowest'),
      load: () => auth.records.paymentBehaviour({'company_id': ?company}),
      builder: (context, payers) {
        if (!payers.isAvailable) {
          return SectionCard(
            title: strings('payment.slowest'),
            child: Text(
              strings('payment.notPermitted'),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
          );
        }

        final note = [
          if (payers.excludedTooFew > 0)
            strings.plural('payment.excludedTooFew', payers.excludedTooFew, {
              'count': formats.count(payers.excludedTooFew),
            }),
          payers.caveatText(strings.isArabic),
        ].join(' ');

        return SectionCard(
          title: strings('payment.slowest'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (payers.rows.isEmpty)
                Text(
                  strings('payment.rankEmpty'),
                  style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                )
              else
                for (final payer in payers.rows)
                  _SlowPayerRow(payer: payer, auth: auth, filters: filters),
              const SizedBox(height: 8),
              Text(
                note,
                style: theme.textTheme.bodySmall?.copyWith(
                  color: colors.subtle,
                  fontSize: TypeStep.zero,
                ),
              ),
            ],
          ),
        );
      },
    );
  }
}

class _SlowPayerRow extends StatelessWidget {
  const _SlowPayerRow({required this.payer, required this.auth, required this.filters});

  final SlowPayer payer;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final name = payer.name ?? '—';

    final average = delayText(context, strings, formats, num.tryParse(payer.averageDays));

    // One line of meta rather than a second delay phrase per fact: the headline above
    // already says "late", so the worst case only needs its day count. A worst case that
    // is still early keeps the full wording, because there the direction is the news.
    final worst = payer.worstDays < 0
        ? delayText(context, strings, formats, payer.worstDays).text
        : strings.plural('payment.days', payer.worstDays, {
            'count': formats.count(payer.worstDays),
          });

    return InkWell(
      onTap: auth.opensPage('customer')
          ? () => openPage(
              context,
              CustomerDetailScreen(auth: auth, filters: filters, id: payer.id, title: name),
            )
          : null,
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 7),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.baseline,
              textBaseline: TextBaseline.alphabetic,
              children: [
                Expanded(child: Text(isolated(name), style: theme.textTheme.titleSmall)),
                const SizedBox(width: 10),
                Text(
                  '${average.arrow} ${average.text}'.trim(),
                  style: theme.textTheme.bodyMedium?.copyWith(
                    fontWeight: FontWeight.w500,
                    // Every row in a list of the slowest payers is late, so colouring them
                    // all red says nothing and makes the card hard to read. The colour is
                    // kept for the row that is not late, which is the one worth noticing.
                    color: average.tone == PremierColors.of(context).negative ? null : average.tone,
                    fontFeatures: const [FontFeature.tabularFigures()],
                  ),
                ),
              ],
            ),
            const SizedBox(height: 2),
            Text(
              strings('payment.rowSummary', {
                'invoices': formats.count(payer.invoices),
                'onTime': formats.count(payer.onTime),
                'worst': worst,
              }),
              style: theme.textTheme.bodySmall?.copyWith(
                color: colors.muted,
                fontSize: TypeStep.zero,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _AgeingRow extends StatelessWidget {
  const _AgeingRow({required this.bucket, required this.metric});

  final String bucket;
  final Metric metric;

  static const _labels = {
    'current': 'Current',
    'overdue_1_30': '1–30',
    'overdue_31_60': '31–60',
    'overdue_61_90': '61–90',
    'overdue_90_plus': '90+',
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final records = metric.meta['records'];
    final overdue = bucket != 'current';

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Row(
        children: [
          SizedBox(
            width: 72,
            child: StatusChip(
              _labels[bucket] ?? bucket,
              tone: overdue
                  ? (bucket == 'overdue_90_plus'
                        ? PremierColors.of(context).negative
                        : PremierColors.of(context).warning)
                  : PremierColors.of(context).positive,
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (metric.isAvailable)
                  MoneyText(
                    metric.decimal,
                    decimals: metric.decimals,
                    style: Theme.of(context).textTheme.bodyLarge
                        ?.copyWith(fontWeight: FontWeight.w500, fontSize: TypeStep.two),
                  )
                else
                  Text(
                    strings('metric.unavailable'),
                    style: Theme.of(context).textTheme.bodySmall
                        ?.copyWith(color: PremierColors.of(context).subtle),
                  ),
                if (records != null)
                  Text(
                    '$records ${strings('finance.invoices')}',
                    style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: TypeStep.zero),
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class InventoryScreen extends _AnalyticsScreen {
  const InventoryScreen({super.key, required super.auth, required super.filters});

  @override
  State<InventoryScreen> createState() => _InventoryState();
}

class _InventoryState extends _AnalyticsState<InventoryScreen> {
  @override
  String get titleKey => 'inventory.title';

  @override
  Future<Map<String, dynamic>> fetch() => widget.auth.analytics.inventory(widget.filters.query);

  @override
  List<Widget> blocks(BuildContext context, Map<String, dynamic> data, AnalyticsMeta meta) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final position = (data['position'] as Map?)?.cast<String, dynamic>() ?? const {};
    final attention = (data['attention'] as Map?)?.cast<String, dynamic>() ?? const {};

    final lowStock = (attention['low_stock'] as List?) ?? const [];
    final lots = (attention['expiring_lots'] as List?) ?? const [];
    final unset = (attention['thresholds_not_set'] as Map?)?.cast<String, dynamic>();

    return [
      MetricGrid(
        children: [
          for (final entry in position.entries)
            MetricTile(
              label: strings('kpi.${entry.key}'),
              metricKey: entry.key,
              metric: Metric.from(entry.value),
              dense: true,
            ),
        ],
      ),

      /*
       * What the first tile actually counts — the owner's second complaint, on the screen that
       * produced it: *"الكمية المتوفرة شو هي؟"*
       *
       * Three things answer it. The label itself is corrected (it read «الكمية المتوفرة» for a
       * figure that is stock ON HAND, before reservations, while «متوفر» reads as
       * available-to-use — a different figure the same module publishes). This card says in
       * one line what the figure covers. And the marker in its heading opens the registry's own
       * definitions of all three quantities, so a reader who is not sure which of the three
       * they are looking at can read all three in one place.
       *
       * The scope is nested rather than replacing the screen's own, and loads the OTHER half of
       * the dictionary: `stock_quantity`, `reserved_quantity` and `available_quantity` are
       * registry ids and `GET /kpis/definitions` — which the scope above installs for the tiles
       * — carries none of the three. Nesting it here leaves the tiles reading the dashboard's
       * definitions, which is where their own keys live. The two halves are never merged; see
       * `models/metric_registry.dart`.
       */
      const SizedBox(height: 14),
      MetricDictionaryScope(
        load: () => widget.auth.intelligence.metricCatalogue(widget.filters.analyticsQuery),
        reader: '${widget.auth.user?.id}',
        child: SectionCard(
          title: strings('stock.whatTheseMean'),
          metrics: const ['stock_quantity', 'reserved_quantity', 'available_quantity'],
          child: Text(
            strings('inventory.onHandNote'),
            style: Theme.of(context).textTheme.bodyMedium?.copyWith(height: 1.6),
          ),
        ),
      ),

      // Products with no threshold are stated plainly rather than folded into "healthy".
      // Treating an unmonitored product as healthy is the quiet version of a stockout.
      if (unset != null && (unset['count'] as int? ?? 0) > 0) ...[
        const SizedBox(height: 14),
        SectionCard(
          title: strings('inventory.noThreshold'),
          trailing: StatusChip('${unset['count']}', tone: PremierColors.of(context).warning),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                strings('inventory.noThresholdBody', {'n': unset['count']}),
                style: Theme.of(context).textTheme.bodyMedium,
              ),
              if (unset['covered'] != null) ...[
                const SizedBox(height: 8),
                Text(
                  strings('inventory.coverage', {
                    'covered': unset['covered'],
                    'total': (unset['covered'] as int) + (unset['count'] as int),
                  }),
                  style: Theme.of(context).textTheme.bodySmall
                      ?.copyWith(color: PremierColors.of(context).subtle),
                ),
              ],
            ],
          ),
        ),
      ],

      if (lowStock.isNotEmpty) ...[
        const SizedBox(height: 14),
        SectionCard(
          title: strings('inventory.lowStock'),
          trailing: StatusChip('${lowStock.length}', tone: PremierColors.of(context).negative),
          child: Column(
            children: [
              for (final row in lowStock.whereType<Map>().take(12))
                _AttentionRow(
                  title: '${row['name']}',
                  subtitle: '${row['sku'] ?? ''}',
                  // Which company is short of it. These rows are keyed by product AND company
                  // and printed only the product, so two companies short of the same item read
                  // as the same line twice — and a reader cannot tell which business has to
                  // order. The chip is drawn only where more than one company is in view; with
                  // one, it would repeat the page heading on every row.
                  companyId: (row['company_id'] as num?)?.toInt(),
                  filters: widget.filters,
                  value:
                      '${formats.count(double.tryParse('${row['quantity']}'))}'
                      ' / ${formats.count(double.tryParse('${row['threshold']}'))}',
                  tone: (double.tryParse('${row['quantity']}') ?? 0) <= 0
                      ? PremierColors.of(context).negative
                      : PremierColors.of(context).warning,
                ),
            ],
          ),
        ),
      ],

      if (lots.isNotEmpty) ...[
        const SizedBox(height: 14),
        SectionCard(
          title: strings('inventory.expiring'),
          trailing: StatusChip('${lots.length}', tone: PremierColors.of(context).warning),
          child: Column(
            children: [
              for (final row in lots.whereType<Map>().take(12))
                _AttentionRow(
                  title: '${row['product']}',
                  subtitle: formats.facts(['${row['lot']}', formats.date('${row['expiry_date']}')]),
                  value: '${row['days_remaining']}',
                  tone: (row['days_remaining'] as int? ?? 0) < 0
                      ? PremierColors.of(context).negative
                      : PremierColors.of(context).warning,
                ),
            ],
          ),
        ),
      ],
    ];
  }
}

class _AttentionRow extends StatelessWidget {
  const _AttentionRow({
    required this.title,
    required this.subtitle,
    required this.value,
    required this.tone,
    this.companyId,
    this.filters,
  });

  final String title;
  final String subtitle;
  final String value;
  final Color tone;

  /// Whose row this is, where the list names a company. Null for the rows that do not — a
  /// batch's expiry belongs to the batch and the endpoint names no company on it — and the
  /// label is then simply absent rather than guessed from the scope.
  final int? companyId;

  /// The reader's grant and selection, which is what decides whether the label is drawn at
  /// all. `companyRowChip` asks that question once for every list in this app.
  final FiltersController? filters;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 7),
    child: Row(
      children: [
        Container(width: 3, height: 30, color: tone),
        const SizedBox(width: 10),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                title,
                // A product's name is the business's own text; it is laid out the way it
                // was typed, so an English name in an Arabic list is not trimmed from the
                // wrong end.
                textDirection: directionOf(title),
                style: Theme.of(context).textTheme.bodyLarge?.copyWith(fontSize: TypeStep.one),
                // Three lines, not one. A product name is how the reader knows which
                // product is short, and on a 390-point handset one line held about 200
                // points while these names need 380 to 490 — so every one of the twelve in
                // the low-stock card lost its tail, silently, because `ellipsis` throws
                // nothing and the only test looking at this screen asserted
                // `takeException() == null`, which is true of a clipped label.
                //
                // Three fits every name in the captured fixture at the ordinary text size.
                // At one and a half times the longest two still ellipsise; fixing those
                // needs a middle ellipsis — "Crescent Colla…30 Sachets" — so that the
                // distinguishing tail survives, which Flutter has no built-in for.
                maxLines: 3,
                overflow: TextOverflow.ellipsis,
              ),
              if (filters case final controller? when companyId != null)
                Padding(
                  padding: const EdgeInsets.only(top: 2, bottom: 1),
                  child: Row(children: companyRowChip(controller, companyId)),
                ),
              Text(
                subtitle,
                textDirection: directionOf(subtitle),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: TypeStep.zero),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
              ),
            ],
          ),
        ),
        const SizedBox(width: 10),
        Directionality(
          textDirection: TextDirection.ltr,
          child: Text(
            value,
            style: TextStyle(
              color: tone,
              fontSize: TypeStep.one,
              fontWeight: FontWeight.w500,
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
          ),
        ),
      ],
    ),
  );
}
