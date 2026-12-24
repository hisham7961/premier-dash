/// Measured history and what is projected beyond it, on one axis and told apart at a glance.
///
/// Three decisions carry the whole chart, and they are the same three the web client makes,
/// because an owner who looks at one on a phone and the other on a desk must not have to
/// learn two pictures:
///
/// - The measured line is solid and the projection is dashed, and they are *separate series*
///   rather than one line that changes style halfway. Where the record stops has to be
///   visible without reading a legend.
/// - The band is a ribbon under the projection, never error bars. Its width at each step is
///   what `ForecastEngine::band()` computed for *that* step — 1.96 times the spread of the
///   backtest errors measured at that same distance ahead — so it may widen, stay flat or
///   narrow. It does not widen with distance by construction, and this comment used to say
///   it did: a claim about the shape of uncertainty that the engine does not make, in the
///   file an engineer would edit, next to a root-step widening that was removed as a defect.
/// - Where the engine withheld a band — a step the backtest never reached — none is drawn.
///   A ribbon of zero width reads as certainty.
///
/// No smoothing: a spline draws values nobody measured and nothing projected.
library;

import 'package:fl_chart/fl_chart.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/forecast.dart';
import '../../theme/app_theme.dart';
import 'motion.dart';

/// How far apart the lines of a grid stand that is drawn from [lowest] to [highest], nought always between
/// them. It follows the whole of what is drawn, so there are about three lines whatever the figures come to.
double gridStep(double lowest, double highest) {
  final whole = (highest > 0 ? highest : 0.0) - (lowest < 0 ? lowest : 0.0);

  return whole == 0 ? 1 : whole / 3;
}

class ForecastChart extends StatelessWidget {
  const ForecastChart({super.key, required this.forecast, this.height = 190});

  final Forecast forecast;
  final double height;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    final history = forecast.history;
    final points = forecast.projection.points;
    final measured = [for (final point in history) double.tryParse(point.value)];
    final drawable = measured.whereType<double>().toList();

    if (drawable.length < 2) {
      return SizedBox(
        height: 110,
        child: Center(
          child: Text(
            strings('statistics.tooFewPoints'),
            style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.subtle),
            textAlign: TextAlign.center,
          ),
        ),
      );
    }

    final cut = history.length - 1;
    final buckets = [for (final p in history) p.bucket, for (final p in points) p.bucket];
    final flagged = forecast.flagged;

    final measuredSpots = <FlSpot>[
      for (var i = 0; i < measured.length; i++)
        measured[i] == null ? FlSpot.nullSpot : FlSpot(i.toDouble(), measured[i]!),
    ];

    // The projection starts from the last measured point, so the two lines meet instead of
    // leaving a gap the eye reads as missing data.
    final projectedSpots = <FlSpot>[
      if (drawable.isNotEmpty) FlSpot(cut.toDouble(), measured[cut] ?? drawable.last),
      for (var i = 0; i < points.length; i++)
        FlSpot((history.length + i).toDouble(), double.tryParse(points[i].value) ?? 0),
    ];

    final banded = points.where((p) => p.hasBand).isNotEmpty;
    final lowerSpots = <FlSpot>[
      if (banded) FlSpot(cut.toDouble(), measured[cut] ?? drawable.last),
      for (var i = 0; i < points.length; i++)
        if (points[i].hasBand)
          FlSpot((history.length + i).toDouble(), double.tryParse(points[i].lower!) ?? 0),
    ];
    final upperSpots = <FlSpot>[
      if (banded) FlSpot(cut.toDouble(), measured[cut] ?? drawable.last),
      for (var i = 0; i < points.length; i++)
        if (points[i].hasBand)
          FlSpot((history.length + i).toDouble(), double.tryParse(points[i].upper!) ?? 0),
    ];

    final everything = <double>[
      ...drawable,
      for (final spot in projectedSpots) spot.y,
      for (final spot in lowerSpots) spot.y,
      for (final spot in upperSpots) spot.y,
    ];
    final highest = everything.reduce((a, b) => a > b ? a : b);
    final lowest = everything.reduce((a, b) => a < b ? a : b);

    // The projection reads as the same figure seen less certainly: the measured hue, lighter.
    final ahead = PremierColors.of(context).brand.withValues(alpha: 0.7);

    final supposed = history.where((point) => point.isEstimate).length;

    return Semantics(
      label: formats.facts([
        // One that holds estimates alone has nothing measured in it, and is not said to count some.
        if (supposed < history.length)
          strings.plural('outlook.nMeasured', history.length - supposed),
        if (supposed > 0) strings.plural('outlook.nEstimated', supposed),
        if (points.isNotEmpty) strings.plural('outlook.nProjected', points.length),
      ]),
      child: ChartSweep(
        child: SizedBox(
          height: height,
          child: LineChart(
            // Zero, deliberately: fl_chart would otherwise tween one dataset into
            // the next over 150ms, drawing a run of amounts nobody measured. The
            // arrival is revealed by the sweep around this chart instead.
            duration: Duration.zero,
            LineChartData(
              minX: -0.5,
              maxX: (buckets.length - 1) + 0.5,
              minY: lowest < 0 ? lowest * 1.1 : 0,
              maxY: highest <= 0 ? 1 : highest * 1.12,
              gridData: FlGridData(
                show: true,
                drawVerticalLine: false,
                horizontalInterval: gridStep(lowest, highest),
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
                    interval: (buckets.length / 4).ceilToDouble(),
                    getTitlesWidget: (value, meta) {
                      final index = value.round();
                      if (index < 0 || index >= buckets.length) return const SizedBox.shrink();
                      if ((value - index).abs() > 0.01) return const SizedBox.shrink();
                      return Padding(
                        padding: const EdgeInsets.only(top: 6),
                        child: Text(
                          formats.bucketShort(buckets[index].replaceAll(' ', 'T'), forecast.grain),
                          style: TextStyle(fontSize: 10, color: colors.subtle),
                        ),
                      );
                    },
                  ),
                ),
              ),
              // Where the record stops.
              extraLinesData: points.isEmpty
                  ? const ExtraLinesData()
                  : ExtraLinesData(
                      verticalLines: [
                        VerticalLine(
                          x: cut.toDouble(),
                          color: colors.subtle.withValues(alpha: 0.6),
                          strokeWidth: 1,
                          dashArray: const [3, 3],
                        ),
                      ],
                    ),
              lineTouchData: const LineTouchData(enabled: false),
              betweenBarsData: [
                if (banded)
                  BetweenBarsData(
                    fromIndex: 2,
                    toIndex: 3,
                    color: PremierColors.of(context).brand.withValues(alpha: 0.14),
                  ),
              ],
              lineBarsData: [
                LineChartBarData(
                  spots: measuredSpots,
                  isCurved: false,
                  barWidth: 2.2,
                  color: PremierColors.of(context).brand,
                  dotData: FlDotData(
                    // Only the buckets the detector marked and those that are estimates, so a ring
                    // means something: the first in the colour of a warning, the second in the line's.
                    show: flagged.isNotEmpty || supposed > 0,
                    checkToShowDot: (spot, _) {
                      final index = spot.x.round();
                      return index >= 0 &&
                          index < history.length &&
                          (flagged.contains(history[index].bucket) || history[index].isEstimate);
                    },
                    getDotPainter: (spot, percent, bar, index) {
                      final stands = flagged.contains(history[spot.x.round()].bucket);
                      return FlDotCirclePainter(
                        radius: stands ? 4 : 3,
                        color: Theme.of(context).colorScheme.surface,
                        strokeWidth: 2,
                        strokeColor: stands
                            ? PremierColors.of(context).warning
                            : PremierColors.of(context).brand,
                      );
                    },
                  ),
                ),
                LineChartBarData(
                  spots: projectedSpots,
                  isCurved: false,
                  barWidth: 2.2,
                  color: ahead,
                  dashArray: const [6, 4],
                  dotData: const FlDotData(show: false),
                ),
                if (banded) ...[
                  LineChartBarData(
                    spots: lowerSpots,
                    isCurved: false,
                    barWidth: 0,
                    color: Colors.transparent,
                    dotData: const FlDotData(show: false),
                  ),
                  LineChartBarData(
                    spots: upperSpots,
                    isCurved: false,
                    barWidth: 0,
                    color: Colors.transparent,
                    dotData: const FlDotData(show: false),
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}
