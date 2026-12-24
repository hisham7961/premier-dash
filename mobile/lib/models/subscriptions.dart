/// Recurring revenue, and the history behind it — V3 §17.
///
/// Every figure on this screen is a comparison of two measurements of the same contract, and
/// Odoo supplies one. The platform therefore records its own observations, which creates the
/// failure mode these models exist to make impossible to hide: a figure that looks like
/// history and is actually an assumption about a period nobody observed.
///
/// So coverage travels first, on every answer, as a field the screen cannot skip. A bridge
/// that could not be measured arrives with `available: false` and the reason in both
/// languages — never as six zeroes. A point in a growth series that could not be valued
/// arrives with a null amount rather than a short total.
///
/// Figures stay strings, as everywhere else in this app: parsing an amount to a double on the
/// phone would hand back the rounding the backend took care to avoid.
library;

import 'json.dart';

/// What this platform has observed, and whether it covers the period on screen.
class SubscriptionCoverage {
  const SubscriptionCoverage({
    required this.state,
    this.from,
    this.to,
    this.observedFrom,
    this.daysObserved = 0,
    this.gapDays = 0,
    this.reason,
    this.detail,
    this.detailAr,
  });

  /// `covered`, `partial`, `not_covered` or `not_observing`.
  final String state;
  final String? from;
  final String? to;

  /// The first day a measurement exists. Null before observation has begun at all.
  final String? observedFrom;
  final int daysObserved;
  final int gapDays;
  final String? reason;
  final String? detail;
  final String? detailAr;

  bool get covered => state == 'covered';

  String? detailText(bool arabic) => arabic ? (detailAr ?? detail) : detail;

  factory SubscriptionCoverage.from(Map<String, dynamic> map) => SubscriptionCoverage(
    state: '${map['state'] ?? 'not_observing'}',
    from: map['from']?.toString(),
    to: map['to']?.toString(),
    observedFrom: map['observed_from']?.toString(),
    daysObserved: (map['days_observed'] as num?)?.toInt() ?? 0,
    gapDays: (map['gap_days'] as num?)?.toInt() ?? 0,
    reason: map['reason']?.toString(),
    detail: map['detail']?.toString(),
    detailAr: map['detail_ar']?.toString(),
  );
}

/// A currency whose contracts could not be converted, with how many of them there were.
class UnconvertibleCurrency {
  const UnconvertibleCurrency({required this.currency, required this.subscriptions, this.amount});

  final String currency;
  final int subscriptions;

  /// What they come to a month in their own currency, where the answer says it.
  final String? amount;

  /// As many decimals as the server wrote, which are those of the currency.
  int get places => amount?.contains('.') ?? false ? amount!.split('.').last.length : 0;

  factory UnconvertibleCurrency.from(Map<String, dynamic> map) => UnconvertibleCurrency(
    currency: '${map['currency'] ?? 'unknown'}',
    // `count` is read as well as `subscriptions` because the renewals endpoint spelled it
    // that way until the two were brought into line; an older server still answers either.
    subscriptions: ((map['subscriptions'] ?? map['count']) as num?)?.toInt() ?? 0,
    amount: map['amount']?.toString(),
  );
}

/// The recurring-revenue bridge: `closing = opening + new + expansion − contraction − churned`.
///
/// The identity is the point, so the parts are kept as one object rather than six figures: a
/// screen that showed five of them would be showing an equation with a term missing.
class SubscriptionMovement {
  const SubscriptionMovement({
    required this.available,
    required this.coverage,
    required this.currency,
    this.reason,
    this.measuredFrom,
    this.measuredTo,
    this.opening,
    this.closing,
    this.newRevenue,
    this.expansion,
    this.contraction,
    this.churned,
    this.reconciles = false,
    this.counts = const {},
    this.rates = const {},
    this.ratesWithheld = false,
    this.ratesReason,
    this.ratesReasonAr,
    this.unconvertible = const [],
    this.basis,
    this.basisAr,
  });

  final bool available;
  final SubscriptionCoverage coverage;
  final String currency;
  final String? reason;
  final String? measuredFrom;
  final String? measuredTo;

  final String? opening;
  final String? closing;

  /// `new` is a reserved word in Dart, so the field carries the longer name the API's `new`
  /// key means rather than an abbreviation nobody would guess.
  final String? newRevenue;
  final String? expansion;
  final String? contraction;
  final String? churned;

  /// Whether the server's own recomputation of the identity agreed with the published parts.
  final bool reconciles;
  final Map<String, int> counts;

  /// Gross and net revenue retention, revenue churn and customer churn. A rate is null where
  /// its denominator was nought: a period that opened with no subscriptions has no retention,
  /// and a hundred per cent of nothing is not an answer.
  final Map<String, String?> rates;

  /// Whether the server withheld all four rates because too many renewals could not be matched
  /// to a successor — the owner's decision of 2026-12-19. A withheld rate is not a rate of
  /// nought and not a rate nobody asked for, so the reason travels beside it.
  final bool ratesWithheld;
  final String? ratesReason;
  final String? ratesReasonAr;

  String? ratesReasonText(bool arabic) => arabic ? (ratesReasonAr ?? ratesReason) : ratesReason;
  final List<UnconvertibleCurrency> unconvertible;
  final String? basis;
  final String? basisAr;

  String? basisText(bool arabic) => arabic ? (basisAr ?? basis) : basis;

  /// The bridge in reading order, each with the sign it moves the running figure by.
  List<({String key, String? amount, int sign, int? count})> get steps => [
    (key: 'opening', amount: opening, sign: 0, count: counts['opening']),
    (key: 'new', amount: newRevenue, sign: 1, count: counts['new']),
    (key: 'expansion', amount: expansion, sign: 1, count: counts['expanded']),
    (key: 'contraction', amount: contraction, sign: -1, count: counts['contracted']),
    (key: 'churned', amount: churned, sign: -1, count: counts['churned']),
    (key: 'closing', amount: closing, sign: 0, count: counts['closing']),
  ];

  factory SubscriptionMovement.from(Map<String, dynamic> map) => SubscriptionMovement(
    available: map['available'] == true,
    coverage: SubscriptionCoverage.from(mapOf(map['coverage'])),
    currency: '${map['currency'] ?? ''}',
    reason: map['reason']?.toString(),
    measuredFrom: map['measured_from']?.toString(),
    measuredTo: map['measured_to']?.toString(),
    opening: map['opening']?.toString(),
    closing: map['closing']?.toString(),
    newRevenue: map['new']?.toString(),
    expansion: map['expansion']?.toString(),
    contraction: map['contraction']?.toString(),
    churned: map['churned']?.toString(),
    reconciles: map['reconciles'] == true,
    counts: {
      for (final entry in mapOf(map['counts']).entries)
        entry.key: (entry.value as num?)?.toInt() ?? 0,
    },
    rates: {for (final entry in mapOf(map['rates']).entries) entry.key: entry.value?.toString()},
    ratesWithheld: map['rates_withheld'] == true,
    ratesReason: map['rates_reason']?.toString(),
    ratesReasonAr: map['rates_reason_ar']?.toString(),
    unconvertible: listOf(map['unconvertible'])
        .map((raw) => UnconvertibleCurrency.from(mapOf(raw)))
        .toList(),
    basis: map['basis']?.toString(),
    basisAr: map['basis_ar']?.toString(),
  );
}

/// One date this platform looked, and what the book was worth then.
class SubscriptionObservation {
  const SubscriptionObservation({
    required this.on,
    this.amount,
    this.subscriptions = 0,
    this.customers = 0,
  });

  final String on;

  /// Null where a contract in the book could not be converted that day. A total short by one
  /// contract is worse than no total, so the point reports none.
  final String? amount;
  final int subscriptions;
  final int customers;

  factory SubscriptionObservation.from(Map<String, dynamic> map) => SubscriptionObservation(
    on: '${map['on']}',
    amount: map['amount']?.toString(),
    subscriptions: (map['subscriptions'] as num?)?.toInt() ?? 0,
    customers: (map['customers'] as num?)?.toInt() ?? 0,
  );
}

/// The growth line: what the book has been worth, at every date somebody looked.
class SubscriptionSeries {
  const SubscriptionSeries({
    required this.available,
    required this.coverage,
    required this.currency,
    this.currencyDecimals,
    this.grain = 'month',
    this.reason,
    this.points = const [],
    this.unconvertible = const [],
    this.basis,
    this.basisAr,
  });

  final bool available;
  final SubscriptionCoverage coverage;
  final String currency;

  /// How many decimals that currency has, as the server states it.
  final int? currencyDecimals;
  final String grain;
  final String? reason;

  /// Observed dates only. The space between two of them holds no measurement and a chart
  /// must leave it empty rather than drawing a line through it.
  final List<SubscriptionObservation> points;
  final List<UnconvertibleCurrency> unconvertible;
  final String? basis;
  final String? basisAr;

  String? basisText(bool arabic) => arabic ? (basisAr ?? basis) : basis;

  factory SubscriptionSeries.from(Map<String, dynamic> map) => SubscriptionSeries(
    available: map['available'] == true,
    coverage: SubscriptionCoverage.from(mapOf(map['coverage'])),
    currency: '${map['currency'] ?? ''}',
    currencyDecimals: map['currency_decimals'] as int?,
    grain: '${map['grain'] ?? 'month'}',
    reason: map['reason']?.toString(),
    points: listOf(map['points']).map((raw) => SubscriptionObservation.from(mapOf(raw))).toList(),
    unconvertible: listOf(map['unconvertible'])
        .map((raw) => UnconvertibleCurrency.from(mapOf(raw)))
        .toList(),
    basis: map['basis']?.toString(),
    basisAr: map['basis_ar']?.toString(),
  );
}

/// A subscription billing inside the forward window.
class UpcomingRenewal {
  const UpcomingRenewal({
    required this.customer,
    required this.dueOn,
    this.plan,
    this.monthly,
    this.daysUntil,
  });

  final String customer;
  final String dueOn;
  final String? plan;

  /// The amount Odoo carries on the contract, in the contract's own currency; the window
  /// states which. Null where Odoo recorded none, which is not the same as nought.
  final String? monthly;

  /// Negative where the billing date has already passed. Odoo's own date is mirrored
  /// verbatim, so a date in the past is a fact about the contract, not a bug here.
  final int? daysUntil;

  bool get overdue => (daysUntil ?? 0) < 0;

  factory UpcomingRenewal.from(Map<String, dynamic> map) => UpcomingRenewal(
    customer: '${map['customer_name'] ?? ''}',
    dueOn: '${map['due_on'] ?? ''}',
    plan: map['plan_name']?.toString(),
    monthly: map['recurring_monthly']?.toString(),
    daysUntil: (map['days_until'] as num?)?.toInt(),
  );
}

/// Renewals inside a forward window, with what the window adds up to.
class RenewalWindow {
  const RenewalWindow({
    this.from,
    this.to,
    this.days = 30,
    this.currency,
    this.total,
    this.count = 0,
    this.customers = 0,
    this.overdue = 0,
    this.overdueTotal,
    this.overdueCustomers = 0,
    this.renewals = const [],
    this.overdueRenewals = const [],
    this.unconvertible = const [],
    this.note,
    this.noteAr,
  });

  final String? from;
  final String? to;
  final int days;
  final String? currency;
  final String? total;
  final int count;
  final int customers;

  /// How many contracts carry a billing date Odoo has left in the past.
  ///
  /// Counted and totalled apart from the window, not inside it. A date that has already passed is
  /// not something that bills in the next thirty days, and counting the two together made an
  /// account with a few stale dates read as a much larger month of renewals than it had.
  final int overdue;
  final String? overdueTotal;
  final int overdueCustomers;

  /// What bills on or after [from], soonest first.
  final List<UpcomingRenewal> renewals;

  /// The backlog, as its own list, so no row leaves the screen.
  final List<UpcomingRenewal> overdueRenewals;
  final List<UnconvertibleCurrency> unconvertible;

  /// What a billing date is, in Odoo's terms. It travels with the window because a renewal
  /// list read as a list of payments would be read wrongly.
  final String? note;
  final String? noteAr;

  String? noteText(bool arabic) => arabic ? (noteAr ?? note) : note;

  factory RenewalWindow.from(Map<String, dynamic> map, {Map<String, dynamic>? meta}) =>
      RenewalWindow(
        from: map['from']?.toString(),
        to: map['to']?.toString(),
        days: (map['days'] as num?)?.toInt() ?? 30,
        currency: map['currency']?.toString(),
        total: map['total']?.toString(),
        count: (map['count'] as num?)?.toInt() ?? 0,
        customers: (map['customers'] as num?)?.toInt() ?? 0,
        overdue: (map['overdue_count'] as num?)?.toInt() ?? (map['overdue'] as num?)?.toInt() ?? 0,
        overdueTotal: map['overdue_total']?.toString(),
        overdueCustomers: (map['overdue_customers'] as num?)?.toInt() ?? 0,
        renewals: listOf(map['renewals']).map((raw) => UpcomingRenewal.from(mapOf(raw))).toList(),
        overdueRenewals: listOf(map['overdue_renewals'])
            .map((raw) => UpcomingRenewal.from(mapOf(raw)))
            .toList(),
        unconvertible: listOf(map['unconvertible'])
            .map((raw) => UnconvertibleCurrency.from(mapOf(raw)))
            .toList(),
        note: meta?['note']?.toString(),
        noteAr: meta?['note_ar']?.toString(),
      );
}

/// One month end in a cohort's life, and what the cohort was then.
class CohortPeriod {
  const CohortPeriod({
    required this.month,
    required this.offset,
    this.observed = false,
    this.stillBilling,
    this.retentionPercent,
  });

  final String month;

  /// Months since the cohort began; nought is the month itself.
  final int offset;

  /// Whether this platform had begun observing by this month end. False means nobody looked,
  /// which is why `retentionPercent` is null rather than nought — a retention of nought would
  /// say the whole cohort left in a month when nothing was being measured.
  final bool observed;
  final int? stillBilling;
  final String? retentionPercent;

  factory CohortPeriod.from(Map<String, dynamic> map) => CohortPeriod(
    month: '${map['month'] ?? ''}',
    offset: (map['offset'] as num?)?.toInt() ?? 0,
    observed: map['observed'] == true,
    stillBilling: (map['still_billing'] as num?)?.toInt(),
    retentionPercent: map['retention_percent']?.toString(),
  );
}

/// One cohort, followed month by month from the month it began.
class SubscriptionCohort {
  const SubscriptionCohort({
    required this.cohort,
    this.subscriptions = 0,
    this.customers = 0,
    this.periods = const [],
  });

  /// The month the cohort began, as `YYYY-MM`.
  final String cohort;

  /// How many contracts it began with — the denominator every percentage below rests on.
  final int subscriptions;
  final int customers;

  /// One entry per month end that has already passed. A cohort begun two months ago has
  /// three, not twelve: the engine stops at today rather than padding the row with nothing.
  final List<CohortPeriod> periods;

  /// What the cohort was at the month `offset` months after it began, or null where that
  /// month end has not arrived or was not observed.
  CohortPeriod? at(int offset) {
    for (final period in periods) {
      if (period.offset == offset) return period;
    }
    return null;
  }

  factory SubscriptionCohort.from(Map<String, dynamic> map) => SubscriptionCohort(
    cohort: '${map['cohort'] ?? ''}',
    subscriptions: (map['subscriptions'] as num?)?.toInt() ?? 0,
    customers: (map['customers'] as num?)?.toInt() ?? 0,
    periods: listOf(map['periods']).map((raw) => CohortPeriod.from(mapOf(raw))).toList(),
  );
}

/// Cohort retention and subscription lifetime, as the cohorts endpoint answers them.
///
/// The two lifetimes are kept apart, as the server keeps them apart, and for the reason the
/// server gives: averaging a finished contract's life together with a running one's understates
/// the answer by however many contracts are still open. They are also in DAYS, which is what
/// Odoo's own start and end dates measure.
class SubscriptionCohorts {
  const SubscriptionCohorts({
    this.horizon = 0,
    this.cohorts = const [],
    this.retentionBasis,
    this.retentionBasisAr,
    this.completedSubscriptions = 0,
    this.completedMeanDays,
    this.completedMedianDays,
    this.runningSubscriptions = 0,
    this.runningMeanDays,
    this.lifetimeReason,
    this.lifetimeBasis,
    this.lifetimeBasisAr,
  });

  final int horizon;
  final List<SubscriptionCohort> cohorts;
  final String? retentionBasis;
  final String? retentionBasisAr;

  /// How many contracts the completed figures rest on. Printed beside them because the figure
  /// is biased by construction: a business whose contracts mostly still run has few completed
  /// ones, and the few it has are its shortest.
  final int completedSubscriptions;
  final String? completedMeanDays;
  final String? completedMedianDays;

  final int runningSubscriptions;

  /// Elapsed so far, not a lifetime and not a forecast of one: a contract running for 400 days
  /// has run for 400 days and may run for a decade.
  final String? runningMeanDays;

  final String? lifetimeReason;
  final String? lifetimeBasis;
  final String? lifetimeBasisAr;

  bool get hasCohorts => cohorts.isNotEmpty;

  bool get hasLifetime =>
      lifetimeReason == null && (completedMeanDays != null || runningMeanDays != null);

  /// Every month column the table needs: as far as the longest cohort has actually been
  /// followed, never further. A column no cohort reached is a column of dashes.
  List<int> get months {
    var furthest = 0;
    for (final cohort in cohorts) {
      for (final period in cohort.periods) {
        if (period.offset > furthest) furthest = period.offset;
      }
    }
    final ceiling = furthest > horizon ? horizon : furthest;
    return [for (var month = 0; month <= ceiling; month++) month];
  }

  String? retentionText(bool arabic) =>
      arabic ? (retentionBasisAr ?? retentionBasis) : retentionBasis;

  String? lifetimeText(bool arabic) => arabic ? (lifetimeBasisAr ?? lifetimeBasis) : lifetimeBasis;

  factory SubscriptionCohorts.from(Map<String, dynamic> map) {
    final retention = mapOf(map['retention']);
    final lifetime = mapOf(map['lifetime']);
    final completed = mapOf(lifetime['completed']);
    final running = mapOf(lifetime['running']);

    return SubscriptionCohorts(
      horizon: (retention['horizon'] as num?)?.toInt() ?? 0,
      cohorts: listOf(retention['cohorts'])
          .map((raw) => SubscriptionCohort.from(mapOf(raw)))
          .toList(),
      retentionBasis: retention['basis']?.toString(),
      retentionBasisAr: retention['basis_ar']?.toString(),
      completedSubscriptions: (completed['subscriptions'] as num?)?.toInt() ?? 0,
      completedMeanDays: completed['mean_days']?.toString(),
      completedMedianDays: completed['median_days']?.toString(),
      runningSubscriptions: (running['subscriptions'] as num?)?.toInt() ?? 0,
      runningMeanDays: running['mean_days_so_far']?.toString(),
      lifetimeReason: lifetime['reason']?.toString(),
      lifetimeBasis: lifetime['basis']?.toString(),
      lifetimeBasisAr: lifetime['basis_ar']?.toString(),
    );
  }
}

/// What one connection has observed, from the coverage endpoint.
///
/// `observing` is the question that matters: a connection whose Odoo has no subscription
/// module will never observe anything, and saying so is different from saying it has observed
/// nothing yet.
class ConnectionObservation {
  const ConnectionObservation({
    required this.connectionId,
    required this.connection,
    this.observing = false,
    this.shape,
    this.historyFrom,
    this.from,
    this.to,
    this.daysObserved = 0,
    this.spanDays = 0,
    this.gapDays = 0,
    this.subscriptionsLastSeen = 0,
  });

  final int connectionId;
  final String connection;
  final bool observing;

  /// How this Odoo records subscriptions, where discovery could tell.
  final String? shape;

  /// The first day this platform recorded anything for the connection.
  final String? historyFrom;
  final String? from;
  final String? to;
  final int daysObserved;
  final int spanDays;
  final int gapDays;
  final int subscriptionsLastSeen;

  /// True once a span exists with days missing inside it — history with holes, which is a
  /// different warning from history that is merely short.
  bool get hasGaps => gapDays > 0;

  factory ConnectionObservation.from(Map<String, dynamic> map) {
    final observation = mapOf(map['observation']);

    return ConnectionObservation(
      connectionId: (map['connection_id'] as num?)?.toInt() ?? 0,
      connection: '${map['connection'] ?? ''}',
      observing: map['observing'] == true,
      shape: map['shape']?.toString(),
      historyFrom: map['history_from']?.toString(),
      from: observation['from']?.toString(),
      to: observation['to']?.toString(),
      daysObserved: (observation['days_observed'] as num?)?.toInt() ?? 0,
      spanDays: (observation['span_days'] as num?)?.toInt() ?? 0,
      gapDays: (observation['gap_days'] as num?)?.toInt() ?? 0,
      subscriptionsLastSeen: (observation['subscriptions_last_seen'] as num?)?.toInt() ?? 0,
    );
  }
}

/// The coverage endpoint: what every connection has observed, and whether it covers the
/// period on screen.
class SubscriptionHistory {
  const SubscriptionHistory({
    required this.forRange,
    this.connections = const [],
    this.today,
    this.note,
    this.noteAr,
  });

  final SubscriptionCoverage forRange;
  final List<ConnectionObservation> connections;
  final String? today;

  /// That the history is Premier's own, not Odoo's. It travels with every answer because a
  /// reader who assumed Odoo supplied it would trust it further than it deserves.
  final String? note;
  final String? noteAr;

  bool get observing => connections.any((c) => c.observing);

  String? noteText(bool arabic) => arabic ? (noteAr ?? note) : note;

  factory SubscriptionHistory.from(Map<String, dynamic> map, {Map<String, dynamic>? meta}) =>
      SubscriptionHistory(
        forRange: SubscriptionCoverage.from(mapOf(map['for_range'])),
        connections: listOf(map['connections'])
            .map((raw) => ConnectionObservation.from(mapOf(raw)))
            .toList(),
        today: map['today']?.toString(),
        note: meta?['note']?.toString(),
        noteAr: meta?['note_ar']?.toString(),
      );
}
