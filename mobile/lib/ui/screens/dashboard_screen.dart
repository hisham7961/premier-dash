/// The screen the owner opens in the morning.
///
/// One headline figure, its comparison, the honesty banners, the month's target, the trend,
/// and the balance-sheet position underneath. Everything on it comes from one request, so
/// nothing on the page can be from a different period than anything else.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/ask_about.dart';
import '../../models/freshness.dart';
import '../../models/metric.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/company_chip.dart';
import '../widgets/metric_hint.dart';
import '../widgets/metrics.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'ask_sheet.dart';
import 'assistant_screen.dart';
import 'filter_sheet.dart';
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
      appBar: AppBar(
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
          skeleton: const _DashboardSkeleton(),
          builder: (context, data, state) => _body(context, data, state),
        ),
      ),
    );
  }

  /// The companies the server's answer covered, each in its own colour — or nothing.
  ///
  /// Gated on the same rule as every record row, so a reader whose world is one company is not
  /// told the same name on every screen. Resolved against the grant because `meta.companies` is
  /// a list of bare ids; an id the grant cannot name draws nothing rather than a placeholder,
  /// which is [CompanyChip]'s own rule and not a second one.
  ///
  /// An answer that named no company at all draws nothing. That is not "all companies": it is
  /// the server declining to say, and `FreshnessBanners` above is where a reader is told that
  /// something is wrong with the figures. Printing "all companies" over it would be the kind of
  /// silent claim this product does not make.
  List<Widget> _scopeChips(AnalyticsMeta meta) {
    final filters = widget.filters;
    if (meta.companies.isEmpty) return const [];
    if (!companyChipsVisible(filters.available, filters.companyIds)) return const [];

    return [
      const SizedBox(height: 10),
      Wrap(
        spacing: 6,
        runSpacing: 4,
        children: [
          for (final id in meta.companies)
            CompanyChip(companyId: id, companies: filters.available, dense: true),
        ],
      ),
    ];
  }

  Widget _body(BuildContext context, Map<String, dynamic> data, LoadState state) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final meta = AnalyticsMeta.from(data['meta']);
    final headline = (data['headline'] as Map?)?.cast<String, dynamic>() ?? const {};
    final position = (data['position'] as Map?)?.cast<String, dynamic>() ?? const {};
    final customers = (data['customers'] as Map?)?.cast<String, dynamic>() ?? const {};
    final margin = (data['margin'] as Map?)?.cast<String, dynamic>() ?? const {};
    final trend = (data['trend'] as Map?)?.cast<String, dynamic>() ?? const {};
    final target = (data['target'] as Map?)?.cast<String, dynamic>();

    final primary = MetricSeries.from(headline['confirmed_orders']);

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 32),
      children: [
        if (state == LoadState.offline)
          Padding(
            padding: const EdgeInsets.only(bottom: 10),
            child: StateBlock(state: LoadState.offline, onRetry: () async => _reload()),
          ),
        FreshnessBanners(meta.freshness),
        _Hero(series: primary, meta: meta),
        /*
         * Which companies these figures are actually from — the half of note 1 that the scope
         * control in the app bar does not answer.
         *
         * "So there are no numbers where we do not know which company they are coming from" is
         * five of the owner's own words about the home screen, and a control at the top stating
         * what is *selected* is not quite the same claim: it says what was asked for. This
         * reads `meta.companies`, which is what the server's answer actually covered, so a
         * selection that was narrowed server-side — a company revoked, a stored choice no
         * longer authorised — is reported as what happened rather than as what was requested.
         *
         * Under the hero and not inside it: the hero is one figure and its movement, and a row
         * of labels inside it would read as something about that figure alone when it is about
         * every figure on the screen.
         */
        ..._scopeChips(meta),
        const SizedBox(height: 10),

        /*
         * The dashboard's own question, under the figure it is about.
         *
         * Labelled rather than an icon in the app bar: there is already an assistant icon up
         * there, and two of them differing only in what they are about is the kind of thing
         * a reader presses once and never again. Aligned to the end, so it sits under the
         * date pill rather than under the figure.
         */
        Align(
          alignment: AlignmentDirectional.centerEnd,
          child: AskAboutButton(
            auth: widget.auth,
            filters: widget.filters,
            subject: AskSubject(kind: AskSubject.dashboard, label: strings('dashboard.title')),
          ),
        ),
        const SizedBox(height: 10),
        MetricGrid(
          children: [
            for (final key in const [
              'order_count',
              'average_order_value',
              'net_invoiced_sales',
              'gross_profit',
              'net_profit',
              'collections',
              'active_customers',
            ])
              if (headline[key] != null)
                Builder(
                  builder: (context) {
                    final series = MetricSeries.from(headline[key]);
                    return MetricTile(
                      label: strings('kpi.$key'),
                      metricKey: key,
                      metric: series.current,
                      change: series,
                      dense: true,
                    );
                  },
                ),
            if (margin['gross_margin_percent'] != null)
              MetricTile(
                label: strings('kpi.gross_margin_percent'),
                metricKey: 'gross_margin_percent',
                metric: Metric.from(margin['gross_margin_percent']),
                dense: true,
              ),
          ],
        ),
        if (target != null) ...[const SizedBox(height: 14), _TargetCard(target: target)],
        if ((trend['points'] as List?)?.isNotEmpty ?? false) ...[
          const SizedBox(height: 14),
          SectionCard(
            title: strings('dashboard.trend'),
            // Through Formats, and as one isolated run. Two bare ISO dates around an
            // arrow bypassed the formatter entirely, and in an Arabic paragraph the two
            // numeric runs swapped: the card's period line read end-to-start with the arrow
            // pointing away from the end date. With either end missing it degraded to the
            // bare string " → ", which is a period label with no period in it.
            subtitle: formats.range(meta.start, meta.end),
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
        const SizedBox(height: 14),
        SectionCard(
          title: strings('dashboard.position'),
          child: MetricGrid(
            children: [
              for (final entry in position.entries)
                MetricTile(
                  // Three of these four are balances as at the end of the period the reader
                  // chose; stock value is not. `InventoryMetrics::stockValue` reads the
                  // on-hand quantities with no date predicate at all and converts at today's
                  // rate, because `inventory_balances` is a current-quantity mirror with no
                  // history — an as-at valuation cannot be derived from it. So an owner
                  // closing June in July reads four figures under one heading of which one is
                  // as at today, and on the handset there are no per-card notes to say so.
                  // The tile's own label says it.
                  label: entry.key == 'stock_value'
                      ? strings('kpi.stock_value.asAtToday')
                      : strings('kpi.${entry.key}'),
                  // `cash` is explained in the catalogue as `cash_position`, which is the
                  // same indirection `DashboardPage.vue`'s positionTiles carries for the
                  // same tile. Without it this is the one figure in the grid whose
                  // derivation the reader cannot reach.
                  metricKey: entry.key == 'cash' ? 'cash_position' : entry.key,
                  metric: Metric.from(entry.value),
                  dense: true,
                ),
            ],
          ),
        ),
        if (customers.isNotEmpty) ...[
          const SizedBox(height: 14),
          SectionCard(
            title: strings('dashboard.customers'),
            // One entry for the section, as the web does it: `new`, `returning` and `total`
            // are the parts of `new_vs_returning` and the catalogue explains them together.
            metrics: const ['new_vs_returning'],
            child: Row(
              children: [
                for (final key in const ['new', 'returning', 'total'])
                  if (customers[key] != null)
                    Expanded(
                      child: MetricTile(
                        label: strings('kpi.$key'),
                        metric: Metric.from(customers[key]),
                        dense: true,
                      ),
                    ),
              ],
            ),
          ),
        ],
        const SizedBox(height: 14),
        _Footnote(meta: meta),
      ],
    );
  }
}

/// The one figure the owner came to see, big, with its comparison beneath it.
class _Hero extends StatelessWidget {
  const _Hero({required this.series, required this.meta});

  final MetricSeries series;
  final AnalyticsMeta meta;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Card(
      child: Container(
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(16),
          gradient: LinearGradient(
            begin: AlignmentDirectional.topStart,
            end: AlignmentDirectional.bottomEnd,
            colors: [Tone.brand.withValues(alpha: 0.14), Tone.brandDeep.withValues(alpha: 0.04)],
          ),
        ),
        padding: const EdgeInsets.all(18),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    strings('kpi.confirmed_orders'),
                    style: Theme.of(context).textTheme.labelSmall,
                  ),
                ),
                // The figure the owner reads first is the one whose derivation matters most:
                // the catalogue's own caution on this entry is that confirmed orders are not
                // revenue and are never added to invoiced sales. The web gives this card its
                // own note for the same reason (DashboardPage.vue).
                const MetricHint(metricKey: 'confirmed_orders'),
                StatusChip(
                  strings('range.${meta.preset ?? 'last_30_days'}'),
                  tone: PremierColors.of(context).brand,
                ),
              ],
            ),
            const SizedBox(height: 10),
            if (series.current.isAvailable)
              // One run, not a Row. The code used to be a sibling `Text` *before* the
              // amount, which breaks the two rules the design system states by name: the
              // code follows the amount in both languages — which is what `Figures::money()`
              // writes on the server, so a client that leads with it disagrees with its own
              // API — and the parts of a figure are never neighbouring widgets. Measured, the
              // Row put `KWD` at x=205 in English and x=548 in Arabic: the headline figure's
              // currency code changed physical side between the two languages the owner
              // reads. `MoneyText` already draws the code smaller and muted, which is what
              // the separate titleMedium/muted Text was imitating.
              FittedBox(
                fit: BoxFit.scaleDown,
                alignment: AlignmentDirectional.centerStart,
                child: MoneyText(
                  series.current.decimal,
                  currency: series.current.currency,
                  decimals: series.current.decimals,
                  style: Theme.of(context).textTheme.displaySmall,
                ),
              )
            else
              Text(
                strings('metric.unavailable'),
                style: Theme.of(context).textTheme.headlineSmall
                    ?.copyWith(color: PremierColors.of(context).subtle),
              ),
            const SizedBox(height: 8),
            // Badge, label and figure in one run, each free to drop to the next.
            // Held in a row, the previous period's amount ran off the card at the
            // larger text sizes a good many readers use.
            Wrap(
              spacing: 10,
              runSpacing: 4,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                ChangeBadge(
                  series.percent,
                  points: series.points,
                  direction: series.direction,
                  favourable: series.favourable,
                ),
                if (series.previous.isAvailable) ...[
                  Text(strings('metric.previous'), style: Theme.of(context).textTheme.bodySmall),
                  // With its code. A comparison figure sat bare directly under a current
                  // figure that carried one, on a screen where the reader can override the
                  // reporting currency — so the two amounts being compared did not both say
                  // what they were in.
                  MoneyText(
                    series.previous.decimal,
                    currency: series.previous.currency,
                    decimals: series.previous.decimals,
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                ],
              ],
            ),
            const SizedBox(height: 10),
            FactsLine(
              [
                strings('freshness.asOf', {
                  'age': FreshnessBanners.ageLabel(strings, meta.freshness.ageSeconds),
                }),
                // Over several accounts it is the age of the oldest, and says so.
                if (meta.freshness.accounts.length > 1)
                  strings.plural('freshness.oldestOf', meta.freshness.accounts.length),
              ],
              style: Theme.of(context).textTheme.bodySmall
                  ?.copyWith(color: PremierColors.of(context).muted),
            ),
          ],
        ),
      ),
    );
  }
}

/// The target block: one part for each figure a target is set on, since two of them are never one sum.
class _TargetCard extends StatelessWidget {
  const _TargetCard({required this.target});

  final Map<String, dynamic> target;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final each = ((target['by_metric'] as List?) ?? const [])
        .whereType<Map>()
        .map((one) => one.cast<String, dynamic>())
        .toList();

    if (each.isEmpty && !Metric.from(target['target']).isAvailable) {
      return SectionCard(
        title: strings('dashboard.target'),
        child: Text(strings('target.none'), style: Theme.of(context).textTheme.bodyMedium),
      );
    }

    return Column(
      children: [
        for (final (index, one) in (each.isEmpty ? [target] : each).indexed) ...[
          if (index > 0) const SizedBox(height: 14),
          _OneTarget(target: one),
        ],
      ],
    );
  }
}

/// How much, how far, and whether that is ahead of an even pace.
class _OneTarget extends StatelessWidget {
  const _OneTarget({required this.target});

  final Map<String, dynamic> target;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final formats = Formats(strings.locale.languageCode);

    final achieved = Metric.from(target['achieved']);
    final remaining = Metric.from(target['remaining']);
    final percent = Metric.from(target['percent']);
    final pace = Metric.from(target['pace']);

    final figure = target[strings.isArabic ? 'metric_label_ar' : 'metric_label'] as String?;
    final others = ((target['without_target'] as List?) ?? const [])
        .whereType<Map>()
        .map((company) => '${company['name']}')
        .toList();

    /*
     * A target can be set and the achievement against it still be unmeasurable — a missing
     * exchange rate across companies, a dataset never read. `?? 0` answered that with a chip
     * reading 0.00% and an empty bar, so an owner who is in fact meeting a target saw a flat
     * failure, with nothing on the card saying the figure was absent rather than nil. The
     * target is real and still worth showing; the progress against it is not drawn, and the
     * card says why in the reader's own language.
     */
    final hasProgress = percent.isAvailable;
    final reached = double.tryParse('${percent.raw}') ?? 0;
    final whyNoProgress = percent.reasonText(
      strings.isArabic,
      strings.or,
      strings('metric.unavailable'),
    );
    // How far above or below an even pace, in percent: nought is exactly on it.
    final paceValue = double.tryParse('${pace.raw}') ?? 0;
    final daysElapsed = pace.meta['days_elapsed'];
    final daysTotal = pace.meta['days_total'];

    return SectionCard(
      title: figure == null
          ? strings('dashboard.target')
          : '${strings('dashboard.target')}: $figure',
      trailing: hasProgress
          // Through the same formatter as every other figure on this screen. A double's
          // `toStringAsFixed` groups nothing — a four-figure achievement printed
          // `1234.56%` where the rest of the card prints `1,234.56%` — and writes a
          // negative with a hyphen-minus, which in an Arabic line ends up at the far end of
          // the number. A negative achievement is reachable: the figure behind it resolves
          // to gross profit or net invoiced sales, either of which can be negative.
          ? StatusChip(
              '${formats.decimal(percent.decimal)}%',
              // The tone comes off the same rounded figure the chip prints, so a value that
              // reads 100.00% is never coloured as though it were short.
              tone:
                  (double.tryParse(formats.decimal(percent.decimal).replaceAll(',', '')) ?? 0) >=
                      100
                  ? PremierColors.of(context).positive
                  : PremierColors.of(context).brand,
            )
          : null,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (hasProgress)
            ProgressBar(
              percent: reached,
              tone: reached >= 100
                  ? PremierColors.of(context).positive
                  : PremierColors.of(context).brand,
              height: 10,
            )
          else
            Text(
              whyNoProgress ?? strings('metric.unavailable'),
              style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.subtle),
            ),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: MetricTile(label: strings('target.achieved'), metric: achieved, dense: true),
              ),
              Expanded(
                child: MetricTile(
                  label: strings('target.remaining'),
                  metric: remaining,
                  dense: true,
                ),
              ),
            ],
          ),
          if (pace.isAvailable) ...[
            const SizedBox(height: 6),
            Text(
              paceValue >= 0
                  ? strings('target.aheadOfPace', {'n': paceValue.toStringAsFixed(1)})
                  : strings('target.behindPace', {'n': paceValue.abs().toStringAsFixed(1)}),
              style: Theme.of(context).textTheme.bodySmall?.copyWith(
                color: paceValue >= 0
                    ? PremierColors.of(context).positive
                    : PremierColors.of(context).warning,
                fontWeight: FontWeight.w600,
              ),
            ),
          ],
          if (daysElapsed != null && daysTotal != null)
            Text(
              strings('target.daysElapsed', {'done': daysElapsed, 'total': daysTotal}),
              style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.subtle),
            ),
          if (others.isNotEmpty)
            Text(
              strings('target.withoutTarget', {
                'names': others.join(strings.isArabic ? '، ' : ', '),
              }),
              style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.subtle),
            ),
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
    return Wrap(
      spacing: 8,
      runSpacing: 8,
      children: [
        if (meta.reportingCurrency != null) StatusChip(meta.reportingCurrency!),
        StatusChip(
          strings(
            meta.taxBasis == 'including_tax' ? 'filters.includingTax' : 'filters.excludingTax',
          ),
        ),
        // Two chips, not one. `'{days} of {zone}'` read "30 of Asia/Kuwait", which is not a
        // sentence: `app.of` is the preposition from a pager ("page 2 of 9") and a timezone
        // is not a quantity anything can be 30 of. The count now goes through `plural`,
        // which grounds and isolates it, and the zone stands as the label it is.
        if (meta.days != null) ...[
          StatusChip(strings.plural('cashFlow.days', meta.days!)),
          StatusChip(Formats.businessZone),
        ],
      ],
    );
  }
}

class _DashboardSkeleton extends StatelessWidget {
  const _DashboardSkeleton();

  @override
  Widget build(BuildContext context) => ListView(
    padding: const EdgeInsets.all(16),
    children: const [
      Skeleton(height: 148, radius: 16),
      SizedBox(height: 14),
      Row(
        children: [
          Expanded(child: Skeleton(height: 92, radius: 14)),
          SizedBox(width: 10),
          Expanded(child: Skeleton(height: 92, radius: 14)),
        ],
      ),
      SizedBox(height: 10),
      Row(
        children: [
          Expanded(child: Skeleton(height: 92, radius: 14)),
          SizedBox(width: 10),
          Expanded(child: Skeleton(height: 92, radius: 14)),
        ],
      ),
      SizedBox(height: 14),
      Skeleton(height: 190, radius: 16),
    ],
  );
}
