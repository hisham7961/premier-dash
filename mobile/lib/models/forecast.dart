/// What the server projects, and everything it says about how it got there.
///
/// The projection is the smallest part of this file. A line into the future is worth only as
/// much as the account that comes with it, so the method, its measured error on this very
/// history, the methods it beat, the span the past errors covered and the sentence saying
/// what a projection is not all travel as first-class fields — never as an afterthought the
/// screen may skip.
///
/// Figures arrive as strings and stay strings. Parsing them to a double would hand the phone
/// a rounding the backend took care to avoid; only the chart, which must plot something,
/// converts, and it converts for drawing alone.
library;

class ForecastHistoryPoint {
  const ForecastHistoryPoint({required this.bucket, required this.value});

  final String bucket;
  final String value;

  factory ForecastHistoryPoint.from(Map<String, dynamic> map) =>
      ForecastHistoryPoint(bucket: '${map['bucket']}', value: '${map['value']}');
}

class ForecastPoint {
  const ForecastPoint({required this.bucket, required this.value, this.lower, this.upper});

  final String bucket;
  final String value;

  /// The band, when the backtest measured errors to build one from. Null means no band was
  /// offered, and a chart must draw none rather than a line of zero width.
  final String? lower;
  final String? upper;

  bool get hasBand => lower != null && upper != null;

  factory ForecastPoint.from(Map<String, dynamic> map) => ForecastPoint(
    bucket: '${map['bucket']}',
    value: '${map['value']}',
    lower: map['lower'] == null ? null : '${map['lower']}',
    upper: map['upper'] == null ? null : '${map['upper']}',
  );
}

/// How wrong a method was on buckets it had not seen.
class ForecastAccuracy {
  const ForecastAccuracy({
    this.mae,
    this.mape,
    this.rmse,
    this.folds = 0,
    this.scored = 0,
    this.withoutPercentage = 0,
  });

  final String? mae;
  final String? mape;
  final String? rmse;
  final int folds;
  final int scored;

  /// Held-out buckets that recorded nothing, which a percentage error cannot use.
  final int withoutPercentage;

  bool get measured => mae != null;

  static ForecastAccuracy? from(Object? node) {
    if (node is! Map) return null;
    final map = node.cast<String, dynamic>();
    return ForecastAccuracy(
      mae: map['mae'] == null ? null : '${map['mae']}',
      mape: map['mape'] == null ? null : '${map['mape']}',
      rmse: map['rmse'] == null ? null : '${map['rmse']}',
      folds: (map['folds'] as num?)?.toInt() ?? 0,
      scored: (map['buckets_scored'] as num?)?.toInt() ?? 0,
      withoutPercentage: (map['buckets_without_percentage'] as num?)?.toInt() ?? 0,
    );
  }
}

/// A method that was scored, whether or not it was the one used.
class ForecastCandidate {
  const ForecastCandidate({
    required this.method,
    required this.label,
    required this.labelAr,
    this.accuracy,
  });

  final String method;
  final String label;
  final String labelAr;
  final ForecastAccuracy? accuracy;

  String name(bool arabic) => arabic ? labelAr : label;

  factory ForecastCandidate.from(Map<String, dynamic> map) => ForecastCandidate(
    method: '${map['method']}',
    label: '${map['label']}',
    labelAr: '${map['label_ar']}',
    accuracy: ForecastAccuracy.from(map['accuracy']),
  );
}

class Projection {
  const Projection({
    required this.available,
    this.method,
    this.methodLabel,
    this.methodLabelAr,
    this.methodology,
    this.methodologyAr,
    this.season,
    this.accuracy,
    this.caveat,
    this.caveatAr,
    this.intervalShown = false,
    this.intervalBasis,
    this.intervalBasisAr,
    this.reason,
    this.reasonAr,
    this.needed,
    this.has,
    this.points = const [],
    this.considered = const [],
  });

  final bool available;
  final String? method;
  final String? methodLabel;
  final String? methodLabelAr;
  final String? methodology;
  final String? methodologyAr;
  final int? season;
  final ForecastAccuracy? accuracy;
  final String? caveat;
  final String? caveatAr;
  final bool intervalShown;
  final String? intervalBasis;
  final String? intervalBasisAr;

  /// Why there is no line, in the server's own words — never paraphrased here.
  final String? reason;
  final String? reasonAr;
  final int? needed;
  final int? has;

  final List<ForecastPoint> points;
  final List<ForecastCandidate> considered;

  String? methodName(bool arabic) => arabic ? methodLabelAr : methodLabel;

  String? methodologyText(bool arabic) => arabic ? methodologyAr : methodology;

  String? caveatText(bool arabic) => arabic ? caveatAr : caveat;

  String? intervalText(bool arabic) => arabic ? intervalBasisAr : intervalBasis;

  String? reasonText(bool arabic) => arabic ? reasonAr : reason;

  factory Projection.from(Object? node) {
    if (node is! Map) return const Projection(available: false);
    final map = node.cast<String, dynamic>();

    return Projection(
      available: map['available'] == true,
      method: map['method'] as String?,
      methodLabel: map['method_label'] as String?,
      methodLabelAr: map['method_label_ar'] as String?,
      methodology: map['methodology'] as String?,
      methodologyAr: map['methodology_ar'] as String?,
      season: (map['season'] as num?)?.toInt(),
      accuracy: ForecastAccuracy.from(map['accuracy']),
      caveat: map['caveat'] as String?,
      caveatAr: map['caveat_ar'] as String?,
      intervalShown: map['interval_shown'] == true,
      intervalBasis: map['interval_basis'] as String?,
      intervalBasisAr: map['interval_basis_ar'] as String?,
      reason: map['reason'] as String?,
      reasonAr: map['reason_ar'] as String?,
      needed: (map['observations_needed'] as num?)?.toInt(),
      has: (map['observations_available'] as num?)?.toInt(),
      points: ((map['points'] as List?) ?? const [])
          .whereType<Map>()
          .map((p) => ForecastPoint.from(p.cast<String, dynamic>()))
          .toList(),
      considered: ((map['considered'] as List?) ?? const [])
          .whereType<Map>()
          .map((c) => ForecastCandidate.from(c.cast<String, dynamic>()))
          .toList(),
    );
  }
}

/// A bucket far from what the history around it leads you to expect.
///
/// There is no cause here, deliberately: the detector measures a gap and the gap is all it
/// knows. A field naming a reason would be the app guessing at the business.
class ForecastAnomaly {
  const ForecastAnomaly({
    required this.bucket,
    required this.direction,
    required this.observed,
    required this.expected,
    required this.deviation,
    required this.score,
  });

  final String bucket;

  /// `unusually_high` or `unusually_low`.
  final String direction;
  final String observed;
  final String expected;
  final String deviation;
  final String score;

  factory ForecastAnomaly.from(Map<String, dynamic> map) => ForecastAnomaly(
    bucket: '${map['bucket']}',
    direction: '${map['direction']}',
    observed: '${map['observed']}',
    expected: '${map['expected']}',
    deviation: '${map['deviation']}',
    score: '${map['score']}',
  );
}

/// A method the interface may offer, with the history it would need first.
class ForecastMethodOption {
  const ForecastMethodOption({
    required this.id,
    required this.label,
    required this.labelAr,
    required this.minimumObservations,
  });

  final String id;
  final String label;
  final String labelAr;
  final int minimumObservations;

  String name(bool arabic) => arabic ? labelAr : label;

  factory ForecastMethodOption.from(Map<String, dynamic> map) => ForecastMethodOption(
    id: '${map['id']}',
    label: '${map['en']}',
    labelAr: '${map['ar']}',
    minimumObservations: (map['minimum_observations'] as num?)?.toInt() ?? 0,
  );
}

class Forecast {
  const Forecast({
    required this.history,
    required this.projection,
    this.anomalies = const [],
    this.metric = '',
    this.grain = 'month',
    this.horizon = 0,
    this.observations = 0,
    this.bucketsNotMeasured = 0,
    this.bucketsIncomplete = 0,
    this.currency,
    this.currencyDecimals = 2,
    this.methods = const [],
  });

  final List<ForecastHistoryPoint> history;
  final Projection projection;
  final List<ForecastAnomaly> anomalies;

  final String metric;
  final String grain;
  final int horizon;

  /// How many buckets the fit actually had.
  final int observations;

  /// Buckets in the window the engine could not measure at all.
  final int bucketsNotMeasured;

  /// Trailing buckets still filling up, which the server left out of both history and fit.
  final int bucketsIncomplete;

  final String? currency;
  final int currencyDecimals;
  final List<ForecastMethodOption> methods;

  Set<String> get flagged => {for (final anomaly in anomalies) anomaly.bucket};

  factory Forecast.from(Map<String, dynamic> body) {
    final data = (body['data'] as Map?)?.cast<String, dynamic>() ?? const {};
    final meta = (body['meta'] as Map?)?.cast<String, dynamic>() ?? const {};

    return Forecast(
      history: ((data['history'] as List?) ?? const [])
          .whereType<Map>()
          .map((h) => ForecastHistoryPoint.from(h.cast<String, dynamic>()))
          .toList(),
      projection: Projection.from(data['projection']),
      anomalies: ((data['anomalies'] as List?) ?? const [])
          .whereType<Map>()
          .map((a) => ForecastAnomaly.from(a.cast<String, dynamic>()))
          .toList(),
      metric: '${meta['metric'] ?? ''}',
      grain: '${meta['grain'] ?? 'month'}',
      horizon: (meta['horizon'] as num?)?.toInt() ?? 0,
      observations: (meta['observations'] as num?)?.toInt() ?? 0,
      bucketsNotMeasured: (meta['buckets_not_measured'] as num?)?.toInt() ?? 0,
      bucketsIncomplete: (meta['buckets_incomplete'] as num?)?.toInt() ?? 0,
      currency: meta['currency'] as String?,
      currencyDecimals: (meta['currency_decimals'] as num?)?.toInt() ?? 2,
      methods: ((meta['methods'] as List?) ?? const [])
          .whereType<Map>()
          .map((m) => ForecastMethodOption.from(m.cast<String, dynamic>()))
          .toList(),
    );
  }
}
