/// The screen the owner opens in the morning.
///
/// The figure of the day over its columns, then the one thing that needs the reader, then what the figure is made
/// of: the target, what was earned of what was invoiced, the orders, what stands on the books, the customers.
/// Every figure comes from one request, so nothing on the page can be from a different period than anything else.
/// What needs the reader is asked for beside it, over the same scope, by whoever may open that page.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/analysis.dart';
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
import 'legal/company_words.dart' show countryIn;
import 'list_screens.dart';
import 'record_news.dart';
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
        isNamedByOwner: true,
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

    return LayoutBuilder(
      builder: (context, window) {
        final room = pageRoom(context, hasSides: true);
        final isWide = window.maxWidth - room.horizontal >= Sides.from;
        final seesFindings = widget.auth.opensPage('insights');
        Widget lead([Cuts? grip]) =>
            _Lead(data: data, meta: meta, auth: widget.auth, filters: widget.filters, grip: grip);
        Widget waiting([Cuts? grip]) =>
            _Waiting(answer: data, auth: widget.auth, filters: widget.filters, grip: grip);
        final large = MediaQuery.textScalerOf(context).scale(10) / 10;
        // Under each other they grip; beside each other each is whole.
        final grips = seesFindings && !isWide && large <= 1.3;

        // The first of them is what the page leads with, and what is to be known about the figures stands right under it.
        return PageBody(
          cautions: FreshnessBanners.cautionsOf(strings, meta.freshness),
          hasSides: true,
          pieces: [
            if (state == LoadState.offline)
              StateBlock(state: LoadState.offline, onRetry: () async => _reload()),
            Sides([
              if (grips)
                Gripping(above: lead, below: waiting, deep: 68 * math.max(1, large))
              else ...[
                lead(),
                if (seesFindings) Aside(waiting()),
              ],
              if (meta.companies.length > 1)
                Aside(
                  _Companies(answer: data, meta: meta, auth: widget.auth, filters: widget.filters),
                ),
              if (headline['net_profit'] != null || headline['collections'] != null)
                _Kept(
                  answer: data,
                  headline: headline,
                  margin: mapOf(data['margin']),
                  grain: mapOf(data['trend'])['granularity']?.toString() ?? 'day',
                  auth: widget.auth,
                  filters: widget.filters,
                ),
              _Flow(
                answer: data,
                headline: headline,
                share: Metric.from(mapOf(data['margin'])['gross_margin_percent']),
                auth: widget.auth,
                filters: widget.filters,
                isBeside: isWide,
              ),
              if (headline['order_count'] != null || headline['average_order_value'] != null)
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
              if (target != null) Aside(_Targets(target: target)),
              Aside(_Position(position: mapOf(data['position']))),
              if (customers.isNotEmpty || headline['active_customers'] != null)
                Aside(_Customers(customers: customers, active: headline['active_customers'])),
            ]),
            _Footnote(meta: meta),
          ],
        );
      },
    );
  }
}

/// The one figure the owner came to see over the days that make it up, how old it is, and whose it is.
class _Lead extends StatelessWidget {
  const _Lead({
    required this.data,
    required this.meta,
    required this.auth,
    required this.filters,
    this.grip,
  });

  final Cuts? grip;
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
      grip: grip,
      matter: (hues) => hues.violet,
      runsUpToNow: true,
      // What waits under it is answered in the first window, over the bar of places.
      high: grip == null ? 132 : 104,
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
      // The dashboard's own question, at the figure it is about.
      beside: AskAboutButton(
        auth: auth,
        filters: filters,
        compact: grip != null,
        subject: AskSubject(kind: AskSubject.dashboard, label: strings('dashboard.title')),
      ),
      foot: Builder(
        builder: (context) => Column(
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
              // Each is named under the figures, against the others. Here a few are, and of more it is said how many.
              covered.length > 3
                  ? Text(
                      strings.plural('filters.nCompanies', covered.length),
                      style: context.type.bodySmall,
                    )
                  : Wrap(spacing: Space.three, runSpacing: Space.one, children: covered),
          ],
        ),
      ),
    );
  }
}

/// What the checks found and nobody has answered yet: the first in full, to be put off or put away with the
/// finger, and the way to the rest.
class _Waiting extends StatelessWidget {
  const _Waiting({required this.answer, required this.auth, required this.filters, this.grip});

  final Cuts? grip;

  /// The figures it stands beside. Others ask it again.
  final Object answer;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => AsyncSection<InsightsAnswer>(
    beside: answer,
    shape: _ShapeOfWaiting(grip: grip),
    load: () => auth.intelligence.insights(filters.analyticsQuery),
    builder: (context, found) {
      if (found.noCompanies) return SizedBox(height: grip?.topStart?.height ?? 0);
      final strings = Strings.of(context);
      final left = [
        for (final one in found.insights)
          if (one.decision == null) one,
      ];
      void all() => openPage<void>(context, InsightsScreen(auth: auth, filters: filters));

      return Matters(
        [for (final one in left) _matter(context, one, all)],
        title: strings('insights.title'),
        grip: grip,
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
      what: prose(one.finding),
      whose: one.whose,
      // What is drawn beneath is not told as well.
      why: _compared(strings, one) == null ? prose(one.body) : null,
      yes: mayAnswer ? answer('follow_up', Signs.clock) : null,
      no: mayAnswer ? answer('dismissed', Signs.close) : null,
      figure: _compared(strings, one),
      onOpen: all,
    );
  }

  /// The two amounts a finding compares, where it compares two of one currency.
  Widget? _compared(Strings strings, Insight one) {
    final two = twoAmountsOf(one);
    if (two == null) return null;
    final (now, was) = two;

    return WasNow(
      now: double.parse('$now'),
      was: double.parse('$was'),
      nowSays: const MoneyFormat().compact(now),
      wasSays: const MoneyFormat().compact(was),
      names: (strings('current.now'), strings('current.was')),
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
    final isReached = hasProgress && double.parse('${percent.decimal!.roundTo(2)}') >= 100;
    // How far above or below an even pace, in percent: nought is exactly on it.
    final ahead = double.tryParse('${pace.raw}') ?? 0;
    final (done, all) = (pace.meta['days_elapsed'], pace.meta['days_total']);
    final expected = Decimal.tryParse(pace.meta['expected_to_date']);
    double at(Metric one) => double.tryParse('${one.raw}') ?? 0;
    final isPast = remaining.isAvailable && at(remaining) < 0;

    return Tile(
      matter: (hues) => hues.teal,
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
              Capsules(
                double.parse('${percent.decimal}'),
                says: '${percent.decimal!.roundTo(2)}%',
                pace: at(goal) > 0 && expected != null
                    ? double.parse('$expected') / at(goal) * 100
                    : null,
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
              if (at > 0) const SizedBox(height: Space.one),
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
            Basis([
              (figure ?? strings('dashboard.target'), percent),
              (strings('target.achieved'), achieved),
              (strings(isPast ? 'target.past' : 'target.remaining'), remaining),
            ]),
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

/// What was kept of it and what has come in: two blocks of colour, each with its own small drawing.
class _Kept extends StatelessWidget {
  const _Kept({
    required this.answer,
    required this.headline,
    required this.margin,
    required this.grain,
    required this.auth,
    required this.filters,
  });

  final Object answer;
  final Map<String, dynamic> headline;
  final Map<String, dynamic> margin;
  final String grain;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final share = Metric.from(margin['gross_margin_percent']);
    final hasShare = margin['gross_margin_percent'] != null;

    return Bento([
      if (headline['net_profit'] != null)
        Span(
          Wide.pair,
          child: Block(
            name: strings('kpi.net_profit'),
            series: MetricSeries.from(headline['net_profit']),
            hint: const MetricHint(metricKey: 'net_profit'),
            isMarked: true,
            block: (hues) => hues.violet,
            drawing: hasShare && share.isAvailable
                ? ShareDots(
                    double.parse('${share.decimal}'),
                    isEstimate: share.isEstimate,
                    says: strings('kpi.gross_margin_percent'),
                  )
                : null,
            foot: hasShare
                ? (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: 2,
                    children: [
                      Figure(share, kind: MetricKind.percent, marked: false),
                      Row(
                        children: [
                          Flexible(
                            child: Text(
                              strings('kpi.gross_margin_percent'),
                              style: context.type.bodySmall,
                            ),
                          ),
                          const MetricHint(metricKey: 'gross_margin_percent'),
                        ],
                      ),
                      if (share.refusalText(
                            strings.isArabic,
                            strings.or,
                            strings('metric.unavailable'),
                          )
                          case final why?)
                        Text(why, style: context.type.bodySmall),
                    ],
                  )
                : null,
          ),
        ),
      if (headline['collections'] != null)
        Span(
          Wide.pair,
          child: Block(
            name: strings('kpi.collections'),
            series: MetricSeries.from(headline['collections']),
            hint: const MetricHint(metricKey: 'collections'),
            isMarked: true,
            block: (hues) => hues.azure,
            drawing: Later<AnalysisResult>(
              beside: answer,
              load: () => auth.intelligence.query({
                ...filters.analyticsQuery,
                'metrics': ['collections'],
                'grain': grain,
                'limit': 60,
              }),
              failed: (context, missed) => missed,
              builder: (context, found) {
                final plots = courseOf(strings, found, 'collections', grain: grain);

                return SizedBox(
                  height: 92,
                  child: plots.length < 2
                      ? null
                      : Course(plots, says: strings('kpi.collections'), high: 92),
                );
              },
            ),
          ),
        ),
    ]);
  }
}

/// The companies the figures are of, against each other by what was ordered from each and how that moved. A press
/// reads the whole page for that one alone.
class _Companies extends StatelessWidget {
  const _Companies({
    required this.answer,
    required this.meta,
    required this.auth,
    required this.filters,
  });

  final Object answer;
  final AnalyticsMeta meta;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    // Whose figures these are is told whether or not their shares can be.
    Widget named([Widget? missed]) => Tile(
      title: strings('filters.companies'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.three,
        children: [
          Wrap(
            spacing: Space.three,
            runSpacing: Space.one,
            children: [
              for (final id in meta.companies)
                CompanyChip(companyId: id, companies: filters.available, dense: true),
            ],
          ),
          ?missed,
        ],
      ),
    );

    return Later<AnalysisResult>(
      beside: answer,
      refused: (_) => named(),
      failed: (_, missed) => named(missed),
      load: () => auth.intelligence.query({
        ...filters.analyticsQuery,
        'metrics': ['revenue'],
        'dimensions': ['company'],
        'compare': 'previous_period',
        'limit': 50,
      }),
      failed: (context, missed) => Tile(title: strings('filters.companies'), child: missed),
      builder: (context, found) {
        if (found == null) return const SizedBox.shrink();
        final rows = [
          for (final row in found.rows)
            if (row.keys['company'] != null) row,
        ];
        final first = rows.firstOrNull?.metrics['revenue'];
        // A company that sold nothing in these days is not in the answer. It is named, and no nought is made up for it.
        final without = [
          for (final company in filters.available)
            if (meta.companies.contains(company.id) &&
                !rows.any((row) => '${row.keys['company']}' == '${company.id}'))
              isolated(company.displayName),
        ];

        return Tile(
          title: strings('filters.companies'),
          about: strings('kpi.confirmed_orders'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              if (rows.isNotEmpty)
                Bars([
                  for (final row in rows)
                    Bar(
                      '${row.labels['company']}',
                      row.metrics['revenue']?.decimal,
                      moved: switch (row.series['revenue']) {
                        final series? when series.movement != null => Moved(
                          series,
                          isPreviousShown: false,
                        ),
                        _ => null,
                      },
                      onTap: () => filters.setCompanies({?int.tryParse('${row.keys['company']}')}),
                    ),
                ], measure: Measure(currency: first?.currency, decimals: first?.displayDecimals)),
              if (without.isNotEmpty)
                ProseText(
                  strings('dashboard.withoutOrders', {
                    'companies': Formats(strings.locale.languageCode).list(without),
                  }),
                  style: context.type.bodySmall,
                ),
            ],
          ),
        );
      },
    );
  }
}

/// The current of the money: what was invoiced comes in by country, the cost and the expenses leave it, and what is
/// left arrives. All of it is the server's. Where the invoices and the ledger differ the difference is a thread with
/// its name, and no figure is made up for it. Under it the same figures as they are written, and how each moved.
class _Flow extends StatelessWidget {
  const _Flow({
    required this.answer,
    required this.headline,
    required this.share,
    required this.auth,
    required this.filters,
    this.isBeside = false,
  });

  /// In a wide window what waits stands beside it in lime. Then the current arrives in the hue of what is earned.
  final bool isBeside;
  final Object answer;
  final Map<String, dynamic> headline;

  /// How much of the sales was left as gross profit.
  final Metric share;
  final AuthController auth;
  final FiltersController filters;

  static double _at(Object? value) => double.tryParse('$value') ?? 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    MetricSeries? of(String key) => headline[key] == null ? null : MetricSeries.from(headline[key]);
    final (invoiced, gross, net) = (of('net_invoiced_sales'), of('gross_profit'), of('net_profit'));
    final collected = of('collections');
    final rows = [
      if (invoiced != null) ('net_invoiced_sales', strings('kpi.net_invoiced_sales'), invoiced),
      if (gross != null) ('gross_profit', strings('kpi.gross_profit'), gross),
    ];
    if (rows.isEmpty) return const SizedBox.shrink();
    final isKnown = [invoiced, gross, net].every((one) => one?.current.isAvailable ?? false);
    final total = isKnown ? _at(invoiced!.current.raw) : 0.0;
    final left = isKnown ? _at(net!.current.raw) : 0.0;
    final gap = isKnown ? total - _at(gross!.current.meta['revenue'] ?? total) : 0.0;

    return Tile(
      padding: EdgeInsets.zero,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: Tile.room.copyWith(bottom: Space.three),
            child: Headline(strings('current.flow'), about: strings('current.flowLabel')),
          ),
          if (isKnown && left > 0 && gap >= -1)
            Later<AnalysisResult>(
              beside: answer,
              load: () => auth.intelligence.query({
                ...filters.analyticsQuery,
                'metrics': ['invoiced_total'],
                'dimensions': ['country'],
                'limit': 6,
              }),
              // The current runs without the countries, and says that they did not come.
              failed: (context, missed) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  _river(context, null, total: total, gap: gap, left: left),
                  Padding(
                    padding: Tile.room.copyWith(top: Space.two, bottom: 0),
                    child: missed,
                  ),
                ],
              ),
              builder: (context, found) =>
                  _river(context, found, total: total, gap: gap, left: left),
            ),
          Padding(
            padding: Tile.room.copyWith(top: Space.two, bottom: Space.three),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final (at, (key, name, series)) in rows.indexed) ...[
                  if (at > 0) const SizedBox(height: Space.one),
                  EntryRow(
                    name: name,
                    mark: MetricHint(metricKey: key),
                    onTap: explains(context, key),
                    about: series.current.refusalText(
                      strings.isArabic,
                      strings.or,
                      strings('metric.unavailable'),
                    ),
                    figure: Column(
                      crossAxisAlignment: CrossAxisAlignment.end,
                      children: [
                        Figure(series.current, marked: false),
                        if (series.movement != null) Moved(series, isPreviousShown: false),
                      ],
                    ),
                  ),
                ],
                Basis([
                  for (final (_, name, series) in rows) (name, series.current),
                  if (net != null) (strings('kpi.net_profit'), net.current),
                  // The share and what was collected stand over this, and have their reasons here too.
                  (strings('kpi.gross_margin_percent'), share),
                  if (collected != null) (strings('kpi.collections'), collected.current),
                ]),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _river(
    BuildContext context,
    AnalysisResult? found, {
    required double total,
    required double gap,
    required double left,
  }) {
    final strings = Strings.of(context);
    String brief(Object? value) =>
        value == null ? '' : const MoneyFormat().compact(Decimal.tryParse('$value')!);
    String share(double part) => '${(part / total * 100).toStringAsFixed(1)}%';
    final (gross, net) = (
      MetricSeries.from(headline['gross_profit']).current,
      MetricSeries.from(headline['net_profit']).current,
    );
    final raw = MetricSeries.from(headline['net_invoiced_sales']).current.raw;
    final (cost, operating, open) = (
      gross.meta['cost_of_sales'],
      net.meta['operating_expenses'],
      net.meta['unclassified_expenses'],
    );
    final hues = context.hues;
    HueStep arrives(Spectrum hues) => isBeside ? hues.violet : hues.lime;
    final by = [hues.violet, hues.orchid, hues.azure, hues.sky, hues.teal, hues.mute];
    final lands =
        [
          for (final row in found?.rows ?? const <AnalysisRow>[])
            if (_at(row.metrics['invoiced_total']?.raw) > 0) row,
        ]..sort((a, b) {
          if ((a.keys['country'] == null) != (b.keys['country'] == null)) {
            return a.keys['country'] == null ? 1 : -1;
          }

          return _at(b.metrics['invoiced_total']!.raw)
              .compareTo(_at(a.metrics['invoiced_total']!.raw));
        });
    final whole = lands.fold(0.0, (sum, row) => sum + _at(row.metrics['invoiced_total']!.raw));

    return River(
      says: strings('current.flowLabel'),
      whole: total,
      left: left,
      end: arrives,
      sources: (whole - total).abs() > 1 || lands.isEmpty
          // By country it does not add up to the whole, or it is not known: then the whole alone is drawn.
          ? [Water(strings('current.invoiced'), total, brief(raw), hue: hues.violet)]
          : [
              for (final (at, row) in lands.indexed)
                Water(
                  row.keys['country'] == null
                      ? strings('current.noCountry')
                      : countryIn(strings, row.keys['country']),
                  _at(row.metrics['invoiced_total']!.raw),
                  brief(row.metrics['invoiced_total']!.raw),
                  hue: by[math.min(at, by.length - 1)],
                  isUnsure: row.keys['country'] == null,
                ),
            ],
      leaves: [
        if (gap > 1) Water(strings('current.gap'), gap, strings('current.gapSay'), isUnsure: true),
        if (cost != null)
          Water(
            strings('current.cost'),
            _at(cost),
            brief(cost),
            hue: hueOfLine('cost_of_sales')?.call(hues),
          ),
        if (operating != null)
          Water(
            strings('current.operating'),
            _at(operating),
            brief(operating),
            hue: hueOfLine('operating_expenses')?.call(hues),
          ),
        if (_at(open) > 0)
          Water(strings('current.unclassified'), _at(open), brief(open), isUnsure: true),
      ],
      pool: (context, chosen) => Padding(
        padding: const EdgeInsets.fromLTRB(20, 14, 20, 20),
        child: Theme(
          data: AppTheme.block(arrives(context.hues)),
          child: Builder(
            builder: (context) {
              final figure = FittedBox(
                child: Text(
                  share(chosen?.amount ?? left),
                  textDirection: TextDirection.ltr,
                  style: context.type.displaySmall?.copyWith(height: 1.1),
                ),
              );
              final words = Text(
                chosen == null
                    ? strings('current.leftOf', {'left': brief(net.raw), 'whole': brief(raw)})
                    : '${chosen.name} · ${chosen.said}',
                style: context.type.titleSmall,
              );

              // Beside a figure in large letters there is no room for a whole word.
              return MediaQuery.textScalerOf(context).scale(10) > 13
                  ? Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      spacing: Space.one,
                      children: [figure, words],
                    )
                  : Row(
                      spacing: Space.three,
                      children: [
                        figure,
                        Expanded(child: words),
                      ],
                    );
            },
          ),
        ),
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

    return Tile(
      title: strings('dashboard.position'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Pillars(
            [
              for (final (key, name, metric) in named)
                Pillar(
                  name,
                  metric.isAvailable ? metric.decimal : null,
                  _hue(key),
                  isBelow: key == 'payables',
                  isNotYet: metric.isEstimate,
                ),
            ],
            says: strings('dashboard.position'),
            unknown: strings('metric.unavailable'),
          ),
          const SizedBox(height: Space.two),
          for (final (at, (key, name, metric)) in named.indexed) ...[
            if (at > 0) const SizedBox(height: Space.one),
            EntryRow(
              name: name,
              lead: HueMark(_hue(key)),
              mark: MetricHint(metricKey: key),
              onTap: explains(context, key),
              about: metric.refusalText(
                strings.isArabic,
                strings.or,
                strings('metric.unavailable'),
              ),
              figure: Figure(metric),
            ),
          ],
          Basis([for (final (_, name, metric) in named) (name, metric)]),
        ],
      ),
    );
  }

  static HueStep Function(Spectrum hues) _hue(String key) => hueOfLine(key) ?? (hues) => hues.mute;
}

/// How many customers bought, and how many of them for the first time.
class _Customers extends StatelessWidget {
  const _Customers({required this.customers, required this.active});

  final Map<String, dynamic> customers;
  final Object? active;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final series = MetricSeries.from(active);
    final total = Metric.from(customers['total']);
    final parts = [
      for (final (key, hue) in <(String, HueStep Function(Spectrum hues))>[
        ('new', (hues) => hues.lime),
        ('returning', (hues) => hues.orchid),
      ])
        if (customers[key] != null) (strings('kpi.$key'), Metric.from(customers[key]), hue),
    ];
    final counted = [
      for (final (name, metric, hue) in parts)
        if (metric.decimal case final many? when metric.isAvailable)
          (name, double.parse('$many').round(), hue),
    ];
    final all = counted.fold(0, (sum, one) => sum + one.$2);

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
          if (counted.length == parts.length && all > 0) ...[
            const SizedBox(height: Space.three),
            all > CountDots.most
                ? Parts([
                    for (final (name, metric, hue) in parts)
                      (name, metric.decimal, hue(context.hues).hue),
                  ], says: strings('dashboard.customers'))
                : CountDots(counted, says: strings('dashboard.customers')),
            const SizedBox(height: Space.three),
          ],
          Wrap(
            spacing: Space.five,
            runSpacing: Space.two,
            children: [
              for (final (name, metric, hue) in parts) _Count(name, metric, hue: hue),
              if (customers['total'] != null) _Count(strings('kpi.total'), total),
            ],
          ),
          for (final why in {
            for (final (_, metric, _) in parts) ?whyUnknown(strings, metric),
            ?whyUnknown(strings, total),
          }.difference({whyUnknown(strings, series.current)}))
            ProseText(why, style: context.type.bodySmall),
          Basis([
            (strings('kpi.active_customers'), series.current),
            for (final (name, metric, _) in parts) (name, metric),
            (strings('kpi.total'), total),
          ]),
        ],
      ),
    );
  }
}

/// A count of one kind beside its hue.
class _Count extends StatelessWidget {
  const _Count(this.name, this.metric, {this.hue});

  final String name;
  final Metric metric;
  final HueStep Function(Spectrum hues)? hue;

  @override
  Widget build(BuildContext context) => MergeSemantics(
    child: Row(
      mainAxisSize: MainAxisSize.min,
      spacing: 7,
      children: [
        if (hue != null) HueMark(hue!),
        Figure(metric, kind: MetricKind.count, size: FigureSize.head),
        Text(name, style: context.type.bodySmall),
      ],
    ),
  );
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
  const _ShapeOfWaiting({this.grip});

  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    grip: grip,
    padding: Tile.room.copyWith(top: Tile.room.top + (grip?.topStart?.height ?? 0)),
    child: const Column(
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
