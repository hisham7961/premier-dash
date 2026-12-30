/// The Business Intelligence engine's answers, as this app reads them.
///
/// The backend declares every figure once — its name in both languages, how it aggregates,
/// which breakdowns it supports, whether a column of it may be added up — and hands that
/// declaration back with each answer. Nothing here re-derives any of it. A phone that
/// decided for itself that a margin column could be summed would be a second opinion about
/// money, which is the one thing this app refuses to have.
library;

import 'metric.dart';
import 'json.dart';

/// One figure's declaration: what it is, how it behaves, what it may be broken down by.
class MetricInfo {
  const MetricInfo({
    required this.id,
    required this.label,
    required this.labelAr,
    required this.description,
    required this.descriptionAr,
    required this.group,
    required this.aggregation,
    required this.valueType,
    required this.dimensions,
    required this.totalsBySum,
    required this.sortable,
    required this.drilldown,
    required this.taxBasis,
    required this.respondsToTaxSwitch,
  });

  final String id;
  final String label;
  final String labelAr;
  final String description;
  final String descriptionAr;
  final String group;

  /// `sum`, `ratio`, `distinct`, `snapshot`, `average` — how figures combine when rows are
  /// folded together. The engine does the folding; this is here so the screen can say why a
  /// column has no total.
  final String aggregation;

  /// `money`, `quantity`, `count`, `percent`.
  final String valueType;
  final List<String> dimensions;

  /// Whether a column of this figure may be added up. A margin may not; a revenue may.
  final bool totalsBySum;
  final bool sortable;
  final bool drilldown;

  /// Which side of tax the figure is already on: `net`, `gross`, `tax`, or `none` where tax
  /// does not enter it at all. Not the same question as [respondsToTaxSwitch] — only revenue
  /// and the invoiced total have a gross sibling to switch to, but every money figure sits on
  /// one side of tax and the reader is entitled to know which.
  final String taxBasis;

  /// Whether this figure changes when the tax presentation does.
  final bool respondsToTaxSwitch;

  /// A net figure that the switch cannot move. Shown beside a gross revenue it reads as the
  /// same basis, which is the whole reason the screen says so.
  bool get staysNetUnderGross => taxBasis == 'net' && !respondsToTaxSwitch;

  bool get isMoney => valueType == 'money';
  bool get isPercent => valueType == 'percent';

  String name(bool arabic) => arabic && labelAr.isNotEmpty ? labelAr : label;

  String about(bool arabic) => arabic && descriptionAr.isNotEmpty ? descriptionAr : description;

  factory MetricInfo.from(Map<String, dynamic> node) => MetricInfo(
    id: '${node['id']}',
    label: '${node['label'] ?? node['id']}',
    labelAr: '${node['label_ar'] ?? ''}',
    description: '${node['description'] ?? ''}',
    descriptionAr: '${node['description_ar'] ?? ''}',
    group: '${node['group'] ?? 'other'}',
    aggregation: '${node['aggregation'] ?? 'sum'}',
    valueType: '${node['value_type'] ?? 'count'}',
    dimensions: ((node['dimensions'] as List?) ?? const []).map((d) => '$d').toList(),
    totalsBySum: node['totals_by_sum'] == true,
    sortable: node['sortable'] != false,
    drilldown: node['drilldown'] == true,
    taxBasis: '${node['tax_basis'] ?? 'none'}',
    respondsToTaxSwitch: node['responds_to_tax_switch'] == true,
  );
}

/// One breakdown's declaration. `available` is the server's own reading of whether the
/// imported data can support it — an unavailable dimension is offered disabled with the
/// reason, never silently dropped and never silently returning nothing.
class DimensionInfo {
  const DimensionInfo({
    required this.id,
    required this.label,
    required this.labelAr,
    required this.group,
    required this.available,
    this.unavailableReason,
  });

  final String id;
  final String label;
  final String labelAr;
  final String group;
  final bool available;
  final String? unavailableReason;

  String name(bool arabic) => arabic && labelAr.isNotEmpty ? labelAr : label;

  factory DimensionInfo.from(Map<String, dynamic> node) => DimensionInfo(
    id: '${node['id']}',
    label: '${node['label'] ?? node['id']}',
    labelAr: '${node['label_ar'] ?? ''}',
    group: '${node['group'] ?? 'other'}',
    available: node['available'] != false,
    unavailableReason: node['unavailable'] == null ? null : '${node['unavailable']}',
  );
}

/// The figures of a row or of the totals beneath it.
///
/// One arrives either on its own or as a pair of periods. Both are unpacked here, and `figures`
/// always holds the one for the period that was asked about, so every screen that reads an answer
/// keeps working when a comparison is added to its question.
({Map<String, Metric> figures, Map<String, MetricSeries> pairs}) _unpacked(Object? node) {
  final figures = <String, Metric>{};
  final pairs = <String, MetricSeries>{};

  for (final MapEntry(key: id, :value) in mapOf(node).entries) {
    if (value is Map && value.containsKey('current')) {
      final pair = pairs[id] = MetricSeries.from(value);
      figures[id] = pair.current;
    } else {
      figures[id] = Metric.from(value);
    }
  }

  return (figures: figures, pairs: pairs);
}

/// One row of an answer: what it is grouped by, and the figures for that group.
class AnalysisRow {
  const AnalysisRow({
    required this.keys,
    required this.labels,
    required this.metrics,
    this.bucket,
    this.words = const {},
    this.series = const {},
  });

  /// The grouping values, keyed by dimension — `{"company": 1}`. Absent on a row that is
  /// not grouped by anything.
  final Map<String, dynamic> keys;

  /// The same, written for a reader — `{"company": "Cedarline"}`.
  final Map<String, dynamic> labels;
  final Map<String, Metric> metrics;

  /// Where the answer paired two periods, each figure's pair: what it did in this period,
  /// what it did in the one compared against, and the movement between them. Empty on an
  /// answer that asked for no comparison.
  final Map<String, MetricSeries> series;

  /// The start of the time bucket this row covers, when the question asked for one. It
  /// arrives beside the keys rather than inside them, which is how a series row is told
  /// apart from a breakdown row.
  final String? bucket;

  /// The answer's own words for coded groupings, copied onto the row so a row can be printed
  /// without the caller having to carry the conditions around with it.
  final Map<String, Map<String, Map<String, String>>> words;

  /// A row grouped by nothing at all: one figure for the whole period. Drawn as figures
  /// rather than as a ranked row, because a rank of one and a label of nothing is noise.
  bool get isUngrouped => bucket == null && keys.isEmpty;

  /// What to print at the head of the row, or null when there is nothing to print.
  String? get label => labelFor(false);

  /// The same, in the reader's language where the grouping is a code rather than a name.
  String? labelFor(bool arabic) => bucket ?? groupNames(arabic).firstOrNull;

  /// What the row is grouped by beside the time, every part of it, in the order it was asked for.
  ///
  /// A row of an answer grouped by customer and product is neither without the other: named by the
  /// first alone, forty rows of one customer all read the same.
  List<String> groupNames(bool arabic) {
    String? written(Object? value) =>
        value == null || '$value'.isEmpty || '$value' == 'null' ? null : '$value';

    final named = [
      for (final MapEntry(key: dimension, value: label) in labels.entries)
        switch (words[dimension]?['$label']?[arabic ? 'ar' : 'en']) {
          final said? when said.isNotEmpty => said,
          _ => written(label),
        },
    ];
    // One whose name was never recorded keeps its place beside the others.
    if (named.any((name) => name != null)) return [for (final name in named) name ?? '—'];

    return keys.values.map(written).nonNulls.toList();
  }

  factory AnalysisRow.from(
    Map<String, dynamic> node, {
    Map<String, Map<String, Map<String, String>>> words = const {},
  }) {
    final (:figures, :pairs) = _unpacked(node['metrics']);

    return AnalysisRow(
      keys: mapOf(node['keys']),
      labels: mapOf(node['labels']),
      bucket: node['bucket'] as String?,
      words: words,
      metrics: figures,
      series: pairs,
    );
  }
}

/// The window, currency and tax presentation an answer was computed under, plus the record
/// sets it was read from. Printed under every panel: a figure without its conditions is an
/// assertion without a scope.
class AnalysisConditions {
  const AnalysisConditions({
    required this.currency,
    required this.tax,
    required this.start,
    required this.end,
    required this.preset,
    required this.grain,
    required this.dimensions,
    required this.sources,
    required this.definitions,
    this.dimensionValues = const {},
    this.orderNote = const {},
  });

  final String? currency;
  final String? tax;
  final String? start;
  final String? end;
  final String? preset;
  final String? grain;
  final List<String> dimensions;

  /// Record set id → its sentence in each language.
  final Map<String, Map<String, String>> sources;

  /// The declaration of each figure in the answer, keyed by metric id.
  final Map<String, MetricInfo> definitions;

  /// The words for a grouping whose values are codes rather than names, keyed by dimension
  /// and then by code: `{"tax_direction": {"collected": {"en": ..., "ar": ...}}}`. Grouping
  /// by customer needs none of this; grouping by what Odoo recorded about a tax produces
  /// `zero_or_exempt`, which is not a word in either language, so the engine sends both.
  final Map<String, Map<String, Map<String, String>>> dimensionValues;

  /// What the order is worth, in each language, where quantities in several kinds of unit are
  /// listed by their number. Empty where nothing needs saying.
  final Map<String, String> orderNote;

  static const AnalysisConditions none = AnalysisConditions(
    currency: null,
    tax: null,
    start: null,
    end: null,
    preset: null,
    grain: null,
    dimensions: [],
    sources: {},
    definitions: {},
  );

  List<String> sourceSentences(bool arabic) => [
    for (final source in sources.values)
      if ((arabic ? source['ar'] : source['en'])?.isNotEmpty ?? false)
        (arabic ? source['ar'] : source['en'])!,
  ];

  factory AnalysisConditions.from(Object? node) {
    if (node is! Map) return AnalysisConditions.none;
    final map = node.cast<String, dynamic>();
    final range = mapOf(map['range']);
    // A report answer wraps the engine's own meta under `engine`, so the words for a coded
    // grouping arrive one level down there and at the top level everywhere else.
    final engine = mapOf(map['engine']);
    final offered = map['dimension_values'] ?? engine['dimension_values'];
    final said = offered is Map ? offered : const {};

    return AnalysisConditions(
      currency: map['currency'] as String?,
      tax: map['tax'] as String?,
      start: range['start'] as String?,
      end: range['end'] as String?,
      preset: range['preset'] as String?,
      grain: map['grain'] as String?,
      orderNote: {
        for (final entry in mapOf(map['order_note'] ?? engine['order_note']).entries)
          entry.key: '${entry.value}',
      },
      dimensions: ((map['dimensions'] as List?) ?? const []).map((d) => '$d').toList(),
      sources: {
        for (final entry in mapOf(map['sources']).entries)
          entry.key: {
            'en': '${mapOf(entry.value)['en'] ?? ''}',
            'ar': '${mapOf(entry.value)['ar'] ?? ''}',
          },
      },
      definitions: {
        for (final node in ((map['definitions'] as List?) ?? const []).whereType<Map>())
          '${node['id']}': MetricInfo.from(node.cast<String, dynamic>()),
      },
      dimensionValues: {
        for (final entry in said.entries)
          '${entry.key}': {
            for (final code in mapOf(entry.value).entries)
              code.key: {
                'en': '${mapOf(code.value)['en'] ?? ''}',
                'ar': '${mapOf(code.value)['ar'] ?? ''}',
              },
          },
      },
    );
  }
}

/// A whole answer: the rows, the totals across them, and the conditions they hold under.
class AnalysisResult {
  const AnalysisResult({
    required this.rows,
    required this.totals,
    required this.metrics,
    required this.totalGroups,
    required this.conditions,
    this.changes = const {},
  });

  final List<AnalysisRow> rows;
  final Map<String, Metric> totals;

  /// The totals of an answer that paired two periods, each with how it moved.
  final Map<String, MetricSeries> changes;

  /// The metric ids in the order they were asked for; the column order follows it.
  final List<String> metrics;

  /// How many groups the filtered data holds, which may exceed the rows returned.
  final int totalGroups;
  final AnalysisConditions conditions;

  bool get isEmpty => rows.isEmpty;

  /// True when the answer is a series over time rather than a breakdown by something.
  /// Read from the rows themselves: a row carries its bucket, and the grain in the
  /// conditions says how wide the bucket is, not whether there is one.
  bool get isSeries => rows.isNotEmpty && rows.first.bucket != null;

  /// A series of several groups over the same periods. Drawn as one line it would run from the last
  /// month of one group into the first of the next.
  bool get hasSeveralLines =>
      isSeries && {for (final row in rows) row.keys.values.join('\n')}.length > 1;

  /// One row, grouped by nothing: the whole period as a handful of figures.
  bool get isSingleFigure => rows.length == 1 && rows.first.isUngrouped;

  /// Figures the engine recomputed from the underlying totals rather than adding the rows
  /// up — a margin, an average price. Named so the footer can say which.
  List<String> get recounted => [
    for (final id in metrics)
      if (conditions.definitions[id]?.totalsBySum == false) id,
  ];

  MetricInfo? definition(String id) => conditions.definitions[id];

  factory AnalysisResult.from(Map<String, dynamic> body) {
    final data = mapOrNull(body['data']) ?? body;
    final metrics = ((data['metrics'] as List?) ?? const []).map((m) => '$m').toList();

    final conditions = AnalysisConditions.from(data['meta'] ?? body['meta']);
    final totals = _unpacked(data['totals']);

    return AnalysisResult(
      rows: ((data['rows'] as List?) ?? const [])
          .whereType<Map>()
          .map(
            (r) => AnalysisRow.from(r.cast<String, dynamic>(), words: conditions.dimensionValues),
          )
          .toList(),
      totals: totals.figures,
      changes: totals.pairs,
      metrics: metrics,
      totalGroups: data['total_groups'] as int? ?? (data['rows'] as List?)?.length ?? 0,
      conditions: conditions,
    );
  }
}

/// One declared panel of the Statistics Centre.
///
/// A panel is configuration, not a screen: it names its figures, its breakdown, its bucket
/// and the shape it wants to be drawn in, and the same widget draws all of them.
class StatisticsPanelInfo {
  const StatisticsPanelInfo({
    required this.id,
    required this.section,
    required this.label,
    required this.labelAr,
    required this.description,
    required this.descriptionAr,
    required this.metrics,
    required this.dimensions,
    required this.visualisation,
    required this.autoGrain,
    this.grain,
    this.limit,
    this.sort,
  });

  final String id;
  final String section;
  final String label;
  final String labelAr;
  final String description;
  final String descriptionAr;
  final List<String> metrics;
  final List<String> dimensions;
  final String visualisation;
  final bool autoGrain;
  final String? grain;
  final int? limit;

  /// The figure its rows are ranked by, where that is not the first one it shows.
  final String? sort;

  /// The figure its order is made by, or null where its rows are a course and stand in the order of time.
  String? get orderedBy => dimensions.isEmpty ? null : sort ?? metrics.firstOrNull;

  /// Whether the order can be read off the figure its rows show first.
  bool get isRankedByFirst => orderedBy == null || orderedBy == metrics.firstOrNull;

  String name(bool arabic) => arabic && labelAr.isNotEmpty ? labelAr : label;

  String about(bool arabic) => arabic && descriptionAr.isNotEmpty ? descriptionAr : description;

  factory StatisticsPanelInfo.from(Map<String, dynamic> node) => StatisticsPanelInfo(
    id: '${node['id']}',
    section: '${node['section'] ?? ''}',
    label: '${node['label'] ?? node['id']}',
    labelAr: '${node['label_ar'] ?? ''}',
    description: '${node['description'] ?? ''}',
    descriptionAr: '${node['description_ar'] ?? ''}',
    metrics: ((node['metrics'] as List?) ?? const []).map((m) => '$m').toList(),
    dimensions: ((node['dimensions'] as List?) ?? const []).map((d) => '$d').toList(),
    visualisation: '${node['visualisation'] ?? 'table'}',
    autoGrain: node['auto_grain'] == true,
    grain: node['grain'] as String?,
    limit: node['limit'] as int?,
    sort: node['sort'] as String?,
  );
}

/// A section of the Centre and the panels in it this reader may open.
class StatisticsSection {
  const StatisticsSection({
    required this.id,
    required this.label,
    required this.labelAr,
    required this.description,
    required this.descriptionAr,
    required this.panels,
  });

  final String id;
  final String label;
  final String labelAr;
  final String description;
  final String descriptionAr;
  final List<StatisticsPanelInfo> panels;

  String name(bool arabic) => arabic && labelAr.isNotEmpty ? labelAr : label;

  String about(bool arabic) => arabic && descriptionAr.isNotEmpty ? descriptionAr : description;

  factory StatisticsSection.from(Map<String, dynamic> node) => StatisticsSection(
    id: '${node['id']}',
    label: '${node['label'] ?? node['id']}',
    labelAr: '${node['label_ar'] ?? ''}',
    description: '${node['description'] ?? ''}',
    descriptionAr: '${node['description_ar'] ?? ''}',
    panels: ((node['panels'] as List?) ?? const [])
        .whereType<Map>()
        .map((p) => StatisticsPanelInfo.from(p.cast<String, dynamic>()))
        .toList(),
  );
}

/// A bilingual option the server offers — a bucket, a tax presentation.
class NamedOption {
  const NamedOption({required this.id, required this.label, required this.labelAr});

  final String id;
  final String label;
  final String labelAr;

  String name(bool arabic) => arabic && labelAr.isNotEmpty ? labelAr : label;

  factory NamedOption.from(Map<String, dynamic> node) => NamedOption(
    id: '${node['id']}',
    label: '${node['en'] ?? node['label'] ?? node['id']}',
    labelAr: '${node['ar'] ?? node['label_ar'] ?? ''}',
  );
}

/// What the Statistics Centre is made of, and the choices it offers.
class StatisticsCentre {
  const StatisticsCentre({
    required this.sections,
    required this.grains,
    required this.taxPresentations,
    required this.ranges,
    required this.suggestedGrain,
    required this.totalPanels,
    this.coverageEarliest,
    this.coverageLatest,
  });

  final List<StatisticsSection> sections;
  final List<NamedOption> grains;
  final List<NamedOption> taxPresentations;
  final List<String> ranges;
  final String? suggestedGrain;
  final int totalPanels;

  /// The first and last day the imported data actually covers. "All available history" is
  /// built from these rather than from a guessed number of years.
  final String? coverageEarliest;
  final String? coverageLatest;

  bool get hasCoverage => coverageEarliest != null && coverageLatest != null;

  factory StatisticsCentre.from(Map<String, dynamic> body) {
    final meta = mapOf(body['meta']);
    final coverage = mapOf(meta['coverage']);

    return StatisticsCentre(
      sections: ((body['data'] as List?) ?? const [])
          .whereType<Map>()
          .map((s) => StatisticsSection.from(s.cast<String, dynamic>()))
          .toList(),
      grains: ((meta['grains'] as List?) ?? const [])
          .whereType<Map>()
          .map((g) => NamedOption.from(g.cast<String, dynamic>()))
          .toList(),
      taxPresentations: ((meta['tax_presentations'] as List?) ?? const [])
          .whereType<Map>()
          .map((t) => NamedOption.from(t.cast<String, dynamic>()))
          .toList(),
      ranges: ((meta['ranges'] as List?) ?? const []).map((r) => '$r').toList(),
      suggestedGrain: meta['suggested_grain'] as String?,
      totalPanels: meta['total_panels'] as int? ?? 0,
      coverageEarliest: coverage['earliest'] as String?,
      coverageLatest: coverage['latest'] as String?,
    );
  }
}

/// A question the owner saved. The definition travels as the server stated it — a versioned
/// structured document, never SQL and never anything executable — and is handed back
/// unchanged to run it again.
class SavedAnalysis {
  const SavedAnalysis({
    required this.id,
    required this.name,
    required this.description,
    required this.kind,
    required this.definition,
    required this.shared,
    required this.mine,
    this.author,
    this.lastRunAt,
  });

  final int id;
  final String name;
  final String description;
  final String kind;
  final Map<String, dynamic> definition;
  final bool shared;
  final bool mine;
  final String? author;
  final String? lastRunAt;

  factory SavedAnalysis.from(Map<String, dynamic> node) => SavedAnalysis(
    id: node['id'] as int? ?? 0,
    name: '${node['name'] ?? ''}',
    description: '${node['description'] ?? ''}',
    kind: '${node['kind'] ?? 'analysis'}',
    definition: mapOf(node['definition']),
    shared: node['shared'] == true,
    mine: node['mine'] != false,
    author: node['author'] as String?,
    lastRunAt: node['last_run_at'] as String?,
  );
}
