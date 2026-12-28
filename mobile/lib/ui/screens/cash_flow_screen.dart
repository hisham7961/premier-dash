/// Cash flow — خطة التدفق النقدي. V3 §32 on the handset.
///
/// Not a forecast of trade. Every amount here is on a document that already exists: an
/// invoice with a due date, a bill, a payment term. Money from orders not yet taken is not in
/// it, and the statement says so in its own words rather than leaving a quiet later period to
/// be read as a quiet month.
///
/// The screen is arranged around the figure an owner actually acts on, which is not the
/// closing balance but the LOWEST the balance gets and the date it gets there: a plan that
/// ends well having passed through nothing in week three is not a plan that works.
///
/// The owner's own assumptions run on a second chain throughout — a separate closing, a
/// separate minimum, a separate first shortfall — because a plan built partly on guesses must
/// never be mistaken for the ledger's own answer.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../../models/planning.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../kit/panes.dart';
import '../kit/signs.dart';
import '../widgets/metrics.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'filter_sheet.dart';
import 'legal/act_sheet.dart' show openPage;
import 'legal/legal_modules.dart';
import 'legal/market_pieces.dart' show Rights;
import 'legal/scenario_payments.dart';
import 'legal/legal_links.dart';
import 'legal/legal_payments.dart';
import 'legal/tax_payments.dart';
import 'planned_cash.dart';

class CashFlowScreen extends StatefulWidget {
  const CashFlowScreen({super.key, required this.auth, required this.filters, this.legalScenario});

  final AuthController auth;
  final FiltersController filters;

  /// A scenario of the compliance simulator, whose payments are laid beside the bills.
  final int? legalScenario;

  @override
  State<CashFlowScreen> createState() => _CashFlowScreenState();
}

class _CashFlowScreenState extends State<CashFlowScreen> {
  int _horizon = 90;
  String _basis = '';
  String _scenario = '';
  late int? _legalScenario = widget.legalScenario;

  final _view = GlobalKey<AsyncViewState<_Answer>>();
  final _plans = GlobalKey<Plans>();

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

  void _change(VoidCallback mutate) {
    setState(mutate);
    _view.currentState?.refresh();
  }

  void _leaveScenario() => _change(() => _legalScenario = null);

  Future<_Answer> _load() async {
    final supposing = _legalScenario;
    // What was planned goes with the statement it is laid beside. The first time it asks for itself.
    _plans.currentState?.refresh().ignore();

    try {
      final plan = await widget.auth.planning.cashFlow(
        widget.filters.analyticsQuery,
        horizon: _horizon,
        basis: _basis.isEmpty ? null : _basis,
        scenario: _scenario.isEmpty ? null : _scenario,
        legalScenario: supposing,
      );

      return (plan: plan, refused: null);
    } on ApiException catch (cause) {
      // Out of this reader's reach, or no longer worked out.
      if (supposing == null || !const {404, 422}.contains(cause.status)) rethrow;

      return (plan: null, refused: cause);
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(strings('cashFlow.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: AsyncView<_Answer>(
        key: _view,
        also: () => (_horizon, _basis, _scenario, _legalScenario),
        load: _load,
        builder: (context, answer, state) => switch (answer) {
          (plan: final plan?, refused: _) => _Body(
            plan: plan,
            horizon: _horizon,
            basis: _basis.isEmpty ? (plan.basis ?? '') : _basis,
            scenario: _scenario.isEmpty ? (plan.scenario ?? '') : _scenario,
            onHorizon: (value) => _change(() => _horizon = value),
            onBasis: (value) => _change(() => _basis = value),
            onScenario: (value) => _change(() => _scenario = value),
            onLeaveScenario: _leaveScenario,
            onOpenTaxes: widget.auth.opens(LegalModule.taxLedger)
                ? () => openPage<void>(
                    context,
                    LegalModule.taxLedger.screen(widget.auth, widget.filters),
                  )
                : null,
            onOpenLegalCost: (link) =>
                legalLink(context, link, auth: widget.auth, filters: widget.filters),
            planned: PlannedCash(
              plan,
              plans: _plans,
              auth: widget.auth,
              filters: widget.filters,
              onChanged: () async => _view.currentState?.refresh(),
            ),
          ),
          (plan: _, :final refused) => ScenarioNotLaidIn(refused!, onLeave: _leaveScenario),
        },
      ),
    );
  }
}

/// A statement, or why the scenario asked for could not be laid beside it.
typedef _Answer = ({CashStatement? plan, ApiException? refused});

class _Body extends StatelessWidget {
  const _Body({
    required this.plan,
    required this.horizon,
    required this.basis,
    required this.scenario,
    required this.onHorizon,
    required this.onBasis,
    required this.onScenario,
    required this.onLeaveScenario,
    required this.onOpenTaxes,
    required this.onOpenLegalCost,
    required this.planned,
  });

  final CashStatement plan;
  final int horizon;
  final String basis;
  final String scenario;
  final void Function(int) onHorizon;
  final void Function(String) onBasis;
  final void Function(String) onScenario;
  final VoidCallback onLeaveScenario;

  /// Null for a reader who has no part in the tax ledger.
  final VoidCallback? onOpenTaxes;

  /// Opens the register a legal cost is written in. Gives null where this reader has no part in it.
  final VoidCallback? Function(String? link) onOpenLegalCost;

  /// What somebody expects before any document shows it.
  final Widget planned;

  /// What the server says of a scenario of the simulator, of the taxes or of legal costs stands
  /// beside them; the rest is about the balance.
  static const _besideTheScenario = 'a_scenario_';
  static final _besideTheTaxes = RegExp('^(tax|recorded_tax)_');
  static const _besideTheLegalCosts = 'legal_costs_';

  /// Whether a scenario can move anything on the basis in force.
  ///
  /// A scenario shifts an expected settlement date, so it has nothing to shift on a basis
  /// that uses each document's own. The engine's two scenario warnings are both inside its
  /// `if (basis === EXPECTED)` block, so on the confirmed basis nothing in the payload says
  /// this either; until the server carries a `scenario_not_applied` warning of its own (see
  /// the handoff), the client states it from the basis it asked for.
  bool get _scenarioApplies => basis == 'expected';

  /// Nothing is known to have happened on the first day of a week or a month, which can lie before
  /// today: [named] says it of the whole of it, and [onItsDay] of a day.
  String _whenOf(
    Strings strings,
    Formats formats,
    String? first,
    Map<String, String> named,
    String onItsDay,
  ) => strings(named[plan.grain] ?? onItsDay, {
    'date': isolated(
      plan.grain == 'month' ? formats.bucket(first, 'month') : formats.date(first ?? ''),
    ),
  });

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final small = theme.textTheme.bodySmall?.copyWith(color: colors.muted);

    final presets = plan.horizonPresets.isEmpty ? const [30, 60, 90, 180] : plan.horizonPresets;
    final supposed = plan.legalScenario;
    final taxes = plan.taxes;
    final legalCosts = plan.legalCosts;
    List<String> sentences(bool Function(String code) wanted) => [
      for (final warning in plan.warnings)
        if (wanted(warning.code)) warning.text(arabic) ?? warning.code,
    ];
    final cautions = sentences(
      (code) =>
          !code.startsWith(_besideTheScenario) &&
          !code.startsWith(_besideTheTaxes) &&
          !code.startsWith(_besideTheLegalCosts),
    );

    return ListView(
      padding: pageRoom(context),
      children: [
        _Choices(
          label: strings('cashFlow.horizonLabel'),
          options: [
            for (final days in presets) (id: '$days', label: strings.plural('cashFlow.days', days)),
          ],
          selected: '$horizon',
          onSelect: (value) => onHorizon(int.parse(value)),
        ),
        if (plan.bases.length > 1) ...[
          const SizedBox(height: 10),
          _Choices(
            label: strings('cashFlow.basisLabel'),
            options: [
              for (final key in plan.bases) (id: key, label: strings('cashFlow.basis.$key')),
            ],
            selected: basis,
            onSelect: onBasis,
          ),
        ],
        // A scenario moves an *expected* settlement date — "customers settle at the first
        // quartile of their measured delay", and so on — so on the confirmed basis, which
        // takes each document's own date, it moves nothing. Three chips labelled optimistic,
        // base and conservative over three identical sets of figures are a confident claim
        // about a range nobody measured, which is the rule the server's own `Scenario` class
        // states in its docblock; measured against the engine, all three give byte-identical
        // closing balances on `confirmed`.
        //
        // So the control is offered where it does something, and where it does not the
        // reader is told why rather than left to compare three identical columns.
        if (plan.scenarios.length > 1) ...[
          const SizedBox(height: 10),
          if (_scenarioApplies) ...[
            _Choices(
              label: strings('cashFlow.scenarioLabel'),
              options: [
                for (final key in plan.scenarios)
                  (id: key, label: strings('cashFlow.scenario.$key')),
              ],
              selected: scenario,
              onSelect: onScenario,
            ),
            // The sentence the server writes for the scenario in force. It was parsed into
            // `ForecastPlan.scenarioMeaning()` and read by nothing, so the handset offered
            // the choice and never said what the choice meant.
            if (plan.scenarioMeaning(arabic) case final meaning? when meaning.isNotEmpty) ...[
              const SizedBox(height: 6),
              Text(meaning, style: small),
            ],
          ] else ...[
            Text(strings('cashFlow.scenarioLabel'), style: theme.textTheme.labelSmall),
            const SizedBox(height: 6),
            _Caution(text: strings('cashFlow.scenarioNotApplied')),
          ],
        ],

        const SizedBox(height: 18),

        // A condition of every balance under it, so it is said before the first of them.
        if (supposed != null) ...[
          ScenarioPayments(
            supposed,
            said: sentences((code) => code.startsWith(_besideTheScenario)),
            currency: plan.currency,
            onLeave: onLeaveScenario,
          ),
          const SizedBox(height: 18),
        ],

        // The figure the screen is about: the lowest the balance gets, and when.
        Text(strings('cashFlow.minimumLabel'), style: theme.textTheme.labelSmall),
        const SizedBox(height: 4),
        MetricText(plan.minimumCash, strong: true),
        const SizedBox(height: 4),
        Text(
          plan.minimumOn != null
              ? _whenOf(strings, formats, plan.minimumOn, const {
                  'week': 'cashFlow.minimumInWeek',
                  'month': 'cashFlow.minimumInMonth',
                }, 'cashFlow.minimumOn')
              : strings('cashFlow.throughTo', {'date': isolated(formats.date(plan.to ?? ''))}),
          style: small,
        ),
        const SizedBox(height: 10),

        // And whether it ever goes under, which is a different question from how it ends.
        // Wrapped rather than in a row: both chips carry a whole sentence, and a date plus a
        // caveat does not fit one line of a handset in either language.
        Wrap(
          spacing: 8,
          runSpacing: 6,
          children: [
            StatusChip(
              plan.firstShortfall != null
                  ? _whenOf(strings, formats, plan.firstShortfall, const {
                      'week': 'cashFlow.shortfallInWeek',
                      'month': 'cashFlow.shortfallInMonth',
                    }, 'cashFlow.shortfallOn')
                  : strings('cashFlow.noShortfall'),
              tone: plan.hasShortfall
                  ? PremierColors.of(context).negative
                  : PremierColors.of(context).positive,
            ),
            if (plan.shortfallOnlyWithAssumptions)
              StatusChip(
                strings('cashFlow.onlyWithAssumptions'),
                tone: PremierColors.of(context).warning,
              ),
          ],
        ),

        const SizedBox(height: 16),
        SectionCard(
          title: strings('cashFlow.closingTitle'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              _Pair(label: strings('cashFlow.openingTitle'), metric: plan.openingCash),
              _Pair(label: strings('cashFlow.closing'), metric: plan.closingCash),
              if (plan.hasAssumptions && plan.closingWithAssumptions != null)
                _Pair(
                  label: strings('cashFlow.closingWithAssumptions'),
                  metric: plan.closingWithAssumptions!,
                ),
              if (plan.hasAssumptions && plan.minimumWithAssumptions != null)
                _Pair(
                  label: strings('cashFlow.minimumWithAssumptions'),
                  metric: plan.minimumWithAssumptions!,
                ),
            ],
          ),
        ),

        // What a closing balance here is not. The server writes it; the screen prints it.
        if (plan.notActualCashText(arabic) != null) ...[
          const SizedBox(height: 10),
          ProseText(plan.notActualCashText(arabic)!, style: small),
        ],
        if (plan.hasAssumptions && plan.assumptionsApartText(arabic) != null) ...[
          const SizedBox(height: 6),
          ProseText(plan.assumptionsApartText(arabic)!, style: small),
        ],

        // Said before the chart, not after it: a statement with no forecast of sales in it
        // has quiet later buckets for a reason, and a reader who learns that afterwards has
        // already drawn the wrong conclusion.
        if (cautions.isNotEmpty) ...[
          const SizedBox(height: 14),
          for (final caution in cautions)
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: _Caution(text: caution),
            ),
        ],

        if (plan.buckets.length > 1) ...[
          const SizedBox(height: 14),
          SectionCard(
            title: strings('cashFlow.shortfallChartTitle'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  strings('cashFlow.chartPeriod', {
                    'from': isolated(formats.date(plan.asOf ?? '')),
                    'to': isolated(formats.date(plan.to ?? '')),
                  }),
                  style: small,
                ),
                const SizedBox(height: 10),
                TrendChart(
                  points: [
                    for (final bucket in plan.buckets)
                      {
                        'bucket': bucket.bucket,
                        'value': bucket.closing.isAvailable ? bucket.closing.raw : null,
                      },
                  ],
                  currency: plan.currency,
                  decimals: plan.currencyDecimals,
                  grain: plan.grain,
                  isBalance: true,
                  isNotYet: true,
                ),
              ],
            ),
          ),
        ],

        if (plan.buckets.isNotEmpty) ...[
          const SizedBox(height: 14),
          SectionCard(
            child: Column(
              children: [
                for (var index = 0; index < plan.buckets.length; index++) ...[
                  if (index > 0) const Divider(height: 18),
                  _BucketRow(
                    bucket: plan.buckets[index],
                    isSupposing: supposed != null || taxes != null || legalCosts != null,
                  ),
                ],
              ],
            ),
          ),
        ],

        if (taxes != null) ...[
          const SizedBox(height: 14),
          TaxPayments(
            taxes,
            said: sentences((code) => code.startsWith(_besideTheTaxes)),
            onOpen: onOpenTaxes,
          ),
        ],

        if (legalCosts != null) ...[
          const SizedBox(height: 14),
          LegalPayments(
            legalCosts,
            said: sentences((code) => code.startsWith(_besideTheLegalCosts)),
            opens: onOpenLegalCost,
          ),
        ],

        const SizedBox(height: 14),
        planned,

        if (plan.workedOutAt case final String at) ...[
          const SizedBox(height: 14),
          Text(
            strings('cashFlow.workedOutAt', {'when': isolated(formats.dateTime(at))}),
            style: small,
          ),
        ],
        if (plan.synced != null) ...[
          SizedBox(height: plan.workedOutAt == null ? 14 : 4),
          Text(
            strings('cashFlow.synced', {'when': isolated(formats.date(plan.synced!))}),
            style: small,
          ),
        ],
      ],
    );
  }
}

/// One period: what it opened on, what moved, what it closed on.
///
/// A list of rows rather than a table, because the two figures an owner looks for on a phone
/// are the date and the closing balance, and those must be readable without opening anything.
class _BucketRow extends StatelessWidget {
  const _BucketRow({required this.bucket, required this.isSupposing});

  final CashBucket bucket;

  /// A scenario or a tax nobody filed yet is laid in, so what the period closes on with it is part
  /// of the answer.
  final bool isSupposing;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    final short = bucket.closing.isAvailable && '${bucket.closing.raw}'.trim().startsWith('-');
    final supposed = bucket.closingWithAssumptions;
    final inferred = bucket.assumedOutflow;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            // The date and the chip share the flexible side, so a turned-up text size pushes
            // the chip onto a second line rather than off the edge.
            Expanded(
              child: Wrap(
                spacing: 8,
                runSpacing: 4,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  Text(formats.date(bucket.bucket), style: theme.textTheme.bodyMedium),
                  // A period that closes under nothing is named as well as coloured.
                  if (short)
                    StatusChip(strings('cashFlow.short'), tone: PremierColors.of(context).negative),
                ],
              ),
            ),
            const SizedBox(width: 8),
            MetricText(bucket.closing, strong: true),
          ],
        ),
        const SizedBox(height: 4),
        Row(
          children: [
            Expanded(
              child: _Flow(
                label: strings('cashFlow.direction.inflow'),
                metric: bucket.inflow,
                isIn: true,
              ),
            ),
            Expanded(
              child: _Flow(
                label: strings('cashFlow.direction.outflow'),
                metric: bucket.outflow,
                isIn: false,
              ),
            ),
          ],
        ),
        // An inferred cost is kept out of the outflow and named where it belongs: beside it,
        // never inside the figure. A period nothing was inferred for has no such line. Both lines
        // are named as assumed, so neither figure is badged as an estimate besides.
        SupposedFigures(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (inferred != null && inferred.isAvailable && !(inferred.decimal?.isZero ?? false))
                _Pair(label: strings('cashFlow.assumedOutflow'), metric: inferred),
              // Until the first supposed payment the two chains agree, and a second figure says
              // nothing.
              if (supposed != null && isSupposing && supposed.raw != bucket.closing.raw)
                _Pair(label: strings('cashFlow.closingWithAssumptions'), metric: supposed),
            ],
          ),
        ),
      ],
    );
  }
}

class _Flow extends StatelessWidget {
  const _Flow({required this.label, required this.metric, required this.isIn});

  final String label;
  final Metric metric;
  final bool isIn;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            // In and out are a shape beside their colour, as every movement is.
            ExcludeSemantics(
              child: Text(
                isIn ? '▲' : '▼',
                style: theme.textTheme.bodySmall?.copyWith(
                  fontSize: TypeStep.zero,
                  color: isIn ? context.shades.inflow : context.shades.outflow,
                ),
              ),
            ),
            const SizedBox(width: 6),
            Flexible(
              child: Text(
                label,
                style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
                overflow: TextOverflow.ellipsis,
              ),
            ),
          ],
        ),
        const SizedBox(height: 2),
        // The figure on a line of its own: a dinar carries three decimals and a code, and
        // nothing is gained by making it share a line with its own label on a handset.
        MetricText(metric),
      ],
    );
  }
}

class _Pair extends StatelessWidget {
  const _Pair({required this.label, required this.metric});

  final String label;
  final Metric metric;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 5),
    child: FigureRow(
      start: Text(label, style: Theme.of(context).textTheme.bodyMedium),
      end: MetricText(metric),
    ),
  );
}

class _Caution extends StatelessWidget {
  const _Caution({required this.text});

  final String text;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(12),
    decoration: BoxDecoration(
      color: context.shades.up,
      borderRadius: BorderRadius.circular(Corner.inner),
    ),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        UprightIcon(Signs.info, size: 18, color: PremierColors.of(context).warning),
        const SizedBox(width: 10),
        // The server's own sentence, and the one place on this screen most likely to carry
        // a bare percentage inside Arabic prose. See `ProseText`.
        Expanded(child: ProseText(text, style: Theme.of(context).textTheme.bodySmall)),
      ],
    ),
  );
}

class _Choices extends StatelessWidget {
  const _Choices({
    required this.label,
    required this.options,
    required this.selected,
    required this.onSelect,
  });

  final String label;
  final List<({String id, String label})> options;
  final String selected;
  final void Function(String) onSelect;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Text(label, style: Theme.of(context).textTheme.labelSmall),
      const SizedBox(height: 8),
      SingleChildScrollView(
        scrollDirection: Axis.horizontal,
        child: Row(
          children: [
            for (final option in options)
              Padding(
                padding: const EdgeInsetsDirectional.only(end: 8),
                child: ChoiceChip(
                  label: Text(option.label),
                  selected: option.id == selected,
                  onSelected: (_) => onSelect(option.id),
                ),
              ),
          ],
        ),
      ),
    ],
  );
}
