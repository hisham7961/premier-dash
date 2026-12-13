/// How much the figures on screen can be trusted right now.
///
/// Three things can be wrong with a dashboard and none of them is visible in the numbers
/// themselves: the data may be demo fixtures, the sync may be failing, or the last good sync
/// may be old. Each is surfaced as a banner that cannot be dismissed. Silence here would mean
/// presenting fixtures as the business, which is the one thing this app must never do.
library;

class Freshness {
  const Freshness({
    required this.state,
    required this.demo,
    this.dataAsOf,
    this.ageSeconds,
    this.staleModels = const [],
    this.failingModels = const [],
  });

  /// 'fresh' | 'stale' | 'failing' | 'unknown', as the API states it.
  final String state;
  final bool demo;
  final DateTime? dataAsOf;
  final int? ageSeconds;
  final List<String> staleModels;
  final List<String> failingModels;

  static const Freshness unknown = Freshness(state: 'unknown', demo: false);

  factory Freshness.from(Object? node) {
    if (node is! Map) return Freshness.unknown;
    final map = node.cast<String, dynamic>();
    return Freshness(
      state: '${map['state'] ?? 'unknown'}',
      demo: map['demo'] == true,
      dataAsOf: DateTime.tryParse('${map['data_as_of']}')?.toUtc(),
      ageSeconds: map['age_seconds'] is int ? map['age_seconds'] as int : null,
      staleModels: ((map['stale_models'] as List?) ?? const []).map((m) => '$m').toList(),
      failingModels: ((map['failing_models'] as List?) ?? const []).map((m) => '$m').toList(),
    );
  }

  bool get isFailing => state == 'failing' || failingModels.isNotEmpty;
  bool get isStale => state == 'stale' || staleModels.isNotEmpty;
}

/// The rest of the envelope every analytics response carries.
class AnalyticsMeta {
  const AnalyticsMeta({
    required this.freshness,
    this.preset,
    this.start,
    this.end,
    this.days,
    this.reportingCurrency,
    this.taxBasis,
    this.companies = const [],
  });

  final Freshness freshness;
  final String? preset;
  final String? start;
  final String? end;
  final int? days;
  final String? reportingCurrency;
  final String? taxBasis;
  final List<int> companies;

  static const AnalyticsMeta empty = AnalyticsMeta(freshness: Freshness.unknown);

  factory AnalyticsMeta.from(Object? node) {
    if (node is! Map) return AnalyticsMeta.empty;
    final map = node.cast<String, dynamic>();
    final range = (map['range'] as Map?)?.cast<String, dynamic>() ?? const {};
    return AnalyticsMeta(
      freshness: Freshness.from(map['freshness']),
      preset: range['preset'] as String?,
      start: range['start'] as String?,
      end: range['end'] as String?,
      days: range['days'] is int ? range['days'] as int : null,
      reportingCurrency: map['reporting_currency'] as String?,
      taxBasis: map['tax_basis'] as String?,
      companies: ((map['companies'] as List?) ?? const [])
          .map((c) => c is int ? c : int.tryParse('$c') ?? 0)
          .where((c) => c != 0)
          .toList(),
    );
  }
}
