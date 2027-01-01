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
///  - Renewals need no observed history at all: they read the contract book Odoo supplies, so
///    they answer on the first day of a mirror, and lead the page until there is a movement.
///
/// It is one page: what the book is worth and what moved it, what comes due, how it grew, and how long customers stay.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../../models/subscriptions.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart' show ProseText, ScreenTitle;
import '../widgets/states.dart';
import 'filter_sheet.dart';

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

/// A rate says one place: what stands behind it is a part of a hundred, and no money.
const _places = 1;

class SubscriptionsScreen extends StatefulWidget {
  const SubscriptionsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<SubscriptionsScreen> createState() => _SubscriptionsScreenState();
}

class _SubscriptionsScreenState extends State<SubscriptionsScreen> {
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
  Widget build(BuildContext context) => CenterLight(
    HouseCenter.customers,
    child: Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(Strings.of(context)('subscriptions.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: AsyncView<_Answer>(
        key: _answer,
        also: () => (_days, _grain),
        skeleton: const PageShape(hasDrawing: true),
        load: _load,
        builder: (context, loaded, state) => _page(context, loaded),
      ),
    ),
  );

  Widget _page(BuildContext context, _Answer answer) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final movement = answer.movement;
    final coverage = movement.coverage;
    final (series, renewals, cohorts) = (
      answer.series.value,
      answer.renewals.value,
      answer.cohorts.value,
    );
    // The book and what renews in the window leave out different contracts: each says which are its own.
    final apart = [for (final one in movement.unconvertible) _outside(strings, one)];
    final unrenewed = [
      for (final one in renewals?.unconvertible ?? const <UnconvertibleCurrency>[])
        _outside(strings, one),
    ];
    final notes = <String>{
      if (movement.available) strings('subscriptions.bridgeSubtitle'),
      if (movement.available) ?movement.basisText(arabic),
      if ((series?.points.length ?? 0) > 1) strings('subscriptions.growthSubtitle'),
      ?series?.basisText(arabic),
      ?renewals?.noteText(arabic),
      ?cohorts?.retentionText(arabic),
      ?cohorts?.lifetimeText(arabic),
      ?answer.history.noteText(arabic),
    };
    final formats = Formats(strings.locale.languageCode);
    // How many days hold a measurement, how many between them do not, and since when.
    final observed = coverage.daysObserved == 0 && coverage.gapDays == 0
        ? null
        : [
            strings.plural('subscriptions.daysObserved', coverage.daysObserved),
            if (coverage.gapDays > 0) strings.plural('subscriptions.gapDays', coverage.gapDays),
            if (coverage.observedFrom case final from?)
              '${strings('subscriptions.observedFrom')} ${formats.date(from)}',
          ].join(' · ');
    final due = _Due(
      renewals,
      error: answer.renewals.error,
      days: _days,
      windows: _windows,
      onDays: (value) => _change(() => _days = value),
      leads: !movement.available,
    );

    // Which of the two parts that follow those who began cannot be told yet.
    // One that was refused or failed says that, not that there is nothing to follow.
    final isUntold = cohorts == null && !movement.available && answer.cohorts.error == null;
    final missing = [
      if (cohorts != null && !cohorts.hasCohorts || isUntold)
        (strings('subscriptions.retentionTitle'), strings('subscriptions.noCohorts')),
      if (cohorts != null && !cohorts.hasLifetime || isUntold)
        (strings('subscriptions.lifetimeTitle'), strings('subscriptions.noLifetime')),
    ];

    return PageBody(
      hasSides: true,
      cautions: [
        // Less than the whole was observed. It is said before the figures are relied on.
        // Where nothing can be measured yet, the piece that says so tells it, and no line stands above it.
        if (!coverage.covered && movement.available)
          Caution(
            title: strings('subscriptions.coverage.${coverage.state}'),
            sign: Signs.history,
            news: coverage.state == 'partial' ? News.watch : News.calm,
            points: [?coverage.detailText(arabic), ?observed],
          ),
        // A total that left out four contracts in dirhams without a word is a total somebody would act on.
        for (final (whose, lines) in [
          ('subscriptions.view.movement', apart),
          ('subscriptions.view.renewals', unrenewed),
        ])
          if (lines.isNotEmpty)
            Caution(
              title: '${strings('subscriptions.unconvertibleTitle')} · ${strings(whose)}',
              points: lines,
            ),
      ],
      pieces: [
        Sides([
          if (movement.available) _Book(movement) else due,
          if (movement.available) Aside(due),
          if (!movement.available)
            Aside(
              _Unmeasured([
                if (!coverage.covered) strings('subscriptions.coverage.${coverage.state}'),
                if (!coverage.covered) ?coverage.detailText(arabic),
                ?observed,
              ], missing),
            ),
          // One day makes no course, and still says what the book was worth on it. Once a longer step was chosen the
          // choice stays in reach, whatever it leaves.
          if (series != null &&
              (series.points.isNotEmpty ||
                  _grain != 'month' ||
                  movement.available ||
                  series.unconvertible.isNotEmpty))
            _Growth(
              series,
              grain: _grain,
              grains: _grains,
              onGrain: (value) => _change(() => _grain = value),
            )
          else if (answer.series.error case final error?)
            _Refused(strings('subscriptions.growthTitle'), error),
          if (movement.available && (movement.rates.isNotEmpty || movement.ratesWithheld))
            Aside(_Rates(movement)),
          if (cohorts != null && cohorts.hasCohorts)
            _Cohorts(cohorts)
          else if (answer.cohorts.error case final error?)
            _Refused(strings('subscriptions.retentionTitle'), error),
          if (cohorts != null && cohorts.hasLifetime) Aside(_Lifetime(cohorts)),
          if (movement.available && missing.isNotEmpty)
            Aside(
              Tile(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [for (final (name, why) in missing) EntryRow(name: name, about: why)],
                ),
              ),
            ),
          // Whose history this is, and how each part is counted. Whoever took it for Odoo's own record would trust it
          // further than it deserves.
          if (notes.isNotEmpty)
            Aside(
              Tile(
                child: FoldRow(
                  name: strings('statistics.howCounted'),
                  within: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.two,
                    children: [
                      for (final note in notes) ProseText(note, style: context.type.bodySmall),
                    ],
                  ),
                ),
              ),
            ),
        ]),
      ],
    );
  }

  static String _outside(Strings strings, UnconvertibleCurrency one) => [
    strings.plural('subscriptions.unconvertibleLine', one.subscriptions, {
      'currency': one.currency,
    }),
    if (one.amount != null)
      Formats(strings.locale.languageCode)
          .decimal(Decimal.tryParse(one.amount!), places: one.places),
  ].join(': ');
}

/// An amount of this page: they come as bare strings with the currency beside them.
Metric _money(String? amount, String? currency, [int? decimals]) => amount == null
    ? Metric.missing
    : Metric(
        state: MetricState.ok,
        raw: amount,
        currency: currency,
        decimals: decimals ?? decimalsOf([amount]),
      );

/// What the book is worth at the end of the period, and what brought it there from where it began.
class _Book extends StatelessWidget {
  const _Book(this.movement);

  final SubscriptionMovement movement;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final steps = movement.steps;
    final decimals = decimalsOf(steps.map((one) => one.amount));

    return LeadTile(
      name: strings('subscriptions.bridgeTitle'),
      about: formats.facts([
        if (movement.measuredFrom != null && movement.measuredTo != null)
          strings('subscriptions.measuredBetween', {
            'from': formats.date(movement.measuredFrom),
            'to': formats.date(movement.measuredTo),
          }),
        if (movement.counts['closing'] case final count? when count > 0)
          strings.plural('subscriptions.contracts', count),
      ]),
      metric: _money(movement.closing, movement.currency, decimals),
      matter: (hues) => hues.violet,
      drawing: Falls(
        [
          for (final (at, step) in steps.indexed)
            Fall(
              strings('subscriptions.bridge.${step.key}'),
              step.amount == null
                  ? null
                  : Decimal.tryParse(step.sign < 0 ? '-${step.amount}' : step.amount!),
              kind: at == 0
                  ? FallKind.total
                  : at == steps.length - 1
                  ? FallKind.net
                  : FallKind.step,
              about: (step.count ?? 0) > 0
                  ? strings.plural('subscriptions.contracts', step.count!)
                  : null,
            ),
        ],
        says: strings('subscriptions.bridgeTitle'),
        measure: Measure(decimals: decimals),
      ),
      // Whether the parts met the closing figure: whoever reads is entitled to the answer.
      foot: NewsMark(
        strings(
          movement.reconciles ? 'subscriptions.reconciles' : 'subscriptions.doesNotReconcile',
        ),
        news: movement.reconciles ? News.good : News.watch,
        isQuiet: movement.reconciles,
      ),
    );
  }
}

/// What comes due next: the one part that needs no history, for it reads the contract book Odoo supplies.
class _Due extends StatelessWidget {
  const _Due(
    this.window, {
    required this.error,
    required this.days,
    required this.windows,
    required this.onDays,
    required this.leads,
  });

  final RenewalWindow? window;
  final ApiException? error;
  final int days;
  final List<int> windows;
  final ValueChanged<int> onDays;
  final bool leads;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final answer = window;
    if (answer == null) return _Refused(strings('subscriptions.view.renewals'), error);

    final decimals = decimalsOf([
      answer.total,
      answer.overdueTotal,
      for (final one in [...answer.renewals, ...answer.overdueRenewals]) one.monthly,
    ]);
    Widget row(UpcomingRenewal one) => EntryRow(
      name: one.customer,
      about: formats.facts([formats.date(one.dueOn), one.plan]),
      figure: Figure(_money(one.monthly, answer.currency, decimals)),
      under: one.overdue || one.daysUntil == null
          ? null
          : strings.plural('subscriptions.days', one.daysUntil!),
    );
    final choice = Segments<int>(
      isWide: true,
      choices: [for (final one in windows) (one, strings.plural('subscriptions.days', one))],
      chosen: days,
      onChoose: onDays,
    );
    final facts = [
      '${strings('subscriptions.renewalsCount')}: ${formats.count(answer.count)}',
      '${strings('subscriptions.renewalsCustomers')}: ${formats.count(answer.customers)}',
    ].join(' · ');
    final isEmpty = answer.renewals.isEmpty && answer.count == 0;
    // A billing date left in the past is not something that bills in the days ahead, so neither the amount nor the count
    // of those holds it. It is a block of its own, and before them: this is what wants a call today.
    final late = answer.overdueRenewals.isEmpty && answer.overdue == 0
        ? null
        : Tile(
            block: (hues) => hues.coral,
            title: strings('subscriptions.renewalsOverdue'),
            about: strings.plural('subscriptions.contracts', answer.overdue),
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  if (answer.overdueTotal != null)
                    Figure(
                      _money(answer.overdueTotal, answer.currency, decimals),
                      size: FigureSize.head,
                    ),
                  ShortList([for (final one in answer.overdueRenewals) row(one)], first: 3),
                ],
              ),
            ),
          );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (!leads) ?late,
        Tile(
          rank: leads ? Rank.lead : Rank.usual,
          block: leads ? null : (hues) => hues.azure,
          matter: (hues) => hues.azure,
          title: strings('subscriptions.renewalsDue'),
          // Where nothing falls due that is the answer, and no second piece says it once more.
          about: isEmpty ? strings('subscriptions.noRenewals') : facts,
          child: Builder(
            builder: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                Figure(_money(answer.total, answer.currency, decimals), size: FigureSize.lead),
                Semantics(
                  container: true,
                  label: strings('subscriptions.withinDays'),
                  child: choice,
                ),
              ],
            ),
          ),
        ),
        if (leads) ?late,
        if (!isEmpty)
          Tile(
            title: strings('subscriptions.view.renewals'),
            child: answer.renewals.isEmpty
                ? Blank(title: strings('subscriptions.noRenewals'), room: Room.row)
                : ShortList([for (final one in answer.renewals) row(one)], first: 5),
          ),
      ],
    );
  }
}

/// What the book has been worth, at every date this platform looked. A date on which not every contract could be
/// converted has no figure, and is a gap.
class _Growth extends StatelessWidget {
  const _Growth(this.series, {required this.grain, required this.grains, required this.onGrain});

  final SubscriptionSeries series;
  final String grain;
  final List<String> grains;
  final ValueChanged<String> onGrain;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final measure = Measure(
      currency: series.currency,
      decimals: series.currencyDecimals ?? decimalsOf(series.points.map((one) => one.amount)),
    );
    final plots = [
      for (final one in series.points)
        Plot(
          formats.dateShort(one.on),
          one.amount == null ? null : Decimal.tryParse(one.amount!),
          whole: one.subscriptions == 0
              ? formats.date(one.on)
              : '${formats.date(one.on)} · '
                    '${strings.plural('subscriptions.contracts', one.subscriptions)}',
        ),
    ];

    return Tile(
      title: strings('subscriptions.growthTitle'),
      matter: (hues) => hues.violet,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Segments<String>(
            isWide: true,
            choices: [for (final one in grains) (one, strings('grain.$one'))],
            chosen: grain,
            onChoose: onGrain,
          ),
          if (plots.length > 1)
            Columns(plots, says: strings('subscriptions.growthTitle'), measure: measure)
          else ...[
            for (final one in series.points)
              EntryRow(
                name: formats.date(one.on),
                about: one.subscriptions == 0
                    ? null
                    : strings.plural('subscriptions.contracts', one.subscriptions),
                figure: Figure(_money(one.amount, series.currency, measure.decimals)),
              ),
            if (!series.coverage.covered || series.points.isEmpty)
              ProseText(
                series.coverage.detailText(strings.isArabic) ??
                    strings('subscriptions.noMovementBody'),
                style: context.type.bodySmall,
              ),
          ],
          for (final one in series.unconvertible)
            ProseText(
              strings('subscriptions.growthUnconvertible', {
                'n': one.subscriptions,
                'currency': one.currency,
              }),
              style: context.type.bodySmall?.copyWith(color: context.shades.watch),
            ),
        ],
      ),
    );
  }
}

/// How much of the opening book survived, how much it is worth now, and the two that were lost.
class _Rates extends StatelessWidget {
  const _Rates(this.movement);

  final SubscriptionMovement movement;

  static const _order = [
    'gross_revenue_retention',
    'net_revenue_retention',
    'revenue_churn',
    'customer_churn',
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      title: strings('subscriptions.ratesTitle'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          // Where the book began at nothing there is no share of it to keep or to lose: four empty bars would say it four
          // times.
          if (movement.rates.values.every((one) => Decimal.tryParse(one) == null)) ...[
            if (movement.ratesReasonText(strings.isArabic) == null)
              Blank(title: strings('metric.unavailable'), room: Room.row),
          ] else
            Bars(
              [
                for (final key in _order)
                  if (movement.rates.containsKey(key))
                    Bar(
                      strings('subscriptions.rate.$key'),
                      // One whose denominator was nought is not known, and is no nought per cent.
                      Decimal.tryParse(movement.rates[key]),
                      news: key.endsWith('churn') ? context.hues.coral.hue : context.hues.teal.hue,
                    ),
              ],
              measure: const Measure(decimals: _places, unit: '%'),
              most: 100,
            ),
          // They stand while they are withheld as well, and it is said why.
          if (movement.ratesReasonText(strings.isArabic) case final why?)
            ProseText(why, style: context.type.bodySmall?.copyWith(color: context.shades.watch)),
        ],
      ),
    );
  }
}

/// How many of those who began in a month are still there, month by month.
///
/// Who a row is about and how many began stand still while the months go by beside them: a share read without its row is
/// a share of nobody. A month nobody observed and one that has not come are both a dash, for a nought would say that
/// they left.
class _Cohorts extends StatelessWidget {
  const _Cohorts(this.cohorts);

  final SubscriptionCohorts cohorts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final large = MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.6);
    final (high, wide) = (large.scale(40), large.scale(54));
    final quiet = context.type.labelSmall?.copyWith(color: context.shades.text2);
    Widget line(Widget child, {Alignment at = Alignment.center, double? width}) =>
        Container(height: high, width: width, alignment: at, child: child);

    return Tile(
      title: strings('subscriptions.retentionTitle'),
      matter: (hues) => hues.teal,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.three,
        children: [
          IntrinsicWidth(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                line(
                  Text(
                    '${strings('subscriptions.column.cohort')} · '
                    '${strings('subscriptions.column.started')}',
                    style: quiet,
                  ),
                  at: AlignmentDirectional.centerStart.resolve(Directionality.of(context)),
                ),
                for (final one in cohorts.cohorts)
                  Container(
                    height: high,
                    alignment: AlignmentDirectional.centerStart,
                    child: Row(
                      spacing: Space.two,
                      children: [
                        Text(
                          formats.bucketShort(one.cohort, 'month'),
                          style: context.type.labelLarge,
                        ),
                        Semantics(
                          label: strings('subscriptions.column.started'),
                          child: Text(formats.count(one.subscriptions), style: quiet),
                        ),
                      ],
                    ),
                  ),
              ],
            ),
          ),
          Expanded(
            child: SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: 3,
                children: [
                  for (final month in cohorts.months)
                    Column(
                      spacing: 0,
                      children: [
                        line(
                          Text(strings('subscriptions.monthN', {'n': month}), style: quiet),
                          width: wide,
                        ),
                        for (final one in cohorts.cohorts)
                          _Still(one.at(month), high: high, wide: wide),
                      ],
                    ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// How many of one row are still there in one month: the more of them, the stronger.
class _Still extends StatelessWidget {
  const _Still(this.period, {required this.high, required this.wide});

  final CohortPeriod? period;
  final double high;
  final double wide;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final share = (period?.observed ?? false)
        ? double.tryParse(period?.retentionPercent ?? '')
        : null;
    final hue = InHue.of(context);

    return Semantics(
      label: switch (period) {
        null => null,
        _ when share == null => strings('subscriptions.coverage.not_covered'),
        CohortPeriod(:final stillBilling?) => strings.plural(
          'subscriptions.stillBilling',
          stillBilling,
        ),
        _ => null,
      },
      child: Container(
        height: high - 3,
        width: wide,
        margin: const EdgeInsets.only(bottom: 3),
        alignment: Alignment.center,
        decoration: BoxDecoration(
          color: share == null
              ? context.shades.up
              : hue.hue.withValues(alpha: 0.16 + 0.5 * (share / 100).clamp(0, 1)),
          borderRadius: BorderRadius.circular(Corner.mark),
        ),
        child: Text(
          share == null ? '—' : '${share.round()}%',
          style: context.type.labelMedium?.copyWith(
            color: share == null ? context.shades.text3 : context.shades.text,
            fontFeatures: tabular,
          ),
          textDirection: TextDirection.ltr,
        ),
      ),
    );
  }
}

/// How long a subscription lasts, in the days Odoo's own first and last dates measure. In months it would be a figure
/// made up out of the one that was given.
class _Lifetime extends StatelessWidget {
  const _Lifetime(this.cohorts);

  final SubscriptionCohorts cohorts;

  /// Which plural the figure takes, from its whole part, while it is written as it came.
  static int _whole(String days) => int.tryParse(Decimal.tryParse(days)?.split().$1 ?? '') ?? 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      title: strings('subscriptions.lifetimeTitle'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          // How many it rests on is said with each: a mean of three is a mean of three.
          for (final (name, days, count) in [
            ('lifetimeCompleted', cohorts.completedMeanDays, cohorts.completedSubscriptions),
            ('lifetimeMedian', cohorts.completedMedianDays, null),
            ('lifetimeRunning', cohorts.runningMeanDays, cohorts.runningSubscriptions),
          ])
            if (days != null)
              EntryRow(
                name: strings('subscriptions.$name'),
                about: count == null ? null : strings.plural('subscriptions.contracts', count),
                figure: Text(
                  strings.plural('subscriptions.days', _whole(days), {
                    // Half a day is worth a place, a nought is not.
                    'n': days.endsWith('.0') ? days.substring(0, days.length - 2) : days,
                  }),
                  style: EntryRow.figureStyle(context),
                ),
              ),
        ],
      ),
    );
  }
}

/// What the first observations will answer, where nothing was observed yet.
class _Unmeasured extends StatelessWidget {
  const _Unmeasured(this.observed, this.missing);

  /// How much of the period was observed, where it was not all of it.
  final List<String> observed;
  final List<(String, String)> missing;

  @override
  Widget build(BuildContext context) => Tile(
    title: Strings.of(context)('subscriptions.noMovementTitle'),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ProseText(
          Strings.of(context)('subscriptions.noMovementBody'),
          style: context.type.bodySmall,
        ),
        for (final said in observed) ProseText(said, style: context.type.bodySmall),
        for (final (name, why) in missing) EntryRow(name: name, about: why),
      ],
    ),
  );
}

/// A part that did not come, while the others stand.
class _Refused extends StatelessWidget {
  const _Refused(this.name, this.error);

  final String name;
  final ApiException? error;

  @override
  Widget build(BuildContext context) => Tile(
    title: name,
    child: StateBlock(state: error?.isForbidden == true ? LoadState.forbidden : LoadState.error),
  );
}
