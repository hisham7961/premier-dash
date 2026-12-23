/// How much the figures on screen can be trusted right now.
///
/// Four things can be wrong with a dashboard and none of them is visible in the numbers
/// themselves: the data may be demo fixtures, the sync may be failing, the last good sync may
/// be old, or a dataset may never have been read from Odoo at all. Each is surfaced as a
/// banner that cannot be dismissed. Silence here would mean presenting fixtures as the
/// business, which is the one thing this app must never do.
///
/// The fourth is the quietest and the worst. A figure over a mirror that was never read sums
/// to zero, and a zero in a money column is a claim: nothing owed, nothing owing, no cash.
/// `never_synced` is how the server says it never measured, and it is not a kind of "stale".
library;

import 'json.dart';

class Freshness {
  const Freshness({
    required this.state,
    required this.demo,
    this.name,
    this.read = true,
    this.dataAsOf,
    this.ageSeconds,
    this.staleModels = const [],
    this.failingModels = const [],
    this.neverSyncedModels = const [],
    this.accounts = const [],
  });

  /// The Odoo account this is about, or null where it is about the whole answer.
  final String? name;

  /// False for an account somebody switched off: nothing is due from it, and its figures stand
  /// as they were last read.
  final bool read;

  /// The accounts the figures came out of, each for itself.
  final List<Freshness> accounts;

  /// 'fresh' | 'stale' | 'failing' | 'never_synced' | 'unknown', as the API states it.
  final String state;
  final bool demo;
  final DateTime? dataAsOf;
  final int? ageSeconds;
  final List<String> staleModels;
  final List<String> failingModels;

  /// The datasets that have never completed a synchronisation. Kept apart from
  /// [staleModels] because "older than expected" and "never read" are different sentences,
  /// and the server reports them separately for exactly that reason.
  final List<String> neverSyncedModels;

  static const Freshness unknown = Freshness(state: 'unknown', demo: false);

  factory Freshness.from(Object? node) {
    if (node is! Map) return Freshness.unknown;
    final map = node.cast<String, dynamic>();
    return Freshness(
      state: '${map['state'] ?? 'unknown'}',
      demo: map['demo'] == true,
      name: map['name'] as String?,
      read: map['read'] != false,
      accounts: ((map['accounts'] as List?) ?? const []).map(Freshness.from).toList(),
      dataAsOf: DateTime.tryParse('${map['data_as_of']}')?.toUtc(),
      ageSeconds: map['age_seconds'] is int ? map['age_seconds'] as int : null,
      staleModels: ((map['stale_models'] as List?) ?? const []).map((m) => '$m').toList(),
      failingModels: ((map['failing_models'] as List?) ?? const []).map((m) => '$m').toList(),
      neverSyncedModels: ((map['never_synced_models'] as List?) ?? const [])
          .map((m) => '$m')
          .toList(),
    );
  }

  bool get isFailing => state == 'failing' || failingModels.isNotEmpty;
  bool get isStale => state == 'stale' || staleModels.isNotEmpty;

  /// Nothing has ever been read for at least one dataset behind these figures.
  ///
  /// Matched by none of the getters above, which is how a screen whose numbers had never
  /// been measured drew no banner at all.
  bool get isNeverSynced => state == 'never_synced' || neverSyncedModels.isNotEmpty;

  /// How many datasets have never been read, when the server named them; null when it only
  /// said the state. Never written as zero — an unnamed count is not a count of none.
  int? get neverSyncedCount => neverSyncedModels.isEmpty ? null : neverSyncedModels.length;

  /// A dataset the server named as late always counts: it was read once and is older than its own
  /// cadence allows. Where only the state says so, the two graver ones speak for it.
  bool get isLate => staleModels.isNotEmpty || (state == 'stale' && !isFailing && !isNeverSynced);

  /// What a reader has to be told before they read the figures, in the order it is read.
  ///
  /// Together the figures are as old as the oldest account and as reliable as the worst, and that
  /// alone would let a reader take the fault of one account for a fault of the other. So each
  /// account speaks for itself, and is named where the figures came out of several. The web draws
  /// the same ones (`lib/freshness.js`).
  List<FreshnessWarning> get warnings {
    final behind = accounts.isEmpty ? [this] : accounts;
    final demo = [
      for (final account in behind)
        if (account.demo) account,
    ];
    String? named(Freshness account) => accounts.length > 1 ? account.name ?? '' : null;

    return [
      if (demo.length == behind.length)
        FreshnessWarning(FreshnessTrouble.demo, this)
      else
        for (final account in demo)
          FreshnessWarning(FreshnessTrouble.demo, account, account: named(account)),
      for (final account in behind) ...[
        if (account.isNeverSynced)
          FreshnessWarning(FreshnessTrouble.neverSynced, account, account: named(account)),
        if (account.isFailing)
          FreshnessWarning(FreshnessTrouble.failing, account, account: named(account)),
        if (!account.read && account.dataAsOf != null)
          FreshnessWarning(FreshnessTrouble.switchedOff, account, account: named(account)),
        if (account.read && account.isLate)
          FreshnessWarning(FreshnessTrouble.stale, account, account: named(account)),
      ],
    ];
  }
}

enum FreshnessTrouble { demo, neverSynced, failing, switchedOff, stale }

/// One thing to know about the figures, and the account it is about where there are several.
class FreshnessWarning {
  const FreshnessWarning(this.trouble, this.of, {this.account});

  final FreshnessTrouble trouble;
  final Freshness of;
  final String? account;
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
    this.reportingCurrencyDecimals,
    this.taxBasis,
    this.companies = const [],
  });

  final Freshness freshness;
  final String? preset;
  final String? start;
  final String? end;
  final int? days;
  final String? reportingCurrency;

  /// How many decimals the reporting currency has, as the server states it. Every chart
  /// and figure stated in it used to assume the home currency's three.
  final int? reportingCurrencyDecimals;
  final String? taxBasis;
  final List<int> companies;

  static const AnalyticsMeta empty = AnalyticsMeta(freshness: Freshness.unknown);

  factory AnalyticsMeta.from(Object? node) {
    if (node is! Map) return AnalyticsMeta.empty;
    final map = node.cast<String, dynamic>();
    final range = mapOf(map['range']);
    return AnalyticsMeta(
      freshness: Freshness.from(map['freshness']),
      preset: range['preset'] as String?,
      start: range['start'] as String?,
      end: range['end'] as String?,
      days: range['days'] is int ? range['days'] as int : null,
      reportingCurrency: map['reporting_currency'] as String?,
      reportingCurrencyDecimals: map['reporting_currency_decimals'] as int?,
      taxBasis: map['tax_basis'] as String?,
      companies: ((map['companies'] as List?) ?? const [])
          .map((c) => c is int ? c : int.tryParse('$c') ?? 0)
          .where((c) => c != 0)
          .toList(),
    );
  }
}
