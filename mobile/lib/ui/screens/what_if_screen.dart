/// What if — ماذا لو. V3 §36 on the handset.
///
/// Move a lever, see what the last measured period would have looked like. The screen is built
/// around four refusals:
///
///  1. **Nothing here is recorded.** The scenario column is supposed, every figure in it is
///     badged an estimate, and the server's sentence saying so is printed above the table, not
///     behind a tooltip.
///  2. **A price assumption cannot travel alone.** §36 will not suppose that customers buy the
///     same amount at a different price. Choose a price or a discount and a sales-volume
///     assumption is added beside it, at nought, and SAID to have been added — because nought
///     is a claim and not a default.
///  3. **An unmodelled lever is not offered.** It is listed with the reason the engine cannot
///     move it, which is more useful than a control that would lie.
///  4. **The cash effect carries no dates.** A simulated sale produces no invoice, so there is
///     no due date to schedule it on, and the screen says where dated cash lives instead.
library;

import 'package:flutter/foundation.dart' show setEquals;
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../../models/what_if.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../kit/panes.dart';
import '../kit/signs.dart';
import '../widgets/metrics.dart';
import '../widgets/motion.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'enterprise/whatif/business_questions.dart';
import 'filter_sheet.dart';
import 'legal/act_sheet.dart' show openPage;
import 'legal/legal_modules.dart';
import 'legal/paper_pieces.dart' show LinkText;
import '../kit/mark.dart';

/// The steps a reader is offered, in percentage points. Typing an exact figure is possible on
/// the web; on a handset a row of steps is faster and cannot be mistyped.
const _steps = [-20, -10, -5, -2, 0, 2, 5, 10, 20];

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

  /// The assumptions as the reader has them: lever → change in per cent.
  final Map<String, int> _chosen = {};

  /// Which of them this screen added on the reader's behalf, so it can say so.
  final Set<String> _addedForYou = {};

  WhatIfResult? _result;
  bool _running = false;
  String? _failure;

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

  /// A new period is a new baseline, so the old answer is wrong rather than stale: it goes. What
  /// may be assumed is each company's own.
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
      setState(() => _catalogue = catalogue);
    } catch (cause) {
      if (!mounted || asked != _listed) return;
      setState(() => _catalogueFailure = cause);
    }
  }

  void _toggle(Lever lever) {
    setState(() {
      if (_chosen.containsKey(lever.id)) {
        _chosen.remove(lever.id);
        _addedForYou.remove(lever.id);
      } else {
        _chosen[lever.id] = 0;
      }
      _pairVolume();
      _letGo();
    });
  }

  void _setChange(String lever, int percent) {
    setState(() {
      _chosen[lever] = percent;
      // A reader who moves the volume themselves owns it: the badge goes.
      _addedForYou.remove(lever);
      _letGo();
    });
  }

  /// Adds the volume assumption §36 insists on, at nought, and remembers that it was added.
  void _pairVolume() {
    final catalogue = _catalogue;
    if (catalogue == null) return;

    if (catalogue.needsVolume(_chosen.keys)) {
      _chosen['sales_volume'] = 0;
      _addedForYou.add('sales_volume');
    } else if (_addedForYou.contains('sales_volume') &&
        !_chosen.keys.any(catalogue.requiresVolume.contains)) {
      _chosen.remove('sales_volume');
      _addedForYou.remove('sales_volume');
    }
  }

  Future<void> _run() async {
    if (_chosen.isEmpty) return;

    final asked = ++_simulated;
    setState(() {
      _running = true;
      _failure = null;
    });

    try {
      final result = await widget.auth.planning.simulate(widget.filters.analyticsQuery, [
        for (final entry in _chosen.entries)
          {'lever': entry.key, 'change_percent': '${entry.value}'},
      ]);
      if (!mounted || asked != _simulated) return;
      setState(() {
        _result = result;
        _running = false;
      });
    } on ApiException catch (cause) {
      if (!mounted || asked != _simulated) return;
      setState(() {
        _failure = cause.message;
        _running = false;
      });
    } catch (cause) {
      if (!mounted || asked != _simulated) return;
      setState(() {
        _failure = '$cause';
        _running = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final catalogue = _catalogue;

    return Scaffold(
      appBar: HeadBar(
        title: Text(strings('whatIf.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: switch ((catalogue, _catalogueFailure)) {
        (_, final Object failure) => StateBlock(
          state: LoadState.error,
          title: strings('whatIf.failed'),
          body: '$failure',
          onRetry: () async {
            setState(() => _catalogueFailure = null);
            await _loadLevers();
          },
        ),
        (null, _) => const PanelSkeleton(),
        (final LeverCatalogue ready, _) => _Body(
          business: BusinessQuestions(auth: widget.auth, filters: widget.filters),
          catalogue: ready,
          chosen: _chosen,
          addedForYou: _addedForYou,
          running: _running,
          failure: _failure,
          result: _result,
          onToggle: _toggle,
          onChange: _setChange,
          onRun: _run,
          // Taxes, licences and company rules are not among the levers.
          onLaw: widget.auth.opensPage(LegalModule.simulator.page)
              ? () => openPage<void>(
                  context,
                  LegalModule.simulator.screen(widget.auth, widget.filters),
                )
              : null,
        ),
      },
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({
    required this.business,
    required this.catalogue,
    required this.chosen,
    required this.addedForYou,
    required this.running,
    required this.failure,
    required this.result,
    required this.onToggle,
    required this.onChange,
    required this.onRun,
    required this.onLaw,
  });

  /// The questions of the connectivity center, which stand above the one about the books.
  final Widget business;
  final LeverCatalogue catalogue;
  final Map<String, int> chosen;
  final Set<String> addedForYou;
  final bool running;
  final String? failure;
  final WhatIfResult? result;
  final void Function(Lever) onToggle;
  final void Function(String, int) onChange;
  final Future<void> Function() onRun;

  /// Opens the simulator that reads the law. Null for whoever may not.
  final VoidCallback? onLaw;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall?.copyWith(color: colors.muted);

    return ListView(
      padding: pageRoom(context),
      children: [
        business,
        Text(strings('whatIf.subtitle'), style: small),
        const SizedBox(height: 14),

        Text(strings('whatIf.leversTitle'), style: theme.textTheme.titleSmall),
        const SizedBox(height: 2),
        Text(strings('whatIf.leversSubtitle', {'limit': catalogue.modelled.length}), style: small),
        const SizedBox(height: 8),

        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: [
            for (final lever in catalogue.modelled)
              FilterChip(
                label: Text(lever.labelText(arabic)),
                selected: chosen.containsKey(lever.id),
                onSelected: (_) => onToggle(lever),
              ),
          ],
        ),

        for (final lever in catalogue.modelled)
          if (chosen[lever.id] case final int percent) ...[
            const SizedBox(height: 12),
            _Assumption(
              lever: lever,
              percent: percent,
              addedForYou: addedForYou.contains(lever.id),
              onChange: (value) => onChange(lever.id, value),
            ),
          ],

        // Why a volume assumption appeared without being asked for.
        if (addedForYou.isNotEmpty && catalogue.volumeReason(arabic) != null) ...[
          const SizedBox(height: 10),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              UprightIcon(Signs.info, size: 15, color: colors.subtle),
              const SizedBox(width: 6),
              Expanded(child: Text(catalogue.volumeReason(arabic)!, style: small)),
            ],
          ),
        ],

        const SizedBox(height: 16),
        FilledButton(
          onPressed: chosen.isEmpty || running ? null : onRun,
          child: Text(strings(running ? 'whatIf.running' : 'whatIf.run')),
        ),

        if (failure case final String message) ...[
          const SizedBox(height: 10),
          Text(message, style: small?.copyWith(color: PremierColors.of(context).negative)),
        ],

        if (result case final WhatIfResult answer) ...[
          const SizedBox(height: 20),
          _Result(result: answer),
        ],

        // The levers this engine will not pretend to move, each with the reason.
        if (catalogue.notModelled.isNotEmpty) ...[
          const SizedBox(height: 22),
          SectionCard(
            title: strings('whatIf.notModelledTitle'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                for (final lever in catalogue.notModelled)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 10),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(lever.labelText(arabic), style: theme.textTheme.bodyMedium),
                        const SizedBox(height: 2),
                        Text(
                          lever.reasonText(arabic) ?? strings('whatIf.notModelledUnknown'),
                          style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
                        ),
                      ],
                    ),
                  ),
              ],
            ),
          ),
        ],

        if (onLaw case final open?) ...[
          const SizedBox(height: 18),
          Text(strings('whatIf.withTheLaw'), style: small),
          LinkText(strings('legal.modules.simulator'), onTap: open),
        ],
      ],
    );
  }
}

/// One chosen lever, with the steps it can take.
class _Assumption extends StatelessWidget {
  const _Assumption({
    required this.lever,
    required this.percent,
    required this.addedForYou,
    required this.onChange,
  });

  final Lever lever;
  final int percent;
  final bool addedForYou;
  final void Function(int) onChange;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(child: Text(lever.labelText(arabic), style: theme.textTheme.titleSmall)),
              if (addedForYou) NewsMark(strings('whatIf.addedForYou'), news: News.watch),
            ],
          ),
          if (lever.touchesText(arabic) case final touches?) ...[
            const SizedBox(height: 2),
            Text(touches, style: theme.textTheme.bodySmall?.copyWith(color: colors.muted)),
          ],
          const SizedBox(height: 8),
          Text(
            strings('whatIf.changePercent'),
            style: theme.textTheme.labelSmall?.copyWith(color: colors.muted),
          ),
          const SizedBox(height: 4),
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: Row(
              children: [
                for (final step in _steps)
                  Padding(
                    padding: const EdgeInsetsDirectional.only(end: 8),
                    child: ChoiceChip(
                      label: Text(
                        '\u2066${step > 0 ? '+' : ''}$step%\u2069',
                        style: const TextStyle(fontFeatures: [FontFeature.tabularFigures()]),
                      ),
                      selected: step == percent,
                      onSelected: (_) => onChange(step),
                    ),
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// The answer: measured beside supposed, line by line.
class _Result extends StatelessWidget {
  const _Result({required this.result});

  final WhatIfResult result;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall?.copyWith(color: colors.muted);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(strings('whatIf.resultTitle'), style: theme.textTheme.titleSmall),

        // Said once, at the top, in words: none of what follows was recorded.
        if (result.simulatedNotice?.text(arabic) case final String notice) ...[
          const SizedBox(height: 6),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              UprightIcon(Signs.flask, size: 15, color: colors.subtle),
              const SizedBox(width: 6),
              Expanded(child: Text(notice, style: small)),
            ],
          ),
        ],

        const SizedBox(height: 12),
        for (final line in profitLines)
          if (result.baseline[line] case final Metric measured)
            _Line(
              label: strings.or('whatIf.line.$line', line),
              baseline: measured,
              scenario: result.scenario[line],
              change: result.changes[line],
              changePercent: result.changePercents[line],
            ),

        if (result.sensitivity.isNotEmpty) ...[
          const SizedBox(height: 16),
          for (final curve in result.sensitivity)
            Padding(
              padding: const EdgeInsets.only(bottom: 14),
              child: _SensitivityCard(curve: curve),
            ),
        ],

        if (result.cash case final CashImpact cash) ...[
          const SizedBox(height: 4),
          SectionCard(
            title: strings('whatIf.cashTitle'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    if (cash.change != null)
                      Expanded(child: MetricText(cash.change!, strong: true))
                    else
                      const Spacer(),
                    // A dated movement is the ordinary one and is named without colour; an undated one is
                    // the reason a reader doubts the line under it.
                    NewsMark(
                      strings(cash.isDated ? 'whatIf.dated' : 'whatIf.undated'),
                      news: cash.isDated ? News.calm : News.watch,
                    ),
                  ],
                ),
                // Where dated cash actually lives, since this figure is not it.
                if (cash.whyText(arabic) case final String why) ...[
                  const SizedBox(height: 8),
                  Text(why, style: small),
                ],
              ],
            ),
          ),
        ],

        if (result.breakEven case final BreakEven breakEven) ...[
          const SizedBox(height: 12),
          SectionCard(
            title: strings('whatIf.breakEvenTitle'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                MetricGrid(
                  children: [
                    if (breakEven.revenue != null)
                      MetricTile(
                        label: strings('whatIf.breakEvenRevenue'),
                        metric: breakEven.revenue!,
                        dense: true,
                      ),
                    if (breakEven.distance != null)
                      MetricTile(
                        label: strings('whatIf.breakEvenDistance'),
                        metric: breakEven.distance!,
                        dense: true,
                      ),
                  ],
                ),
                if (breakEven.assumesText(arabic) case final String assumes) ...[
                  const SizedBox(height: 8),
                  Text(assumes, style: small),
                ],
              ],
            ),
          ),
        ],

        // The limits of the arithmetic, which are a different statement from "this is
        // simulated": they say what the chain cannot tell apart.
        if (result.limits.isNotEmpty) ...[
          const SizedBox(height: 12),
          SectionCard(
            title: strings('whatIf.limitsTitle'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                for (final warning in result.limits)
                  if (warning.text(arabic) case final String sentence)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 8),
                      child: Text(sentence, style: small),
                    ),
              ],
            ),
          ),
        ],
      ],
    );
  }
}

/// One line of the chain: measured, supposed, and the distance between.
class _Line extends StatelessWidget {
  const _Line({
    required this.label,
    required this.baseline,
    this.scenario,
    this.change,
    this.changePercent,
  });

  final String label;
  final Metric baseline;
  final Metric? scenario;
  final Metric? change;
  final Metric? changePercent;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: theme.textTheme.bodyMedium),
          const SizedBox(height: 4),
          Row(
            children: [
              Expanded(
                child: _Cell(label: strings('whatIf.column.baseline'), metric: baseline),
              ),
              if (scenario case final Metric supposed)
                Expanded(
                  child: _Cell(label: strings('whatIf.column.scenario'), metric: supposed),
                ),
              if (change case final Metric difference)
                Expanded(
                  child: _Cell(
                    label: strings('whatIf.column.change'),
                    metric: difference,
                    change: changePercent,
                  ),
                ),
            ],
          ),
          const SizedBox(height: 6),
          Divider(height: 1, color: colors.subtle.withValues(alpha: 0.2)),
        ],
      ),
    );
  }
}

class _Cell extends StatelessWidget {
  const _Cell({required this.label, required this.metric, this.change});

  final String label;
  final Metric metric;
  final Metric? change;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: theme.textTheme.labelSmall?.copyWith(color: colors.muted)),
        const SizedBox(height: 2),
        // The figure itself cross-fades when a new run replaces it: a reader sees that it
        // changed without ever reading a number between the two.
        FigureFade(value: metric.raw, child: MetricText(metric)),
        // The figure above it carries the mark of an estimate, and holds for both.
        if (change?.isAvailable == true) ...[
          const SizedBox(height: 2),
          SupposedFigures(child: ChangeBadge(change!)),
        ],
      ],
    );
  }
}

/// How net profit moves as one lever is stepped either side of the assumption.
class _SensitivityCard extends StatelessWidget {
  const _SensitivityCard({required this.curve});

  final Sensitivity curve;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final points = curve.points;

    if (points.length < 2) return const SizedBox.shrink();

    final chosen = points.where((p) => p.isTheAssumption).firstOrNull;

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(child: Text(curve.labelText(arabic), style: theme.textTheme.titleSmall)),
              Text(
                strings('whatIf.points', {'n': points.length}),
                style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
            ],
          ),
          const SizedBox(height: 10),
          ChartReveal(
            builder: (context, progress) => SizedBox(
              height: 96,
              child: CustomPaint(
                painter: _SensitivityPainter(
                  values: [
                    for (final point in points) double.tryParse('${point.netProfit.raw ?? 0}') ?? 0,
                  ],
                  markAt: chosen == null ? null : points.indexOf(chosen),
                  progress: progress,
                  line: PremierColors.of(context).brand,
                  mark: PremierColors.of(context).warning,
                  rightToLeft: Directionality.of(context) == TextDirection.rtl,
                ),
                size: Size.infinite,
              ),
            ),
          ),
          const SizedBox(height: 8),
          // The exact figures at the ends and at the assumption, which is what the curve is
          // for: the shape is a hint, the numbers are the answer.
          Row(
            children: [
              Expanded(
                child: _Point(
                  label: '\u2066${points.first.changePercent}%\u2069',
                  metric: points.first.netProfit,
                ),
              ),
              if (chosen != null)
                Expanded(
                  child: _Point(
                    label: '\u2066${chosen.changePercent}%\u2069',
                    metric: chosen.netProfit,
                    emphasised: true,
                  ),
                ),
              Expanded(
                child: _Point(
                  label: '\u2066${points.last.changePercent}%\u2069',
                  metric: points.last.netProfit,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _Point extends StatelessWidget {
  const _Point({required this.label, required this.metric, this.emphasised = false});

  final String label;
  final Metric metric;
  final bool emphasised;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          label,
          style: theme.textTheme.labelSmall?.copyWith(
            color: emphasised ? PremierColors.of(context).warning : colors.muted,
            fontFeatures: const [FontFeature.tabularFigures()],
          ),
        ),
        const SizedBox(height: 2),
        MetricText(metric, strong: emphasised),
      ],
    );
  }
}

class _SensitivityPainter extends CustomPainter {
  _SensitivityPainter({
    required this.values,
    required this.progress,
    required this.line,
    required this.mark,
    required this.rightToLeft,
    this.markAt,
  });

  final List<double> values;

  /// Which point is the reader's own assumption, if any.
  final int? markAt;
  final double progress;
  final Color line;
  final Color mark;
  final bool rightToLeft;

  @override
  void paint(Canvas canvas, Size size) {
    final lowest = values.reduce((a, b) => a < b ? a : b);
    final highest = values.reduce((a, b) => a > b ? a : b);
    final span = highest - lowest;

    // A flat curve is a finding — this lever does nothing — and must read as flat rather than
    // be stretched to fill the box.
    double yOf(double value) =>
        span == 0 ? size.height / 2 : size.height * (1 - (value - lowest) / span) * 0.9 + 4;

    double xOf(int i) {
      final t = values.length == 1 ? 0.0 : i / (values.length - 1);
      return rightToLeft ? size.width * (1 - t) : size.width * t;
    }

    final upTo = (values.length * progress).ceil().clamp(2, values.length);
    final path = Path();

    for (var i = 0; i < upTo; i++) {
      final point = Offset(xOf(i), yOf(values[i]));
      i == 0 ? path.moveTo(point.dx, point.dy) : path.lineTo(point.dx, point.dy);
    }

    canvas.drawPath(
      path,
      Paint()
        ..color = line
        ..style = PaintingStyle.stroke
        ..strokeWidth = 2
        ..strokeJoin = StrokeJoin.round,
    );

    if (markAt case final int at when at < upTo) {
      canvas.drawCircle(Offset(xOf(at), yOf(values[at])), 4, Paint()..color = mark);
    }
  }

  @override
  bool shouldRepaint(_SensitivityPainter old) =>
      old.progress != progress ||
      old.markAt != markAt ||
      old.rightToLeft != rightToLeft ||
      !identical(old.values, values);
}
