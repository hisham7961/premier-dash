/// Tiles, banners and charts — the parts that put a figure in front of a reader.
library;

import 'package:fl_chart/fl_chart.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/freshness.dart';
import '../../models/metric.dart';
import '../../theme/app_theme.dart';
import 'figure_text.dart';
import 'motion.dart';
import 'primitives.dart';

/// A metric printed inline as money, or as the reason there is no money to print.
///
/// The list rows use this: a customer's revenue, a supplier's open payable. Same rule as
/// [MetricTile] — an unavailable figure reads as unavailable, never as a zero.
class MetricText extends StatelessWidget {
  const MetricText(this.metric, {super.key, this.strong = false});

  final Metric metric;
  final bool strong;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final style = Theme.of(context).textTheme.bodyMedium
        ?.copyWith(fontSize: 14, fontWeight: strong ? FontWeight.w700 : FontWeight.w500);

    if (!metric.isAvailable) {
      return Text(
        strings('metric.unavailable'),
        style: style?.copyWith(color: colors.muted, fontSize: 12),
      );
    }

    // Keyed on the figure itself: switching company or moving the period is exactly when a
    // number has to be SEEN to change, and a cross-fade shows that without ever drawing an
    // amount between the old one and the new one.
    return FigureFade(
      value: '${metric.raw}',
      child: MoneyText(
        metric.raw,
        currency: metric.currency,
        decimals: metric.displayDecimals ?? 3,
        style: style,
      ),
    );
  }
}

/// One figure with its label and, when there is one, its change.
///
/// A metric the backend could not compute is shown as the reason it could not, never as a
/// zero and never as a blank. That is the single rule this whole app is arranged around.
class MetricTile extends StatelessWidget {
  const MetricTile({
    super.key,
    required this.label,
    required this.metric,
    this.change,
    this.previous,
    this.dense = false,
    this.onTap,
  });

  final String label;
  final Metric metric;
  final Metric? change;
  final Metric? previous;
  final bool dense;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final basisNote = metric.basisText(strings.isArabic, strings.or, strings('metric.estimate'));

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
            if (metric.isAvailable) _value(context) else _unavailable(context, strings, colors),
            if (change != null && change!.isAvailable) ...[
              const SizedBox(height: 6),
              ChangeBadge(change!, compact: dense),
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
                  MoneyText(
                    previous!.decimal,
                    decimals: previous!.decimals,
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle, fontSize: 11),
                  ),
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
                  child: Text(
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

  Widget _value(BuildContext context) {
    final theme = Theme.of(context);
    final style = (dense ? theme.textTheme.titleLarge : theme.textTheme.headlineSmall)?.copyWith(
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
        if (why != null)
          Padding(
            padding: const EdgeInsets.only(top: 2),
            child: Text(
              why,
              style: Theme.of(context).textTheme.bodySmall
                  ?.copyWith(color: colors.subtle, fontSize: 11),
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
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
    final banners = <Widget>[];

    if (freshness.demo) {
      banners.add(
        _Banner(
          tone: PremierColors.of(context).warning,
          icon: Icons.science_outlined,
          title: strings('freshness.demoTitle'),
          body: strings('freshness.demoBody'),
        ),
      );
    }
    if (freshness.isNeverSynced) {
      // The count is stated only when the server named the datasets. `never_synced` with no
      // names at all means nothing has been read whatsoever, which is a different sentence
      // from "two of them" and must never be written as "0 data sets".
      final count = freshness.neverSyncedCount;
      banners.add(
        _Banner(
          tone: PremierColors.of(context).negative,
          icon: Icons.visibility_off_outlined,
          title: strings('freshness.neverSyncedTitle'),
          body: count == null
              ? strings('freshness.neverSyncedBodyAll')
              : strings.plural('freshness.neverSyncedBody', count),
        ),
      );
    }
    if (freshness.isFailing) {
      banners.add(
        _Banner(
          tone: PremierColors.of(context).negative,
          icon: Icons.sync_problem_rounded,
          title: strings('freshness.failingTitle'),
          body: strings('freshness.failingBody'),
        ),
      );
    }
    // "Older than expected" is a statement about data that exists, and the server names the
    // datasets it means. A named one earns this banner whatever the headline above it says:
    // Freshness::overall() files every step under exactly one of failing / never-read / late,
    // so two lists with names in them describe two different datasets and both facts are owed
    // to the reader. Only when nothing was named — `state` alone — is there no second dataset
    // to speak for, and then the banner stands down for the two that say more about the same
    // silence.
    if (freshness.staleModels.isNotEmpty ||
        (freshness.state == 'stale' && !freshness.isFailing && !freshness.isNeverSynced)) {
      banners.add(
        _Banner(
          tone: PremierColors.of(context).info,
          icon: Icons.schedule_rounded,
          title: strings('freshness.staleTitle'),
          body: strings('freshness.staleBody', {'age': ageLabel(strings, freshness.ageSeconds)}),
        ),
      );
    }

    if (banners.isEmpty) return const SizedBox.shrink();

    return Column(
      children: [
        for (final banner in banners)
          Padding(padding: const EdgeInsets.only(bottom: 10), child: banner),
      ],
    );
  }

  static String ageLabel(Strings strings, int? seconds) {
    if (seconds == null) return '—';
    final (unit, amount) = Formats.age(seconds);
    return switch (unit) {
      'second' => strings('freshness.secondsAgo', {'n': amount}),
      'minute' => strings('freshness.minutesAgo', {'n': amount}),
      'hour' => strings('freshness.hoursAgo', {'n': amount}),
      _ => strings('freshness.daysAgo', {'n': amount}),
    };
  }
}

class _Banner extends StatelessWidget {
  const _Banner({required this.tone, required this.icon, required this.title, required this.body});

  final Color tone;
  final IconData icon;
  final String title;
  final String body;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(12),
    decoration: BoxDecoration(
      color: tone.withValues(alpha: 0.10),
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
  const TrendChart({super.key, required this.points, this.currency, this.partialFrom, this.grain});

  /// Each entry is `{ bucket, value, count, state }` straight from the API.
  final List<Map<String, dynamic>> points;
  final String? currency;

  /// What a bucket is: an hour, a day, a week, a month. A monthly bucket is labelled as a
  /// month, because "1 Dec" twice over on a thirteen-month axis names two different years.
  final String? grain;

  /// Index of the first bucket the period does not cover in full — the current month, this
  /// week. Its segment is drawn dashed, so a fortnight of trade is not read as a collapse.
  final int? partialFrom;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final usable = points.where((p) => p['value'] != null).toList();

    if (usable.length < 2) {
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

    // fl_chart needs doubles to draw a line. This is the one place a figure becomes a double
    // — for the geometry of the plot only. Every label and every tooltip beside it is still
    // rendered from the original decimal string.
    final spots = <FlSpot>[
      for (var i = 0; i < usable.length; i++)
        FlSpot(i.toDouble(), double.tryParse('${usable[i]['value']}') ?? 0),
    ];
    final maxY = spots.map((s) => s.y).reduce((a, b) => a > b ? a : b);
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
            minY: 0,
            maxY: maxY <= 0 ? 1 : maxY * 1.15,
            gridData: FlGridData(
              show: true,
              drawVerticalLine: false,
              horizontalInterval: maxY <= 0 ? 1 : maxY / 3,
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
                  interval: (usable.length / 4).ceilToDouble(),
                  getTitlesWidget: (value, meta) {
                    final index = value.round();
                    if (index < 0 || index >= usable.length) return const SizedBox.shrink();
                    return Padding(
                      padding: const EdgeInsets.only(top: 6),
                      child: Text(
                        grain == null
                            ? formats.dateShort('${usable[index]['bucket']}'.replaceAll(' ', 'T'))
                            : formats.bucketShort(
                                '${usable[index]['bucket']}'.replaceAll(' ', 'T'),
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
                getTooltipItems: (touched) => [
                  for (final spot in touched)
                    LineTooltipItem(
                      '${figureRun(const MoneyFormat().format(Decimal.tryParse(usable[spot.spotIndex]['value']) ?? Decimal.zero, decimals: 3), currency: currency)}'
                      '\n${formats.date('${usable[spot.spotIndex]['bucket']}'.replaceAll(' ', 'T'))}',
                      TextStyle(color: colors.text, fontSize: 12, fontWeight: FontWeight.w600),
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

  /// One line when the whole period is settled; two when its last bucket is not.
  ///
  /// The dashed line starts one point early so the two meet rather than leaving a gap the
  /// eye reads as a month with no trade at all.
  List<LineChartBarData> _bars(BuildContext context, List<FlSpot> spots) {
    LineChartBarData bar(List<FlSpot> of, {bool dashed = false}) => LineChartBarData(
      spots: of,
      isCurved: false,
      barWidth: 2.4,
      color: PremierColors.of(context).brand,
      dashArray: dashed ? const [6, 4] : null,
      dotData: const FlDotData(show: false),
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

    final cut = partialFrom;

    if (cut == null || cut <= 0 || cut >= spots.length) return [bar(spots)];

    return [bar(spots.sublist(0, cut)), bar(spots.sublist(cut - 1), dashed: true)];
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
