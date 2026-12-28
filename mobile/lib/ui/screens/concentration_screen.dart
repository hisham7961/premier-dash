/// Concentration — التركّز. V3 §34 on the handset.
///
/// One question: how much of a figure rests on how few. The answer is a sentence — "23 of 54
/// customers carry 81.4% of revenue" — and everything below it exists to let a reader check
/// that sentence and find the names in it.
///
/// The screen is arranged around the one thing a Pareto reading gets wrong when it is drawn
/// carelessly: the denominator. Shares here are shares of the POSITIVE contribution, because
/// a cumulative share cannot run to a hundred if something in it subtracts. Whatever fell
/// outside that — a customer who bought nothing, one whose returns outweighed their orders,
/// one whose figures could not be measured — is counted in a class of its own, printed, and
/// never folded back in. The net figure sits beside the shares so the two can be compared,
/// and the sentence saying why they differ is on the screen, not in a tooltip.
library;

import 'package:flutter/foundation.dart' show setEquals;
import 'package:material_ui/material_ui.dart';

import '../../core/money.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/concentration.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../kit/panes.dart';
import '../widgets/metrics.dart';
import '../widgets/motion.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'filter_sheet.dart';

/// The classes that are part of the ranking, in reading order, then the three outside it.
const _ranked = ['a', 'b', 'c'];

class ConcentrationScreen extends StatefulWidget {
  const ConcentrationScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<ConcentrationScreen> createState() => _ConcentrationScreenState();
}

class _ConcentrationScreenState extends State<ConcentrationScreen> {
  final _view = GlobalKey<AsyncViewState<Concentration>>();

  AbcOptions? _options;
  Object? _optionsFailure;
  String? _metric;
  String? _dimension;

  @override
  void initState() {
    super.initState();
    _companies = {...widget.filters.companyIds};
    widget.filters.addListener(_onFilters);
    _loadOptions();
  }

  @override
  void dispose() {
    widget.filters.removeListener(_onFilters);
    super.dispose();
  }

  void _reload() => _view.currentState?.refresh();

  Set<int> _companies = const {};

  /// What can be ranked is each company's own.
  void _onFilters() {
    _reload();
    if (setEquals(_companies, widget.filters.companyIds)) return;
    _companies = {...widget.filters.companyIds};
    _loadOptions();
  }

  /// The choices come from the server, which is the only thing that knows which of the
  /// ninety-two figures have parts that add to a whole — and which breakdowns each of those
  /// figures can actually be cut by.
  Future<void> _loadOptions() async {
    final asked = _companies;
    try {
      final options = await widget.auth.intelligence.concentrationOptions(
        widget.filters.analyticsQuery,
      );
      if (!mounted || asked != _companies) return;

      setState(() {
        _options = options;
        _metric ??= options.metrics.isEmpty ? null : options.metrics.first.id;
        final entities = options.entitiesFor(_metric);
        _dimension ??= entities.isEmpty ? null : entities.first.id;
      });
    } catch (cause) {
      if (!mounted || asked != _companies) return;
      setState(() => _optionsFailure = cause);
    }
  }

  /// Changing the figure can invalidate the breakdown: a measure read from invoices cannot be
  /// grouped by a dimension only sales orders carry. The chooser moves to one the figure
  /// accepts rather than asking for a pairing the server will refuse.
  void _chooseMetric(String id) {
    final entities = (_options ?? const AbcOptions()).entitiesFor(id);
    setState(() {
      _metric = id;
      if (entities.isNotEmpty && !entities.any((e) => e.id == _dimension)) {
        _dimension = entities.first.id;
      }
    });
    _reload();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final options = _options;

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(strings('abc.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: switch ((options, _optionsFailure)) {
        (_, final Object failure) => StateBlock(
          state: LoadState.error,
          title: strings('abc.optionsFailed'),
          body: '$failure',
          onRetry: () async {
            setState(() => _optionsFailure = null);
            await _loadOptions();
          },
        ),
        (null, _) => const PanelSkeleton(),
        (final AbcOptions ready, _) when _metric == null || _dimension == null => StateBlock(
          state: LoadState.empty,
          title: strings('abc.noChoicesTitle'),
          body: ready.eligibilityText(strings.isArabic) ?? strings('abc.noChoicesBody'),
        ),
        (final AbcOptions ready, _) => Column(
          children: [
            _Choosers(
              options: ready,
              metric: _metric!,
              dimension: _dimension!,
              onMetric: _chooseMetric,
              onDimension: (id) {
                setState(() => _dimension = id);
                _reload();
              },
            ),
            Expanded(
              child: AsyncView<Concentration>(
                key: _view,
                also: () => (_metric, _dimension),
                load: () => widget.auth.intelligence.concentration(
                  widget.filters.analyticsQuery,
                  metric: _metric!,
                  dimension: _dimension!,
                ),
                builder: (context, result, state) => _Body(
                  result: result,
                  measure: ready.metric(_metric!)?.labelText(strings.isArabic) ?? _metric!,
                ),
              ),
            ),
          ],
        ),
      },
    );
  }
}

class _Choosers extends StatelessWidget {
  const _Choosers({
    required this.options,
    required this.metric,
    required this.dimension,
    required this.onMetric,
    required this.onDimension,
  });

  final AbcOptions options;
  final String metric;
  final String dimension;
  final void Function(String) onMetric;
  final void Function(String) onDimension;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final entities = options.entitiesFor(metric);

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 10, 16, 4),
      child: _Fields(
        children: [
          DropdownButtonFormField<String>(
            initialValue: metric,
            isExpanded: true,
            decoration: InputDecoration(labelText: strings('abc.metricLabel'), isDense: true),
            // In the list a long name goes on below. In the field there is one line for it.
            itemHeight: null,
            items: [
              for (final choice in options.metrics)
                DropdownMenuItem(value: choice.id, child: Text(choice.labelText(arabic))),
            ],
            selectedItemBuilder: (_) => [
              for (final choice in options.metrics)
                Text(choice.labelText(arabic), overflow: TextOverflow.ellipsis),
            ],
            onChanged: (value) => value == null ? null : onMetric(value),
          ),
          DropdownButtonFormField<String>(
            initialValue: entities.any((e) => e.id == dimension) ? dimension : null,
            isExpanded: true,
            decoration: InputDecoration(
              labelText: strings('abc.dimensionLabel'),
              isDense: true,
              helperStyle: TextStyle(color: colors.muted),
            ),
            // In the list a long name goes on below. In the field there is one line for it.
            itemHeight: null,
            items: [
              for (final choice in entities)
                DropdownMenuItem(value: choice.id, child: Text(choice.labelText(arabic))),
            ],
            selectedItemBuilder: (_) => [
              for (final choice in entities)
                Text(choice.labelText(arabic), overflow: TextOverflow.ellipsis),
            ],
            onChanged: (value) => value == null ? null : onDimension(value),
          ),
        ],
      ),
    );
  }
}

/// Fields beside each other where there is room, and one under the other on a phone: half of a phone
/// cuts the name of nearly every choice.
class _Fields extends StatelessWidget {
  const _Fields({required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) => MediaQuery.sizeOf(context).width < 560
      ? Column(spacing: 10, children: children)
      : Row(spacing: 12, children: [for (final child in children) Expanded(child: child)]);
}

class _Body extends StatelessWidget {
  const _Body({required this.result, required this.measure});

  final Concentration result;
  final String measure;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall?.copyWith(color: colors.muted);

    if (!result.available) {
      return StateBlock(
        state: LoadState.empty,
        title: strings('abc.unavailableTitle'),
        body: result.detailText(arabic) ?? strings('abc.unavailableBody'),
      );
    }

    final top = result.classOf('a');

    // A count in a sentence, grouped and — in Arabic — isolated, which is exactly what
    // `Strings.plural` does for the counts it renders itself. These two went in as bare
    // interpolations: `1441` in a line whose other figures read `1,441`, with no isolate to
    // keep the digits from resolving against the Arabic around them.
    final formats = Formats(Localizations.localeOf(context).languageCode);
    String counted(int value) => arabic ? isolated(formats.count(value)) : formats.count(value);

    return ListView(
      padding: pageRoom(context),
      children: [
        // The sentence the screen exists to say. Everything under it is the working.
        if (top != null && top.share != null)
          _Headline(
            lead: strings('abc.headline', {
              'n': counted(top.count),
              'total': counted(result.rankedEntities),
              // Rounded to one place because this is a sentence, not a figure: the server's
              // own 81.3639 is printed unrounded in the Class A card right underneath.
              'share': '${Decimal.tryParse(top.share)?.roundTo(1) ?? top.share}',
            }),
            measure: measure,
          ),

        const SizedBox(height: 14),
        ChartReveal(
          builder: (context, progress) => _Curve(entries: result.entries, progress: progress),
        ),
        const SizedBox(height: 6),
        Text(
          strings('abc.curveSubtitle', {
            'n': result.entries.length,
            'total': result.rankedEntities,
          }),
          style: small,
        ),

        const SizedBox(height: 16),
        for (final id in _ranked)
          if (result.classOf(id) case final AbcClass band)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: _Band(band: band, total: result.rankedEntities),
            ),

        // Everything the share could not account for, named rather than dropped. A ranking
        // that silently omits them reads as though the figure were all accounted for.
        if (result.hasUnranked) ...[
          const SizedBox(height: 4),
          SectionCard(
            title: strings('abc.outsideTitle'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                for (final band in result.classes.where((c) => !_ranked.contains(c.id)))
                  Padding(
                    padding: const EdgeInsets.only(bottom: 6),
                    child: Row(
                      children: [
                        Expanded(child: Text(band.labelText(arabic), style: small)),
                        Text(
                          // Through the shared formatter, like every other count in the app:
                          // a bare interpolation groups nothing, so a five-figure count read
                          // `14732` beside figures that read `14,732`.
                          Formats(Localizations.localeOf(context).languageCode).count(band.count),
                          style: small?.copyWith(
                            fontFeatures: const [FontFeature.tabularFigures()],
                          ),
                          textDirection: TextDirection.ltr,
                        ),
                      ],
                    ),
                  ),
                if (result.netTotal != null) ...[
                  const SizedBox(height: 6),
                  Row(
                    children: [
                      Expanded(child: Text(strings('abc.netBeside'), style: small)),
                      MetricText(result.netTotal!),
                    ],
                  ),
                ],
              ],
            ),
          ),
        ],

        const SizedBox(height: 16),
        Text(strings('abc.rankingTitle'), style: theme.textTheme.titleSmall),
        const SizedBox(height: 8),
        for (final entry in result.entries) _Entry(entry: entry, arabic: arabic),

        const SizedBox(height: 18),
        SectionCard(
          title: strings('abc.boundaryTitle'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (result.basisText(arabic) != null) Text(result.basisText(arabic)!, style: small),
              if (result.thresholds?.boundaryText(arabic) != null) ...[
                const SizedBox(height: 8),
                Text(result.thresholds!.boundaryText(arabic)!, style: small),
              ],
            ],
          ),
        ),
      ],
    );
  }
}

class _Headline extends StatelessWidget {
  const _Headline({required this.lead, required this.measure});

  final String lead;
  final String measure;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        FigureFade(
          value: lead,
          child: Text(lead, style: theme.textTheme.titleMedium),
        ),
        const SizedBox(height: 4),
        Text(measure, style: theme.textTheme.bodySmall?.copyWith(color: colors.muted)),
      ],
    );
  }
}

/// The cumulative share against rank: the shape of the concentration in one glance.
///
/// Deliberately not a bar chart of fifty entities on a handset — at that width each bar is
/// under three pixels and the reader learns nothing a line does not tell them faster. The
/// exact figures are in the list below, which is where they belong.
class _Curve extends StatelessWidget {
  const _Curve({required this.entries, required this.progress});

  final List<AbcEntry> entries;
  final double progress;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final ranked = entries.where((e) => e.ranked).toList();

    if (ranked.length < 2) return const SizedBox.shrink();

    return Semantics(
      label: strings('abc.curveTitle'),
      value: strings('abc.curveReading', {
        'n': ranked.length,
        'share': ranked.last.cumulativeShare ?? '',
      }),
      child: SizedBox(
        height: 132,
        child: CustomPaint(
          painter: _CurvePainter(
            fractions: [for (final e in ranked) e.cumulativeFraction],
            progress: progress,
            line: PremierColors.of(context).brand,
            guide: colors.subtle,
            // Drawn in reading order: in Arabic rank one is on the right.
            rightToLeft: Directionality.of(context) == TextDirection.rtl,
          ),
          size: Size.infinite,
        ),
      ),
    );
  }
}

class _CurvePainter extends CustomPainter {
  _CurvePainter({
    required this.fractions,
    required this.progress,
    required this.line,
    required this.guide,
    required this.rightToLeft,
  });

  /// Cumulative share as a fraction of one, in rank order.
  final List<double> fractions;
  final double progress;
  final Color line;
  final Color guide;
  final bool rightToLeft;

  @override
  void paint(Canvas canvas, Size size) {
    final guides = Paint()
      ..color = guide.withValues(alpha: 0.35)
      ..strokeWidth = 1;

    // The two ceilings the classes are drawn at. Marked rather than labelled: the numbers are
    // in the class cards underneath and do not need repeating on the axis.
    for (final at in const [0.8, 0.95]) {
      final y = size.height * (1 - at);
      canvas.drawLine(Offset(0, y), Offset(size.width, y), guides);
    }

    double xOf(int i) {
      final t = fractions.length == 1 ? 0.0 : i / (fractions.length - 1);
      return rightToLeft ? size.width * (1 - t) : size.width * t;
    }

    final path = Path();
    // Only the part of the curve the reveal has reached, so it draws along its own axis
    // rather than fading in as a whole: the shape is a sequence and reads as one.
    final upTo = (fractions.length * progress).ceil().clamp(2, fractions.length);

    for (var i = 0; i < upTo; i++) {
      final point = Offset(xOf(i), size.height * (1 - fractions[i].clamp(0, 1)));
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
  }

  @override
  bool shouldRepaint(_CurvePainter old) =>
      old.progress != progress ||
      old.rightToLeft != rightToLeft ||
      old.line != line ||
      !identical(old.fractions, fractions);
}

/// One class, with what it holds and how much of the figure it carries.
class _Band extends StatelessWidget {
  const _Band({required this.band, required this.total});

  final AbcClass band;
  final int total;

  /// Not a `const` map: these three answer to the theme, so they are read per build.
  static Map<String, Color> _tonesOf(BuildContext context) {
    final colors = PremierColors.of(context);

    return {'a': colors.brand, 'b': colors.info, 'c': colors.warning};
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final share = double.tryParse(band.share ?? '') ?? 0;

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          FigureRow(
            start: Text(band.labelText(arabic), style: theme.textTheme.titleSmall),
            end: band.contribution == null
                ? const SizedBox.shrink()
                : MetricText(band.contribution!, strong: true),
          ),
          const SizedBox(height: 6),
          FigureRow(
            start: Text(
              strings('abc.bandCount', {'n': band.count, 'total': total}),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
            end: band.share == null
                ? const SizedBox.shrink()
                : Text(
                    '\u2066${band.share}%\u2069',
                    style: theme.textTheme.bodyMedium?.copyWith(
                      fontFeatures: const [FontFeature.tabularFigures()],
                    ),
                  ),
          ),
          const SizedBox(height: 8),
          ProgressBar(percent: share, tone: _tonesOf(context)[band.id]),
          if (band.descriptionText(arabic) != null) ...[
            const SizedBox(height: 8),
            Text(
              band.descriptionText(arabic)!,
              style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
            ),
          ],
        ],
      ),
    );
  }
}

/// One entity in the ranking: its place, its name, what it carries, and how far the running
/// total has got by the time it is counted.
class _Entry extends StatelessWidget {
  const _Entry({required this.entry, required this.arabic});

  final AbcEntry entry;
  final bool arabic;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final figures = theme.textTheme.bodySmall?.copyWith(
      color: colors.muted,
      fontFeatures: const [FontFeature.tabularFigures()],
    );

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 7),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              SizedBox(
                width: 28,
                child: Text('${entry.rank}', style: figures, textDirection: TextDirection.ltr),
              ),
              Expanded(child: Text(entry.label, style: theme.textTheme.bodyMedium)),
              const SizedBox(width: 8),
              MetricText(entry.contribution),
            ],
          ),
          const SizedBox(height: 4),
          Padding(
            padding: const EdgeInsetsDirectional.only(start: 28),
            child: Wrap(
              children: [
                if (entry.classText(arabic) != null)
                  Padding(
                    padding: const EdgeInsetsDirectional.only(end: 8),
                    child: Text(entry.classText(arabic)!, style: figures),
                  ),
                if (entry.share != null) Text('\u2066${entry.share}%\u2069', style: figures),
                if (entry.cumulativeShare != null) ...[
                  const SizedBox(width: 10),
                  Text(
                    strings('abc.cumulativeTo', {'share': entry.cumulativeShare!}),
                    style: figures,
                  ),
                ],
                // Two equal figures are two equal figures, whatever order they came in.
                if (entry.tied) ...[
                  const SizedBox(width: 8),
                  Text(strings('abc.tied'), style: figures),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}
