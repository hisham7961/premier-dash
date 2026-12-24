/// Tiles, banners and charts — the parts that put a figure in front of a reader.
library;

import 'dart:math' as math;

import 'package:fl_chart/fl_chart.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/freshness.dart';
import '../../models/metric.dart';
import '../../theme/app_theme.dart';
import 'figure_text.dart';
import 'metric_hint.dart';
import 'motion.dart';
import 'primitives.dart';
import 'supposed_figures.dart';

export 'supposed_figures.dart';

/// What a metric counts, which decides how it is written.
enum MetricKind { money, count, percent }

/// A count or a quantity in digits, with the fraction it has: two and a half kilograms are no whole
/// number, and read as one they became none at all. A dash where there is no figure.
String quantityText(Metric metric, Formats formats) => metric.count != null
    ? formats.count(metric.count)
    : formats.decimal(metric.decimal, places: metric.displayDecimals ?? 0);

/// One metric as a figure: a list row's, a pair's, or the one a page leads with.
///
/// An estimate carries its mark, a figure known only between two bounds shows both, and one there
/// is not says so in two words. Why there is none is for the region around it to say
/// (`figures.dart`).
class MetricText extends StatelessWidget {
  const MetricText(
    this.metric, {
    super.key,
    this.strong = false,
    this.kind = MetricKind.money,
    this.signed = false,
    this.style,
  });

  final Metric metric;
  final bool strong;
  final MetricKind kind;
  final bool signed;

  /// A row's own type where nothing is said.
  final TextStyle? style;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final type =
        style ??
        Theme.of(context).textTheme.bodyMedium
            ?.copyWith(fontSize: 14, fontWeight: strong ? FontWeight.w700 : FontWeight.w500);

    if (metric.isRange) {
      return Text(
        strings('metric.rangeSpan', {'low': _bound(metric.low), 'high': _bound(metric.high)}),
        style: type,
      );
    }

    if (!metric.isAvailable) {
      return Text(
        strings('metric.unavailable'),
        style: type?.copyWith(
          color: colors.muted,
          fontSize: math.max(12, (type.fontSize ?? 14) * 0.8),
        ),
      );
    }

    // Keyed on the figure itself: switching company or moving the period is exactly when a
    // number has to be SEEN to change, and a cross-fade shows that without ever drawing an
    // amount between the old one and the new one.
    final figure = FigureFade(
      value: '${metric.raw}',
      child: FittedBox(
        fit: BoxFit.scaleDown,
        alignment: AlignmentDirectional.centerStart,
        child: switch (kind) {
          MetricKind.count => Text(
            quantityText(metric, Formats(strings.locale.languageCode)),
            style: type?.copyWith(fontFeatures: const [FontFeature.tabularFigures()]),
          ),
          MetricKind.percent => MoneyText(
            metric.raw,
            percent: true,
            decimals: metric.displayDecimals,
            signed: signed,
            style: type,
          ),
          MetricKind.money => MoneyText(
            metric.raw,
            currency: metric.currency,
            decimals: metric.displayDecimals ?? 3,
            signed: signed,
            style: type,
          ),
        },
      ),
    );

    if (!metric.isEstimate || SupposedFigures.areOver(context)) return figure;

    return Wrap(
      spacing: 8,
      runSpacing: 4,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [figure, StatusChip(strings('metric.estimate'))],
    );
  }

  /// One end of a band, in a sentence, so it is a run of its own.
  String _bound(Object? value) {
    final amount = Decimal.tryParse(value);
    if (amount == null) return '—';

    return figureRun(
      const MoneyFormat().format(amount, decimals: metric.displayDecimals),
      currency: kind == MetricKind.money ? metric.currency : null,
      percent: kind == MetricKind.percent,
    );
  }
}

/// One figure with its label and, when there is one, its change.
///
/// A metric the backend could not compute is shown as the reason it could not, never as a
/// zero and never as a blank. That is the single rule this whole app is arranged around.
///
/// [metricKey] names the figure in the server's dictionary, and naming it puts a ⓘ beside
/// the label that opens that figure's own entry — the hint the web has carried under every
/// finance section since §29, which the handset published only as a separate index screen.
/// See `metric_hint.dart`. A key the reader's permissions hide has no entry and therefore no
/// marker; so does a tile on a screen that installs no [MetricDictionaryScope], which is why
/// naming the key is safe everywhere and changes nothing on its own.
class MetricTile extends StatelessWidget {
  const MetricTile({
    super.key,
    required this.label,
    required this.metric,
    this.metricKey,
    this.change,
    this.previous,
    this.verdict,
    this.dense = false,
    this.onTap,
  });

  final String label;
  final Metric metric;

  /// The figure's key in `GET /api/v1/kpis/definitions`, e.g. `gross_profit`.
  final String? metricKey;

  /// How the figure moved, with the server's word on whether that is good news.
  final MetricSeries? change;
  final Metric? previous;

  /// The server's word on whether a distance from plan is welcome. Over and under are not good and
  /// bad, so it colours the figure, stands beneath it in words, and the sign does neither.
  final bool? verdict;
  final bool dense;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final basisNote = metric.basisText(strings.isArabic, strings.or, strings('metric.estimate'));
    final explained = MetricDictionaryScope.entryOf(context, metricKey) != null;

    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(14),
      child: Padding(
        padding: EdgeInsets.all(dense ? 12 : 14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              label,
              style: theme.textTheme.bodySmall?.copyWith(
                color: colors.muted,
                fontWeight: FontWeight.w600,
              ),
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
            ),
            const SizedBox(height: 8),
            /*
             * The marker shares the figure's line, not the label's.
             *
             * Measured both ways before choosing. On the label's line it cost 22 points of
             * every line of a dense tile's two — the tile is a third of a phone wide — and
             * at the ordinary text size that was enough to take "المفوترة" off the end of
             * "صافي المبيعات المفوترة", which turns net invoiced sales into net sales. A
             * clipped label is not a shorter label; it is a different figure's name. The
             * figure beside it is already laid out in a `FittedBox`, so the same 22 points
             * cost it nothing but, at the extreme, a hair of type size, and nothing of the
             * amount itself.
             *
             * Without an entry there is no row at all, so a tile whose figure the catalogue
             * does not carry — which includes every figure this reader's role hides — is
             * laid out exactly as it was before this existed.
             */
            if (explained)
              Row(
                children: [
                  Expanded(
                    child: metric.isAvailable
                        ? _value(context)
                        : _unavailable(context, strings, colors),
                  ),
                  MetricHint(metricKey: metricKey),
                ],
              )
            else if (metric.isAvailable)
              _value(context)
            else
              _unavailable(context, strings, colors),
            if (verdict != null && metric.isAvailable)
              Text(
                strings(verdict! ? 'budgets.favourable' : 'budgets.unfavourable'),
                style: theme.textTheme.bodySmall?.copyWith(color: _verdictColor(context)),
              ),
            if (change?.movement != null) ...[
              const SizedBox(height: 6),
              ChangeBadge(
                change!.percent,
                points: change!.points,
                direction: change!.direction,
                favourable: change!.favourable,
                compact: dense,
              ),
            ],
            if (previous != null && previous!.isAvailable) ...[
              const SizedBox(height: 2),
              // Wrapped, not a Row: a tile is a third of a phone wide and the previous
              // period's amount does not share that line with its own label.
              Wrap(
                spacing: 4,
                children: [
                  Text(
                    strings('metric.previous'),
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle, fontSize: 11),
                  ),
                  // With its code, like the current value above it. A bare comparison
                  // figure under a figure that carries one does not say what it is in.
                  MoneyText(
                    previous!.decimal,
                    currency: previous!.currency,
                    decimals: previous!.decimals,
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle, fontSize: 11),
                  ),
                  if (previous!.isEstimate) StatusChip(strings('metric.estimate')),
                ],
              ),
            ],
            if (metric.isPartial) ...[
              const SizedBox(height: 6),
              StatusChip(strings('metric.partial'), tone: PremierColors.of(context).warning),
            ],
            // An estimate is shown like any other figure, and never without saying so.
            if (metric.isEstimate) ...[
              const SizedBox(height: 6),
              StatusChip(strings('metric.estimate')),
              if (basisNote != null)
                Padding(
                  padding: const EdgeInsets.only(top: 2),
                  child: ProseText(
                    basisNote,
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle, fontSize: 11),
                  ),
                ),
            ],
          ],
        ),
      ),
    );
  }

  Color? _verdictColor(BuildContext context) => switch (verdict) {
    true => PremierColors.of(context).positive,
    false => PremierColors.of(context).negative,
    null => null,
  };

  Widget _value(BuildContext context) {
    final theme = Theme.of(context);
    final style = (dense ? theme.textTheme.titleLarge : theme.textTheme.headlineSmall)?.copyWith(
      color: _verdictColor(context),
      fontFeatures: const [FontFeature.tabularFigures()],
    );

    // A count is a count; only an amount carries a currency and decimals.
    if (metric.currency == null && metric.raw is int) {
      return FigureFade(
        value: metric.raw,
        child: Text(
          Formats(Localizations.localeOf(context).languageCode).count(metric.count),
          style: style,
        ),
      );
    }

    // One run, not three children. As a row the code, the digits and the per-cent sign are
    // laid out in the direction of the screen, so a tile reading "KWD 158,014.090" in
    // English read "158,014.090 KWD" in Arabic and a percentage read "%29.23".
    return FigureFade(
      value: '${metric.raw}',
      child: FittedBox(
        fit: BoxFit.scaleDown,
        alignment: AlignmentDirectional.centerStart,
        child: MoneyText(
          metric.decimal,
          currency: metric.currency,
          decimals: metric.displayDecimals,
          percent: metric.isPercent,
          signed: verdict != null,
          style: style,
        ),
      ),
    );
  }

  Widget _unavailable(BuildContext context, Strings strings, PremierColors colors) {
    final key = switch (metric.state) {
      MetricState.notConfigured => 'metric.notConfigured',
      MetricState.noData => 'metric.noData',
      _ => 'metric.unavailable',
    };

    // `reason` is the server's machine code, and this line used to print it: a phone showed
    // `never_synced` under a blank tile while the web showed the sentence. Resolved through the
    // shared rule on the model, so the dictionary is consulted first and the server's own
    // sentence is the fallback.
    final why = metric.reasonText(strings.isArabic, strings.or, '');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          strings(key),
          style: Theme.of(context).textTheme.titleMedium?.copyWith(color: colors.subtle),
        ),
        // Whole, however narrow the tile: cut at two lines, a reason stopped before the part
        // that says what would put it right.
        if (why != null)
          Padding(
            padding: const EdgeInsets.only(top: 2),
            child: ProseText(
              why,
              style: Theme.of(context).textTheme.bodySmall
                  ?.copyWith(color: colors.subtle, fontSize: 11),
            ),
          ),
      ],
    );
  }
}

/// A grid of tiles that reflows rather than scrolling sideways.
class MetricGrid extends StatelessWidget {
  const MetricGrid({super.key, required this.children, this.minTileWidth = 164});

  final List<Widget> children;
  final double minTileWidth;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, constraints) {
      final columns = (constraints.maxWidth / minTileWidth).floor().clamp(2, 4);
      final width = (constraints.maxWidth - (columns - 1) * 10) / columns;
      return Wrap(
        spacing: 10,
        runSpacing: 10,
        children: [
          for (final child in children)
            SizedBox(
              width: width,
              child: Card(child: child),
            ),
        ],
      );
    },
  );
}

/// The honesty banners: demo data, a dataset never read, a failing sync, data older than
/// expected.
///
/// None of them can be dismissed. A reader who has swiped away "these are demo figures" is
/// a reader who will quote demo figures in a meeting.
///
/// The never-read banner is the one this widget was missing. `never_synced` is matched by
/// neither [Freshness.isFailing] nor [Freshness.isStale], so a screen whose figures had never
/// been measured drew nothing at all while the web client drew a danger banner over the same
/// response. A zero in a money column is a claim — nothing owed, nothing owing, no cash — and
/// a handset is exactly where that claim gets read and repeated.
class FreshnessBanners extends StatelessWidget {
  const FreshnessBanners(this.freshness, {super.key});

  final Freshness freshness;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final warnings = freshness.warnings;
    if (warnings.isEmpty) return const SizedBox.shrink();

    return Column(
      children: [
        for (final warning in warnings)
          Padding(
            padding: const EdgeInsets.only(bottom: 10),
            child: _said(context, strings, warning),
          ),
      ],
    );
  }

  static Widget _said(BuildContext context, Strings strings, FreshnessWarning warning) {
    final colors = PremierColors.of(context);
    final of = warning.of;
    final several = warning.account != null;
    final age = {'age': ageLabel(strings, of.ageSeconds)};

    final (tone, icon, title, body) = switch (warning.trouble) {
      FreshnessTrouble.demo => (
        colors.warning,
        Icons.science_outlined,
        strings('freshness.demoTitle'),
        strings(several ? 'freshness.demoOfBody' : 'freshness.demoBody'),
      ),
      // The count is stated only when the server named the datasets. `never_synced` with no
      // names at all means nothing has been read whatsoever, which is a different sentence
      // from "two of them" and must never be written as "0 data sets". Beside another account
      // the figures are not blank: they are without what this one holds.
      FreshnessTrouble.neverSynced => (
        colors.negative,
        Icons.visibility_off_outlined,
        strings('freshness.neverSyncedTitle'),
        switch (of.neverSyncedCount) {
          null => strings(
            several ? 'freshness.neverSyncedOfBodyAll' : 'freshness.neverSyncedBodyAll',
          ),
          final count => strings.plural(
            several ? 'freshness.neverSyncedOfBody' : 'freshness.neverSyncedBody',
            count,
          ),
        },
      ),
      FreshnessTrouble.failing => (
        colors.negative,
        Icons.sync_problem_rounded,
        strings('freshness.failingTitle'),
        strings('freshness.failingBody'),
      ),
      FreshnessTrouble.switchedOff => (
        colors.info,
        Icons.pause_circle_outline_rounded,
        strings('freshness.switchedOffTitle'),
        strings('freshness.switchedOffBody', age),
      ),
      FreshnessTrouble.stale => (
        colors.info,
        Icons.schedule_rounded,
        strings('freshness.staleTitle'),
        strings(several ? 'freshness.staleOfBody' : 'freshness.staleBody', age),
      ),
    };

    return Notice(
      tone: tone,
      icon: icon,
      title: several
          ? strings('freshness.ofAccount', {'what': title, 'account': isolated(warning.account!)})
          : title,
      body: body,
    );
  }

  static String ageLabel(Strings strings, int? seconds) {
    if (seconds == null) return '—';
    final (unit, amount) = Formats.age(seconds);
    return switch (unit) {
      'second' => strings.plural('freshness.secondsAgo', amount),
      'minute' => strings.plural('freshness.minutesAgo', amount),
      'hour' => strings.plural('freshness.hoursAgo', amount),
      _ => strings.plural('freshness.daysAgo', amount),
    };
  }
}

/// Something a reader has to know before they read what is under it: a word, a shape and a colour.
class Notice extends StatelessWidget {
  const Notice({
    super.key,
    required this.tone,
    required this.icon,
    required this.title,
    required this.body,
  });

  final Color tone;
  final IconData icon;
  final String title;
  final String body;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(12),
    decoration: BoxDecoration(
      color: tone.withValues(alpha: 0.05),
      borderRadius: BorderRadius.circular(12),
      border: Border.all(color: tone.withValues(alpha: 0.32)),
    ),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Icon(icon, size: 18, color: tone),
        const SizedBox(width: 10),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                title,
                style: TextStyle(color: tone, fontSize: 13.5, fontWeight: FontWeight.w700),
              ),
              const SizedBox(height: 2),
              Text(body, style: Theme.of(context).textTheme.bodySmall),
            ],
          ),
        ),
      ],
    ),
  );
}

/// The trend, as a line. The points are the API's own buckets; nothing is interpolated and
/// nothing is smoothed into a shape the data does not have.
class TrendChart extends StatelessWidget {
  const TrendChart({
    super.key,
    required this.points,
    this.currency,
    this.decimals,
    this.unit,
    this.partialFrom,
    this.grain,
  });

  /// Each entry is `{ bucket, value, count, state }` straight from the API.
  final List<Map<String, dynamic>> points;
  final String? currency;

  /// How many decimals that currency has, as the server states it. The tooltip prints the
  /// figure to this many places; three was assumed before, which is the dinar's.
  final int? decimals;

  /// The word after a figure that is not money, such as points of a score.
  final String? unit;

  /// What a bucket is: an hour, a day, a week, a month. A monthly bucket is labelled as a
  /// month, because "1 Dec" twice over on a thirteen-month axis names two different years.
  final String? grain;

  /// Index of the first bucket the period does not cover in full — the current month, this
  /// week. Its segment is drawn dashed, so a fortnight of trade is not read as a collapse.
  final int? partialFrom;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);

    // fl_chart needs doubles to draw a line. This is the one place a figure becomes a double
    // — for the geometry of the plot only. Every label and every tooltip beside it is still
    // rendered from the original decimal string.
    //
    // Indexed against the whole series, not against the points that have a figure. Dropping
    // the absent ones used to re-index x as well, so the remaining buckets were redrawn
    // closer together and the line across the hole had a slope the data does not have.
    final spots = <FlSpot>[
      for (var i = 0; i < points.length; i++)
        if (points[i]['value'] != null)
          FlSpot(i.toDouble(), double.tryParse('${points[i]['value']}') ?? 0),
    ];

    if (spots.length < 2) {
      return SizedBox(
        height: 120,
        child: Center(
          child: Text(
            Strings.of(context)('metric.noData'),
            style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.subtle),
          ),
        ),
      );
    }

    final (minY, maxY) = _extent(spots);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return ChartSweep(
      child: SizedBox(
        height: 190,
        child: LineChart(
          // Zero, deliberately: fl_chart would otherwise tween one dataset into
          // the next over 150ms, drawing a run of amounts nobody measured. The
          // arrival is revealed by the sweep around this chart instead.
          duration: Duration.zero,
          LineChartData(
            minY: minY,
            maxY: maxY,
            // Zero is drawn on top of the grid whenever the axis reaches below it: a closing
            // balance of −4,629,603 means nothing without the nothing it is under.
            extraLinesData: ExtraLinesData(
              horizontalLines: [
                if (minY < 0)
                  HorizontalLine(
                    y: 0,
                    color: colors.subtle.withValues(alpha: 0.55),
                    strokeWidth: 1,
                    dashArray: const [4, 3],
                  ),
              ],
            ),
            gridData: FlGridData(
              show: true,
              drawVerticalLine: false,
              horizontalInterval: (maxY - minY) / 3,
              getDrawingHorizontalLine: (_) =>
                  FlLine(color: colors.subtle.withValues(alpha: 0.18), strokeWidth: 1),
            ),
            borderData: FlBorderData(show: false),
            titlesData: FlTitlesData(
              topTitles: const AxisTitles(sideTitles: SideTitles(showTitles: false)),
              rightTitles: const AxisTitles(sideTitles: SideTitles(showTitles: false)),
              leftTitles: const AxisTitles(sideTitles: SideTitles(showTitles: false)),
              bottomTitles: AxisTitles(
                sideTitles: SideTitles(
                  showTitles: true,
                  reservedSize: 26,
                  interval: (points.length / 4).ceilToDouble(),
                  // The last point only where the steps reach it: one step short, its label is drawn
                  // over its neighbour's.
                  maxIncluded: (points.length - 1) % (points.length / 4).ceil() == 0,
                  getTitlesWidget: (value, meta) {
                    final index = value.round();
                    if (index < 0 || index >= points.length) return const SizedBox.shrink();
                    return SideTitleWidget(
                      meta: meta,
                      space: 6,
                      // The first and the last label stay inside the card.
                      fitInside: SideTitleFitInsideData.fromTitleMeta(meta, distanceFromEdge: 0),
                      child: Text(
                        grain == null
                            ? formats.dateShort('${points[index]['bucket']}'.replaceAll(' ', 'T'))
                            : formats.bucketShort(
                                '${points[index]['bucket']}'.replaceAll(' ', 'T'),
                                grain,
                              ),
                        style: TextStyle(fontSize: 10, color: colors.subtle),
                      ),
                    );
                  },
                ),
              ),
            ),
            lineTouchData: LineTouchData(
              touchTooltipData: LineTouchTooltipData(
                // The tooltip is the only place this chart states an exact figure, so it is
                // held to the design system's own `--chart-tooltip-*` pair rather than to
                // fl_chart's default — a single slate in both themes, which the app's own
                // text colour met at 3.13:1 in the light theme.
                getTooltipColor: (_) => colors.chartTooltipBackground,
                // A white tooltip over a white card needs an edge to be a tooltip at all.
                tooltipBorder: BorderSide(color: colors.subtle.withValues(alpha: 0.45)),
                // `spot.x`, not `spot.spotIndex`: a series with a gap in it is several bars,
                // and `spotIndex` counts within one of them. The x value is the bucket.
                getTooltipItems: (touched) => [
                  for (final spot in touched)
                    LineTooltipItem(
                      '${figureRun(const MoneyFormat().format(Decimal.tryParse(points[spot.x.round()]['value']) ?? Decimal.zero, decimals: moneyDecimals([decimals])), currency: currency)}${unit == null ? '' : ' $unit'}'
                      '\n${formats.date('${points[spot.x.round()]['bucket']}'.replaceAll(' ', 'T'))}',
                      TextStyle(
                        color: colors.chartTooltipText,
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                ],
              ),
            ),
            lineBarsData: _bars(context, spots),
          ),
        ),
      ),
    );
  }

  /// The vertical extent of the plot, read off the data rather than assumed.
  ///
  /// `minY: 0` was hard-coded and `maxY` was `max * 1.15`, which is right for a magnitude —
  /// revenue, quantity, a count — and wrong for anything signed. The cash-flow screen draws a
  /// closing balance through this widget under a card titled "Closing balance by bucket", so
  /// a month that runs out of money had its line pinned to the floor; and for a wholly
  /// negative horizon, which the repository's own captured fixture is (all thirty closings
  /// about −4.6M), `maxY` fell to the `<= 0 ? 1` branch and the axis was 0..1 with no part of
  /// the line inside it.
  ///
  /// Zero stays on the axis in both directions. A series that never goes below zero still
  /// starts there, so a 3% rise is not drawn as a doubling; a series that does goes as far
  /// below as the data does, with the same padding at both ends.
  (double, double) _extent(List<FlSpot> spots) {
    var low = spots.map((s) => s.y).reduce((a, b) => a < b ? a : b);
    var high = spots.map((s) => s.y).reduce((a, b) => a > b ? a : b);

    if (low > 0) low = 0;
    if (high < 0) high = 0;

    final span = high - low;
    final pad = span > 0 ? span * 0.15 : 1.0;

    return (low < 0 ? low - pad : low, high + pad);
  }

  /// The line, in as many pieces as the data has runs.
  ///
  /// Two cuts, for two different reasons. A bucket with no figure at all breaks the series:
  /// the call sites pass `isAvailable ? raw : null`, and joining across that would draw a
  /// measurement nobody made. A bucket the period does not cover in full is drawn dashed from
  /// one point early, so a fortnight of trade is not read as a collapse and the two still
  /// meet.
  List<LineChartBarData> _bars(BuildContext context, List<FlSpot> spots) {
    LineChartBarData bar(List<FlSpot> of, {bool dashed = false}) => LineChartBarData(
      spots: of,
      isCurved: false,
      barWidth: 2.4,
      color: PremierColors.of(context).brand,
      dashArray: dashed ? const [6, 4] : null,
      // A run of one has no line to show, so the point itself is what says the figure is
      // there. Without this a bucket between two absent ones would simply be missing.
      dotData: FlDotData(show: of.length == 1),
      belowBarData: BarAreaData(
        show: true,
        gradient: LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [
            PremierColors.of(context).brand.withValues(alpha: dashed ? 0.12 : 0.26),
            PremierColors.of(context).brand.withValues(alpha: 0.0),
          ],
        ),
      ),
    );

    // Runs of buckets that are next to each other on the axis and all have a figure.
    final runs = <List<FlSpot>>[];
    for (final spot in spots) {
      if (runs.isEmpty || spot.x != runs.last.last.x + 1) {
        runs.add([spot]);
      } else {
        runs.last.add(spot);
      }
    }

    final cut = partialFrom;
    final bars = <LineChartBarData>[];

    for (final run in runs) {
      if (cut == null || run.length < 2) {
        bars.add(bar(run, dashed: cut != null && cut > 0 && run.first.x >= cut));
        continue;
      }

      final at = run.indexWhere((spot) => spot.x >= cut);
      if (at < 0 || cut <= 0) {
        bars.add(bar(run));
      } else if (at == 0) {
        bars.add(bar(run, dashed: true));
      } else {
        bars.add(bar(run.sublist(0, at)));
        bars.add(bar(run.sublist(at - 1), dashed: true));
      }
    }

    return bars;
  }
}

/// A ranked list of shares — by company, brand, product or customer.
class BarList extends StatelessWidget {
  const BarList({super.key, required this.rows, this.currency, this.decimals, this.secondaryKey});

  /// `{ key, label, value, share }` as the breakdown endpoints send it.
  final List<Map<String, dynamic>> rows;
  final String? currency;
  final int? decimals;

  /// A field on each row holding one already-written line to print under the label — the
  /// units sold behind a revenue figure, say. Written by the caller, in the caller's
  /// language, because a counted noun is not a number with a word glued on.
  final String? secondaryKey;

  @override
  Widget build(BuildContext context) {
    if (rows.isEmpty) {
      return Text(
        Strings.of(context)('metric.noData'),
        style: Theme.of(context).textTheme.bodySmall
            ?.copyWith(color: PremierColors.of(context).subtle),
      );
    }

    final top = Decimal.tryParse(rows.first['value']);

    return Column(
      children: [
        for (final row in rows) ...[
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 7),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            '${row['label'] ?? row['key']}',
                            style: Theme.of(context).textTheme.bodyLarge?.copyWith(fontSize: 13.5),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                          ),
                          if (secondaryKey != null && row[secondaryKey] != null)
                            Text(
                              '${row[secondaryKey]}',
                              style: Theme.of(context).textTheme.bodySmall?.copyWith(
                                color: PremierColors.of(context).subtle,
                                fontSize: 11.5,
                              ),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                            ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 10),
                    MoneyText(
                      row['value'],
                      // The breakdown's own currency: a share of revenue is money, and this
                      // list is read beside figures that carry their code.
                      currency: currency,
                      decimals: decimals,
                      style: Theme.of(context).textTheme.bodyLarge
                          ?.copyWith(fontSize: 13.5, fontWeight: FontWeight.w700),
                    ),
                  ],
                ),
                const SizedBox(height: 6),
                ProgressBar(percent: _share(row, top), height: 6),
              ],
            ),
          ),
        ],
      ],
    );
  }

  /// The share the API gave, or the value against the largest row when it gave none.
  double _share(Map<String, dynamic> row, Decimal? top) {
    final share = double.tryParse('${row['share']}');
    if (share != null) return share;
    final value = double.tryParse('${row['value']}');
    final max = top == null ? null : double.tryParse(top.toString());
    if (value == null || max == null || max == 0) return 0;
    return (value / max) * 100;
  }
}
