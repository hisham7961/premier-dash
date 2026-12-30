/// Sales, finance and inventory.
///
/// Each reads one endpoint and lays its blocks out in the order a reader asks the questions:
/// how much, compared with what, split by whom.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/analysis.dart';
import '../../models/freshness.dart';
import '../../models/metric.dart';
import '../../state/app_state.dart';
import '../../models/json.dart';
import '../kit/kit.dart';
import '../widgets/calendar.dart';
import '../widgets/company_chip.dart';
import '../widgets/metric_hint.dart';
import '../widgets/metrics.dart';
import '../widgets/primitives.dart';
import '../widgets/ranking.dart';
import '../widgets/states.dart';
import '../widgets/own_page.dart';
import 'assistant_screen.dart';
import 'filter_sheet.dart';
import 'finance_page.dart';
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

  /// Under one another, for a page that has not been given an arrangement of its own in [page].
  List<Widget> blocks(BuildContext context, Map<String, dynamic> data, AnalyticsMeta meta) =>
      const [];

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

  Widget page(
    BuildContext context,
    Map<String, dynamic> data,
    AnalyticsMeta meta,
    LoadState state,
  ) => ListView(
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
            return page(context, data, meta, state);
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
  Widget page(
    BuildContext context,
    Map<String, dynamic> data,
    AnalyticsMeta meta,
    LoadState state,
  ) {
    final strings = Strings.of(context);
    final totals = mapOf(data['totals']);
    final comparison = mapOf(data['comparison']);
    final trend = mapOf(data['trend']);
    // The figure the days below add up to leads. What stands in it is not written a second time.
    final leads = comparison.containsKey('confirmed_orders')
        ? 'confirmed_orders'
        : comparison.keys.firstOrNull;
    final series = leads == null ? null : MetricSeries.from(comparison[leads]);
    final rest = [
      for (final MapEntry(:key, :value) in comparison.entries)
        if (key != leads) (key, MetricSeries.from(value).current, MetricSeries.from(value)),
      for (final MapEntry(:key, :value) in totals.entries)
        if (!comparison.containsKey(key)) (key, Metric.from(value), null as MetricSeries?),
    ];
    final counted = [
      for (final one in rest)
        if (const ['order_count', 'average_order_value'].contains(one.$1)) one,
    ];
    final written = [
      for (final one in rest)
        if (!counted.contains(one)) one,
    ];

    return PageBody(
      cautions: FreshnessBanners.cautionsOf(strings, meta.freshness),
      pieces: [
        if (state == LoadState.offline)
          StateBlock(state: LoadState.offline, onRetry: () async => reload()),
        Sides([
          if (leads != null)
            LeadTile(
              name: strings('kpi.$leads'),
              about: Formats(strings.locale.languageCode).range(meta.start, meta.end),
              hint: MetricHint(metricKey: leads, size: 18),
              metric: series!.current,
              moved: Moved(series),
              matter: (hues) => hues.violet,
              runsUpToNow: true,
              high: 172,
              says: strings('dashboard.trend'),
              plots: plotsOf(
                strings,
                trend['points'] as List? ?? const [],
                grain: trend['granularity']?.toString(),
              ),
            ),
          if (counted.isNotEmpty)
            Aside(
              Bento([
                for (final (at, (key, metric, moved)) in counted.indexed)
                  Span(
                    counted.length == 1 ? Wide.whole : Wide.pair,
                    child: Block(
                      name: strings('kpi.$key'),
                      series:
                          moved ??
                          MetricSeries(
                            current: metric,
                            previous: Metric.missing,
                            change: Metric.missing,
                            percent: Metric.missing,
                          ),
                      kind: key == 'order_count' ? MetricKind.count : MetricKind.money,
                      hint: MetricHint(metricKey: key),
                      block: at == 0 ? (hues) => hues.violet : (hues) => hues.orchid,
                    ),
                  ),
              ]),
            ),
          if (written.isNotEmpty)
            Aside(
              RowPanel(
                foot: Basis([
                  for (final (key, metric, _) in written) (strings('kpi.$key'), metric),
                ]),
                children: [
                  for (final (key, metric, moved) in written)
                    EntryRow(
                      // Each figure by its own name, and by what it counts.
                      name: strings('kpi.$key'),
                      mark: MetricHint(metricKey: key),
                      onTap: explains(context, key),
                      about: metric.refusalText(
                        strings.isArabic,
                        strings.or,
                        strings('metric.unavailable'),
                      ),
                      figure: Column(
                        crossAxisAlignment: CrossAxisAlignment.end,
                        children: [
                          Figure(
                            metric,
                            kind: metric.count != null ? MetricKind.count : MetricKind.money,
                          ),
                          if (moved?.movement != null) Moved(moved!, isPreviousShown: false),
                        ],
                      ),
                    ),
                ],
              ),
            ),
          /*
           * One ranking in place of five fixed lists: by any of the headline figures over any business dimension, from
           * the same door the web asks, so that the two clients rank identically.
           */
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
            Aside(TradingCalendar(auth: widget.auth, filters: widget.filters)),
          ],
        ]),
      ],
    );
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
  Widget page(
    BuildContext context,
    Map<String, dynamic> data,
    AnalyticsMeta meta,
    LoadState state,
  ) => FinancePage(
    data: data,
    meta: meta,
    auth: widget.auth,
    filters: widget.filters,
    onRetry: state == LoadState.offline ? reload : null,
  );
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
  Widget page(
    BuildContext context,
    Map<String, dynamic> data,
    AnalyticsMeta meta,
    LoadState state,
  ) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final position = mapOf(data['position']);
    final attention = mapOf(data['attention']);
    final lowStock = ((attention['low_stock'] as List?) ?? const []).whereType<Map>().toList();
    final lots = ((attention['expiring_lots'] as List?) ?? const []).whereType<Map>().toList();
    final unset = mapOf(attention['thresholds_not_set']);
    final unwatched = unset['count'] as int? ?? 0;
    final watched = unset['covered'] as int?;
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    String until(int days) => days < 0
        ? strings.plural('stock.expiredDaysAgo', -days)
        : days == 0
        ? strings('stock.expiresToday')
        : strings.plural('stock.daysLeft', days);

    // What the stock is worth leads; what is counted and not worth anything stands under it.
    final leads = position.containsKey('stock_value') ? 'stock_value' : position.keys.firstOrNull;
    final rest = [
      for (final MapEntry(:key, :value) in position.entries)
        if (key != leads) (key, Metric.from(value)),
    ];

    Widget lead(Cuts? grip) => LeadTile(
      name: strings('kpi.$leads'),
      hint: MetricHint(metricKey: leads!, size: 18),
      metric: Metric.from(position[leads]),
      grip: grip,
      matter: (hues) => hues.amber,
      drawing: leads == 'stock_value' ? _layers(context, data) : null,
      // The stock is as it stands now and of no period: its day is that of the last reading.
      foot: Builder(
        builder: (context) => FactsLine([
          strings('freshness.asOf', {
            'age': FreshnessBanners.ageLabel(strings, meta.freshness.ageSeconds),
          }),
        ], style: context.type.bodySmall?.copyWith(color: context.shades.text3)),
      ),
    );

    /// What runs out: each by the days it has, then by its name.
    Widget expiring(Cuts? grip) => Tile(
      grip: grip,
      matter: (hues) => hues.amber,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(
            grip,
            child: Row(
              children: [
                Expanded(child: Headline(strings('inventory.expiring'))),
                Text(formats.count(lots.length), style: FigureSize.high.style(context)),
              ],
            ),
          ),
          DaysAround(
            [
              for (final row in lots.take(12))
                DayOf(
                  '${row['product']}',
                  row['days_remaining'] as int? ?? 0,
                  says: until(row['days_remaining'] as int? ?? 0),
                  about: formats.facts(['${row['lot']}', formats.date('${row['expiry_date']}')]),
                ),
            ],
            says: strings('inventory.expiring'),
            today: strings('range.today'),
          ),
        ],
      ),
    );

    return PageBody(
      cautions: FreshnessBanners.cautionsOf(strings, meta.freshness),
      pieces: [
        if (state == LoadState.offline)
          StateBlock(state: LoadState.offline, onRetry: () async => reload()),
        Sides([
          if (leads != null && lots.isNotEmpty && Gripping.isFor(context))
            Gripping(above: lead, below: expiring)
          else ...[
            if (leads != null) lead(null),
            if (lots.isNotEmpty) expiring(null),
          ],
          if (lowStock.isNotEmpty)
            Tile(
              block: (hues) => hues.coral,
              title: strings('inventory.lowStock'),
              beside: Builder(
                builder: (context) =>
                    Text(formats.count(lowStock.length), style: FigureSize.head.style(context)),
              ),
              child: Column(
                children: [
                  for (final (at, row) in lowStock.take(12).indexed) ...[
                    if (at > 0) const SizedBox(height: Space.one),
                    _LowRow(row, filters: widget.filters),
                  ],
                ],
              ),
            ),
          if (rest.isNotEmpty)
            Aside(
              RowPanel(
                foot: Basis([for (final (key, metric) in rest) (strings('kpi.$key'), metric)]),
                children: [
                  for (final (key, metric) in rest)
                    EntryRow(
                      name: strings('kpi.$key'),
                      mark: MetricHint(metricKey: key),
                      onTap: explains(context, key),
                      about: metric.refusalText(
                        strings.isArabic,
                        strings.or,
                        strings('metric.unavailable'),
                      ),
                      figure: Figure(
                        metric,
                        kind: metric.count != null ? MetricKind.count : MetricKind.money,
                      ),
                    ),
                ],
              ),
            ),
          // A product without a least quantity is said to be so, and is never counted among the healthy: taking what
          // nobody watches for healthy is how a stock runs out unseen.
          if (unwatched > 0)
            Aside(
              Tile(
                // To be watched, and not in order: nobody knows how these stand.
                block: (hues) => hues.amber,
                title: strings('inventory.noThreshold'),
                child: Builder(
                  builder: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.three,
                    children: [
                      Text(formats.count(unwatched), style: FigureSize.high.style(context)),
                      if (watched != null)
                        CountDots(
                          [
                            (strings('inventory.coverage'), watched, (hues) => hues.lime),
                            (strings('inventory.noThreshold'), unwatched, (hues) => hues.mute),
                          ],
                          says: strings('inventory.coverage', {
                            'covered': watched,
                            'total': watched + unwatched,
                          }),
                          unsure: const {1},
                        ),
                      if (watched != null)
                        Text(
                          strings('inventory.coverage', {
                            'covered': watched,
                            'total': watched + unwatched,
                          }),
                          style: context.type.titleSmall,
                        ),
                      Text(
                        strings('inventory.noThresholdBody', {'n': unwatched}),
                        style: context.type.bodySmall,
                      ),
                    ],
                  ),
                ),
              ),
            ),
          /*
           * What the count of what is there covers, and behind its mark the three quantities one could take for each
           * other. They are of the registry of the figures and not of the definitions of the page, so the dictionary
           * they are read from is another one and holds only here.
           */
          Aside(
            MetricDictionaryScope(
              load: () => widget.auth.intelligence.metricCatalogue(widget.filters.analyticsQuery),
              reader: '${widget.auth.user?.id}',
              child: SectionCard(
                title: strings('stock.whatTheseMean'),
                metrics: const ['stock_quantity', 'reserved_quantity', 'available_quantity'],
                child: Text(strings('inventory.onHandNote'), style: quiet),
              ),
            ),
          ),
        ]),
      ],
    );
  }

  /// What the worth of the stock lies in, by the category of the goods, as the engine has it from the same records.
  Widget _layers(BuildContext context, Map<String, dynamic> data) {
    final strings = Strings.of(context);

    return Later<AnalysisResult>(
      beside: data,
      load: () => widget.auth.intelligence.query({
        ...widget.filters.analyticsQuery,
        'metrics': ['inventory_value'],
        'dimensions': ['category'],
        'sort': 'inventory_value',
        'direction': 'desc',
        'limit': 7,
      }),
      refused: (context) => const SizedBox.shrink(),
      builder: (context, found) {
        if (found == null) return const Shape(height: 214);
        final unit = found.totals['inventory_value'];

        return Strata(
          [
            for (final row in found.rows)
              if (row.metrics['inventory_value'] case final Metric worth
                  when worth.isAvailable && !worth.decimal!.negative && !worth.decimal!.isZero)
                Stratum(
                  row.labelFor(strings.isArabic) ?? '—',
                  worth.decimal!,
                  isEstimate: worth.isEstimate,
                ),
          ],
          says: strings('inventory.byCategory'),
          measure: Measure(currency: unit?.currency, decimals: unit?.displayDecimals ?? 3),
          high: 208,
        );
      },
    );
  }
}

/// A product there is too little of: how much there is against the least there should be, and whose it is.
class _LowRow extends StatelessWidget {
  const _LowRow(this.row, {required this.filters});

  final Map<dynamic, dynamic> row;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final has = double.tryParse('${row['quantity']}');
    final least = double.tryParse('${row['threshold']}');

    return EntryRow(
      name: '${row['name']}',
      about: '${row['sku'] ?? ''}',
      state: switch ((has ?? 0) <= 0) {
        true => NewsMark(strings('stock.out'), news: News.critical),
        false => null,
      },
      figure: Directionality(
        textDirection: TextDirection.ltr,
        child: Text(
          '${formats.count(has)} / ${formats.count(least)}',
          style: EntryRow.figureStyle(context),
        ),
      ),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          // The rows are of a product AND a company. Whose it is stands where more than one is in view.
          Row(children: companyRowChip(filters, (row['company_id'] as num?)?.toInt())),
          if (has != null && least != null && least > 0)
            ProgressBar(percent: has / least * 100, height: 8),
        ],
      ),
    );
  }
}
