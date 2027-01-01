/// What if — ماذا لو. V3 §36 on the handset.
///
/// Move a lever, see what the last measured period would have looked like. The screen is built
/// around four refusals:
///
///  1. **Nothing here is recorded.** The scenario column is supposed, every figure in it is
///     badged an estimate, and the server's sentence saying so is the first thing said
///     under the answer.
///  2. **A price assumption cannot travel alone.** §36 will not suppose that customers buy the
///     same amount at a different price. Move a price or a discount and a sales-volume
///     assumption is sent beside it, at nought, and SAID to have been added — because nought
///     is a claim and not a default.
///  3. **An unmodelled lever is not offered.** It is listed with the reason the engine cannot
///     move it, which is more useful than a control that would lie.
///  4. **The cash effect carries no dates.** A simulated sale produces no invoice, so there is
///     no due date to schedule it on, and the screen says where dated cash lives instead.
library;

import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/foundation.dart' show setEquals;
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../../models/what_if.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'enterprise/whatif/business_questions.dart';
import 'filter_sheet.dart';
import 'legal/legal_modules.dart';
import 'record_news.dart';
import 'what_if_levers.dart';

class WhatIfScreen extends StatefulWidget {
  const WhatIfScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<WhatIfScreen> createState() => _WhatIfScreenState();
}

class _WhatIfScreenState extends State<WhatIfScreen> {
  LeverCatalogue? _catalogue;
  Object? _catalogueFailure;

  /// What the scenario assumes: lever → change in per cent. One held at nought is an assumption like any other, and
  /// is sent; one that is not in here is not.
  final Map<String, int> _assumed = {};

  WhatIfResult? _result;
  bool _running = false;
  String? _failure;
  final _answer = GlobalKey();

  @override
  void initState() {
    super.initState();
    _companies = {...widget.filters.companyIds};
    widget.filters.addListener(_onFilters);
    _loadLevers();
  }

  @override
  void dispose() {
    widget.filters.removeListener(_onFilters);
    super.dispose();
  }

  /// Which simulation, and which list of assumptions, is current. An older one is dropped.
  int _simulated = 0;
  int _listed = 0;
  Set<int> _companies = const {};

  /// A new period is a new baseline, so the old answer is wrong rather than stale: it goes. The
  /// levers stay where they stand, and nothing is asked until the reader asks. What may be assumed is each company's own.
  void _onFilters() {
    if (!mounted) return;
    final others = !setEquals(_companies, widget.filters.companyIds);
    setState(() {
      _letGo();
      if (others) {
        _companies = {...widget.filters.companyIds};
        _catalogue = null;
        _catalogueFailure = null;
      }
    });
    if (others) _loadLevers();
  }

  /// The simulation on the screen, and one still on its way.
  void _letGo() {
    _simulated++;
    _result = null;
    _failure = null;
    _running = false;
  }

  Future<void> _loadLevers() async {
    final asked = ++_listed;
    try {
      final catalogue = await widget.auth.planning.levers(widget.filters.analyticsQuery);
      if (!mounted || asked != _listed) return;
      final own = {for (final lever in catalogue.modelled) lever.id};
      setState(() {
        _catalogue = catalogue;
        _assumed.removeWhere((lever, _) => !own.contains(lever));
      });
    } catch (cause) {
      if (!mounted || asked != _listed) return;
      setState(() => _catalogueFailure = cause);
    }
  }

  /// Puts a lever where it is to stand, or with null takes it out of the scenario. An answer to other levers goes.
  void _assume(String lever, int? percent) => setState(() {
    percent == null ? _assumed.remove(lever) : _assumed[lever] = percent;
    _letGo();
  });

  /// The volume assumption §36 insists on beside a price, at nought, where the reader said nothing of it.
  String? get _addedForYou =>
      (_catalogue?.needsVolume(_assumed.keys) ?? false) ? 'sales_volume' : null;

  /// All that is sent: what the reader assumes, and what was added beside it.
  Map<String, int> get _whole => {..._assumed, ?_addedForYou: 0};

  Future<void> _run() async {
    if (_assumed.isEmpty) return;

    final asked = ++_simulated;
    setState(() {
      _running = true;
      _failure = null;
    });

    // Where nothing of the server's says why, the page does.
    final notDone = Strings.of(context)('whatIf.failed');
    String? failure;
    WhatIfResult? result;
    try {
      result = await widget.auth.planning.simulate(widget.filters.analyticsQuery, [
        for (final entry in _whole.entries)
          {'lever': entry.key, 'change_percent': '${entry.value}'},
      ]);
    } on ApiException catch (cause) {
      failure = cause.message;
    } catch (cause) {
      failure = notDone;
    }
    if (!mounted || asked != _simulated) return;
    // What was worked out before a refusal is not what was asked for.
    setState(() {
      _result = result;
      _failure = failure;
      _running = false;
    });
    // It was asked from anywhere among the levers, and the answer stands over them.
    if (_answer.currentContext case final answer? when answer.mounted) {
      unawaited(
        Scrollable.ensureVisible(
          answer,
          duration: MediaQuery.disableAnimationsOf(answer) ? Duration.zero : Time.base,
          alignmentPolicy: ScrollPositionAlignmentPolicy.keepVisibleAtStart,
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final catalogue = _catalogue;

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(strings('whatIf.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: switch ((catalogue, _catalogueFailure)) {
        (_, final Object failure) => StateBlock.ofFailure(
          failure,
          onRetry: () async {
            setState(() => _catalogueFailure = null);
            await _loadLevers();
          },
        ),
        (null, _) => const PageShape(),
        (final LeverCatalogue ready, _) => _page(context, ready),
      },
    );
  }

  Widget _page(BuildContext context, LeverCatalogue catalogue) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final result = _result;

    Widget answer(Cuts? grip) => _Answer(
      key: _answer,
      result: result,
      asks: [
        for (final lever in catalogue.modelled)
          if (_whole[lever.id] case final int percent)
            '${lever.labelText(arabic)} ${percentSaid(percent)}',
      ],
      isRunning: _running,
      failure: _failure,
      onAgain: _run,
      grip: grip,
    );
    Widget levers(Cuts? grip) => LeverPanel(
      catalogue: catalogue,
      assumed: _assumed,
      addedForYou: _addedForYou,
      onAssume: _assume,
      onReset: _assumed.isEmpty
          ? null
          : () => setState(() {
              _assumed.clear();
              _letGo();
            }),
      grip: grip,
    );

    return PageBody(
      hasSides: true,
      // Asked under the thumb wherever the levers were read to, and asked again as often as it is pressed.
      doings: [
        Doing(
          strings(_running ? 'whatIf.running' : 'whatIf.run'),
          Signs.flask,
          _assumed.isEmpty || _running ? null : _run,
          isUnderWay: _running,
        ),
      ],
      isMain: true,
      pieces: [
        Sides([
          if (Gripping.isFor(context))
            Gripping(above: answer, below: levers)
          else ...[
            answer(null),
            levers(null),
          ],
          if (result != null) ...[
            Aside(StateLine([_known(strings, result)])),
            Aside(_EveryLine(result)),
            if (result.cash != null || result.breakEven != null) Aside(_CashAndEven(result)),
            if (result.sensitivity.any((curve) => curve.points.length > 1)) Aside(_Around(result)),
          ],
          Aside(BusinessQuestions(auth: widget.auth, filters: widget.filters)),
          // The levers this engine will not pretend to move, each with the reason; and where taxes, licences and
          // company rules are asked, which are not among them.
          if (catalogue.notModelled.isNotEmpty)
            Aside(
              RowPanel(
                children: [
                  FoldRow(
                    name: strings('whatIf.notModelledTitle'),
                    about: [for (final lever in catalogue.notModelled) lever.labelText(arabic)]
                        .join(arabic ? '، ' : ', '),
                    within: (context) => Column(
                      children: [
                        for (final lever in catalogue.notModelled)
                          EntryRow(
                            name: lever.labelText(arabic),
                            about: lever.reasonText(arabic) ?? strings('whatIf.notModelledUnknown'),
                          ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          if (widget.auth.opensPage(LegalModule.simulator.page))
            Aside(
              RowPanel(
                children: [
                  EntryRow(
                    name: strings('legal.modules.simulator'),
                    about: strings('whatIf.withTheLaw'),
                    goesOn: true,
                    onTap: () => openPage<void>(
                      context,
                      LegalModule.simulator.screen(widget.auth, widget.filters),
                    ),
                  ),
                ],
              ),
            ),
        ]),
      ],
    );
  }

  /// Everything the figures leave out or rest on, in one line that opens: first that none of it was recorded.
  Caution _known(Strings strings, WhatIfResult result) {
    final arabic = strings.isArabic;

    return Caution(
      title: strings('whatIf.limitsTitle'),
      sign: Signs.flask,
      news: News.calm,
      points: [
        ?result.simulatedNotice?.text(arabic),
        for (final limit in result.limits) ?limit.text(arabic),
      ],
    );
  }
}

/// The line that answers: the last of the books this reader may see and the engine would suppose. Somebody the profit is
/// closed to is led by the revenue, and by nothing that says there was more.
String? _leading(WhatIfResult result) => [
  'net_profit',
  'gross_profit',
  'revenue',
].where((line) => result.scenario[line]?.isAvailable ?? false).firstOrNull;

/// The profit as it would be, over what it was. Before it was asked, what will be; and before anything was chosen, what the
/// levers do.
class _Answer extends StatelessWidget {
  const _Answer({
    super.key,
    required this.result,
    required this.asks,
    required this.isRunning,
    required this.failure,
    required this.onAgain,
    required this.grip,
  });

  final WhatIfResult? result;

  /// Each lever of the scenario with where it stands, as it will be asked.
  final List<String> asks;
  final bool isRunning;
  final String? failure;
  final VoidCallback onAgain;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: InHue(
      (hues) => hues.violet,
      // As high before an answer as with one, so that no lever moves away from under the finger.
      child: ConstrainedBox(
        constraints: BoxConstraints(minHeight: MediaQuery.textScalerOf(context).scale(196)),
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            mainAxisSize: MainAxisSize.min,
            children: [..._said(context), AboveGrip(grip)],
          ),
        ),
      ),
    ),
  );

  List<Widget> _said(BuildContext context) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    if (failure case final String said) {
      return [
        Headline(strings('whatIf.resultTitle')),
        const SizedBox(height: Space.two),
        Text(said, style: context.type.titleMedium),
        const SizedBox(height: Space.three),
        Again(strings('app.retry'), onPressed: onAgain),
      ];
    }

    final result = this.result;
    final line = result == null ? null : _leading(result);
    if (result == null || line == null) {
      return [
        Headline(
          strings(asks.isEmpty ? 'whatIf.resultTitle' : 'whatIf.title'),
          about: isRunning ? strings('whatIf.running') : null,
        ),
        const SizedBox(height: Space.three),
        if (asks.isEmpty)
          Text(strings('whatIf.subtitle'), style: context.type.titleLarge)
        else
          for (final one in asks) Text(one, style: context.type.titleLarge),
        // Answered, and without one line that could lead: why, where the answer would stand.
        if (result?.scenario['net_profit'] case final would?)
          if (whyUnknown(strings, would) case final why?) ...[
            const SizedBox(height: Space.two),
            Text(why, style: quiet),
          ],
      ];
    }

    final would = result.scenario[line]!;
    final was = result.baseline[line];
    final change = result.changes[line];
    final share = result.changePercents[line];

    return [
      Headline(
        strings('whatIf.line.$line'),
        about: strings(isRunning ? 'whatIf.running' : 'whatIf.column.scenario'),
      ),
      const SizedBox(height: Space.one),
      // Until the next answer is here the last one stands back: it is of the levers as they were.
      AnimatedOpacity(
        opacity: isRunning ? 0.45 : 1,
        duration: Time.quick,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Figure(would, size: FigureSize.lead),
            if (change != null && change.isAvailable) ...[
              const SizedBox(height: Space.one),
              _Change(change: change, share: share),
            ],
            if (was != null && was.isAvailable) ...[
              const SizedBox(height: Space.three),
              _Bar(share: _shareOf(would, was), isNotYet: true, goal: _shareOf(was, would)),
              const SizedBox(height: Space.one),
              Row(
                spacing: Space.one,
                children: [
                  Text(strings('whatIf.column.baseline'), style: quiet),
                  Expanded(child: Figure(was, size: FigureSize.small)),
                ],
              ),
            ],
          ],
        ),
      ),
    ];
  }
}

/// A length to draw with, and never a figure: how long an amount is.
double _size(Metric? one) => double.tryParse('${one?.raw}')?.abs() ?? 0;

/// How long one amount is beside the longer of the two.
double _shareOf(Metric one, Metric other) {
  final most = math.max(_size(one), _size(other));

  return most == 0 ? 0 : _size(one) / most;
}

class _Bar extends StatelessWidget {
  const _Bar({required this.share, required this.isNotYet, this.goal, this.high = 20});

  final double share;
  final double? goal;
  final bool isNotYet;
  final double high;

  @override
  Widget build(BuildContext context) => Bullet(
    value: share,
    of: 1,
    goal: goal,
    color: InHue.of(context).hue,
    isNotYet: isNotYet,
    high: high,
  );
}

/// By how much, and which part of it that is: a sign and a shape, and no colour of good or bad, for more cost is not better.
class _Change extends StatelessWidget {
  const _Change({required this.change, required this.share});

  final Metric change;
  final Metric? share;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: Space.two,
    crossAxisAlignment: WrapCrossAlignment.center,
    children: [
      Figure(change, signed: true, marked: false, kind: _kindOf(change)),
      if (share != null && share!.isAvailable)
        Figure(
          share!,
          kind: MetricKind.percent,
          size: FigureSize.dense,
          signed: true,
          marked: false,
        ),
    ],
  );
}

MetricKind _kindOf(Metric metric) => metric.isPercent ? MetricKind.percent : MetricKind.money;

/// Every line of the books on one scale: how long it would be, with a mark where it was. What does not move is one line.
class _EveryLine extends StatelessWidget {
  const _EveryLine(this.result);

  final WhatIfResult result;

  bool _stays(String line) =>
      (result.changes[line]?.decimal?.isZero ?? false) && result.scenario[line]!.isAvailable;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final lines = [
      for (final line in profitLines)
        if (result.baseline[line] != null && result.scenario[line] != null) line,
    ];
    final still = lines.where(_stays).toList();
    final most = [
      for (final line in lines)
        if (line != _percent) ...[_size(result.baseline[line]), _size(result.scenario[line])],
    ].fold(0.0, math.max);
    double share(Metric one) => most == 0 ? 0 : _size(one) / most;

    Widget row(String line) {
      final (was, would) = (result.baseline[line]!, result.scenario[line]!);
      final kind = line == _percent ? MetricKind.percent : MetricKind.money;

      return EntryRow(
        name: strings.or('whatIf.line.$line', line),
        about: whyUnknown(strings, would),
        figure: Figure(would, kind: kind, marked: false),
        beneath: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            if (kind == MetricKind.money && would.isAvailable && was.isAvailable)
              _Bar(share: share(would), goal: share(was), isNotYet: true, high: 12),
            Wrap(
              spacing: Space.two,
              children: [
                Text(strings('whatIf.column.baseline'), style: context.type.bodySmall),
                // What was may be measured or an estimate itself, so it says which.
                Figure(was, kind: kind, size: FigureSize.small),
                if (result.changes[line] case final change? when !_stays(line))
                  Figure(change, kind: kind, size: FigureSize.small, signed: true, marked: false),
                // How far in percent as well, which the two sums beside each other do not say.
                if (result.changePercents[line] case final share?
                    when share.isAvailable && !_stays(line))
                  Figure(
                    share,
                    kind: MetricKind.percent,
                    size: FigureSize.small,
                    signed: true,
                    marked: false,
                  ),
              ],
            ),
          ],
        ),
      );
    }

    return InHue(
      (hues) => hues.violet,
      child: RowPanel(
        title: strings('whatIf.everyLine'),
        // True of every figure below that is not named as the baseline.
        about: [
          strings('whatIf.column.scenario'),
          strings('metric.estimate'),
        ].join(strings.isArabic ? '، ' : ', '),
        children: [
          for (final line in lines)
            if (!_stays(line)) row(line),
          if (still.isNotEmpty)
            FoldRow(
              name: strings('whatIf.stays'),
              about: [for (final line in still) strings.or('whatIf.line.$line', line)]
                  .join(strings.isArabic ? '، ' : ', '),
              within: (context) => Column(children: [for (final line in still) row(line)]),
            ),
        ],
      ),
    );
  }
}

const _percent = 'gross_margin_percent';

/// What it does to the cash, and how much must be sold before anything is left: with the revenue it is measured against as
/// the whole length.
class _CashAndEven extends StatelessWidget {
  const _CashAndEven(this.result);

  final WhatIfResult result;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final (cash, even) = (result.cash, result.breakEven);
    final revenue = result.baseline['revenue'];
    Widget said(String words) =>
        Text(words, style: context.type.bodySmall?.copyWith(color: context.shades.text2));

    return RowPanel(
      title: strings('whatIf.cashAndEven'),
      about: strings('metric.estimate'),
      children: [
        if (cash != null)
          EntryRow(
            name: strings('whatIf.cashTitle'),
            // An undated movement is the reason a reader doubts the figure beside it.
            state: NewsMark(
              strings(cash.isDated ? 'whatIf.dated' : 'whatIf.undated'),
              news: cash.isDated ? News.calm : News.watch,
            ),
            figure: cash.change == null ? null : Figure(cash.change!, signed: true, marked: false),
            // Where dated cash is, since this figure is not it.
            beneath: switch (cash.whyText(arabic)) {
              final String why => said(why),
              null => null,
            },
          ),
        if (even?.revenue case final Metric needed)
          EntryRow(
            name: strings('whatIf.breakEvenRevenue'),
            about: whyUnknown(strings, needed),
            figure: Figure(needed, marked: false),
            beneath: needed.isAvailable && (revenue?.isAvailable ?? false)
                ? InHue(
                    (hues) => hues.amber,
                    child: _Bar(share: _shareOf(needed, revenue!), isNotYet: false, high: 12),
                  )
                : null,
          ),
        if (even?.distance case final Metric distance)
          EntryRow(
            name: strings('whatIf.breakEvenDistance'),
            about: whyUnknown(strings, distance),
            figure: Figure(distance, marked: false),
            beneath: switch (even!.assumesText(arabic)) {
              final String assumes => said(assumes),
              null => null,
            },
          ),
      ],
    );
  }
}

/// The profit with each lever a step to either side of where it stands, all from nought: a lever that hardly matters is seen
/// to hardly matter.
class _Around extends StatelessWidget {
  const _Around(this.result);

  final WhatIfResult result;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final curves = result.sensitivity.where((curve) => curve.points.length > 1);

    return InHue(
      (hues) => hues.violet,
      child: RowPanel(
        title: strings('whatIf.around'),
        about: [
          strings('whatIf.line.net_profit'),
          if (curves.any((curve) => curve.points.any((point) => point.netProfit.isEstimate)))
            strings('metric.estimate'),
        ].join(strings.isArabic ? '، ' : ', '),
        children: [
          for (final (at, curve) in curves.indexed)
            FoldRow(
              name: curve.labelText(strings.isArabic),
              about: strings('whatIf.points', {'n': curve.points.length}),
              isOpen: at == 0,
              within: (context) => Bars(
                [
                  for (final point in curve.points)
                    Bar(
                      percentSaid(point.change),
                      point.netProfit.decimal,
                      about: point.isTheAssumption ? strings('whatIf.asAssumed') : null,
                      isNotYet: true,
                    ),
                ],
                measure: Measure(
                  currency: curve.points.first.netProfit.currency ?? result.currency,
                  decimals: curve.points.first.netProfit.displayDecimals,
                ),
              ),
            ),
        ],
      ),
    );
  }
}
