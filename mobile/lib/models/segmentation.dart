/// Customer segmentation and settlement history, as the server sends them.
///
/// Figures stay strings end to end. A revenue of 4,351,875.127 KWD rounded through a double
/// loses the fils, and a dashboard that disagrees with the ledger by a fils is a dashboard
/// nobody checks twice. Day counts are genuinely whole numbers and are parsed as such; the
/// averages are not, so they stay strings too.
///
/// Nothing here computes a segment. The scores, the bands and the rule that fired all arrive
/// decided, so the phone and the browser cannot drift apart over a boundary.
library;

import 'json.dart';

/// One band of a five-point scale, with the boundaries that define it.
class ScoreBand {
  const ScoreBand({
    required this.score,
    required this.from,
    required this.to,
    required this.unit,
    required this.fromExclusive,
  });

  final int score;
  final String? from;
  final String? to;
  final String unit;

  /// Days can name their own first value; an amount cannot, so its lower bound is "above".
  final bool fromExclusive;

  /// Named `parse` rather than `from`: the class already has a lower bound called `from`,
  /// and Dart will not let a static share a name with an instance member.
  static ScoreBand parse(Map<String, dynamic>? body) => ScoreBand(
    score: (body?['score'] as num?)?.toInt() ?? 0,
    from: body?['from'] as String?,
    to: body?['to'] as String?,
    unit: body?['unit'] as String? ?? '',
    fromExclusive: body?['from_exclusive'] as bool? ?? false,
  );
}

/// What was measured, and which band each measurement fell into.
class SegmentEvidence {
  const SegmentEvidence({
    required this.lastOrderAt,
    required this.daysSinceOrder,
    required this.orders,
    required this.revenue,
    required this.currency,
    this.currencyDecimals,
    required this.recencyBand,
    required this.frequencyBand,
    required this.monetaryBand,
  });

  final String? lastOrderAt;
  final int daysSinceOrder;
  final int orders;
  final String revenue;
  final String currency;

  /// How many decimals that currency has, as the server states it.
  final int? currencyDecimals;
  final ScoreBand recencyBand;
  final ScoreBand frequencyBand;
  final ScoreBand monetaryBand;

  static SegmentEvidence from(Map<String, dynamic> body) => SegmentEvidence(
    lastOrderAt: body['last_order_at'] as String?,
    daysSinceOrder: (body['days_since_order'] as num?)?.toInt() ?? 0,
    orders: (body['orders'] as num?)?.toInt() ?? 0,
    revenue: '${body['revenue'] ?? '0'}',
    currency: body['currency'] as String? ?? '',
    currencyDecimals: body['currency_decimals'] as int?,
    recencyBand: ScoreBand.parse(mapOrNull(body['recency_band'])),
    frequencyBand: ScoreBand.parse(mapOrNull(body['frequency_band'])),
    monetaryBand: ScoreBand.parse(mapOrNull(body['monetary_band'])),
  );
}

/// One customer's standing: the label, the rule behind it, and the evidence.
class ScoredCustomer {
  const ScoredCustomer({
    required this.id,
    required this.name,
    required this.segment,
    required this.label,
    required this.labelAr,
    required this.rule,
    required this.ruleAr,
    required this.recency,
    required this.frequency,
    required this.monetary,
    required this.evidence,
    required this.revenue,
    required this.currency,
    this.currencyDecimals,
    required this.orders,
    required this.daysSinceOrder,
  });

  /// The counterparty identity, `"<connectionId>:<odooId>"`. See `CustomerRow.id`.
  ///
  /// This read `(body['id'] as num?)?.toInt() ?? 0`, which did not throw on the string the
  /// API now sends — it yielded nought for every row, so every tap on the segmentation list
  /// opened `/customers/0`. A cast that fails loudly is worth more than a fallback that
  /// quietly names the wrong record.
  final String id;
  final String? name;
  final String segment;
  final String label;
  final String labelAr;
  final String rule;
  final String ruleAr;
  final int recency;
  final int frequency;
  final int monetary;
  final SegmentEvidence evidence;
  final String revenue;
  final String currency;

  /// How many decimals that currency has, as the server states it.
  final int? currencyDecimals;
  final int orders;
  final int daysSinceOrder;

  String labelText(bool arabic) => arabic ? labelAr : label;

  String ruleText(bool arabic) => arabic ? ruleAr : rule;

  static ScoredCustomer from(Map<String, dynamic> body) {
    final scores = mapOf(body['scores']);

    return ScoredCustomer(
      id: identityOf(body['id']),
      name: body['name'] as String?,
      segment: body['segment'] as String? ?? '',
      label: body['segment_label'] as String? ?? '',
      labelAr: body['segment_label_ar'] as String? ?? '',
      rule: body['rule'] as String? ?? '',
      ruleAr: body['rule_ar'] as String? ?? '',
      recency: (scores['recency'] as num?)?.toInt() ?? 0,
      frequency: (scores['frequency'] as num?)?.toInt() ?? 0,
      monetary: (scores['monetary'] as num?)?.toInt() ?? 0,
      evidence: SegmentEvidence.from(mapOf(body['evidence'])),
      revenue: '${body['revenue'] ?? '0'}',
      currency: body['currency'] as String? ?? '',
      currencyDecimals: body['currency_decimals'] as int?,
      orders: (body['orders'] as num?)?.toInt() ?? 0,
      daysSinceOrder: (body['days_since_order'] as num?)?.toInt() ?? 0,
    );
  }
}

/// One row of the distribution. Empty segments are present, because an empty "Champions" is
/// information and a list whose rows come and go is hard to read twice.
class SegmentTotal {
  const SegmentTotal({
    required this.id,
    required this.label,
    required this.labelAr,
    required this.description,
    required this.descriptionAr,
    required this.customers,
    this.revenue,
  });

  final String id;
  final String label;
  final String labelAr;
  final String description;
  final String descriptionAr;
  final int customers;

  /// Null where customers of several Odoo accounts are in it: their amounts are not added.
  final String? revenue;

  String labelText(bool arabic) => arabic ? labelAr : label;

  String descriptionText(bool arabic) => arabic ? descriptionAr : description;

  static SegmentTotal from(Map<String, dynamic> body) => SegmentTotal(
    id: body['id'] as String? ?? '',
    label: body['label'] as String? ?? '',
    labelAr: body['label_ar'] as String? ?? '',
    description: body['description'] as String? ?? '',
    descriptionAr: body['description_ar'] as String? ?? '',
    customers: (body['customers'] as num?)?.toInt() ?? 0,
    revenue: body['revenue']?.toString(),
  );
}

/// One rule of the ordered table, written out.
class SegmentRule {
  const SegmentRule({
    required this.id,
    required this.label,
    required this.labelAr,
    required this.description,
    required this.descriptionAr,
    required this.condition,
    required this.conditionAr,
  });

  final String id;
  final String label;
  final String labelAr;
  final String description;
  final String descriptionAr;
  final String condition;
  final String conditionAr;

  String labelText(bool arabic) => arabic ? labelAr : label;

  String conditionText(bool arabic) => arabic ? conditionAr : condition;

  String descriptionText(bool arabic) => arabic ? descriptionAr : description;

  static SegmentRule from(Map<String, dynamic> body) => SegmentRule(
    id: body['id'] as String? ?? '',
    label: body['label'] as String? ?? '',
    labelAr: body['label_ar'] as String? ?? '',
    description: body['description'] as String? ?? '',
    descriptionAr: body['description_ar'] as String? ?? '',
    condition: body['condition'] as String? ?? '',
    conditionAr: body['condition_ar'] as String? ?? '',
  );
}

/// The cut points the owner set, so the phone can print the bands it is scoring against.
class RfmThresholds {
  const RfmThresholds({
    required this.windowDays,
    required this.recencyDays,
    required this.frequencyOrders,
    required this.monetaryAmounts,
    required this.currency,
    this.currencyDecimals,
    required this.updatedAt,
  });

  final int windowDays;
  final List<int> recencyDays;
  final List<int> frequencyOrders;
  final List<String> monetaryAmounts;
  final String currency;

  /// How many decimals that currency has, as the server states it.
  final int? currencyDecimals;
  final String? updatedAt;

  static RfmThresholds from(Map<String, dynamic>? body) => RfmThresholds(
    windowDays: (body?['window_days'] as num?)?.toInt() ?? 0,
    recencyDays: ((body?['recency_days'] as List?) ?? const [])
        .map((value) => (value as num).toInt())
        .toList(growable: false),
    frequencyOrders: ((body?['frequency_orders'] as List?) ?? const [])
        .map((value) => (value as num).toInt())
        .toList(growable: false),
    monetaryAmounts: ((body?['monetary_amounts'] as List?) ?? const [])
        .map((value) => '$value')
        .toList(growable: false),
    currency: body?['currency'] as String? ?? '',
    currencyDecimals: body?['currency_decimals'] as int?,
    updatedAt: body?['updated_at'] as String?,
  );

  /// The band for one score on a dimension, rebuilt from the same cut points the server
  /// scored against. Recency runs the other way: fewer days is a better score.
  ScoreBand band(List<String> cuts, int score, {required bool descending, required String unit}) {
    if (cuts.length != 4) {
      return ScoreBand(score: score, from: null, to: null, unit: unit, fromExclusive: false);
    }

    if (descending) {
      final index = 5 - score;

      return ScoreBand(
        score: score,
        from: index == 0 ? '0' : '${int.parse(cuts[index - 1]) + 1}',
        to: index >= cuts.length ? null : cuts[index],
        unit: unit,
        fromExclusive: false,
      );
    }

    return ScoreBand(
      score: score,
      from: score == 1 ? null : cuts[score - 2],
      to: score == 5 ? null : cuts[score - 1],
      unit: unit,
      fromExclusive: true,
    );
  }

  List<String> get recencyCuts => recencyDays.map((value) => '$value').toList(growable: false);

  List<String> get frequencyCuts =>
      frequencyOrders.map((value) => '$value').toList(growable: false);
}

/// How many customers were looked at and who could not be scored.
class SegmentCoverage {
  const SegmentCoverage({
    required this.withOrders,
    required this.scored,
    required this.shown,
    required this.noConvertibleRevenue,
    required this.noContactRecord,
    required this.currency,
    this.currencyDecimals,
  });

  final int withOrders;
  final int scored;
  final int shown;
  final int noConvertibleRevenue;
  final int noContactRecord;
  final String currency;

  /// How many decimals that currency has, as the server states it.
  final int? currencyDecimals;

  static SegmentCoverage from(Map<String, dynamic>? body) => SegmentCoverage(
    withOrders: (body?['customers_with_orders'] as num?)?.toInt() ?? 0,
    scored: (body?['customers_scored'] as num?)?.toInt() ?? 0,
    shown: (body?['customers_shown'] as num?)?.toInt() ?? 0,
    noConvertibleRevenue: (body?['excluded_no_convertible_revenue'] as num?)?.toInt() ?? 0,
    noContactRecord: (body?['excluded_no_contact_record'] as num?)?.toInt() ?? 0,
    currency: body?['currency'] as String? ?? '',
    currencyDecimals: body?['currency_decimals'] as int?,
  );
}

/// The whole segmentation answer.
class Segmentation {
  const Segmentation({
    required this.state,
    required this.reason,
    required this.windowStart,
    required this.windowEnd,
    required this.windowDays,
    required this.segments,
    required this.rules,
    required this.customers,
    required this.coverage,
    required this.thresholds,
    required this.thresholdsAreDefault,
  });

  final String state;
  final String? reason;
  final String windowStart;
  final String windowEnd;
  final int windowDays;
  final List<SegmentTotal> segments;
  final List<SegmentRule> rules;
  final List<ScoredCustomer> customers;
  final SegmentCoverage coverage;
  final RfmThresholds thresholds;
  final bool thresholdsAreDefault;

  bool get isAvailable => state == 'ok';

  List<ScoredCustomer> inSegment(String id) =>
      customers.where((customer) => customer.segment == id).toList(growable: false);

  static Segmentation from(Map<String, dynamic> body) {
    final data = mapOf(body['data']);
    final meta = mapOf(body['meta']);
    final window = mapOf(data['window']);

    return Segmentation(
      state: data['state'] as String? ?? 'unavailable',
      reason: data['reason'] as String?,
      windowStart: window['start'] as String? ?? '',
      windowEnd: window['end'] as String? ?? '',
      windowDays: (window['days'] as num?)?.toInt() ?? 0,
      segments: ((data['segments'] as List?) ?? const [])
          .map((row) => SegmentTotal.from(mapOf(row)))
          .toList(growable: false),
      rules: ((data['rules'] as List?) ?? const [])
          .map((row) => SegmentRule.from(mapOf(row)))
          .toList(growable: false),
      customers: ((data['customers'] as List?) ?? const [])
          .map((row) => ScoredCustomer.from(mapOf(row)))
          .toList(growable: false),
      coverage: SegmentCoverage.from(mapOrNull(data['coverage'])),
      thresholds: RfmThresholds.from(mapOrNull(meta['thresholds'])),
      thresholdsAreDefault: meta['thresholds_are_default'] as bool? ?? true,
    );
  }
}

/// One customer's settlement history, or nobody's.
///
/// Averages are absent rather than zero below the minimum, and the four unmeasured counts are
/// carried so the screen can say what it could not measure instead of implying it measured
/// everything.
class PaymentBehaviour {
  const PaymentBehaviour({
    required this.state,
    required this.reason,
    required this.measured,
    required this.minimumInvoices,
    required this.sufficient,
    required this.averageDays,
    required this.medianDays,
    required this.bestDays,
    required this.worstDays,
    required this.onTime,
    required this.late,
    required this.stillOpen,
    required this.noDueDate,
    required this.settledWithoutPayment,
    required this.noReconciliation,
    required this.caveat,
    required this.caveatAr,
  });

  final String state;
  final String? reason;
  final int measured;
  final int minimumInvoices;
  final bool sufficient;
  final String? averageDays;
  final String? medianDays;
  final int? bestDays;
  final int? worstDays;
  final int onTime;
  final int late;
  final int stillOpen;
  final int noDueDate;
  final int settledWithoutPayment;
  final int noReconciliation;
  final String caveat;
  final String caveatAr;

  bool get isAvailable => state == 'ok';

  String caveatText(bool arabic) => arabic ? caveatAr : caveat;

  static PaymentBehaviour from(Map<String, dynamic> body) {
    final gaps = mapOf(body['unmeasured']);

    return PaymentBehaviour(
      state: body['state'] as String? ?? 'unavailable',
      reason: body['reason'] as String?,
      measured: (body['invoices_measured'] as num?)?.toInt() ?? 0,
      minimumInvoices: (body['minimum_invoices'] as num?)?.toInt() ?? 0,
      sufficient: body['sufficient'] as bool? ?? false,
      averageDays: body['average_days'] as String?,
      medianDays: body['median_days'] as String?,
      bestDays: (body['best_days'] as num?)?.toInt(),
      worstDays: (body['worst_days'] as num?)?.toInt(),
      onTime: (body['on_time'] as num?)?.toInt() ?? 0,
      late: (body['late'] as num?)?.toInt() ?? 0,
      stillOpen: (gaps['still_open'] as num?)?.toInt() ?? 0,
      noDueDate: (gaps['no_due_date'] as num?)?.toInt() ?? 0,
      settledWithoutPayment: (gaps['settled_without_payment'] as num?)?.toInt() ?? 0,
      noReconciliation: (gaps['no_reconciliation_in_mirror'] as num?)?.toInt() ?? 0,
      caveat: body['caveat'] as String? ?? '',
      caveatAr: body['caveat_ar'] as String? ?? '',
    );
  }
}

/// One row of the slowest-payers ranking.
class SlowPayer {
  const SlowPayer({
    required this.id,
    required this.name,
    required this.invoices,
    required this.averageDays,
    required this.medianDays,
    required this.worstDays,
    required this.onTime,
    required this.late,
  });

  /// The counterparty identity, `"<connectionId>:<odooId>"`. See `CustomerRow.id`.
  final String id;
  final String? name;
  final int invoices;
  final String averageDays;
  final String medianDays;
  final int worstDays;
  final int onTime;
  final int late;

  static SlowPayer from(Map<String, dynamic> body) => SlowPayer(
    id: identityOf(body['id']),
    name: body['name'] as String?,
    invoices: (body['invoices'] as num?)?.toInt() ?? 0,
    averageDays: '${body['average_days'] ?? '0'}',
    medianDays: '${body['median_days'] ?? '0'}',
    worstDays: (body['worst_days'] as num?)?.toInt() ?? 0,
    onTime: (body['on_time'] as num?)?.toInt() ?? 0,
    late: (body['late'] as num?)?.toInt() ?? 0,
  );
}

/// The ranking, with what it left out.
class SlowPayers {
  const SlowPayers({
    required this.state,
    required this.rows,
    required this.minimumInvoices,
    required this.excludedTooFew,
    required this.caveat,
    required this.caveatAr,
  });

  final String state;
  final List<SlowPayer> rows;
  final int minimumInvoices;
  final int excludedTooFew;
  final String caveat;
  final String caveatAr;

  bool get isAvailable => state == 'ok';

  String caveatText(bool arabic) => arabic ? caveatAr : caveat;

  static SlowPayers from(Map<String, dynamic> body) {
    final data = mapOf(body['data']);

    return SlowPayers(
      state: data['state'] as String? ?? 'unavailable',
      rows: ((data['rows'] as List?) ?? const [])
          .map((row) => SlowPayer.from(mapOf(row)))
          .toList(growable: false),
      minimumInvoices: (data['minimum_invoices'] as num?)?.toInt() ?? 0,
      excludedTooFew: (data['excluded_too_few'] as num?)?.toInt() ?? 0,
      caveat: data['caveat'] as String? ?? '',
      caveatAr: data['caveat_ar'] as String? ?? '',
    );
  }
}
