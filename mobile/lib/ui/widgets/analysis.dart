/// One renderer for every answer the Business Intelligence engine gives.
///
/// The Statistics Centre's panels, the Data Explorer's questions and the saved analyses all
/// come back in the same envelope — rows, totals, and the conditions they hold under — so
/// they are all drawn by the same widget. A new panel on the server appears here without a
/// line of Dart.
///
/// Three shapes, chosen by the question rather than for variety: a series over time is a
/// line, a comparison between things is a row of labelled bars, and an exact figure is a
/// figure. There is no donut: a ranked list with each row's share answers the same question
/// and stays readable past three slices.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/analysis.dart';
import '../../models/metric.dart';
import '../kit/kit.dart';
import 'figures.dart' show RowNotes;
import 'primitives.dart';

/// What a row is called: its period, its group, or both where the answer has both.
String rowName(Formats formats, AnalysisRow row) {
  final parts = [
    if (row.bucket case final bucket?)
      switch (formats.date(bucket.replaceAll(' ', 'T'))) {
        '—' => bucket,
        final date => date,
      },
    ...row.groupNames(formats.arabic),
  ];

  return switch (parts) {
    [] => '—',
    [final only] => only,
    _ => formats.facts(parts),
  };
}

/// One figure, written the way its own declaration says it should be.
///
/// Money carries its currency code and its own number of decimals. A percentage carries its
/// sign. A count is a count. A figure the engine could not work out says so, in the server's
/// own words where it gave them, and never as a zero.
class MetricFigure extends StatelessWidget {
  const MetricFigure({
    super.key,
    required this.metric,
    this.info,
    this.strong = false,
    this.fontSize = 14,
    this.showCurrency = false,
  });

  final Metric metric;
  final MetricInfo? info;
  final bool strong;
  final double fontSize;

  /// Off by default: a column under a heading that already names the currency does not
  /// repeat it on every row. On a lone figure it goes on.
  final bool showCurrency;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final style = Theme.of(context).textTheme.bodyMedium?.copyWith(
      fontSize: fontSize,
      fontWeight: strong ? FontWeight.w500 : FontWeight.w500,
      color: colors.text,
    );

    if (!metric.isAvailable) {
      // The reason is a code the server states; it is shown by name where this app has a
      // sentence for it and as the plain "not available" where it does not. Never a zero.
      return Text(
        metric.reason == null
            ? strings('metric.unavailable')
            : strings.or('metric.reason.${metric.reason}', strings('metric.unavailable')),
        style: style?.copyWith(color: colors.muted, fontSize: fontSize - 2),
      );
    }

    final isPercent = info?.isPercent ?? metric.isPercent;

    // The amount, its per-cent sign and its currency code are one figure and are built as
    // one run: as separate children of a row they are laid out in the direction of the
    // screen, so "29.23%" became "%29.23" in Arabic and the code changed ends with it. The
    // estimate mark is not part of the figure, but it belongs on the same side of it in
    // both languages, so the row itself is pinned left-to-right.
    return Directionality(
      textDirection: TextDirection.ltr,
      child: Row(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.baseline,
        textBaseline: TextBaseline.alphabetic,
        children: [
          MoneyText(
            metric.raw,
            currency: showCurrency ? metric.currency : null,
            decimals: metric.displayDecimals ?? (isPercent ? 2 : null),
            percent: isPercent,
            style: style,
          ),
          if (metric.isEstimate) ...[
            const SizedBox(width: 5),
            Text(
              '≈',
              style: TextStyle(fontSize: fontSize - 2, color: PremierColors.of(context).warning),
            ),
          ],
        ],
      ),
    );
  }
}

/// A ranked answer: one row per group, the leading figure drawn against the largest.
///
/// The bar is the comparison and the number is the fact, so both are present. The remaining
/// figures sit under the label in one muted line rather than in columns a phone cannot fit.
class AnalysisRanking extends StatelessWidget {
  const AnalysisRanking({super.key, required this.result, this.maxRows, this.showBars = true});

  final AnalysisResult result;
  final int? maxRows;
  final bool showBars;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final arabic = Strings.of(context).isArabic;

    if (result.isEmpty) {
      return Text(
        strings('metric.noData'),
        style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.subtle),
      );
    }

    final lead = result.metrics.isEmpty ? null : result.metrics.first;
    final rest = result.metrics.skip(1).toList();
    final rows = maxRows == null ? result.rows : result.rows.take(maxRows!).toList();
    final largest = _largest(lead);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        // What the column of figures is, and what it is denominated in. Without it the
        // rows are bare numbers, and a bare number in a business that trades in four
        // currencies is an invitation to read it as the wrong one.
        if (lead != null)
          Padding(
            padding: const EdgeInsets.only(bottom: 2),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.end,
              children: [
                Flexible(
                  child: Text(
                    switch ((result.definition(lead), result.conditions.currency)) {
                      (final money?, final currency?) when money.isMoney => strings(
                        'app.inCurrency',
                        {'label': money.name(arabic), 'currency': currency},
                      ),
                      (final figure, _) => figure?.name(arabic) ?? lead,
                    },
                    textAlign: TextAlign.end,
                    style: Theme.of(context).textTheme.bodySmall?.copyWith(
                      fontSize: TypeStep.zero,
                      color: colors.subtle,
                      fontWeight: FontWeight.w500,
                    ),
                  ),
                ),
              ],
            ),
          ),
        for (final row in rows)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 7),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: Builder(
                        builder: (context) {
                          final label = rowName(
                            Formats(Localizations.localeOf(context).languageCode),
                            row,
                          );
                          return Text(
                            label,
                            style: Theme.of(context).textTheme.bodyLarge
                                ?.copyWith(fontSize: TypeStep.one),
                            // A partner or product name comes from the business's own
                            // data, in whichever language it was typed; it cannot take its
                            // direction from the interface.
                            textDirection: directionOf(label),
                          );
                        },
                      ),
                    ),
                    const SizedBox(width: 10),
                    if (lead != null)
                      MetricFigure(
                        metric: row.metrics[lead] ?? Metric.missing,
                        info: result.definition(lead),
                        strong: true,
                        fontSize: TypeStep.one,
                      ),
                  ],
                ),
                if (rest.isNotEmpty) ...[
                  const SizedBox(height: 3),
                  _Secondary(result: result, row: row, metrics: rest, arabic: arabic),
                ],
                if (showBars && lead != null) ...[
                  const SizedBox(height: 6),
                  ProgressBar(percent: _share(row, lead, largest), height: 5),
                ],
              ],
            ),
          ),
      ],
    );
  }

  double? _largest(String? lead) {
    if (lead == null) return null;
    double? top;
    for (final row in result.rows) {
      final value = double.tryParse('${row.metrics[lead]?.raw}');
      if (value == null) continue;
      final magnitude = value.abs();
      if (top == null || magnitude > top) top = magnitude;
    }
    return top;
  }

  double _share(AnalysisRow row, String lead, double? largest) {
    final value = double.tryParse('${row.metrics[lead]?.raw}');
    if (value == null || largest == null || largest == 0) return 0;
    return (value.abs() / largest) * 100;
  }
}

/// The figures after the first, on one line under the label.
class _Secondary extends StatelessWidget {
  const _Secondary({
    required this.result,
    required this.row,
    required this.metrics,
    required this.arabic,
  });

  final AnalysisResult result;
  final AnalysisRow row;
  final List<String> metrics;
  final bool arabic;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final labelStyle = Theme.of(context).textTheme.bodySmall
        ?.copyWith(fontSize: TypeStep.zero, color: colors.muted);

    return Wrap(
      spacing: 12,
      runSpacing: 2,
      children: [
        for (final id in metrics)
          Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Flexible(
                child: Text('${result.definition(id)?.name(arabic) ?? id} ', style: labelStyle),
              ),
              MetricFigure(
                metric: row.metrics[id] ?? Metric.missing,
                info: result.definition(id),
                fontSize: TypeStep.zero,
              ),
            ],
          ),
      ],
    );
  }
}

/// A series over time.
///
/// Nothing is smoothed and nothing is interpolated: a bucket the engine could not work out
/// is a gap, because drawing it at zero would assert a figure the server explicitly declined to
/// assert. One that is an estimate is hatched and carries the word where its figure is read: drawn
/// like the months beside it, the difference between the two looks like something the business did.
class AnalysisSeries extends StatelessWidget {
  const AnalysisSeries({super.key, required this.result, this.metric});

  final AnalysisResult result;
  final String? metric;

  /// More than these stand too close for a finger to tell apart, and run together as a line.
  static const _mostColumns = 45;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final id = metric ?? (result.metrics.isEmpty ? null : result.metrics.first);

    // The engine sorts rows by figure for a table; a time axis has to run forwards.
    final ordered = [...result.rows]
      ..sort((a, b) => '${a.bucket ?? a.label}'.compareTo('${b.bucket ?? b.label}'));
    final figures = [for (final row in ordered) row.metrics[id] ?? Metric.missing];
    final known = figures.where((one) => one.isAvailable && one.decimal != null).toList();

    if (id == null || known.length < 2) {
      return Blank(
        title: strings(known.isEmpty ? 'metric.noData' : 'statistics.tooFewPoints'),
        room: Room.row,
      );
    }

    final formats = Formats(strings.locale.languageCode);
    final info = result.definition(id);
    final isPercent = info?.isPercent ?? known.first.isPercent;
    final measure = Measure(
      currency: known.first.currency,
      decimals: known.first.displayDecimals ?? (isPercent ? 2 : null),
      unit: isPercent ? '%' : '',
    );
    final says =
        '${info?.name(strings.isArabic) ?? id} — '
        '${strings.plural('statistics.nPoints', known.length)}';
    Decimal? value(int at) => figures[at].isAvailable ? figures[at].decimal : null;

    final chart = ordered.length > _mostColumns
        ? Balance(
            [
              for (final (at, row) in ordered.indexed)
                Day(
                  _axisLabel(formats, row),
                  value(at),
                  whole: rowName(formats, row),
                  isEstimate: figures[at].isEstimate,
                ),
            ],
            says: says,
            measure: measure,
          )
        : Columns(
            [
              for (final (at, row) in ordered.indexed)
                Plot(
                  _axisLabel(formats, row),
                  value(at),
                  whole: rowName(formats, row),
                  isEstimate: figures[at].isEstimate,
                ),
            ],
            says: says,
            measure: measure,
          );

    if (!figures.any((one) => one.isEstimate)) return chart;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        chart,
        DrawingKey([(strings('metric.estimate'), null)]),
      ],
    );
  }

  /// A bucket key is a date for every grain but the hour; print it as one when it parses.
  static String _axisLabel(Formats formats, AnalysisRow row) {
    final raw = row.bucket ?? row.labelFor(formats.arabic);
    if (raw == null) return '';
    final asDate = formats.dateShort(raw.replaceAll(' ', 'T'));
    return asDate == '—' ? raw : asDate;
  }
}

/// A row's figures, each under its own name.
///
/// Used where there is nothing to rank: one row for the whole period, or the totals of an
/// answer that has several.
class AnalysisFigures extends StatelessWidget {
  const AnalysisFigures({super.key, required this.result, required this.row});

  final AnalysisResult result;
  final AnalysisRow row;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    return Wrap(
      spacing: 22,
      runSpacing: 14,
      children: [
        for (final id in result.metrics)
          if (row.metrics[id] != null)
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  result.definition(id)?.name(strings.isArabic) ?? id,
                  style: Theme.of(context).textTheme.bodySmall
                      ?.copyWith(fontSize: TypeStep.zero, color: colors.muted),
                ),
                const SizedBox(height: 3),
                MetricFigure(
                  metric: row.metrics[id]!,
                  info: result.definition(id),
                  strong: true,
                  fontSize: TypeStep.three,
                  showCurrency: true,
                ),
              ],
            ),
      ],
    );
  }
}

/// The figures across every row, under the rows themselves.
///
/// A figure the engine recomputed rather than added — a margin, an average price — is
/// marked, because a reader who adds the column up by eye will not get this number and is
/// entitled to know why.
class AnalysisTotals extends StatelessWidget {
  const AnalysisTotals({super.key, required this.result});

  final AnalysisResult result;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    if (result.totals.isEmpty) return const SizedBox.shrink();

    return Container(
      padding: const EdgeInsets.only(top: 10),
      decoration: BoxDecoration(
        border: Border(top: BorderSide(color: colors.subtle.withValues(alpha: 0.35), width: 1.5)),
      ),
      child: Wrap(
        spacing: 18,
        runSpacing: 8,
        children: [
          for (final id in result.metrics)
            if (result.totals[id] != null)
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    result.definition(id)?.name(strings.isArabic) ?? id,
                    style: Theme.of(context).textTheme.bodySmall
                        ?.copyWith(fontSize: TypeStep.zero, color: colors.muted),
                  ),
                  const SizedBox(height: 2),
                  MetricFigure(
                    metric: result.totals[id]!,
                    info: result.definition(id),
                    strong: true,
                    fontSize: TypeStep.two,
                    showCurrency: true,
                  ),
                ],
              ),
        ],
      ),
    );
  }
}

/// What the answer holds under: the window, the currency, the tax presentation, how many
/// groups were shown of how many there are, which figures were recomputed, and why any
/// estimate is an estimate, with the figure and the rows it is about.
class AnalysisConditionsNote extends StatelessWidget {
  const AnalysisConditionsNote({super.key, required this.result, this.shown, this.plotted});

  final AnalysisResult result;
  final int? shown;

  /// The one figure a chart draws, or null where every figure of the answer is on show. A row says
  /// why its figure is not there and a chart only leaves a gap, so for a chart the note says it.
  final String? plotted;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final arabic = strings.isArabic;
    final conditions = result.conditions;
    final formats = Formats(Localizations.localeOf(context).languageCode);

    final style = Theme.of(context).textTheme.bodySmall
        ?.copyWith(fontSize: TypeStep.zero, color: colors.subtle, height: 1.5);

    final facts = <String>[
      if (conditions.start != null && conditions.end != null)
        '${formats.date(conditions.start)} – ${formats.date(conditions.end)}',
      if (conditions.currency != null) conditions.currency!,
      if (conditions.tax != null) strings('taxPresentation.${conditions.tax}'),
    ];

    final rows = shown ?? result.rows.length;
    final recounted = result.recounted
        .map((id) => result.definition(id)?.name(arabic) ?? id)
        .toList();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (recounted.isNotEmpty) ...[
          const SizedBox(height: 8),
          Text(
            strings('statistics.recounted', {'metrics': _list(recounted, arabic)}),
            style: style?.copyWith(color: colors.muted),
          ),
        ],
        if (conditions.orderNote[arabic ? 'ar' : 'en'] case final String note) ...[
          const SizedBox(height: 8),
          Text(note, style: style?.copyWith(color: colors.muted)),
        ],
        RowNotes(
          figures: [
            for (final id in plotted == null ? result.metrics : [plotted!])
              (
                label: result.definition(id)?.name(arabic) ?? id,
                total: result.totals[id],
                of: (AnalysisRow row) => row.metrics[id],
              ),
          ],
          rows: result.rows.take(rows).toList(),
          nameOf: (row) => rowName(formats, row),
          missing: plotted != null,
          style: style?.copyWith(color: colors.muted),
        ),
        if (result.totalGroups > rows) ...[
          const SizedBox(height: 8),
          Text(
            strings('statistics.showingOf', {'shown': rows, 'total': result.totalGroups}),
            style: style,
          ),
        ],
        if (facts.isNotEmpty) ...[const SizedBox(height: 8), FactsLine(facts, style: style)],
      ],
    );
  }

  /// Names in a row, joined the way each language joins them.
  static String _list(List<String> names, bool arabic) {
    if (names.length < 2) return names.join();
    final separator = arabic ? '، ' : ', ';
    final last = arabic ? ' و' : ' and ';
    return '${names.take(names.length - 1).join(separator)}$last${names.last}';
  }
}

/// A whole answer, drawn in the shape the question calls for.
class AnalysisBlock extends StatelessWidget {
  const AnalysisBlock({
    super.key,
    required this.result,
    this.view,
    this.maxRows,
    this.showTotals = true,
  });

  final AnalysisResult result;

  /// `line`, `area`, `bar`, `table`, `comparison`, `donut`. Taken from the panel when it
  /// declared one; a series otherwise.
  final String? view;
  final int? maxRows;
  final bool showTotals;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    if (result.isEmpty) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            strings('metric.noData'),
            style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.subtle),
          ),
          AnalysisConditionsNote(result: result),
        ],
      );
    }

    // One row grouped by nothing is a handful of figures about the whole period, not a
    // ranking of one against itself. Drawing it as a ranked row printed an em dash where a
    // name should be and a bar that was always full.
    if (result.isSingleFigure) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          AnalysisFigures(result: result, row: result.rows.first),
          AnalysisConditionsNote(result: result, shown: 1),
        ],
      );
    }

    final shape = view ?? (result.isSeries ? 'line' : 'bar');
    final shown = maxRows == null
        ? result.rows.length
        : (maxRows! < result.rows.length ? maxRows! : result.rows.length);
    final line = (shape == 'line' || shape == 'area') && !result.hasSeveralLines;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (line)
          AnalysisSeries(result: result)
        else
          AnalysisRanking(
            result: result,
            maxRows: maxRows,
            showBars: shape == 'bar' || shape == 'donut',
          ),
        if (showTotals && result.rows.length > 1) ...[
          const SizedBox(height: 12),
          AnalysisTotals(result: result),
        ],
        // A line draws every row there is, and one figure of them.
        AnalysisConditionsNote(
          result: result,
          shown: line ? null : shown,
          plotted: line ? result.metrics.firstOrNull : null,
        ),
      ],
    );
  }
}
