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
import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../../models/planning.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart' show ProseText, ScreenTitle, isolated;
import '../widgets/states.dart';
import '../widgets/supposed_figures.dart';
import 'filter_sheet.dart';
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

  /// The statement that was worked out last. The sheet of the choices stays open over the page, and says of a choice
  /// what the server says of it.
  final _latest = ValueNotifier<CashStatement?>(null);

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    _latest.dispose();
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
      if (mounted) _latest.value = plan;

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

    return CenterLight(
      HouseCenter.finance,
      child: Scaffold(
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
              latest: _latest,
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
      ),
    );
  }
}

/// A statement, or why the scenario asked for could not be laid beside it.
typedef _Answer = ({CashStatement? plan, ApiException? refused});

class _Body extends StatelessWidget {
  const _Body({
    required this.plan,
    required this.latest,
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

  /// What was worked out last, for the sheet that stays open while the page is worked out again.
  final ValueNotifier<CashStatement?> latest;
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
    final formats = Formats(strings.locale.languageCode);
    final supposed = plan.legalScenario;
    final taxes = plan.taxes;
    final legalCosts = plan.legalCosts;
    List<String> sentences(bool Function(String code) wanted) => [
      for (final warning in plan.warnings)
        if (wanted(warning.code)) warning.text(arabic) ?? warning.code,
    ];
    final toKnow = [
      // What a closing balance here is not. The server writes it; the screen prints it.
      ?plan.notActualCashText(arabic),
      if (plan.hasAssumptions) ?plan.assumptionsApartText(arabic),
      ...sentences(
        (code) =>
            !code.startsWith(_besideTheScenario) &&
            !code.startsWith(_besideTheTaxes) &&
            !code.startsWith(_besideTheLegalCosts),
      ),
    ];
    final short = plan.firstShortfall == null
        ? null
        : plan.buckets.where((one) => one.bucket == plan.firstShortfall).firstOrNull;

    return PageBody(
      hasSides: true,
      scope: ScopeLine([
        ScopePick(
          label: strings('cashFlow.ways'),
          value: [
            strings.plural('cashFlow.days', horizon),
            if (plan.bases.length > 1) strings('cashFlow.basis.$basis'),
            if (plan.scenarios.length > 1 && _scenarioApplies)
              strings('cashFlow.scenario.$scenario'),
          ].join(' · '),
          sign: Signs.tune,
          onTap: () => _choose(context),
        ),
      ]),
      cautions: [
        if (toKnow.isNotEmpty)
          Caution(title: strings('cashFlow.leavesOut'), points: toKnow, news: News.watch),
      ],
      pieces: [
        // A condition of every balance under it, so it is said before the first of them.
        if (supposed != null)
          ScenarioPayments(
            supposed,
            said: sentences((code) => code.startsWith(_besideTheScenario)),
            currency: plan.currency,
            onLeave: onLeaveScenario,
          ),
        Sides([
          _Lead(
            plan,
            reached: plan.minimumOn != null
                ? _whenOf(strings, formats, plan.minimumOn, const {
                    'week': 'cashFlow.minimumInWeek',
                    'month': 'cashFlow.minimumInMonth',
                  }, 'cashFlow.minimumOn')
                : null,
            falls: plan.firstShortfall != null
                ? _whenOf(strings, formats, plan.firstShortfall, const {
                    'week': 'cashFlow.shortfallInWeek',
                    'month': 'cashFlow.shortfallInMonth',
                  }, 'cashFlow.shortfallOn')
                : null,
            short: short,
          ),
          Aside(_Ends(plan)),
          if (plan.buckets.isNotEmpty)
            _Buckets(plan, isSupposing: supposed != null || taxes != null || legalCosts != null),
          Aside(planned),
          if (taxes != null)
            Aside(
              TaxPayments(
                taxes,
                said: sentences((code) => code.startsWith(_besideTheTaxes)),
                onOpen: onOpenTaxes,
              ),
            ),
          if (legalCosts != null)
            Aside(
              LegalPayments(
                legalCosts,
                said: sentences((code) => code.startsWith(_besideTheLegalCosts)),
                opens: onOpenLegalCost,
              ),
            ),
          Aside(
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 6, vertical: Space.two),
              child: Text(
                [
                  if (plan.workedOutAt case final at?)
                    strings('cashFlow.workedOutAt', {'when': isolated(formats.dateTime(at))}),
                  if (plan.synced case final at?)
                    strings('cashFlow.synced', {'when': isolated(formats.date(at))}),
                ].join('\n'),
                style: context.type.bodySmall?.copyWith(color: context.shades.text3),
              ),
            ),
          ),
        ]),
      ],
    );
  }

  /// The three choices that change what the statement means, in one sheet. Each holds at once, and the page behind
  /// the sheet is worked out again.
  void _choose(BuildContext context) {
    var (days, counts, how) = (horizon, basis, scenario);
    openSheet<void>(
      context,
      title: Strings.of(context)('cashFlow.ways'),
      fits: true,
      builder: (context) => ListenableBuilder(
        listenable: latest,
        builder: (context, _) => StatefulBuilder(
          builder: (context, turn) {
            final strings = Strings.of(context);
            final arabic = strings.isArabic;
            final plan = latest.value ?? this.plan;
            final presets = plan.horizonPresets.isEmpty
                ? const [30, 60, 90, 180]
                : plan.horizonPresets;
            Widget named(String name, Widget choice, [String? about]) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Text(name, style: context.type.labelLarge?.copyWith(color: context.shades.text2)),
                choice,
                if (about != null && about.isNotEmpty)
                  ProseText(
                    about,
                    style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                  ),
              ],
            );

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.five,
              children: [
                named(
                  strings('cashFlow.horizonLabel'),
                  Segments<int>(
                    isWide: true,
                    choices: [
                      for (final one in presets) (one, strings.plural('cashFlow.days', one)),
                    ],
                    chosen: days,
                    onChoose: (value) {
                      turn(() => days = value);
                      onHorizon(value);
                    },
                  ),
                ),
                if (plan.bases.length > 1)
                  named(
                    strings('cashFlow.basisLabel'),
                    Segments<String>(
                      isWide: true,
                      choices: [
                        for (final key in plan.bases) (key, strings('cashFlow.basis.$key')),
                      ],
                      chosen: counts,
                      onChoose: (value) {
                        turn(() => counts = value);
                        onBasis(value);
                      },
                    ),
                    // The server's sentence is about the basis of the statement that is here.
                    counts == plan.basis ? plan.basisMeaning(arabic) : null,
                  ),
                // A scenario moves an *expected* settlement date, so on the confirmed basis, which takes each
                // document's own, all of them give the same balances. It is offered where it does something, and
                // where it does not the reader is told why.
                if (plan.scenarios.length > 1)
                  named(
                    strings('cashFlow.scenarioLabel'),
                    counts != 'expected'
                        ? ProseText(
                            strings('cashFlow.scenarioNotApplied'),
                            style: context.type.bodySmall,
                          )
                        : Segments<String>(
                            isWide: true,
                            choices: [
                              for (final key in plan.scenarios)
                                (key, strings('cashFlow.scenario.$key')),
                            ],
                            chosen: how,
                            onChoose: (value) {
                              turn(() => how = value);
                              onScenario(value);
                            },
                          ),
                    counts == 'expected' && how == plan.scenario
                        ? plan.scenarioMeaning(arabic)
                        : null,
                  ),
              ],
            );
          },
        ),
      ),
    );
  }
}

/// The lowest the balance gets, on the days that take it there, and gripping into it the week it first falls under
/// nothing with what does it.
class _Lead extends StatelessWidget {
  const _Lead(this.plan, {required this.reached, required this.falls, required this.short});

  final CashStatement plan;

  /// When the lowest is reached, and when it first goes under, as sentences. Null where it does not.
  final String? reached;
  final String? falls;

  /// The first period that closes under nothing.
  final CashBucket? short;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final measure = Measure(currency: plan.currency, decimals: plan.currencyDecimals ?? 3);

    Widget lead(Cuts? grip) => LeadTile(
      name: strings('cashFlow.minimumLabel'),
      about: reached,
      metric: plan.minimumCash,
      grip: grip,
      matter: (hues) => hues.azure,
      drawing: plan.buckets.length < 2
          ? null
          : Balance(
              [
                // What is there now is known, and stands whole before everything that is not.
                if (plan.openingCash.isAvailable)
                  Day(
                    strings('range.today'),
                    plan.openingCash.decimal,
                    whole: '${strings('cashFlow.openingTitle')} · ${formats.date(plan.asOf ?? '')}',
                  ),
                for (final one in plan.buckets)
                  Day(
                    formats.bucketShort(one.bucket, plan.grain),
                    one.closing.isAvailable ? one.closing.decimal : null,
                    whole: formats.bucket(one.bucket, plan.grain),
                    isNotYet: true,
                    came: one.inflow.isAvailable ? one.inflow.decimal : null,
                    went: one.outflow.isAvailable ? one.outflow.decimal : null,
                  ),
              ],
              says: strings('cashFlow.shortfallChartTitle'),
              names: (strings('cashFlow.direction.inflow'), strings('cashFlow.direction.outflow')),
              measure: measure,
              // The figure over it is the lowest one. What it falls from is read first.
              opensOn: plan.openingCash.isAvailable ? 0 : null,
            ),
      foot: Builder(
        builder: (context) => Text(
          strings('cashFlow.chartPeriod', {
            'from': isolated(formats.date(plan.asOf ?? '')),
            'to': isolated(formats.date(plan.to ?? '')),
          }),
          style: context.type.bodySmall?.copyWith(color: context.shades.text3),
        ),
      ),
    );
    Widget next(Cuts? grip) => _First(plan, falls: falls, short: short, grip: grip);

    return Gripping.isFor(context)
        ? Gripping(above: lead, below: next)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [lead(null), next(null)],
          );
  }
}

/// Whether the balance ever goes under, which is a different question from how it ends: the first period that does,
/// what comes in and goes out in it, and what it closes on.
class _First extends StatelessWidget {
  const _First(this.plan, {required this.falls, required this.short, required this.grip});

  final CashStatement plan;
  final String? falls;
  final CashBucket? short;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String brief(Metric metric) =>
        metric.isAvailable ? const MoneyFormat().compact(metric.decimal!) : '';
    double at(Metric metric) => double.tryParse('${metric.raw}') ?? 0;

    return Tile(
      grip: grip,
      block: (hues) => falls == null ? hues.teal : hues.coral,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('cashFlow.short'))),
            // Large already: it grows by a quarter and leaves the window to the two bars under it.
            MediaQuery.withClampedTextScaling(
              maxScaleFactor: 1.25,
              child: Text(falls ?? strings('cashFlow.noShortfall'), style: context.type.titleLarge),
            ),
            if (plan.shortfallOnlyWithAssumptions)
              NewsMark(strings('cashFlow.onlyWithAssumptions'), isQuiet: true, size: TypeStep.one),
            if (short case final one? when one.inflow.isAvailable && one.outflow.isAvailable)
              WasNow(
                now: at(one.outflow),
                was: at(one.inflow),
                nowSays: brief(one.outflow),
                wasSays: brief(one.inflow),
                names: (
                  strings('cashFlow.direction.outflow'),
                  strings('cashFlow.direction.inflow'),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// From what is there to what is left at the end, and the same with what somebody supposed.
class _Ends extends StatelessWidget {
  const _Ends(this.plan);

  final CashStatement plan;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (closing, least) = (plan.closingWithAssumptions, plan.minimumWithAssumptions);
    final (from, to) = (plan.openingCash, plan.closingCash);

    return Tile(
      title: strings('cashFlow.closingTitle'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          // The course over this piece is already drawn from the one to the other: they stand as columns only where
          // what somebody supposed ends elsewhere.
          if (from.isAvailable &&
              to.isAvailable &&
              plan.hasAssumptions &&
              closing != null &&
              closing.isAvailable) ...[
            // From what was there to what will be: time runs from left to right in both languages.
            Directionality(
              textDirection: TextDirection.ltr,
              child: Pillars(
                [
                  Pillar(strings('cashFlow.openingTitle'), from.decimal, (hues) => hues.azure),
                  Pillar(
                    strings('cashFlow.closing'),
                    to.decimal,
                    (hues) => (to.decimal?.negative ?? false) ? hues.coral : hues.azure,
                    isNotYet: true,
                  ),
                  Pillar(
                    strings('cashFlow.closingWithAssumptions'),
                    closing.decimal,
                    (hues) => hues.mute,
                    isNotYet: true,
                  ),
                ],
                says: strings('cashFlow.closingTitle'),
                unknown: strings('metric.unavailable'),
                measure: Measure(currency: plan.currency, decimals: plan.currencyDecimals ?? 3),
                high: 132,
              ),
            ),
            const SizedBox(height: Space.three),
          ],
          EntryRow(name: strings('cashFlow.openingTitle'), figure: Figure(from)),
          EntryRow(name: strings('cashFlow.closing'), figure: Figure(to)),
          // Neither is known for the one reason, which is said once.
          if (plan.hasAssumptions &&
              closing != null &&
              least != null &&
              !closing.isAvailable &&
              !least.isAvailable)
            EntryRow(name: strings('cashFlow.withAssumptions'), figure: Figure(closing))
          else ...[
            if (plan.hasAssumptions && closing != null)
              EntryRow(name: strings('cashFlow.closingWithAssumptions'), figure: Figure(closing)),
            if (plan.hasAssumptions && least != null)
              EntryRow(name: strings('cashFlow.minimumWithAssumptions'), figure: Figure(least)),
          ],
        ],
      ),
    );
  }
}

/// The periods one by one. Whether all of them close under nothing is said once.
class _Buckets extends StatelessWidget {
  const _Buckets(this.plan, {required this.isSupposing});

  final CashStatement plan;

  /// A scenario or a tax nobody filed yet is laid in, so what the period closes on with it is part
  /// of the answer.
  final bool isSupposing;

  static bool _isShort(CashBucket one) =>
      one.closing.isAvailable && (one.closing.decimal?.negative ?? false);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final short = plan.buckets.where(_isShort).length;
    final areAll = short == plan.buckets.length && short > 1;

    return Tile(
      title: strings('cashFlow.shortfallChartTitle'),
      about: areAll
          ? strings('cashFlow.allShort')
          : short == 0
          ? null
          : strings('cashFlow.someShort', {'n': '$short', 'all': '${plan.buckets.length}'}),
      child: ShortList([
        for (final one in plan.buckets)
          _Bucket(
            one,
            grain: plan.grain,
            isSupposing: isSupposing,
            isMarked: !areAll,
            isOpen: plan.legalScenario != null,
          ),
      ], first: 6),
    );
  }
}

/// One period: what it closes on, and under that what came in and what went out. What is supposed in it opens.
class _Bucket extends StatelessWidget {
  const _Bucket(
    this.bucket, {
    required this.grain,
    required this.isSupposing,
    required this.isMarked,
    required this.isOpen,
  });

  /// Whoever laid a scenario beside the bills came for what it changes.
  final bool isOpen;

  final CashBucket bucket;
  final String? grain;
  final bool isSupposing;

  /// A period that closes under nothing is named where not all of them do.
  final bool isMarked;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final supposed = bucket.closingWithAssumptions;
    final inferred = bucket.assumedOutflow;
    final name = formats.date(bucket.bucket);
    final state = isMarked && _Buckets._isShort(bucket)
        ? NewsMark(strings('cashFlow.short'), news: News.critical)
        // It stays above zero only as long as nothing is assumed, and that is told before it is opened.
        : isSupposing && !_Buckets._isShort(bucket) && (supposed?.decimal?.negative ?? false)
        ? NewsMark(strings('cashFlow.onlyWithAssumptions'), news: News.watch)
        : null;
    final moved = Padding(
      padding: const EdgeInsets.only(top: Space.one),
      child: Wrap(
        spacing: Space.four,
        runSpacing: 2,
        children: [
          for (final (key, metric, ink) in [
            ('inflow', bucket.inflow, context.shades.inflow),
            ('outflow', bucket.outflow, context.shades.outflow),
          ])
            _Way(strings('cashFlow.direction.$key'), metric, ink: ink, isIn: key == 'inflow'),
        ],
      ),
    );
    // An inferred cost is kept out of the outflow and named where it belongs: beside it, never inside the figure.
    // Until the first supposed payment the two chains agree, and a second figure says nothing.
    final more = [
      if (inferred != null && inferred.isAvailable && !(inferred.decimal?.isZero ?? false))
        (strings('cashFlow.assumedOutflow'), inferred),
      if (supposed != null && isSupposing && supposed.raw != bucket.closing.raw)
        (strings('cashFlow.closingWithAssumptions'), supposed),
    ];
    if (more.isEmpty) {
      return EntryRow(name: name, state: state, figure: Figure(bucket.closing), beneath: moved);
    }

    return FoldRow(
      name: name,
      state: state,
      figure: Figure(bucket.closing),
      beneath: moved,
      isOpen: isOpen,
      // Both lines are named as assumed, so neither figure is badged as an estimate besides.
      within: (context) => SupposedFigures(
        child: Column(
          children: [
            for (final (words, metric) in more) EntryRow(name: words, figure: Figure(metric)),
          ],
        ),
      ),
    );
  }
}

/// What came in or went out: a shape beside its colour, as every movement is.
class _Way extends StatelessWidget {
  const _Way(this.words, this.metric, {required this.ink, required this.isIn});

  final String words;
  final Metric metric;
  final Color ink;
  final bool isIn;

  @override
  Widget build(BuildContext context) {
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return MergeSemantics(
      child: Row(
        mainAxisSize: MainAxisSize.min,
        spacing: Space.one,
        children: [
          ExcludeSemantics(
            child: Text(
              isIn ? '▲' : '▼',
              style: quiet?.copyWith(fontSize: TypeStep.zero, color: ink),
            ),
          ),
          Text(words, style: quiet),
          Flexible(child: Figure(metric, style: quiet)),
        ],
      ),
    );
  }
}
