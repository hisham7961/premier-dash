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
import '../../models/papers.dart' show amidLine;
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
import 'list_screens.dart';
import 'logistics_screens.dart';
import 'record_news.dart';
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

  /// What the page waits in, where it is another than the usual.
  Widget? get shape => null;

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
          skeleton: shape,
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
    final formats = Formats(strings.locale.languageCode);
    // The figure the days below add up to leads. What stands in it is not written a second time.
    final leads = comparison.containsKey('confirmed_orders')
        ? 'confirmed_orders'
        : comparison.keys.firstOrNull;
    final series = leads == null ? null : MetricSeries.from(comparison[leads]);
    final rest = {
      for (final MapEntry(:key, :value) in comparison.entries)
        if (key != leads) key: (MetricSeries.from(value).current, MetricSeries.from(value)),
      for (final MapEntry(:key, :value) in totals.entries)
        if (!comparison.containsKey(key)) key: (Metric.from(value), null as MetricSeries?),
    };
    final quotations = rest['open_quotations']?.$1;
    final isOpen = quotations != null && quotations.isAvailable && _countOf(quotations) != 0;
    final written = [
      for (final MapEntry(:key, :value) in rest.entries)
        if (!_drawn.contains(key) && !(key == 'open_quotations' && isOpen))
          (key, value.$1, value.$2),
    ];

    Widget lead(Cuts? grip) => LeadTile(
      name: strings('kpi.$leads'),
      about: formats.facts([
        formats.range(meta.start, meta.end),
        if (meta.taxBasis case final String basis) amidLine(strings.or('kpi.$basis', basis)),
      ]),
      hint: MetricHint(metricKey: leads!, size: 18),
      metric: series!.current,
      moved: Moved(series),
      matter: (hues) => hues.violet,
      runsUpToNow: true,
      grip: grip,
      high: isOpen ? 104 : 172,
      says: strings('dashboard.trend'),
      // Days on which nothing was sold are no drawing.
      plots: series.current.decimal?.isZero ?? false
          ? const []
          : plotsOf(
              strings,
              trend['points'] as List? ?? const [],
              grain: trend['granularity']?.toString(),
            ),
    );
    Widget waiting(Cuts? grip) => _Quotations(
      worth: quotations!,
      grip: grip,
      onAll: widget.auth.opensPage('orders')
          ? () => openPage<void>(
              context,
              OrdersScreen(auth: widget.auth, filters: widget.filters, lens: OrderLens.quotations),
            )
          : null,
    );

    return PageBody(
      cautions: FreshnessBanners.cautionsOf(strings, meta.freshness),
      pieces: [
        if (state == LoadState.offline)
          StateBlock(state: LoadState.offline, onRetry: () async => reload()),
        Sides([
          if (leads != null && isOpen)
            Gripping.isFor(context)
                ? Gripping(above: lead, below: waiting)
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.two,
                    children: [lead(null), waiting(null)],
                  )
          else if (leads != null)
            lead(null)
          else if (isOpen)
            waiting(null),
          if (rest['order_count'] != null || rest['average_order_value'] != null)
            Aside(
              _Orders(
                count: rest['order_count']?.$1,
                average: rest['average_order_value']?.$1,
                moved: [?rest['order_count']?.$2, ?rest['average_order_value']?.$2],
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
          if (written.isNotEmpty || rest['tax'] != null)
            Aside(
              RowPanel(
                foot: Basis([
                  for (final (key, metric, _) in written) (strings('kpi.$key'), metric),
                ]),
                children: [
                  if (rest['tax']?.$1 case final Metric tax)
                    FoldRow(
                      name: strings('kpi.tax'),
                      figure: Figure(tax),
                      within: (context) => Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          if (whyUnknown(strings, tax) case final why?)
                            ProseText(
                              why,
                              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                            ),
                          for (final key in const ['excluding_tax', 'including_tax'])
                            if (rest[key]?.$1 case final Metric part)
                              EntryRow(
                                name: strings('kpi.$key'),
                                mark: MetricHint(metricKey: key),
                                onTap: explains(context, key),
                                figure: Figure(part),
                              ),
                        ],
                      ),
                    ),
                  for (final (key, metric, moved) in written)
                    if (metric.isAvailable)
                      EntryRow(
                        name: strings('kpi.$key'),
                        mark: MetricHint(metricKey: key),
                        onTap: explains(context, key),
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
                      )
                    else
                      // What cannot be said takes one line, and why it cannot lies under it.
                      FoldRow(
                        name: strings('kpi.$key'),
                        figure: Figure(metric),
                        within: (context) => Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          spacing: Space.two,
                          children: [
                            Expanded(
                              child: Text(
                                metric.refusalText(
                                      strings.isArabic,
                                      strings.or,
                                      strings('metric.unavailable'),
                                    ) ??
                                    '',
                                style: context.type.bodySmall?.copyWith(
                                  color: context.shades.text2,
                                ),
                              ),
                            ),
                            MetricHint(metricKey: key),
                          ],
                        ),
                      ),
                ],
              ),
            ),
        ]),
      ],
    );
  }

  /// Those that have a place of their own on the page.
  static const _drawn = {
    'order_count',
    'average_order_value',
    'excluding_tax',
    'including_tax',
    'tax',
  };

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

/// How many records an amount is made of, where the server says it.
int? _countOf(Metric metric) => (metric.meta['records'] as num?)?.toInt();

/// What was offered in these days and nobody has confirmed: what it is worth, one dot for each, and the way to them.
class _Quotations extends StatelessWidget {
  const _Quotations({required this.worth, required this.onAll, this.grip});

  final Metric worth;

  /// Null for whoever may not read the orders: it is told then, and asks nothing.
  final VoidCallback? onAll;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final count = _countOf(worth);

    return Tile(
      rank: onAll == null ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                strings('kpi.open_quotations'),
                beside: const MetricHint(metricKey: 'open_quotations', size: 18),
              ),
            ),
            Figure(worth, size: FigureSize.high),
            Text(
              strings('orders.openQuotes'),
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
            if (onAll != null || count != null)
              Row(
                spacing: Space.three,
                children: [
                  // The figure holds those that were sent as well; the list it opens asks for the drafts alone.
                  if (onAll != null)
                    Act(strings('orders.showDrafts'), kind: ActKind.main, onPressed: onAll),
                  if (count != null)
                    Expanded(
                      child: CountDots([
                        (strings('orders.lens.quotations'), count, (hues) => hues.lime),
                      ], says: strings('kpi.open_quotations')),
                    ),
                ],
              ),
          ],
        ),
      ),
    );
  }
}

/// The orders these days are made of, one dot for each, and what one of them was worth.
class _Orders extends StatelessWidget {
  const _Orders({required this.count, required this.average, required this.moved});

  final Metric? count;
  final Metric? average;
  final List<MetricSeries> moved;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final many = count?.count ?? 0;

    return Tile(
      block: (hues) => hues.violet,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Wrap(
              alignment: WrapAlignment.spaceBetween,
              spacing: Space.four,
              runSpacing: Space.three,
              children: [
                for (final (key, metric) in [
                  ('order_count', count),
                  ('average_order_value', average),
                ])
                  if (metric != null)
                    Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisSize: MainAxisSize.min,
                          spacing: Space.one,
                          children: [
                            Text(strings('kpi.$key'), style: context.type.titleSmall),
                            MetricHint(metricKey: key),
                          ],
                        ),
                        Figure(
                          metric,
                          kind: key == 'order_count' ? MetricKind.count : MetricKind.money,
                          size: FigureSize.high,
                        ),
                        if (whyUnknown(strings, metric) case final why?)
                          ProseText(why, style: context.type.bodySmall),
                      ],
                    ),
              ],
            ),
            for (final one in moved)
              if (one.movement != null) Moved(one),
            if (many > 0 && many <= CountDots.most)
              CountDots([
                (strings('kpi.order_count'), many, (hues) => hues.violet),
              ], says: strings('kpi.order_count')),
          ],
        ),
      ),
    );
  }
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

  /// The layers of the categories come in the first piece.
  @override
  Widget? get shape => const PageShape(hasDrawing: true);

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

    // Past its day is to be dealt with now, and what still has days is only to be watched.
    int daysOf(Map<dynamic, dynamic> row) => row['days_remaining'] as int? ?? 0;
    final past = [
      for (final row in lots)
        if (daysOf(row) < 0) row,
    ];
    final soon = [
      for (final row in lots)
        if (daysOf(row) >= 0) row,
    ];

    // What the stock is worth leads, with how many products it is. The figures that only say how it was counted lie
    // folded with what they mean.
    final leads = position.containsKey('stock_value') ? 'stock_value' : position.keys.firstOrNull;
    final products = leads == 'products_in_stock'
        ? null
        : Metric.from(position['products_in_stock']).count;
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
          if (products != null) strings.plural('products.counted', products),
          strings('freshness.asOf', {
            'age': FreshnessBanners.ageLabel(strings, meta.freshness.ageSeconds),
          }),
        ], style: context.type.bodySmall?.copyWith(color: context.shades.text3)),
      ),
    );

    /// The batches past their day: the one that has lain longest by name, with the way to all of them.
    Widget expired(Cuts? grip) => Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Row(
                children: [
                  Expanded(child: Headline(strings('stock.expiredOnly'))),
                  Text(formats.count(past.length), style: FigureSize.high.style(context)),
                ],
              ),
            ),
            EntryRow(
              name: '${past.first['product']}',
              about: formats.facts([
                '${past.first['lot']}',
                formats.dayInList('${past.first['expiry_date']}'),
              ]),
              figureText: until(daysOf(past.first)),
              under: switch (double.tryParse('${past.first['quantity']}')) {
                null => null,
                final held => strings('stock.inThisBatch', {'n': formats.count(held)}),
              },
            ),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(
                strings('orders.showThem'),
                kind: ActKind.main,
                onPressed: () => openPage(
                  context,
                  StockScreen.expired(auth: widget.auth, filters: widget.filters),
                ),
              ),
            ),
          ],
        ),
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
                Text(formats.count(soon.length), style: FigureSize.high.style(context)),
              ],
            ),
          ),
          DaysAround(
            [
              for (final row in soon.take(12))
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
            Gripping(above: lead, below: past.isEmpty ? expiring : expired)
          else ...[
            if (leads != null) lead(null),
            if (past.isNotEmpty) expired(null) else if (soon.isNotEmpty) expiring(null),
          ],
          if (past.isNotEmpty && soon.isNotEmpty) expiring(null),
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
          // A product without a least quantity is said to be so, and is never counted among the healthy: taking what
          // nobody watches for healthy is how a stock runs out unseen.
          if (unwatched > 0)
            Aside(
              Tile(
                // To be watched, and not in order: nobody knows how these stand.
                block: (hues) => hues.amber,
                title: strings('inventory.noThreshold'),
                beside: Builder(
                  builder: (context) =>
                      Text(formats.count(unwatched), style: FigureSize.high.style(context)),
                ),
                child: Builder(
                  builder: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.three,
                    children: [
                      // With none watched there is nothing to tell apart, and the figure says it alone.
                      if (watched != null && watched > 0) ...[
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
                      ],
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
            Tile(
              padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.one),
              child: FoldRow(
                name: strings('stock.whatTheseMean'),
                about: rest.isEmpty
                    ? null
                    : formats.facts([for (final (key, _) in rest) strings('kpi.$key')]),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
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
                    if (rest.isNotEmpty)
                      Basis([for (final (key, metric) in rest) (strings('kpi.$key'), metric)]),
                    // The mark that tells the three quantities apart stands beside the sentence it goes with.
                    Row(
                      children: [
                        Expanded(child: Text(strings('inventory.onHandNote'), style: quiet)),
                        MetricDictionaryScope(
                          load: () => widget.auth.intelligence.metricCatalogue(
                            widget.filters.analyticsQuery,
                          ),
                          reader: '${widget.auth.user?.id}',
                          child: const MetricHintGroup(
                            metrics: ['stock_quantity', 'reserved_quantity', 'available_quantity'],
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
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
      failed: (context, missed) => missed,
      builder: (context, found) {
        if (found == null) return const Shape(height: 174);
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
          high: 168,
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
