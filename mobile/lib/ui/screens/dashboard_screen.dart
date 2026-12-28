/// The screen the owner opens in the morning.
///
/// The figure of the day over its columns, then the one thing that needs the reader, then what the figure is made
/// of: the target, what was earned of what was invoiced, the orders, what stands on the books, the customers.
/// Every figure comes from one request, so nothing on the page can be from a different period than anything else.
/// What needs the reader is asked for beside it, over the same scope, by whoever may open that page.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/ask_about.dart';
import '../../models/freshness.dart';
import '../../models/insights.dart';
import '../../models/json.dart';
import '../../models/metric.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/company_chip.dart';
import '../widgets/figure_text.dart' show isolateFiguresInProse;
import '../widgets/metric_hint.dart';
import '../widgets/metrics.dart' show FreshnessBanners;
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'ask_sheet.dart';
import 'assistant_screen.dart';
import 'filter_sheet.dart';
import 'insights_screen.dart';
import 'list_screens.dart';
import 'search_screen.dart';

class DashboardScreen extends StatefulWidget {
  const DashboardScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  final _view = GlobalKey<AsyncViewState<Map<String, dynamic>>>();

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    super.dispose();
  }

  void _reload() => _view.currentState?.refresh();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(strings('dashboard.title')),
        actions: [
          SearchButton(auth: widget.auth, filters: widget.filters),
          FilterButton(filters: widget.filters),
          // §43: the assistant is reachable from every main tab, not only from a menu.
          AskButton(auth: widget.auth, filters: widget.filters),
        ],
      ),
      // §29's hints, at the figure rather than only in the index under More. One request
      // for the catalogue, shared by every tile below it; no marker where the reader's
      // permissions leave a figure out of it. See `metric_hint.dart`.
      body: MetricDictionaryScope(
        load: () => widget.auth.analytics.definitionCatalogue(),
        reader: '${widget.auth.user?.id}',
        child: AsyncView<Map<String, dynamic>>(
          key: _view,
          load: () => widget.auth.analytics.dashboard(widget.filters.query),
          skeleton: const _DashboardShape(),
          builder: (context, data, state) => _body(context, data, state),
        ),
      ),
    );
  }

  Widget _body(BuildContext context, Map<String, dynamic> data, LoadState state) {
    final strings = Strings.of(context);
    final meta = AnalyticsMeta.from(data['meta']);
    final headline = mapOf(data['headline']);
    final customers = mapOf(data['customers']);
    final target = data['target'] is Map ? mapOf(data['target']) : null;

    return PageBody(
      cautions: FreshnessBanners.cautionsOf(strings, meta.freshness),
      pieces: [
        if (state == LoadState.offline)
          StateBlock(state: LoadState.offline, onRetry: () async => _reload()),
        Sides([
          _Lead(data: data, meta: meta, auth: widget.auth, filters: widget.filters),
          if (widget.auth.opensPage('insights'))
            Aside(_Waiting(answer: data, auth: widget.auth, filters: widget.filters)),
          if (target != null) Aside(_Targets(target: target)),
          _Earned(headline: headline, margin: mapOf(data['margin'])),
          Bento([
            for (final (key, kind) in const [
              ('order_count', MetricKind.count),
              ('average_order_value', MetricKind.money),
            ])
              if (headline[key] != null)
                Span(
                  Wide.pair,
                  child: _Beside(
                    metricKey: key,
                    kind: kind,
                    series: MetricSeries.from(headline[key]),
                  ),
                ),
          ]),
          Aside(_Position(position: mapOf(data['position']))),
          if (customers.isNotEmpty || headline['active_customers'] != null)
            _Customers(customers: customers, active: headline['active_customers']),
        ]),
        _Footnote(meta: meta),
      ],
    );
  }
}

/// The one figure the owner came to see over the days that make it up, how old it is, and whose it is.
class _Lead extends StatelessWidget {
  const _Lead({required this.data, required this.meta, required this.auth, required this.filters});

  final Map<String, dynamic> data;
  final AnalyticsMeta meta;
  final AuthController auth;
  final FiltersController filters;

  /// The companies the server's answer covered, each in its own colour — or nothing.
  ///
  /// The scope control states what is *selected*; this reads `meta.companies`, which is what the
  /// answer actually covered, so a selection that was narrowed server-side — a company revoked, a
  /// stored choice no longer authorised — is reported as what happened rather than as what was
  /// requested. Gated on the same rule as every record row, so a reader whose world is one company
  /// is not told the same name on every screen.
  ///
  /// An answer that named no company at all draws nothing. That is not "all companies": it is
  /// the server declining to say, and the cautions above are where a reader is told that
  /// something is wrong with the figures.
  List<Widget> _covered() => [
    if (companyChipsVisible(filters.available, filters.companyIds))
      for (final id in meta.companies)
        CompanyChip(companyId: id, companies: filters.available, dense: true),
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final trend = mapOf(data['trend']);
    final series = MetricSeries.from(mapOf(data['headline'])['confirmed_orders']);

    return LeadTile(
      name: strings('kpi.confirmed_orders'),
      // Through Formats, and as one isolated run: two bare ISO dates around an arrow swap their ends in an
      // Arabic paragraph.
      about: Formats(strings.locale.languageCode).range(meta.start, meta.end),
      // The figure the owner reads first is the one whose derivation matters most: the catalogue's own
      // caution on this entry is that confirmed orders are not revenue and are never added to invoiced sales.
      hint: const MetricHint(metricKey: 'confirmed_orders', size: 18),
      metric: series.current,
      moved: Moved(series),
      plots: plotsOf(
        strings,
        trend['points'] as List? ?? const [],
        grain: trend['granularity']?.toString(),
      ),
      says: strings('dashboard.trend'),
      onOpen: auth.opensPage('orders')
          ? (tile) => growPage<void>(tile, OrdersScreen(auth: auth, filters: filters))
          : null,
      openSays: strings('orders.title'),
      foot: Builder(
        builder: (context) => Wrap(
          alignment: WrapAlignment.spaceBetween,
          crossAxisAlignment: WrapCrossAlignment.center,
          spacing: Space.three,
          runSpacing: Space.two,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              spacing: Space.one + 1,
              children: [
                FactsLine([
                  strings('freshness.asOf', {
                    'age': FreshnessBanners.ageLabel(strings, meta.freshness.ageSeconds),
                  }),
                  // Over several accounts it is the age of the oldest, and says so.
                  if (meta.freshness.accounts.length > 1)
                    strings.plural('freshness.oldestOf', meta.freshness.accounts.length),
                ], style: context.type.bodySmall?.copyWith(color: context.shades.text3)),
                if (_covered() case final covered when covered.isNotEmpty)
                  Wrap(spacing: Space.three, runSpacing: Space.one, children: covered),
              ],
            ),
            // The dashboard's own question, under the figure it is about.
            AskAboutButton(
              auth: auth,
              filters: filters,
              subject: AskSubject(kind: AskSubject.dashboard, label: strings('dashboard.title')),
            ),
          ],
        ),
      ),
    );
  }
}

/// What the checks found and nobody has answered yet: the first in full, to be put off or put away with the
/// finger, and the way to the rest.
class _Waiting extends StatelessWidget {
  const _Waiting({required this.answer, required this.auth, required this.filters});

  /// The figures it stands beside. Others ask it again.
  final Object answer;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => AsyncSection<InsightsAnswer>(
    beside: answer,
    shape: const _ShapeOfWaiting(),
    load: () => auth.intelligence.insights(filters.analyticsQuery),
    builder: (context, found) {
      if (found.noCompanies) return const SizedBox.shrink();
      final strings = Strings.of(context);
      final left = [
        for (final one in found.insights)
          if (one.decision == null) one,
      ];
      void all() => openPage<void>(context, InsightsScreen(auth: auth, filters: filters));

      return Matters(
        [for (final one in left) _matter(context, one, all)],
        title: strings('insights.title'),
        onAll: all,
        // Looked and found nothing, looked at a part and found nothing in it, and answered all of it are three
        // different sentences.
        emptySays: strings(
          found.insights.isNotEmpty
              ? 'dashboard.answered'
              : found.quiet && found.unavailable.isEmpty
              ? 'insights.quietTitle'
              : 'insights.quietPartialTitle',
        ),
        emptyBody: found.insights.isNotEmpty
            ? strings('dashboard.answeredBody')
            : strings.plural('insights.quietBody', found.completed),
      );
    },
  );

  Matter _matter(BuildContext context, Insight one, VoidCallback all) {
    final strings = Strings.of(context);
    // The figures the server wrote into a sentence without fencing them off.
    String prose(String text) => strings.isArabic ? isolateFiguresInProse(text) : text;
    Answer answer(String state, IconData sign, {bool harms = false}) => Answer(
      strings('insights.decision.$state'),
      sign,
      () => fileDecision(context, auth, one, state),
      harms: harms,
    );
    // Only where the finding carries the period and scope the server files a decision against.
    final mayAnswer = one.periodStart != null && one.periodEnd != null;

    return Matter(
      key: one.fingerprint ?? '${one.kind} ${one.subject}',
      kind: strings.or('insights.kind.${one.kind}', one.kind),
      due: strings.or('insights.severity.${one.severity}', one.severity),
      what: prose(one.title),
      why: prose(one.body),
      yes: mayAnswer ? answer('follow_up', Signs.clock) : null,
      no: mayAnswer ? answer('dismissed', Signs.close) : null,
      onOpen: all,
    );
  }
}

/// The target, one tile for each figure one is set on, since two of them are never one sum.
class _Targets extends StatelessWidget {
  const _Targets({required this.target});

  final Map<String, dynamic> target;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final each = [for (final one in (target['by_metric'] as List?) ?? const []) mapOf(one)];

    if (each.isEmpty && !Metric.from(target['target']).isAvailable) {
      return Tile(
        title: strings('dashboard.target'),
        child: Text(
          strings('target.none'),
          style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
        ),
      );
    }

    return Bento([
      for (final one in each.isEmpty ? [target] : each)
        Span(each.length > 1 ? Wide.half : Wide.whole, child: _OneTarget(target: one)),
    ]);
  }
}

/// How much of it is reached, on a bar as long as the target, with a mark where an even pace stands today.
class _OneTarget extends StatelessWidget {
  const _OneTarget({required this.target});

  final Map<String, dynamic> target;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final shades = context.shades;

    final goal = Metric.from(target['target']);
    final achieved = Metric.from(target['achieved']);
    final remaining = Metric.from(target['remaining']);
    final percent = Metric.from(target['percent']);
    final pace = Metric.from(target['pace']);

    final figure = target[strings.isArabic ? 'metric_label_ar' : 'metric_label'] as String?;
    final others = [
      for (final one in (target['without_target'] as List?) ?? const []) '${mapOf(one)['name']}',
    ];

    /*
     * A target can be set and the achievement against it still be unmeasurable — a missing
     * exchange rate across companies, a dataset never read. That is no nought: the target is
     * real and still worth showing, the progress against it is not drawn, and the tile says
     * why in the reader's own language.
     */
    final hasProgress = percent.isAvailable;
    // The word comes off the same rounded figure that is printed, so a value that reads 100.00% is never
    // called short.
    final isReached =
        hasProgress &&
        (double.tryParse(
                  const MoneyFormat().format(percent.decimal!, decimals: 2).replaceAll(',', ''),
                ) ??
                0) >=
            100;
    // How far above or below an even pace, in percent: nought is exactly on it.
    final ahead = double.tryParse('${pace.raw}') ?? 0;
    final (done, all) = (pace.meta['days_elapsed'], pace.meta['days_total']);
    final expected = Decimal.tryParse(pace.meta['expected_to_date']);
    double at(Metric one) => double.tryParse('${one.raw}') ?? 0;
    final isPast = remaining.isAvailable && at(remaining) < 0;

    return Tile(
      title: figure == null
          ? strings('dashboard.target')
          : '${strings('dashboard.target')}: $figure',
      about: done != null && all != null
          ? strings('target.daysElapsed', {'done': done, 'total': all})
          : null,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (hasProgress) ...[
              Wrap(
                spacing: Space.three,
                runSpacing: Space.one,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  Figure(percent, kind: MetricKind.percent, size: FigureSize.high),
                  if (pace.isAvailable)
                    NewsMark(
                      ahead >= 0
                          ? strings('target.aheadOfPace', {'n': ahead.toStringAsFixed(1)})
                          : strings('target.behindPace', {'n': ahead.abs().toStringAsFixed(1)}),
                      news: ahead >= 0 ? News.good : News.watch,
                      size: TypeStep.one,
                    ),
                ],
              ),
              const SizedBox(height: Space.three),
              Bullet(
                value: at(achieved),
                of: [at(goal), at(achieved)].reduce((a, b) => a > b ? a : b),
                goal: isReached ? at(goal) : double.tryParse('$expected'),
                color: isReached ? shades.good : shades.bone,
                high: 14,
              ),
              if (!isReached && expected != null) ...[
                const SizedBox(height: Space.two),
                Text(
                  strings('target.evenPace'),
                  style: context.type.bodySmall?.copyWith(color: shades.text3),
                ),
              ],
            ] else
              Text(
                percent.reasonText(strings.isArabic, strings.or, strings('metric.unavailable')) ??
                    strings('metric.unavailable'),
                style: context.type.bodySmall?.copyWith(color: shades.text2),
              ),
            const SizedBox(height: Space.two),
            for (final (at, (name, metric)) in [
              (strings('target.achieved'), achieved),
              (strings(isPast ? 'target.past' : 'target.remaining'), remaining),
              if (goal.isAvailable) (strings('dashboard.target'), goal),
            ].indexed) ...[
              if (at > 0) const Divider(),
              EntryRow(
                name: name,
                figure: isPast && identical(metric, remaining)
                    ? Digits(
                        remaining.decimal!.abs(),
                        currency: remaining.currency,
                        decimals: remaining.displayDecimals,
                        style: FigureSize.row.style(context),
                      )
                    : Figure(metric),
              ),
            ],
            if (others.isNotEmpty)
              Text(
                strings('target.withoutTarget', {
                  'names': others.join(strings.isArabic ? '، ' : ', '),
                }),
                style: context.type.bodySmall?.copyWith(color: shades.text2),
              ),
          ],
        ),
      ),
    );
  }
}

/// What was invoiced, and how much of it was kept and has come in: all on one scale.
class _Earned extends StatelessWidget {
  const _Earned({required this.headline, required this.margin});

  final Map<String, dynamic> headline;
  final Map<String, dynamic> margin;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final share = Metric.from(margin['gross_margin_percent']);
    final all = [
      for (final key in const ['net_invoiced_sales', 'gross_profit', 'net_profit', 'collections'])
        if (headline[key] != null) (key, strings('kpi.$key'), MetricSeries.from(headline[key])),
    ];
    if (all.isEmpty) return const SizedBox.shrink();
    final known = all.map((one) => one.$3.current).where((one) => one.isAvailable).firstOrNull;

    return Tile(
      title: strings('dashboard.earned'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Bars([
            for (final (key, name, series) in all)
              Bar(
                name,
                series.current.isAvailable ? series.current.decimal : null,
                mark: MetricHint(metricKey: key),
                onTap: null,
                isNotYet: series.current.isEstimate,
                about: series.current.refusalText(
                  strings.isArabic,
                  strings.or,
                  strings('metric.unavailable'),
                ),
                moved: series.movement == null ? null : Moved(series, isPreviousShown: false),
              ),
          ], measure: Measure(currency: known?.currency, decimals: known?.displayDecimals ?? 3)),
          if (margin['gross_margin_percent'] != null) ...[
            const Padding(
              padding: EdgeInsets.only(top: Space.two),
              child: Divider(),
            ),
            EntryRow(
              name: strings('kpi.gross_margin_percent'),
              mark: const MetricHint(metricKey: 'gross_margin_percent'),
              onTap: explains(context, 'gross_margin_percent'),
              about: share.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
              figure: Figure(share, kind: MetricKind.percent, marked: false),
            ),
          ],
          Basis([
            for (final (_, name, series) in all) (name, series.current),
            (strings('kpi.gross_margin_percent'), share),
          ]),
        ],
      ),
    );
  }
}

/// One figure in half a line: how many orders, and what one of them came to.
class _Beside extends StatelessWidget {
  const _Beside({required this.metricKey, required this.kind, required this.series});

  final String metricKey;
  final MetricKind kind;
  final MetricSeries series;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final why = series.current.refusalText(
      strings.isArabic,
      strings.or,
      strings('metric.unavailable'),
    );

    return Tile(
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Text(
                    strings('kpi.$metricKey'),
                    style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
                  ),
                ),
                MetricHint(metricKey: metricKey),
              ],
            ),
            const SizedBox(height: Space.two),
            Figure(series.current, kind: kind, size: FigureSize.head),
            if (why != null) Text(why, style: context.type.bodySmall),
            const SizedBox(height: Space.one),
            Moved(series, isPreviousShown: false),
            Basis([(strings('kpi.$metricKey'), series.current)]),
          ],
        ),
      ),
    );
  }
}

/// What stands on the books: what there is, what is owed, and what is lent out in goods.
class _Position extends StatelessWidget {
  const _Position({required this.position});

  final Map<String, dynamic> position;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final named = [
      // What there is leads what is owed.
      for (final MapEntry(:key, :value) in {
        if (position['cash'] != null) 'cash': position['cash'],
        ...position,
      }.entries)
        (
          // `cash` is explained in the catalogue as `cash_position`, which is the same indirection the
          // web carries for the same figure.
          key == 'cash' ? 'cash_position' : key,
          // Three of these four are balances as at the end of the period the reader chose; stock value is
          // not. `InventoryMetrics::stockValue` reads the on-hand quantities with no date predicate at all
          // and converts at today's rate, because `inventory_balances` is a current-quantity mirror with no
          // history. Its own name says it.
          strings(key == 'stock_value' ? 'kpi.stock_value.asAtToday' : 'kpi.$key'),
          Metric.from(value),
        ),
    ];
    if (named.isEmpty) return const SizedBox.shrink();

    return RowSheet(
      title: strings('dashboard.position'),
      foot: named.any((one) => one.$3.isEstimate)
          ? Basis([for (final (_, name, metric) in named) (name, metric)])
          : null,
      children: [
        for (final (key, name, metric) in named)
          EntryRow(
            name: name,
            mark: MetricHint(metricKey: key),
            onTap: explains(context, key),
            about: metric.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
            figure: Figure(metric),
          ),
      ],
    );
  }
}

/// How many customers bought, and how many of them for the first time.
class _Customers extends StatelessWidget {
  const _Customers({required this.customers, required this.active});

  final Map<String, dynamic> customers;
  final Object? active;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final shades = context.shades;
    final series = MetricSeries.from(active);
    final total = Metric.from(customers['total']);
    final parts = [
      for (final (key, color) in [('returning', null), ('new', shades.bone)])
        if (customers[key] != null)
          (strings('kpi.$key'), Metric.from(customers[key]).decimal, color),
    ];

    return Tile(
      title: strings('dashboard.customers'),
      // One entry for the section: `new`, `returning` and `total` are the parts of
      // `new_vs_returning` and the catalogue explains them together.
      beside: customers.isEmpty ? null : const MetricHint(metricKey: 'new_vs_returning', size: 18),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (active != null)
            EntryRow(
              name: strings('kpi.active_customers'),
              mark: const MetricHint(metricKey: 'active_customers'),
              onTap: explains(context, 'active_customers'),
              about: series.current.refusalText(
                strings.isArabic,
                strings.or,
                strings('metric.unavailable'),
              ),
              figure: Row(
                mainAxisSize: MainAxisSize.min,
                spacing: Space.three,
                children: [
                  if (series.movement != null) Moved(series, isPreviousShown: false),
                  Flexible(
                    child: Figure(series.current, kind: MetricKind.count, size: FigureSize.head),
                  ),
                ],
              ),
            ),
          if (parts.isNotEmpty) ...[
            const SizedBox(height: Space.two),
            Parts(parts, says: strings('dashboard.customers')),
          ],
          if (customers['total'] != null) ...[
            const Divider(),
            EntryRow(
              name: strings('kpi.total'),
              figure: Figure(total, kind: MetricKind.count),
            ),
          ],
        ],
      ),
    );
  }
}

/// What the figures above were measured in. Not decoration — a page of amounts with no
/// stated currency or tax basis is a page of ambiguous amounts.
class _Footnote extends StatelessWidget {
  const _Footnote({required this.meta});

  final AnalyticsMeta meta;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: Space.two),
      child: FactsLine([
        ?meta.reportingCurrency,
        strings(meta.taxBasis == 'including_tax' ? 'filters.includingTax' : 'filters.excludingTax'),
        if (meta.days != null) ...[
          strings.plural('cashFlow.days', meta.days!),
          Formats.businessZone,
        ],
      ], style: context.type.bodySmall?.copyWith(color: context.shades.text3)),
    );
  }
}

class _DashboardShape extends StatelessWidget {
  const _DashboardShape();

  @override
  Widget build(BuildContext context) => ListView(
    padding: pageRoom(context),
    children: [
      const LeadShape(),
      const SizedBox(height: Space.two),
      const _ShapeOfWaiting(),
      const SizedBox(height: Space.two),
      Shape.rows(4),
    ],
  );
}

class _ShapeOfWaiting extends StatelessWidget {
  const _ShapeOfWaiting();

  @override
  Widget build(BuildContext context) => const Tile(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.three,
      children: [
        Shape(width: 110),
        Shape(height: 22, width: 240),
        Shape(width: 200),
        Shape(height: 44, width: 130, radius: Corner.pill),
      ],
    ),
  );
}
