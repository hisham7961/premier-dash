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

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/analysis.dart';
import '../../models/metric.dart';
import '../kit/kit.dart';
import 'figures.dart' show RowFigure, RowNotes, rowNotes;
import 'primitives.dart' show FactsLine;

/// What a row is called: its period, its group, or both where the answer has both.
String rowName(Formats formats, AnalysisRow row, {String? grain}) {
  final parts = [
    if (row.bucket case final bucket?)
      switch (switch (grain) {
        // A month is a month, and not the first day of one.
        'month' || 'quarter' || 'year' => formats.bucket(bucket, grain),
        _ => formats.date(bucket.replaceAll(' ', 'T')),
      }) {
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
        style: context.type.bodySmall?.copyWith(color: context.shades.text2),
      );
    }

    final isPercent = info?.isPercent ?? metric.isPercent;

    // The amount, its per-cent sign and its currency code are one figure and are built as
    // one run: as separate children of a row they are laid out in the direction of the
    // screen, so "29.23%" became "%29.23" in Arabic and the code changed ends with it. The
    // estimate mark is not part of the figure, but it belongs on the same side of it in
    // both languages, so the row itself is pinned left-to-right.
    final figure = Digits(
      metric.decimal,
      currency: showCurrency ? metric.currency : null,
      unit: isPercent ? '%' : '',
      decimals: metric.displayDecimals ?? (isPercent ? 2 : (metric.count != null ? 0 : null)),
      style: style,
    );
    if (!metric.isEstimate) return figure;

    return Directionality(
      textDirection: TextDirection.ltr,
      child: Row(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.baseline,
        textBaseline: TextBaseline.alphabetic,
        spacing: 5,
        children: [
          figure,
          Text(
            '≈',
            semanticsLabel: strings('metric.estimate'),
            style: TextStyle(fontSize: fontSize, color: context.shades.watch),
          ),
        ],
      ),
    );
  }
}

/// A ranked answer: a row for each group, its first figure drawn against the largest.
///
/// The bar is the comparison and the number is the fact, so both are there. The other figures stand under the name,
/// and what the column counts and in which currency is said once over all of them.
class AnalysisRanking extends StatelessWidget {
  const AnalysisRanking({
    super.key,
    required this.result,
    this.maxRows,
    this.showBars = true,
    this.first,
    this.from = 0,
  });

  final AnalysisResult result;

  /// How many of the first rows stand elsewhere on the page already.
  final int from;
  final int? maxRows;
  final bool showBars;

  /// How many stand there before the rest is asked for by a press. All of them where it is null.
  final int? first;

  /// What the figures of a column are, and in which currency.
  static String unitOf(Strings strings, AnalysisResult result, String id) =>
      switch ((result.definition(id), result.conditions.currency)) {
        (final money?, final currency?) when money.isMoney => strings('app.inCurrency', {
          'label': money.name(strings.isArabic),
          'currency': currency,
        }),
        (final figure, _) => figure?.name(strings.isArabic) ?? id,
      };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final shades = context.shades;

    if (result.isEmpty) return Blank(title: strings('metric.noData'), room: Room.row);

    // A figure that no row has is no figure to rank by: the first that some row has stands at the end of the rows.
    final lead =
        result.metrics.where((id) => result.rows.any((row) => _at(row, id) != null)).firstOrNull ??
        result.metrics.firstOrNull;
    final others = [...result.metrics.where((id) => id != lead)];
    // Bars tell an order. Ranked by another figure than the one drawn, they would tell none.
    final hasBars = showBars && lead == result.metrics.firstOrNull;
    final rows = result.rows.skip(from).take(maxRows ?? result.rows.length).toList();
    final largest = lead == null ? 0.0 : _largest(lead);
    final each = [
      for (final row in rows)
        EntryRow(
          name: rowName(formats, row, grain: result.conditions.grain),
          figure: lead == null
              ? null
              : MetricFigure(
                  metric: row.metrics[lead] ?? Metric.missing,
                  info: result.definition(lead),
                  fontSize: TypeStep.two,
                ),
          beneath: others.isEmpty && !hasBars
              ? null
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    if (others.isNotEmpty)
                      _Others(result: result, row: row, metrics: others, beside: lead),
                    if (hasBars && lead != null && rows.length > 1 && largest > 0)
                      Bullet(value: _at(row, lead), of: largest, high: 6),
                  ],
                ),
        ),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        // Without it the rows are bare numbers, and a bare number in a business that trades in four currencies is an
        // invitation to read it as the wrong one.
        if (lead != null)
          Text(
            unitOf(strings, result, lead),
            textAlign: TextAlign.end,
            style: context.type.bodySmall?.copyWith(color: shades.text3),
          ),
        if (first == null) ...each else ShortList(each, first: first!),
      ],
    );
  }

  static double? _at(AnalysisRow row, String id) =>
      double.tryParse('${row.metrics[id]?.raw}')?.abs();

  double _largest(String lead) =>
      [0.0, for (final row in result.rows) ?_at(row, lead)].reduce(math.max);
}

/// Each figure under its name; those that are missing for one and the same reason stand together, and it is said once.
List<(String, Metric, MetricInfo?)> _named(
  BuildContext context,
  AnalysisResult result,
  List<(String, Metric)> figures,
) {
  final formats = Formats(Localizations.localeOf(context).languageCode);
  final names = <String?, List<String>>{};
  String nameOf(String id) => result.definition(id)?.name(formats.arabic) ?? id;
  for (final (id, metric) in figures) {
    if (!metric.isAvailable) (names[metric.reason] ??= []).add(nameOf(id));
  }

  return [
    for (final (id, metric) in figures)
      if (metric.isAvailable)
        (nameOf(id), metric, result.definition(id))
      else if (names.remove(metric.reason) case final together?)
        (formats.facts(together), metric, null),
  ];
}

/// The figures after the first, under the name.
class _Others extends StatelessWidget {
  const _Others({required this.result, required this.row, required this.metrics, this.beside});

  final AnalysisResult result;
  final AnalysisRow row;
  final List<String> metrics;

  /// The figure at the end of the rows, whose name stands over them.
  final String? beside;

  /// What a figure is counted by stands in its name, in brackets at the end. The name over the rows says it for all that
  /// are counted the same way; a row says only another. Whoever listens hears the whole name in every row.
  String _short(BuildContext context, String name) {
    final arabic = Strings.of(context).isArabic;
    final over = beside == null ? null : result.definition(beside!)?.name(arabic);
    final basis = over == null ? null : RegExp(r' \([^()]+\)$').stringMatch(over);

    return basis != null && name.endsWith(basis)
        ? name.substring(0, name.length - basis.length)
        : name;
  }

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: Space.three,
    runSpacing: 2,
    children: [
      for (final (name, metric, info) in _named(context, result, [
        for (final id in metrics) (id, row.metrics[id] ?? Metric.missing),
      ]))
        Wrap(
          spacing: 5,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            Text(
              _short(context, name),
              semanticsLabel: name,
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
            MetricFigure(metric: metric, info: info, fontSize: TypeStep.zero),
          ],
        ),
    ],
  );
}

/// What a whole answer leads with: its first figure over all of it, drawn over its days or by whom it comes from.
class AnalysisLead extends StatelessWidget {
  const AnalysisLead({
    super.key,
    required this.result,
    this.title,
    this.about,
    this.onOpen,
    this.openSays,
    this.by,
  });

  final AnalysisResult result;

  /// Which figure leads, and of which row. The first one over all rows where it is null; see [of].
  final (String, AnalysisRow?)? by;

  /// The name of the question. That of its first figure stands under it then.
  final String? title;
  final String? about;
  final void Function(BuildContext tile)? onOpen;
  final String? openSays;

  /// Whether there is one figure that stands for all of the answer.
  static bool isFor(AnalysisResult result) => _whole(result)?.isAvailable ?? false;

  /// What leads this answer: its first figure over everything; where nothing stands for all of it (an average price has
  /// no sum), the first row of the ranking; else the first other figure that has a whole. Null where nothing is known.
  static (String, AnalysisRow?)? of(AnalysisResult result) {
    final first = result.metrics.firstOrNull;
    if (first == null) return null;
    if (isFor(result)) return (first, null);
    final row = result.isSeries || result.isSingleFigure ? null : result.rows.firstOrNull;
    if (row?.metrics[first]?.isAvailable ?? false) return (first, row);
    for (final id in result.metrics.skip(1)) {
      if (_whole(result, id)?.isAvailable ?? false) return (id, null);
    }

    return null;
  }

  static Metric? _whole(AnalysisResult result, [String? of]) =>
      switch (of ?? result.metrics.firstOrNull) {
        final id? =>
          result.totals[id] ?? (result.isSingleFigure ? result.rows.first.metrics[id] : null),
        null => null,
      };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final formats = Formats(strings.locale.languageCode);
    final (id, row) = by ?? (result.metrics.first, null);
    final info = result.definition(id);
    final whole = row?.metrics[id] ?? _whole(result, id)!;
    final figure = info?.name(arabic) ?? id;
    final name = row == null ? figure : rowName(formats, row, grain: result.conditions.grain);
    final others = [
      for (final other in result.metrics)
        if (other != id)
          if (row == null ? _whole(result, other) : row.metrics[other] case final metric?)
            (other, metric),
    ];
    final isCourse = result.isSeries && !result.hasSeveralLines && row == null;
    final isShort = isCourse && result.rows.length <= AnalysisSeries.mostColumns;
    final bodies = [
      if (row == null && !result.isSeries && !result.isSingleFigure && (info?.totalsBySum ?? false))
        for (final row in result.rows.take(7))
          if (row.metrics[id]?.decimal case final amount?
              when !amount.isZero && !'$amount'.startsWith('-'))
            Body(rowName(formats, row, grain: result.conditions.grain), amount),
    ];

    return LeadTile(
      name: title ?? name,
      about: title == null
          ? about ?? (row == null ? null : figure)
          : [if (row != null) figure, name, ?about].join(' · '),
      metric: whole,
      kind: (info?.isPercent ?? whole.isPercent)
          ? MetricKind.percent
          : whole.currency != null
          ? MetricKind.money
          : MetricKind.count,
      plots: isShort ? AnalysisSeries.plotsOf(formats, result, id) : const [],
      says: title ?? name,
      drawing: isCourse && !isShort
          ? AnalysisSeries(result: result, metric: id)
          : bodies.length > 1
          ? Bodies(
              bodies,
              says: title ?? name,
              measure: Measure(
                currency: whole.currency,
                decimals: whole.displayDecimals ?? (whole.currency == null ? 0 : 3),
              ),
            )
          : null,
      foot: others.isEmpty ? null : _Figures(result, others),
      onOpen: onOpen,
      openSays: openSays,
    );
  }
}

/// Figures side by side, each under its own name.
class _Figures extends StatelessWidget {
  const _Figures(this.result, this.figures, {this.isLarge = false});

  final AnalysisResult result;
  final List<(String, Metric)> figures;
  final bool isLarge;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: Space.five,
    runSpacing: Space.three,
    children: [
      for (final (name, metric, info) in _named(context, result, figures))
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          spacing: 2,
          children: [
            Text(name, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
            MetricFigure(
              metric: metric,
              info: info,
              fontSize: isLarge ? TypeStep.four : TypeStep.two,
              showCurrency: true,
            ),
          ],
        ),
    ],
  );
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
  static const mostColumns = 45;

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

    final chart = ordered.length > mostColumns
        ? Balance(
            [
              for (final (at, row) in ordered.indexed)
                Day(
                  _axisLabel(formats, row, result.conditions.grain),
                  value(at),
                  whole: rowName(formats, row, grain: result.conditions.grain),
                  isEstimate: figures[at].isEstimate,
                ),
            ],
            says: says,
            measure: measure,
            waitsForFinger: true,
          )
        : Columns(plotsOf(formats, result, id), says: says, measure: measure);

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

  /// Its days in their order. The engine sorts rows by figure for a table; time runs forwards.
  static List<Plot> plotsOf(Formats formats, AnalysisResult result, String id) => [
    for (final row in [
      ...result.rows,
    ]..sort((a, b) => '${a.bucket ?? a.label}'.compareTo('${b.bucket ?? b.label}')))
      Plot(
        _axisLabel(formats, row, result.conditions.grain),
        (row.metrics[id]?.isAvailable ?? false) ? row.metrics[id]!.decimal : null,
        whole: rowName(formats, row, grain: result.conditions.grain),
        isEstimate: row.metrics[id]?.isEstimate ?? false,
      ),
  ];

  /// A bucket key is a date for every grain but the hour; print it as one when it parses.
  static String _axisLabel(Formats formats, AnalysisRow row, String? grain) {
    final raw = row.bucket ?? row.labelFor(formats.arabic);
    if (raw == null) return '';
    final asDate = switch (grain) {
      // Over years the same day comes again: such a step carries its year.
      'month' || 'quarter' || 'year' => formats.bucketShort(raw, grain),
      _ => formats.dateShort(raw.replaceAll(' ', 'T')),
    };
    return asDate == '—' ? raw : asDate;
  }
}

/// A row's figures, each under its own name.
///
/// Where there is nothing to rank: one row for the whole period.
class AnalysisFigures extends StatelessWidget {
  const AnalysisFigures({super.key, required this.result, required this.row});

  final AnalysisResult result;
  final AnalysisRow row;

  @override
  Widget build(BuildContext context) => _Figures(result, [
    for (final id in result.metrics)
      if (row.metrics[id] case final metric?) (id, metric),
  ], isLarge: true);
}

/// The figures across every row, under the rows themselves.
class AnalysisTotals extends StatelessWidget {
  const AnalysisTotals({super.key, required this.result});

  final AnalysisResult result;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      // Of every row there is, and not of those that stand over it.
      Text(Strings.of(context)('kit.whole'), style: context.type.titleSmall),
      _Figures(result, [
        for (final id in result.metrics)
          if (result.totals[id] case final metric?) (id, metric),
      ]),
    ],
  );
}

/// What the answer holds under: the window, the currency, the tax presentation, how many
/// groups were shown of how many there are, which figures were recomputed, and why any
/// estimate is an estimate, with the figure and the rows it is about.
class AnalysisConditionsNote extends StatelessWidget {
  const AnalysisConditionsNote({
    super.key,
    required this.result,
    this.shown,
    this.plotted,
    this.saysScope = true,
    this.andSources = false,
    this.about,
  });

  /// What the answer shows, said with how it is counted.
  final String? about;

  /// False where the page says the days, the currency and the tax once for all it shows.
  final bool saysScope;

  /// Says as well what the figures are read from.
  final bool andSources;

  final AnalysisResult result;
  final int? shown;

  /// The one figure a chart draws, or null where every figure of the answer is on show. A row says
  /// why its figure is not there and a chart only leaves a gap, so for a chart the note says it.
  final String? plotted;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final conditions = result.conditions;
    final formats = Formats(strings.locale.languageCode);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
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
    final figures = <RowFigure<AnalysisRow>>[
      for (final id in plotted == null ? result.metrics : [plotted!])
        (
          label: result.definition(id)?.name(arabic) ?? id,
          total: result.totals[id],
          of: (AnalysisRow row) => row.metrics[id],
        ),
    ];
    final own = result.rows.take(rows).toList();
    String nameOf(AnalysisRow row) => rowName(formats, row, grain: result.conditions.grain);
    final sources = andSources ? conditions.sourceSentences(arabic) : const <String>[];
    final hasNotes = rowNotes(
      figures,
      own,
      strings,
      nameOf: nameOf,
      missing: plotted != null,
    ).isNotEmpty;
    final order = conditions.orderNote[arabic ? 'ar' : 'en'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (result.totalGroups > rows)
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: Text(
              strings('statistics.showingOf', {'shown': rows, 'total': result.totalGroups}),
              style: quiet,
            ),
          ),
        if (saysScope && facts.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: FactsLine(facts, style: quiet),
          ),
        if (about != null ||
            recounted.isNotEmpty ||
            order != null ||
            hasNotes ||
            sources.isNotEmpty)
          FoldRow(
            name: strings('statistics.howCounted'),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (about case final about?) Text(about, style: quiet),
                if (recounted.isNotEmpty)
                  Text(
                    strings('statistics.recounted', {'metrics': _list(recounted, arabic)}),
                    style: quiet,
                  ),
                if (order != null) Text(order, style: quiet),
                RowNotes(
                  figures: figures,
                  rows: own,
                  nameOf: nameOf,
                  missing: plotted != null,
                  style: quiet,
                ),
                for (final sentence in sources) Text(sentence, style: quiet),
              ],
            ),
          ),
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
    this.first,
    this.showTotals = true,
    this.saysScope = true,
    this.andSources = false,
  });

  final AnalysisResult result;

  /// `line`, `area`, `bar`, `table`, `comparison`, `donut`. Taken from the panel when it declared one; a series
  /// otherwise.
  final String? view;
  final int? maxRows;

  /// How many rows stand there before the rest is asked for by a press.
  final int? first;
  final bool showTotals;
  final bool saysScope;
  final bool andSources;

  /// Whether it is drawn over its days.
  static bool isCourse(AnalysisResult result, String? view) =>
      const {'line', 'area'}.contains(view ?? (result.isSeries ? 'line' : 'bar')) &&
      !result.hasSeveralLines;

  @override
  Widget build(BuildContext context) {
    final shape = view ?? (result.isSeries ? 'line' : 'bar');
    final shown = math.min(maxRows ?? result.rows.length, result.rows.length);
    final line = !result.isEmpty && !result.isSingleFigure && isCourse(result, view);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (result.isEmpty)
          Blank(title: Strings.of(context)('metric.noData'), room: Room.row)
        // One row grouped by nothing is a handful of figures about the whole period, not a ranking of one against
        // itself.
        else if (result.isSingleFigure)
          AnalysisFigures(result: result, row: result.rows.first)
        else if (line)
          AnalysisSeries(result: result)
        else
          AnalysisRanking(
            result: result,
            maxRows: maxRows,
            first: first,
            showBars: shape == 'bar' || shape == 'donut',
          ),
        if (showTotals && result.rows.length > 1 && result.totals.isNotEmpty) ...[
          const SizedBox(height: Space.three),
          AnalysisTotals(result: result),
        ],
        // A line draws every row there is, and one figure of them.
        AnalysisConditionsNote(
          result: result,
          shown: line ? null : shown,
          plotted: line ? result.metrics.firstOrNull : null,
          saysScope: saysScope,
          andSources: andSources,
        ),
      ],
    );
  }
}
