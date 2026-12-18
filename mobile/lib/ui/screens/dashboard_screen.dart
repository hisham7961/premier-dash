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
        title: Text(strings('dashboard.title')),
        actions: [
          SearchButton(auth: widget.auth, filters: widget.filters),
          FilterButton(filters: widget.filters),
          // §43: the assistant is reachable from every main tab, not only from a menu.
          AskButton(auth: widget.auth, filters: widget.filters),
        ],
      ),
      body: AsyncView<Map<String, dynamic>>(
        key: _view,
        load: () => widget.auth.analytics.dashboard(widget.filters.query),
        skeleton: const _DashboardSkeleton(),
        builder: (context, data, state) => _body(context, data, state),
      ),
    );
  }

  Widget _body(BuildContext context, Map<String, dynamic> data, LoadState state) {
    final strings = Strings.of(context);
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
                      metric: series.current,
                      change: series.percent,
                      dense: true,
                    );
                  },
                ),
            if (margin['gross_margin_percent'] != null)
              MetricTile(
                label: strings('kpi.gross_margin_percent'),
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
            subtitle: '${meta.start ?? ''} → ${meta.end ?? ''}',
            child: TrendChart(
              points: (trend['points'] as List)
                  .whereType<Map>()
                  .map((p) => p.cast<String, dynamic>())
                  .toList(),
              currency: meta.reportingCurrency,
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
                  label: strings('kpi.${entry.key}'),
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
                StatusChip(
                  strings('range.${meta.preset ?? 'last_30_days'}'),
                  tone: PremierColors.of(context).brand,
                ),
              ],
            ),
            const SizedBox(height: 10),
            if (series.current.isAvailable)
              Row(
                crossAxisAlignment: CrossAxisAlignment.baseline,
                textBaseline: TextBaseline.alphabetic,
                children: [
                  Text(
                    series.current.currency ?? '',
                    style: Theme.of(context).textTheme.titleMedium
                        ?.copyWith(color: PremierColors.of(context).muted),
                  ),
                  const SizedBox(width: 6),
                  Flexible(
                    child: FittedBox(
                      fit: BoxFit.scaleDown,
                      alignment: AlignmentDirectional.centerStart,
                      child: MoneyText(
                        series.current.decimal,
                        decimals: series.current.decimals,
                        style: Theme.of(context).textTheme.displaySmall,
                      ),
                    ),
                  ),
                ],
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
                  MoneyText(
                    series.previous.decimal,
                    decimals: series.previous.decimals,
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                ],
              ],
            ),
            const SizedBox(height: 10),
            Text(
              strings('freshness.asOf', {
                'age': FreshnessBanners.ageLabel(strings, meta.freshness.ageSeconds),
              }),
              style: Theme.of(context).textTheme.bodySmall
                  ?.copyWith(color: PremierColors.of(context).subtle),
            ),
          ],
        ),
      ),
    );
  }
}

/// The target block: how much, how far, and whether that is ahead of an even pace.
class _TargetCard extends StatelessWidget {
  const _TargetCard({required this.target});

  final Map<String, dynamic> target;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    final goal = Metric.from(target['target']);
    final achieved = Metric.from(target['achieved']);
    final remaining = Metric.from(target['remaining']);
    final percent = Metric.from(target['percent']);
    final pace = Metric.from(target['pace']);

    if (!goal.isAvailable) {
      return SectionCard(
        title: strings('dashboard.target'),
        child: Text(strings('target.none'), style: Theme.of(context).textTheme.bodyMedium),
      );
    }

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
    final paceValue = double.tryParse('${pace.raw}') ?? 0;
    final daysElapsed = pace.meta['days_elapsed'];
    final daysTotal = pace.meta['days_total'];

    return SectionCard(
      title: strings('dashboard.target'),
      trailing: hasProgress
          ? StatusChip(
              '${reached.toStringAsFixed(2)}%',
              tone: reached >= 100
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
              paceValue >= 100
                  ? strings('target.aheadOfPace', {'n': (paceValue - 100).toStringAsFixed(1)})
                  : strings('target.behindPace', {'n': (100 - paceValue).toStringAsFixed(1)}),
              style: Theme.of(context).textTheme.bodySmall?.copyWith(
                color: paceValue >= 100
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
        if (meta.days != null)
          StatusChip('${meta.days} ${strings('app.of')} ${Formats.businessZone}'),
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
