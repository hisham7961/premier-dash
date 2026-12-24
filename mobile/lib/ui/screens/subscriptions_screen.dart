/// Subscriptions — الاشتراكات. V3 §17 on the handset.
///
/// The screen exists because recurring revenue is the one figure on this platform that Odoo
/// cannot answer on its own. Odoo holds the contracts as they stand today; it keeps no record
/// of what they were worth last month. Every movement figure here is therefore a comparison
/// of two measurements this platform took itself, and the honest presentation of that is the
/// whole design:
///
///  - Coverage is read before anything else and printed at the top when it is less than
///    whole. A reader who does not know the window was narrowed cannot judge the bridge.
///  - A period nobody observed reports a reason, never six zeroes.
///  - A growth point whose contracts could not all be converted reports no figure, and the
///    line breaks there rather than dropping to nought.
///  - Renewals need no observed history at all — they read the contract book Odoo supplies —
///    so that view answers on the first day of a mirror, and says so.
///
/// Four views over one book, matching the web screen key for key so a reader who has learned
/// one client has learned the other.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/money.dart';
import '../../core/waterfall.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/subscriptions.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/metrics.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'filter_sheet.dart';

/// Which of the four questions is on screen.
enum SubscriptionView { movement, growth, renewals, cohorts }

/// Everything the screen holds at once.
///
/// Movement and history are required: a failure in either is the screen's failure, and
/// `AsyncView` shows the proper forbidden, offline or error block for it. The other three are
/// optional — one endpoint refusing must not blank out the figures beside it — so each
/// arrives as a value or as the exception that stopped it, and its own section says which.
typedef _Answer = ({
  SubscriptionMovement movement,
  SubscriptionHistory history,
  ({SubscriptionSeries? value, ApiException? error}) series,
  ({RenewalWindow? value, ApiException? error}) renewals,
  ({SubscriptionCohorts? value, ApiException? error}) cohorts,
});

class SubscriptionsScreen extends StatefulWidget {
  const SubscriptionsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<SubscriptionsScreen> createState() => _SubscriptionsScreenState();
}

class _SubscriptionsScreenState extends State<SubscriptionsScreen> {
  SubscriptionView _view = SubscriptionView.movement;

  /// How far ahead the renewal window reaches. A week is what an owner can still act inside,
  /// a month is the default the detector uses, a quarter is as far as preparation goes.
  int _days = 30;
  static const _windows = [7, 30, 90];

  /// How the growth line is bucketed. Monthly is how a book of recurring revenue is read.
  String _grain = 'month';
  static const _grains = ['week', 'month', 'quarter'];

  final _answer = GlobalKey<AsyncViewState<_Answer>>();

  @override
  void initState() {
    super.initState();
    // The period, the companies and the currency live in the filter sheet. Without this the
    // sheet closed on a new period and every figure underneath was still the old period's.
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    super.dispose();
  }

  void _reload() => _answer.currentState?.refresh();

  void _change(VoidCallback mutate) {
    setState(mutate);
    _answer.currentState?.refresh();
  }

  /// One optional call, reduced to a value or the exception that stopped it.
  Future<({T? value, ApiException? error})> _optional<T>(Future<T> call) async {
    try {
      return (value: await call, error: null);
    } on ApiException catch (cause) {
      return (value: null, error: cause);
    }
  }

  Future<_Answer> _load() async {
    final query = widget.filters.analyticsQuery;
    final api = widget.auth.subscriptions;

    // Concurrently: five questions about one book, and the screen is not useful until it can
    // show coverage beside the figures.
    final results = await Future.wait([
      api.movement(query),
      api.history(query),
      _optional(api.series(query, grain: _grain)),
      _optional(api.renewals(query, days: _days)),
      _optional(api.cohorts(query)),
    ]);

    return (
      movement: results[0] as SubscriptionMovement,
      history: results[1] as SubscriptionHistory,
      series: results[2] as ({SubscriptionSeries? value, ApiException? error}),
      renewals: results[3] as ({RenewalWindow? value, ApiException? error}),
      cohorts: results[4] as ({SubscriptionCohorts? value, ApiException? error}),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: AppBar(
        title: ScreenTitle(strings('subscriptions.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: AsyncView<_Answer>(
        key: _answer,
        also: () => (_days, _grain),
        load: _load,
        builder: (context, loaded, state) => _Body(
          answer: loaded,
          view: _view,
          days: _days,
          windows: _windows,
          grain: _grain,
          grains: _grains,
          onView: (value) => setState(() => _view = value),
          onDays: (value) => _change(() => _days = value),
          onGrain: (value) => _change(() => _grain = value),
        ),
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({
    required this.answer,
    required this.view,
    required this.days,
    required this.windows,
    required this.grain,
    required this.grains,
    required this.onView,
    required this.onDays,
    required this.onGrain,
  });

  final _Answer answer;
  final SubscriptionView view;
  final int days;
  final List<int> windows;
  final String grain;
  final List<String> grains;
  final void Function(SubscriptionView) onView;
  final void Function(int) onDays;
  final void Function(String) onGrain;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final small = Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted);

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 32),
      children: [
        // Coverage first, and only when it is less than whole: a reader who does not know the
        // window was narrowed cannot judge anything below it.
        if (!answer.movement.coverage.covered) ...[
          _CoverageBanner(coverage: answer.movement.coverage, history: answer.history),
          const SizedBox(height: 14),
        ],

        _Headline(movement: answer.movement),
        const SizedBox(height: 16),

        _ViewChips(view: view, onView: onView),
        const SizedBox(height: 16),

        switch (view) {
          SubscriptionView.movement => _MovementView(movement: answer.movement),
          SubscriptionView.growth => _GrowthView(
            series: answer.series.value,
            error: answer.series.error,
            grain: grain,
            grains: grains,
            onGrain: onGrain,
          ),
          SubscriptionView.renewals => _RenewalsView(
            window: answer.renewals.value,
            error: answer.renewals.error,
            days: days,
            windows: windows,
            onDays: onDays,
          ),
          SubscriptionView.cohorts => _CohortsView(
            cohorts: answer.cohorts.value,
            error: answer.cohorts.error,
          ),
        },

        // Whose history this is. Said once, at the foot of every view, because a reader who
        // took it for Odoo's own record would trust it further than it deserves.
        if (answer.history.noteText(strings.isArabic) != null) ...[
          const SizedBox(height: 18),
          Text(answer.history.noteText(strings.isArabic)!, style: small),
        ],
      ],
    );
  }
}

/// What was observed, and what that leaves measurable.
class _CoverageBanner extends StatelessWidget {
  const _CoverageBanner({required this.coverage, required this.history});

  final SubscriptionCoverage coverage;
  final SubscriptionHistory history;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    // Not observing at all is a different fact from having observed too little, and it reads
    // amber rather than red: nothing is wrong, the history has simply not started.
    final ink = coverage.state == 'partial'
        ? PremierColors.of(context).warning
        : PremierColors.of(context).info;

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: ink.withValues(alpha: 0.10),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: ink.withValues(alpha: 0.32)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              UprightIcon(Icons.history_toggle_off_rounded, size: 18, color: ink),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  strings('subscriptions.coverage.${coverage.state}'),
                  style: theme.textTheme.titleSmall?.copyWith(color: ink),
                ),
              ),
            ],
          ),
          if (coverage.detailText(strings.isArabic) != null) ...[
            const SizedBox(height: 8),
            Text(coverage.detailText(strings.isArabic)!, style: theme.textTheme.bodySmall),
          ],
          // The facts behind the state, for a reader deciding whether to trust a figure: how
          // many days hold a measurement, and how many inside the span do not.
          if (coverage.daysObserved > 0 || coverage.gapDays > 0) ...[
            const SizedBox(height: 10),
            Wrap(
              spacing: 14,
              runSpacing: 6,
              children: [
                Text(
                  strings.plural('subscriptions.daysObserved', coverage.daysObserved),
                  style: theme.textTheme.bodySmall,
                ),
                if (coverage.gapDays > 0)
                  Text(
                    strings.plural('subscriptions.gapDays', coverage.gapDays),
                    style: theme.textTheme.bodySmall,
                  ),
                if (coverage.observedFrom != null)
                  Text(
                    '${strings('subscriptions.observedFrom')} \u2066${coverage.observedFrom}\u2069',
                    style: theme.textTheme.bodySmall,
                  ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

/// The one figure the screen is about: what the book is worth at the end of the period.
class _Headline extends StatelessWidget {
  const _Headline({required this.movement});

  final SubscriptionMovement movement;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    if (!movement.available) {
      return SectionCard(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(strings('subscriptions.noMovementTitle'), style: theme.textTheme.titleSmall),
            const SizedBox(height: 6),
            Text(
              movement.coverage.detailText(strings.isArabic) ??
                  strings('subscriptions.noMovementBody'),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
          ],
        ),
      );
    }

    final counts = movement.counts;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          strings('subscriptions.bridgeTitle'),
          style: theme.textTheme.labelSmall?.copyWith(color: colors.muted),
        ),
        const SizedBox(height: 4),
        MoneyText(
          movement.closing,
          currency: movement.currency,
          style: theme.textTheme.headlineMedium,
        ),
        if (movement.measuredFrom != null && movement.measuredTo != null) ...[
          const SizedBox(height: 6),
          Text(
            strings('subscriptions.measuredBetween', {
              'from': '\u2066${movement.measuredFrom}\u2069',
              'to': '\u2066${movement.measuredTo}\u2069',
            }),
            style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
          ),
        ],
        if ((counts['closing'] ?? 0) > 0) ...[
          const SizedBox(height: 8),
          Text(
            strings.plural('subscriptions.contracts', counts['closing'] ?? 0),
            style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
          ),
        ],
      ],
    );
  }
}

class _ViewChips extends StatelessWidget {
  const _ViewChips({required this.view, required this.onView});

  final SubscriptionView view;
  final void Function(SubscriptionView) onView;

  static const _keys = {
    SubscriptionView.movement: 'subscriptions.view.movement',
    SubscriptionView.growth: 'subscriptions.view.growth',
    SubscriptionView.renewals: 'subscriptions.view.renewals',
    SubscriptionView.cohorts: 'subscriptions.view.cohorts',
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    // Four Arabic labels do not fit a segmented control at 375 points, and a segmented
    // control that overflows is one a reader cannot reach the last segment of.
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: Row(
        children: [
          for (final entry in _keys.entries)
            Padding(
              padding: const EdgeInsetsDirectional.only(end: 8),
              child: ChoiceChip(
                label: Text(strings(entry.value)),
                selected: entry.key == view,
                onSelected: (_) => onView(entry.key),
              ),
            ),
        ],
      ),
    );
  }
}

/// The bridge: opening, what was added, what was lost, closing.
class _MovementView extends StatelessWidget {
  const _MovementView({required this.movement});

  final SubscriptionMovement movement;

  /// The rates the server published, in the order they are read: how much of the opening book
  /// survived, how much it is worth now, and the two churns.
  static const _rateOrder = [
    'gross_revenue_retention',
    'net_revenue_retention',
    'revenue_churn',
    'customer_churn',
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    if (!movement.available) {
      // The headline already said it cannot be measured and why; repeating it here would be
      // the same sentence twice on one screen.
      return const SizedBox.shrink();
    }

    final decimals = decimalsOf(movement.steps.map((s) => s.amount));
    final rates = [
      for (final key in _rateOrder)
        if (movement.rates.containsKey(key)) (key: key, value: movement.rates[key]),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SectionCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                strings('subscriptions.bridgeSubtitle'),
                style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
              const SizedBox(height: 14),
              _Bridge(movement: movement, decimals: decimals),
              const SizedBox(height: 12),
              // Whether the drawing's own walk met the published closing figure. The server
              // publishes its verdict too; they are the same question asked twice, and a
              // reader is entitled to see the answer rather than trust it.
              Row(
                children: [
                  UprightIcon(
                    movement.reconciles
                        ? Icons.check_circle_outline_rounded
                        : Icons.error_outline_rounded,
                    size: 16,
                    color: movement.reconciles
                        ? PremierColors.of(context).positive
                        : PremierColors.of(context).warning,
                  ),
                  const SizedBox(width: 6),
                  Expanded(
                    child: Text(
                      strings(
                        movement.reconciles
                            ? 'subscriptions.reconciles'
                            : 'subscriptions.doesNotReconcile',
                      ),
                      style: theme.textTheme.bodySmall?.copyWith(
                        color: movement.reconciles
                            ? colors.muted
                            : PremierColors.of(context).warning,
                      ),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),

        // The card stands while the rates are WITHHELD as well as while they are measured:
        // dropping it would leave the reader with nothing where four figures were, which is the
        // one thing the owner's decision of 2026-12-19 rules out. The sentence below the rows
        // says why they are dashes, naming the count of renewals the mirror could not match.
        if (rates.isNotEmpty || movement.ratesWithheld) ...[
          const SizedBox(height: 14),
          SectionCard(
            title: strings('subscriptions.ratesTitle'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                for (final rate in rates)
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 5),
                    child: Row(
                      children: [
                        Expanded(
                          child: Text(
                            strings('subscriptions.rate.${rate.key}'),
                            style: theme.textTheme.bodyMedium,
                          ),
                        ),
                        // A rate whose denominator was nought is a dash, not nought per cent:
                        // a period that opened with no subscriptions has no retention, and a
                        // hundred per cent of nothing is not an answer.
                        MoneyText(
                          rate.value,
                          percent: true,
                          decimals: 1,
                          style: theme.textTheme.bodyMedium,
                        ),
                      ],
                    ),
                  ),
                if (movement.ratesReasonText(strings.isArabic) case final String why)
                  Padding(
                    padding: const EdgeInsets.only(top: 8),
                    child: Text(
                      why,
                      style: theme.textTheme.bodySmall?.copyWith(color: colors.warning),
                    ),
                  ),
              ],
            ),
          ),
        ],

        if (movement.unconvertible.isNotEmpty) ...[
          const SizedBox(height: 14),
          _Unconvertible(currencies: movement.unconvertible),
        ],

        if (movement.basisText(strings.isArabic) != null) ...[
          const SizedBox(height: 14),
          Text(
            movement.basisText(strings.isArabic)!,
            style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
          ),
        ],
      ],
    );
  }
}

/// A horizontal waterfall: six bars, each standing where the running figure leaves it.
///
/// Horizontal rather than vertical because a phone has width to spare and height to save, and
/// because the step labels are words — "Contraction", "انكماش" — which read along a row and
/// not under a column.
class _Bridge extends StatelessWidget {
  const _Bridge({required this.movement, required this.decimals});

  final SubscriptionMovement movement;
  final int decimals;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    final walked = walk([
      for (final step in movement.steps)
        (
          key: step.key,
          amount: step.amount == null ? null : double.tryParse(step.amount!),
          sign: step.sign,
        ),
    ]);

    // The scale every bar is drawn against: the furthest right anything reaches.
    final reach = walked
        .map((s) => s.to ?? 0)
        .fold<double>(0, (high, value) => value > high ? value : high);
    final scale = reach <= 0 ? 1.0 : reach;

    return Column(
      children: [
        for (var index = 0; index < walked.length; index++)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 4),
            child: Semantics(
              label:
                  '${strings('subscriptions.bridge.${walked[index].key}')}: '
                  '${movement.steps[index].amount ?? strings('metric.noData')}',
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          strings('subscriptions.bridge.${walked[index].key}'),
                          style: walked[index].sign == 0
                              ? theme.textTheme.labelLarge
                              : theme.textTheme.bodyMedium,
                        ),
                      ),
                      if ((movement.steps[index].count ?? 0) > 0) ...[
                        Text(
                          Formats(Localizations.localeOf(context).languageCode)
                              .count(movement.steps[index].count ?? 0),
                          style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
                          textDirection: TextDirection.ltr,
                        ),
                        const SizedBox(width: 10),
                      ],
                      MoneyText(
                        movement.steps[index].amount,
                        decimals: decimals,
                        signed: walked[index].sign != 0,
                        style: theme.textTheme.bodyMedium,
                      ),
                    ],
                  ),
                  const SizedBox(height: 4),
                  _BridgeBar(step: walked[index], scale: scale),
                ],
              ),
            ),
          ),
      ],
    );
  }
}

class _BridgeBar extends StatelessWidget {
  const _BridgeBar({required this.step, required this.scale});

  final WalkedStep step;
  final double scale;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);

    final tone = switch (step.sign) {
      0 => PremierColors.of(context).brand,
      > 0 => PremierColors.of(context).positive,
      _ => PremierColors.of(context).negative,
    };

    return LayoutBuilder(
      builder: (context, box) {
        final width = box.maxWidth;

        // A step with no measurement gets no bar — a rule, not a rounding: the track is left
        // empty so the row reads as unmeasured rather than as nought.
        if (step.base == null || step.span == null) {
          return Container(
            height: 8,
            decoration: BoxDecoration(
              color: colors.subtle.withValues(alpha: 0.18),
              borderRadius: BorderRadius.circular(4),
            ),
          );
        }

        final start = (step.base! / scale).clamp(0.0, 1.0) * width;
        // A move too small to see is still a move: a hairline says it happened.
        final length = ((step.span! / scale).clamp(0.0, 1.0) * width).clamp(
          step.span! > 0 ? 2.0 : 0.0,
          width,
        );

        return SizedBox(
          height: 8,
          child: Stack(
            children: [
              Positioned.fill(
                child: Container(
                  decoration: BoxDecoration(
                    color: colors.subtle.withValues(alpha: 0.10),
                    borderRadius: BorderRadius.circular(4),
                  ),
                ),
              ),
              PositionedDirectional(
                start: start.isFinite ? start : 0,
                child: Container(
                  width: length.isFinite ? length : 0,
                  height: 8,
                  decoration: BoxDecoration(color: tone, borderRadius: BorderRadius.circular(4)),
                ),
              ),
            ],
          ),
        );
      },
    );
  }
}

/// What the book has been worth, at every date this platform looked.
class _GrowthView extends StatelessWidget {
  const _GrowthView({
    required this.series,
    required this.error,
    required this.grain,
    required this.grains,
    required this.onGrain,
  });

  final SubscriptionSeries? series;
  final ApiException? error;
  final String grain;
  final List<String> grains;
  final void Function(String) onGrain;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final answer = series;

    if (answer == null) {
      return StateBlock(state: error?.isForbidden == true ? LoadState.forbidden : LoadState.error);
    }

    final points = [
      for (final point in answer.points)
        {'bucket': point.on, 'value': point.amount, 'count': point.subscriptions},
    ];
    final decimals = decimalsOf(answer.points.map((p) => p.amount));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _GrainChips(grain: grain, grains: grains, onGrain: onGrain),
        const SizedBox(height: 14),

        SectionCard(
          title: strings('subscriptions.growthTitle'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                strings('subscriptions.growthSubtitle'),
                style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
              const SizedBox(height: 12),
              // TrendChart leaves a null figure out of the line rather than plotting it at
              // nought, which is the whole reason an unconvertible point can be drawn at all.
              if (answer.points.length > 1)
                TrendChart(
                  points: points,
                  currency: answer.currency,
                  decimals: answer.currencyDecimals,
                  grain: answer.grain,
                )
              else
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 18),
                  child: Text(
                    answer.coverage.detailText(strings.isArabic) ??
                        strings('subscriptions.noMovementBody'),
                    style: theme.textTheme.bodySmall,
                  ),
                ),
            ],
          ),
        ),

        // The figures themselves, under the line. A chart is how a shape is read; a table is
        // how a figure is read, and an owner does both on this screen.
        if (answer.points.isNotEmpty) ...[
          const SizedBox(height: 14),
          SectionCard(
            child: Column(
              children: [
                for (final point in answer.points)
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 5),
                    child: Row(
                      children: [
                        Expanded(
                          child: Text(
                            point.on,
                            style: theme.textTheme.bodyMedium,
                            textDirection: TextDirection.ltr,
                          ),
                        ),
                        if (point.subscriptions > 0) ...[
                          Text(
                            Formats(Localizations.localeOf(context).languageCode)
                                .count(point.subscriptions),
                            style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
                            textDirection: TextDirection.ltr,
                          ),
                          const SizedBox(width: 10),
                        ],
                        MoneyText(
                          point.amount,
                          currency: answer.currency,
                          decimals: decimals,
                          style: theme.textTheme.bodyMedium,
                        ),
                      ],
                    ),
                  ),
              ],
            ),
          ),
        ],

        if (answer.unconvertible.isNotEmpty) ...[
          const SizedBox(height: 14),
          for (final currency in answer.unconvertible)
            Padding(
              padding: const EdgeInsets.only(bottom: 6),
              child: Text(
                strings('subscriptions.growthUnconvertible', {
                  'n': currency.subscriptions,
                  'currency': currency.currency,
                }),
                style: theme.textTheme.bodySmall?.copyWith(
                  color: PremierColors.of(context).warning,
                ),
              ),
            ),
        ],

        if (answer.basisText(strings.isArabic) != null) ...[
          const SizedBox(height: 10),
          Text(
            answer.basisText(strings.isArabic)!,
            style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
          ),
        ],
      ],
    );
  }
}

class _GrainChips extends StatelessWidget {
  const _GrainChips({required this.grain, required this.grains, required this.onGrain});

  final String grain;
  final List<String> grains;
  final void Function(String) onGrain;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: Row(
        children: [
          for (final option in grains)
            Padding(
              padding: const EdgeInsetsDirectional.only(end: 8),
              child: ChoiceChip(
                label: Text(strings('grain.$option')),
                selected: option == grain,
                onSelected: (_) => onGrain(option),
              ),
            ),
        ],
      ),
    );
  }
}

/// What falls due next.
///
/// The one view here that needs no observed history: it reads the contract book Odoo
/// supplies, so it answers on the first day of a mirror.
class _RenewalsView extends StatelessWidget {
  const _RenewalsView({
    required this.window,
    required this.error,
    required this.days,
    required this.windows,
    required this.onDays,
  });

  final RenewalWindow? window;
  final ApiException? error;
  final int days;
  final List<int> windows;
  final void Function(int) onDays;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final answer = window;

    if (answer == null) {
      return StateBlock(state: error?.isForbidden == true ? LoadState.forbidden : LoadState.error);
    }

    final decimals = decimalsOf([
      answer.total,
      answer.overdueTotal,
      ...answer.renewals.map((r) => r.monthly),
      ...answer.overdueRenewals.map((r) => r.monthly),
    ]);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(strings('subscriptions.withinDays'), style: theme.textTheme.labelSmall),
        const SizedBox(height: 8),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: Row(
            children: [
              for (final option in windows)
                Padding(
                  padding: const EdgeInsetsDirectional.only(end: 8),
                  child: ChoiceChip(
                    label: Text(strings.plural('subscriptions.days', option)),
                    selected: option == days,
                    onSelected: (_) => onDays(option),
                  ),
                ),
            ],
          ),
        ),
        const SizedBox(height: 14),

        // Four figures about the window, before the list of what makes them up.
        SectionCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                strings('subscriptions.renewalsDue'),
                style: theme.textTheme.labelSmall?.copyWith(color: colors.muted),
              ),
              const SizedBox(height: 2),
              MoneyText(
                answer.total,
                currency: answer.currency,
                decimals: decimals,
                style: theme.textTheme.headlineSmall,
              ),
              const SizedBox(height: 10),
              Wrap(
                spacing: 16,
                runSpacing: 6,
                children: [
                  // Grouped, like every other count on this screen. A four-figure renewal
                  // count read `1441` beside figures that read `1,441`.
                  _Fact(
                    label: strings('subscriptions.renewalsCount'),
                    value: _counts(context).count(answer.count),
                  ),
                  _Fact(
                    label: strings('subscriptions.renewalsCustomers'),
                    value: _counts(context).count(answer.customers),
                  ),
                  // The backlog, beside the window and not inside it: a billing date Odoo has
                  // left in the past is not something that bills in the next thirty days, so
                  // neither the headline amount nor the count above includes it.
                  if (answer.overdue > 0)
                    _Fact(
                      label: strings('subscriptions.renewalsOverdue'),
                      value: _counts(context).count(answer.overdue),
                      tone: PremierColors.of(context).warning,
                    ),
                ],
              ),
              if (answer.overdue > 0) ...[
                const SizedBox(height: 6),
                Row(
                  children: [
                    Text(
                      '${strings('subscriptions.renewalsOverdueDue')} ',
                      style: theme.textTheme.labelSmall?.copyWith(color: colors.muted),
                    ),
                    MoneyText(
                      answer.overdueTotal,
                      currency: answer.currency,
                      decimals: decimals,
                      style: theme.textTheme.bodySmall?.copyWith(
                        color: PremierColors.of(context).warning,
                      ),
                    ),
                  ],
                ),
              ],
            ],
          ),
        ),

        const SizedBox(height: 14),
        if (answer.renewals.isEmpty)
          Text(
            strings('subscriptions.noRenewals'),
            style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
          )
        else
          // A table on a phone becomes a list of rows whose two figures that matter are
          // visible without opening anything: who, and when.
          SectionCard(
            child: Column(
              children: [
                for (var index = 0; index < answer.renewals.length; index++) ...[
                  if (index > 0) const Divider(height: 18),
                  _RenewalRow(
                    renewal: answer.renewals[index],
                    currency: answer.currency,
                    decimals: decimals,
                  ),
                ],
              ],
            ),
          ),

        // The backlog's own rows. Published apart from the window by the endpoint, and rendered
        // apart here, so nothing Odoo has left behind leaves the screen.
        if (answer.overdueRenewals.isNotEmpty) ...[
          const SizedBox(height: 14),
          Text(
            strings('subscriptions.renewalsOverdueTitle'),
            style: theme.textTheme.labelSmall?.copyWith(color: colors.muted),
          ),
          const SizedBox(height: 8),
          SectionCard(
            child: Column(
              children: [
                for (var index = 0; index < answer.overdueRenewals.length; index++) ...[
                  if (index > 0) const Divider(height: 18),
                  _RenewalRow(
                    renewal: answer.overdueRenewals[index],
                    currency: answer.currency,
                    decimals: decimals,
                  ),
                ],
              ],
            ),
          ),
        ],

        if (answer.unconvertible.isNotEmpty) ...[
          const SizedBox(height: 14),
          _Unconvertible(currencies: answer.unconvertible),
        ],

        if (answer.noteText(strings.isArabic) != null) ...[
          const SizedBox(height: 12),
          Text(
            answer.noteText(strings.isArabic)!,
            style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
          ),
        ],
      ],
    );
  }
}

class _RenewalRow extends StatelessWidget {
  const _RenewalRow({required this.renewal, required this.currency, required this.decimals});

  final UpcomingRenewal renewal;
  final String? currency;
  final int decimals;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(renewal.customer, style: theme.textTheme.bodyMedium),
              const SizedBox(height: 2),
              FactsLine([
                if (renewal.plan != null && renewal.plan!.isNotEmpty) renewal.plan!,
                '\u2066${renewal.dueOn}\u2069',
              ], style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle)),
            ],
          ),
        ),
        const SizedBox(width: 10),
        Column(
          crossAxisAlignment: CrossAxisAlignment.end,
          children: [
            MoneyText(
              renewal.monthly,
              currency: currency,
              decimals: decimals,
              style: theme.textTheme.bodyMedium,
            ),
            const SizedBox(height: 2),
            // A date already past is a fact about the contract, mirrored as Odoo holds it —
            // so it is named rather than hidden, and it is a word as well as a colour.
            if (renewal.daysUntil != null)
              Text(
                renewal.overdue
                    ? strings('subscriptions.renewalsOverdue')
                    : strings.plural('subscriptions.days', renewal.daysUntil!),
                style: theme.textTheme.bodySmall?.copyWith(
                  color: renewal.overdue ? PremierColors.of(context).warning : colors.subtle,
                ),
              ),
          ],
        ),
      ],
    );
  }
}

/// How long customers stay.
class _CohortsView extends StatelessWidget {
  const _CohortsView({required this.cohorts, required this.error});

  final SubscriptionCohorts? cohorts;
  final ApiException? error;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final answer = cohorts;

    if (answer == null) {
      return StateBlock(state: error?.isForbidden == true ? LoadState.forbidden : LoadState.error);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SectionCard(
          title: strings('subscriptions.retentionTitle'),
          child: answer.hasCohorts
              ? _CohortGrid(cohorts: answer)
              : Text(
                  strings('subscriptions.noCohorts'),
                  style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                ),
        ),
        if (answer.retentionText(strings.isArabic) != null) ...[
          const SizedBox(height: 10),
          Text(
            answer.retentionText(strings.isArabic)!,
            style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
          ),
        ],

        const SizedBox(height: 14),
        SectionCard(
          title: strings('subscriptions.lifetimeTitle'),
          child: answer.hasLifetime
              ? Column(
                  children: [
                    if (answer.completedMeanDays != null)
                      _Measure(
                        label: strings('subscriptions.lifetimeCompleted'),
                        value: answer.completedMeanDays,
                        // The count is the figure's own caveat: an average of three finished
                        // contracts is an average of three finished contracts.
                        note: strings.plural(
                          'subscriptions.contracts',
                          answer.completedSubscriptions,
                        ),
                      ),
                    if (answer.completedMedianDays != null)
                      _Measure(
                        label: strings('subscriptions.lifetimeMedian'),
                        value: answer.completedMedianDays,
                      ),
                    if (answer.runningMeanDays != null)
                      _Measure(
                        label: strings('subscriptions.lifetimeRunning'),
                        value: answer.runningMeanDays,
                        note: strings.plural(
                          'subscriptions.contracts',
                          answer.runningSubscriptions,
                        ),
                      ),
                  ],
                )
              : Text(
                  strings('subscriptions.noLifetime'),
                  style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                ),
        ),
        if (answer.lifetimeText(strings.isArabic) != null) ...[
          const SizedBox(height: 10),
          Text(
            answer.lifetimeText(strings.isArabic)!,
            style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
          ),
        ],
      ],
    );
  }
}

/// The cohort table: one row per starting month, one column per month after it.
///
/// A grid is the one shape this answer has, so it scrolls sideways rather than being folded
/// into something a phone fits — a retention curve read a row at a time is not a cohort
/// table, it is six unrelated percentages.
///
/// **The cohort column does not scroll with the months.** It used to: every column, the row
/// headers included, sat inside the one horizontal scroll view, so on a 390 pt screen with a
/// twelve-month horizon the label naming the row left the viewport well before the later months
/// arrived and a retention figure was read without knowing whose it was — the cells lost their
/// subject exactly when the scroll the grid depends on was used.
///
/// So the cohort and started columns are a fixed table of their own beside the scrolling one.
/// The two share [_headingHeight], [_rowMinHeight] and [_rowMaxHeight] and are both built from
/// `cohorts.cohorts` in the same order, which is what keeps row three on the left beside row
/// three on the right. A `Row` lays the two out in the reading direction, so the pinned pair sits
/// on the leading side — the right-hand side in Arabic — without any explicit side being named.
class _CohortGrid extends StatelessWidget {
  const _CohortGrid({required this.cohorts});

  final SubscriptionCohorts cohorts;

  /// Shared by both tables, so the rows of one line up with the rows of the other.
  static const double _headingHeight = 36;

  static const double _rowMinHeight = 34;

  static const double _rowMaxHeight = 40;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final head = Theme.of(context).textTheme.labelSmall;
    final counts = Formats(Localizations.localeOf(context).languageCode);

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        // Pinned: who the row is about, and how many started.
        DataTable(
          headingRowHeight: _headingHeight,
          dataRowMinHeight: _rowMinHeight,
          dataRowMaxHeight: _rowMaxHeight,
          horizontalMargin: 0,
          columnSpacing: 18,
          columns: [
            DataColumn(label: Text(strings('subscriptions.column.cohort'), style: head)),
            DataColumn(label: Text(strings('subscriptions.column.started'), style: head)),
          ],
          rows: [
            for (final cohort in cohorts.cohorts)
              DataRow(
                cells: [
                  DataCell(Text(cohort.cohort, textDirection: TextDirection.ltr)),
                  DataCell(
                    Text(counts.count(cohort.subscriptions), textDirection: TextDirection.ltr),
                  ),
                ],
              ),
          ],
        ),
        // The join between the pinned pair and the scrolling months.
        const SizedBox(width: 14),
        // Scrolling: one column per month of the horizon.
        Flexible(
          child: SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: DataTable(
              headingRowHeight: _headingHeight,
              dataRowMinHeight: _rowMinHeight,
              dataRowMaxHeight: _rowMaxHeight,
              horizontalMargin: 0,
              columnSpacing: 18,
              columns: [
                for (final month in cohorts.months)
                  DataColumn(
                    label: Text(strings('subscriptions.monthN', {'n': month}), style: head),
                  ),
              ],
              rows: [
                for (final cohort in cohorts.cohorts)
                  DataRow(
                    cells: [
                      for (final month in cohorts.months)
                        DataCell(_CohortCell(period: cohort.at(month))),
                    ],
                  ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

/// One cell of the cohort table.
///
/// Three states, and the difference between the last two is the point of the whole screen:
/// a month that has not arrived, a month nobody observed, and a measured retention. The first
/// two both print a dash — a nought here would say the cohort left in a month when nothing was
/// being measured — and the unobserved one says so to a screen reader.
class _CohortCell extends StatelessWidget {
  const _CohortCell({required this.period});

  final CohortPeriod? period;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    final measured = period;
    if (measured == null) {
      return Text('—', style: TextStyle(color: colors.subtle));
    }

    if (!measured.observed || measured.retentionPercent == null) {
      return Semantics(
        label: strings('subscriptions.coverage.not_covered'),
        child: Text('—', style: TextStyle(color: colors.subtle)),
      );
    }

    return Semantics(
      label: measured.stillBilling == null
          ? null
          : strings.plural('subscriptions.stillBilling', measured.stillBilling!),
      child: MoneyText(
        measured.retentionPercent,
        percent: true,
        decimals: 0,
        style: theme.textTheme.bodySmall?.copyWith(color: colors.text),
      ),
    );
  }
}

/// Currencies no rate could convert, and how many contracts sit in each.
///
/// Printed rather than folded away: a total that silently left out four contracts in dirhams
/// is a total an owner would act on.
class _Unconvertible extends StatelessWidget {
  const _Unconvertible({required this.currencies});

  final List<UnconvertibleCurrency> currencies;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: PremierColors.of(context).warning.withValues(alpha: 0.10),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: PremierColors.of(context).warning.withValues(alpha: 0.32)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            strings('subscriptions.unconvertibleTitle'),
            style: theme.textTheme.titleSmall?.copyWith(color: PremierColors.of(context).warning),
          ),
          const SizedBox(height: 6),
          for (final currency in currencies)
            Text(
              [
                strings.plural('subscriptions.unconvertibleLine', currency.subscriptions, {
                  'currency': currency.currency,
                }),
                if (currency.amount != null)
                  Formats(strings.locale.languageCode)
                      .decimal(Decimal.tryParse(currency.amount!), places: currency.places),
              ].join(': '),
              style: theme.textTheme.bodySmall,
            ),
        ],
      ),
    );
  }
}

class _Fact extends StatelessWidget {
  const _Fact({required this.label, required this.value, this.tone});

  final String label;
  final String value;
  final Color? tone;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: theme.textTheme.labelSmall?.copyWith(color: colors.muted)),
        const SizedBox(height: 2),
        Text(
          value,
          style: theme.textTheme.titleSmall?.copyWith(
            color: tone ?? colors.text,
            fontFeatures: const [FontFeature.tabularFigures()],
          ),
          textDirection: TextDirection.ltr,
        ),
      ],
    );
  }
}

class _Measure extends StatelessWidget {
  const _Measure({required this.label, required this.value, this.note});

  final String label;
  final String? value;

  /// What the figure rests on, under it. A caveat beside a figure is read; the same caveat in
  /// a paragraph at the foot of the card is not.
  final String? note;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(label, style: theme.textTheme.bodyMedium),
                if (note != null) ...[
                  const SizedBox(height: 2),
                  Text(note!, style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle)),
                ],
              ],
            ),
          ),
          const SizedBox(width: 10),
          // Days, which is what Odoo's own start and end dates measure. Converting them to
          // months here would be a figure this platform made up out of one it was given.
          Text(
            Strings.of(context).plural('subscriptions.days', _wholeDays(value), {'n': value}),
            style: theme.textTheme.bodyMedium?.copyWith(
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
            textDirection: TextDirection.ltr,
          ),
        ],
      ),
    );
  }

  /// Which plural shape the figure takes. "1.0 days" is wrong in English and worse in Arabic,
  /// where one, two, a few and many each inflect differently, so the shape is chosen from the
  /// whole part while the figure itself is printed to the decimal the server sent.
  static int _wholeDays(String? raw) {
    final value = Decimal.tryParse(raw);
    if (value == null) return 0;
    final (whole, _) = value.split();
    return int.tryParse(whole) ?? 0;
  }
}

/// The count formatter for the locale on screen.
Formats _counts(BuildContext context) => Formats(Localizations.localeOf(context).languageCode);
