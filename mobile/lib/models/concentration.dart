/// ABC concentration — V3 §34 on the handset.
///
/// A Pareto reading of any additive figure: who carries it, in what order, and how far down
/// the ranking you have to go before most of it is accounted for.
///
/// The thing this model exists to keep straight is the denominator. A cumulative share only
/// runs from nought to a hundred when nothing in it subtracts, so the engine apportions the
/// POSITIVE contribution and reports the rest — entities that contributed nothing, took value
/// out, or could not be measured — in classes of their own, outside the share. Any screen
/// that quietly adds those back is printing a different number from the one the server
/// computed, so none of them is folded in here.
library;

import 'metric.dart';
import 'json.dart';

/// One entity in the ranking.
class AbcEntry {
  const AbcEntry({
    required this.rank,
    required this.label,
    required this.contribution,
    this.classId = 'unmeasured',
    this.classLabel,
    this.classLabelAr,
    this.share,
    this.cumulativeShare,
    this.tied = false,
    this.keys = const {},
  });

  final int rank;

  /// The entity's own name, as the dimension labelled it — never an id shown raw.
  final String label;
  final Metric contribution;

  /// `a`, `b`, `c`, `zero`, `negative` or `unmeasured`.
  final String classId;
  final String? classLabel;
  final String? classLabelAr;

  /// Percent, as the server computed it, kept as a string. Null outside the denominator.
  final String? share;
  final String? cumulativeShare;

  /// Whether this entity's contribution ties with its neighbour's, so a reader does not take
  /// the order of two equal figures for a difference between them.
  final bool tied;

  /// The dimension values that identify it, for a drilldown.
  final Map<String, dynamic> keys;

  String? classText(bool arabic) => arabic ? (classLabelAr ?? classLabel) : classLabel;

  /// Whether this entity is inside the share at all.
  bool get ranked => share != null;

  double get cumulativeFraction => (double.tryParse(cumulativeShare ?? '') ?? 0) / 100;

  factory AbcEntry.from(Map<String, dynamic> map) {
    final labels = mapOf(map['labels']);
    final keys = mapOf(map['keys']);
    final first = labels.values.firstOrNull ?? keys.values.firstOrNull;

    return AbcEntry(
      rank: (map['rank'] as num?)?.toInt() ?? 0,
      label: '${first ?? ''}',
      contribution: Metric.from(map['contribution']),
      classId: '${map['class'] ?? 'unmeasured'}',
      classLabel: map['class_label']?.toString(),
      classLabelAr: map['class_label_ar']?.toString(),
      share: map['share']?.toString(),
      cumulativeShare: map['cumulative_share']?.toString(),
      tied: map['tied'] == true,
      keys: keys,
    );
  }
}

/// A whole class: how many entities fell in it and what they carry between them.
class AbcClass {
  const AbcClass({
    required this.id,
    this.count = 0,
    this.share,
    this.contribution,
    this.label,
    this.labelAr,
    this.description,
    this.descriptionAr,
    this.ranked = false,
  });

  final String id;
  final int count;
  final String? share;
  final Metric? contribution;

  final String? label;
  final String? labelAr;
  final String? description;
  final String? descriptionAr;

  /// Whether the class is part of the ranking, or one of the three that sit outside it.
  final bool ranked;

  String labelText(bool arabic) => (arabic ? (labelAr ?? label) : label) ?? id;

  String? descriptionText(bool arabic) => arabic ? (descriptionAr ?? description) : description;

  AbcClass withNote(Map<String, dynamic> note) => AbcClass(
    id: id,
    count: count,
    share: share,
    contribution: contribution,
    label: note['label']?.toString(),
    labelAr: note['label_ar']?.toString(),
    description: note['description']?.toString(),
    descriptionAr: note['description_ar']?.toString(),
    ranked: note['ranked'] == true,
  );

  factory AbcClass.from(String id, Map<String, dynamic> map) => AbcClass(
    id: id,
    count: (map['count'] as num?)?.toInt() ?? 0,
    share: map['share']?.toString(),
    contribution: map['contribution'] == null ? null : Metric.from(map['contribution']),
  );
}

/// Where the lines between the classes were drawn, and the rule that puts an entity on one
/// side of a line rather than the other.
class AbcThresholds {
  const AbcThresholds({this.a, this.b, this.c, this.boundary, this.boundaryAr});

  final String? a;
  final String? b;
  final String? c;
  final String? boundary;
  final String? boundaryAr;

  String? boundaryText(bool arabic) => arabic ? (boundaryAr ?? boundary) : boundary;

  factory AbcThresholds.from(Map<String, dynamic> map) => AbcThresholds(
    a: map['a']?.toString(),
    b: map['b']?.toString(),
    c: map['c']?.toString(),
    boundary: map['boundary']?.toString(),
    boundaryAr: map['boundary_ar']?.toString(),
  );
}

/// One run of the analysis.
class Concentration {
  const Concentration({
    this.available = false,
    this.entries = const [],
    this.classes = const [],
    this.thresholds,
    this.entities = 0,
    this.rankedEntities = 0,
    this.positiveTotal,
    this.negativeTotal,
    this.netTotal,
    this.basis,
    this.basisAr,
    this.reason,
    this.detail,
    this.detailAr,
  });

  final bool available;

  /// The page of the ranking the server returned — the top N, not the whole set.
  final List<AbcEntry> entries;

  /// Every class that holds something, in the catalogue's own order, with its note attached.
  final List<AbcClass> classes;
  final AbcThresholds? thresholds;

  /// How many entities there were, and how many of them the share actually covers. The two
  /// differ exactly when something contributed nothing, subtracted, or could not be measured.
  final int entities;
  final int rankedEntities;

  final Metric? positiveTotal;
  final Metric? negativeTotal;

  /// The net, which is the figure the rest of the dashboard reports. Shown beside the shares
  /// and never used as their denominator.
  final Metric? netTotal;

  final String? basis;
  final String? basisAr;

  final String? reason;
  final String? detail;
  final String? detailAr;

  String? basisText(bool arabic) => arabic ? (basisAr ?? basis) : basis;

  String? detailText(bool arabic) => arabic ? (detailAr ?? detail) : detail;

  /// Whether anything at all fell outside the share, which is what makes the net differ from
  /// the positive total.
  bool get hasUnranked => entities > rankedEntities;

  AbcClass? classOf(String id) => classes.where((c) => c.id == id).firstOrNull;

  factory Concentration.from(Map<String, dynamic> body) {
    final data = mapOf(body['data']);
    final catalogue = {
      for (final raw in listOf(data['class_catalogue'])) '${mapOf(raw)['class']}': mapOf(raw),
    };

    // The catalogue's order is the reading order — A, B, C, then the three that sit outside
    // the ranking. An empty class is dropped rather than printed as a nought.
    final classes = <AbcClass>[];
    for (final entry in mapOf(data['classes']).entries) {
      final row = AbcClass.from(entry.key, mapOf(entry.value));
      if (row.count == 0) continue;
      final note = catalogue[entry.key];
      classes.add(note == null ? row : row.withNote(note));
    }

    return Concentration(
      available: data['available'] == true,
      entries: listOf(data['entries']).map((raw) => AbcEntry.from(mapOf(raw))).toList(),
      classes: classes,
      thresholds: data['thresholds'] == null ? null : AbcThresholds.from(mapOf(data['thresholds'])),
      entities: (data['entities'] as num?)?.toInt() ?? 0,
      rankedEntities: (data['ranked_entities'] as num?)?.toInt() ?? 0,
      positiveTotal: data['positive_total'] == null ? null : Metric.from(data['positive_total']),
      negativeTotal: data['negative_total'] == null ? null : Metric.from(data['negative_total']),
      netTotal: data['net_total'] == null ? null : Metric.from(data['net_total']),
      basis: data['basis']?.toString(),
      basisAr: data['basis_ar']?.toString(),
      reason: data['reason']?.toString(),
      detail: data['detail']?.toString(),
      detailAr: data['detail_ar']?.toString(),
    );
  }
}

/// A figure or a breakdown the analysis will accept.
class AbcChoice {
  const AbcChoice({
    required this.id,
    required this.label,
    this.labelAr,
    this.dimensions = const [],
  });

  final String id;
  final String label;
  final String? labelAr;

  /// For a figure: the breakdowns it can be grouped by. A measure read from invoices cannot
  /// be grouped by a dimension only sales orders carry, so the pairing is the server's to
  /// state and this client's to obey.
  final List<String> dimensions;

  String labelText(bool arabic) => (arabic ? (labelAr ?? label) : label);

  factory AbcChoice.from(Map<String, dynamic> map) => AbcChoice(
    id: '${map['id'] ?? ''}',
    label: '${map['label'] ?? map['id'] ?? ''}',
    labelAr: map['label_ar']?.toString(),
    dimensions: listOf(map['dimensions']).map((d) => '$d').toList(),
  );
}

/// What this reader may ask the analysis, and why some figures cannot be asked at all.
class AbcOptions {
  const AbcOptions({
    this.metrics = const [],
    this.entities = const [],
    this.eligible = 0,
    this.of = 0,
    this.eligibility,
    this.eligibilityAr,
  });

  final List<AbcChoice> metrics;

  /// The breakdowns the server suggests as entities worth ranking — customers, products,
  /// suppliers. A suggestion, not the limit: a figure's own `dimensions` is the limit.
  final List<AbcChoice> entities;

  final int eligible;
  final int of;

  /// Why a figure can be ineligible: a distinct count or a ratio has no parts to apportion.
  final String? eligibility;
  final String? eligibilityAr;

  String? eligibilityText(bool arabic) => arabic ? (eligibilityAr ?? eligibility) : eligibility;

  AbcChoice? metric(String id) => metrics.where((m) => m.id == id).firstOrNull;

  /// The breakdowns that both the server suggests and the chosen figure accepts.
  List<AbcChoice> entitiesFor(String? metricId) {
    final allowed = metric(metricId ?? '')?.dimensions;
    if (allowed == null || allowed.isEmpty) return entities;
    return entities.where((e) => allowed.contains(e.id)).toList();
  }

  factory AbcOptions.from(Map<String, dynamic> body) {
    final data = mapOf(body['data']);
    final meta = mapOf(body['meta']);

    return AbcOptions(
      metrics: listOf(data['metrics']).map((raw) => AbcChoice.from(mapOf(raw))).toList(),
      entities: listOf(data['entities']).map((raw) => AbcChoice.from(mapOf(raw))).toList(),
      eligible: (meta['eligible'] as num?)?.toInt() ?? 0,
      of: (meta['of'] as num?)?.toInt() ?? 0,
      eligibility: meta['eligibility']?.toString(),
      eligibilityAr: meta['eligibility_ar']?.toString(),
    );
  }
}
