/// Budgets — الموازنات. V3 §37 on the handset.
///
/// A budget is the owner's plan, typed by them. An actual is a measurement. The platform
/// keeps them apart everywhere, and the sentence the server sends with every answer says why:
///
///   "Budget figures are this platform's own management plan. They are never written to Odoo
///    and are never added to an accounting figure."
///
/// Two further things this model refuses to smooth over:
///
///  - **Expected-by-today is straight-line, not a forecast.** It says what share of the period
///    has passed, nothing about trade. It arrives badged `estimated` with its own basis and
///    stays that way.
///  - **A year is only as budgeted as its budgeted periods.** A year with one month set is
///    compared against one month, and `periodsBudgeted` says how many — so an achievement of
///    644% is read as "one month's plan against a year's trading", which is what it is.
library;

import 'json.dart';
import 'metric.dart';

/// The window a budget covers, and how much of it has gone.
class BudgetWindow {
  const BudgetWindow({
    this.type = 'month',
    this.start,
    this.end,
    this.daysTotal = 0,
    this.daysElapsed = 0,
    this.isComplete = false,
    this.isFuture = false,
  });

  final String type;
  final String? start;
  final String? end;
  final int daysTotal;
  final int daysElapsed;
  final bool isComplete;
  final bool isFuture;

  factory BudgetWindow.from(Map<String, dynamic> map) => BudgetWindow(
    type: '${map['type'] ?? 'month'}',
    start: map['start']?.toString(),
    end: map['end']?.toString(),
    daysTotal: (map['days_total'] as num?)?.toInt() ?? 0,
    daysElapsed: (map['days_elapsed'] as num?)?.toInt() ?? 0,
    isComplete: map['is_complete'] == true,
    isFuture: map['is_future'] == true,
  );
}

/// One budgeted period: the plan, the measurement, and the distance between them.
class BudgetPeriod {
  const BudgetPeriod({
    required this.window,
    required this.budget,
    required this.actual,
    required this.variance,
    this.variancePercent,
    this.achievementPercent,
    this.consumptionPercent,
    this.remaining,
    this.expectedToDate,
    this.status = 'unknown',
    this.favourable,
    this.note,
    this.alertAtPercent,
    this.version,
  });

  final BudgetWindow window;

  /// What the owner typed. Never from Odoo, never added to an accounting figure.
  final Metric budget;

  /// What the ledger recorded, with whatever caveat the measurement carries — a gross profit
  /// computed over the lines that have a cost says so in its own basis.
  final Metric actual;

  final Metric variance;
  final Metric? variancePercent;

  /// How much of the plan was earned, for a figure you earn against.
  final Metric? achievementPercent;

  /// How much of it is gone, for one you spend against. A period has one of the two.
  final Metric? consumptionPercent;
  final Metric? remaining;

  /// Straight-line: what share of the period has passed, applied to the plan. Not a forecast
  /// of trade, and the server badges it `estimated` so it can never be read as one.
  final Metric? expectedToDate;

  /// `met`, `on_track`, `at_risk`, `over` or `unknown`.
  final String status;

  /// Whether the distance from plan is the good direction. A measure you SPEND against is
  /// favourable when it is under; one you EARN against is favourable when it is over — so the
  /// sign alone never says which, and the server decides it. Null where the distance is not known.
  final bool? favourable;

  final String? note;
  final int? alertAtPercent;

  /// The approved version that says the amount. Null for one a person set by hand.
  final BudgetVersionOf? version;

  /// The share of the plan reached, whichever way it is measured. Null where it is not known.
  Metric? get share =>
      [achievementPercent, consumptionPercent].nonNulls.where((one) => one.isAvailable).firstOrNull;

  factory BudgetPeriod.from(Map<String, dynamic> map) => BudgetPeriod(
    window: BudgetWindow.from(mapOf(map['period'])),
    budget: Metric.from(map['budget']),
    actual: Metric.from(map['actual']),
    variance: Metric.from(map['variance']),
    variancePercent: map['variance_percent'] == null ? null : Metric.from(map['variance_percent']),
    achievementPercent: map['achievement_percent'] == null
        ? null
        : Metric.from(map['achievement_percent']),
    consumptionPercent: map['consumption_percent'] == null
        ? null
        : Metric.from(map['consumption_percent']),
    remaining: map['remaining'] == null ? null : Metric.from(map['remaining']),
    expectedToDate: map['expected_to_date'] == null ? null : Metric.from(map['expected_to_date']),
    status: '${map['status'] ?? 'unknown'}',
    favourable: map['favourable'] as bool?,
    note: map['note']?.toString(),
    alertAtPercent: (map['alert_at_percent'] as num?)?.toInt(),
    version: map['version'] is Map ? BudgetVersionOf.from(mapOf(map['version'])) : null,
  );
}

/// Which version of a budget holds for a period, and where all of them stand.
class BudgetVersionOf {
  const BudgetVersionOf({required this.number, required this.link, this.approvedAt});

  final int number;
  final String link;

  /// Null for what stood before versions were kept: nobody approved it.
  final String? approvedAt;

  factory BudgetVersionOf.from(Map<String, dynamic> map) => BudgetVersionOf(
    number: (map['number'] as num).toInt(),
    link: '/enterprise/budgets/${map['id']}?entity=${map['legal_entity_id']}',
    approvedAt: map['approved_at']?.toString(),
  );
}

/// The fiscal year behind the periods: what was planned across the periods that HAVE a plan,
/// what has been recorded, and where the year lands if nothing changes.
class BudgetYear {
  const BudgetYear({
    this.fiscalYear = 0,
    this.daysTotal = 0,
    this.daysElapsed = 0,
    this.periodsBudgeted = 0,
    this.budget,
    this.actualToDate,
    this.achievementPercent,
    this.remaining,
    this.forecast,
    this.forecastVariance,
    this.forecastFavourable,
  });

  final int fiscalYear;
  final int daysTotal;
  final int daysElapsed;

  /// How many periods of the year carry a plan at all. The plan below is the sum of THOSE,
  /// which is why a year with one month set compares one month.
  final int periodsBudgeted;

  final Metric? budget;
  final Metric? actualToDate;
  final Metric? achievementPercent;
  final Metric? remaining;

  /// The year to date scaled to the whole year. A run rate, badged `estimated`, and the
  /// server's own basis says it is "not a forecast of future trading".
  final Metric? forecast;
  final Metric? forecastVariance;

  /// Whether that distance is the good direction, as [BudgetPeriod.favourable] is of a period.
  final bool? forecastFavourable;

  factory BudgetYear.from(Map<String, dynamic> map) => BudgetYear(
    fiscalYear: (map['fiscal_year'] as num?)?.toInt() ?? 0,
    daysTotal: (map['days_total'] as num?)?.toInt() ?? 0,
    daysElapsed: (map['days_elapsed'] as num?)?.toInt() ?? 0,
    periodsBudgeted: (map['periods_budgeted'] as num?)?.toInt() ?? 0,
    budget: map['budget'] == null ? null : Metric.from(map['budget']),
    actualToDate: map['actual_to_date'] == null ? null : Metric.from(map['actual_to_date']),
    achievementPercent: map['achievement_percent'] == null
        ? null
        : Metric.from(map['achievement_percent']),
    remaining: map['remaining'] == null ? null : Metric.from(map['remaining']),
    forecast: map['forecast'] == null ? null : Metric.from(map['forecast']),
    forecastVariance: map['forecast_variance'] == null
        ? null
        : Metric.from(map['forecast_variance']),
    forecastFavourable: map['forecast_favourable'] as bool?,
  );
}

/// What a budget is about: whose it is, which figure it plans, and in which direction.
class BudgetSubject {
  const BudgetSubject({
    this.companyId,
    this.company,
    this.measure = '',
    this.measureLabel,
    this.measureLabelAr,
    this.scope = 'company',
    this.memberKey,
    this.memberLabel,
    this.memberLabelAr,
    this.periodType = 'month',
    this.fiscalYear = 0,
    this.direction = 'earn',
    this.currency,
  });

  final int? companyId;
  final String? company;
  final String measure;
  final String? measureLabel;
  final String? measureLabelAr;

  /// `company`, `brand`, `product_category`, `business_activity` or `expense_category`.
  final String scope;

  /// Which brand, category, activity or kind of expense, where the scope is not the whole company.
  final String? memberKey;
  final String? memberLabel;
  final String? memberLabelAr;

  final String periodType;
  final int fiscalYear;

  /// `earn` or `spend` — which way is the good way.
  final String direction;
  final String? currency;

  String measureText(bool arabic) =>
      (arabic ? (measureLabelAr ?? measureLabel) : measureLabel) ?? measure;

  /// What the plan is drawn around: the company, and what inside it where it is not all of it. Two
  /// companies can each have one for the same thing.
  String subjectText(bool arabic) => [
    company,
    if (scope != 'company') arabic ? (memberLabelAr ?? memberLabel) : memberLabel,
  ].nonNulls.join(arabic ? '، ' : ', ');

  /// It is set and changed on the page of legal costs.
  bool get isLegalCosts => scope == 'expense_category' && memberKey == 'legal_and_compliance';

  factory BudgetSubject.from(Map<String, dynamic> map) => BudgetSubject(
    companyId: (map['company_id'] as num?)?.toInt(),
    company: map['company']?.toString(),
    measure: '${map['measure'] ?? ''}',
    measureLabel: map['measure_label']?.toString(),
    measureLabelAr: map['measure_label_ar']?.toString(),
    scope: '${map['scope'] ?? 'company'}',
    memberKey: map['member_key']?.toString(),
    memberLabel: map['member_label']?.toString(),
    memberLabelAr: map['member_label_ar']?.toString(),
    periodType: '${map['period_type'] ?? 'month'}',
    fiscalYear: (map['fiscal_year'] as num?)?.toInt() ?? 0,
    direction: '${map['direction'] ?? 'earn'}',
    currency: map['currency']?.toString(),
  );
}

/// One budget: its subject, its periods, and the year they sit in.
class BudgetRow {
  const BudgetRow({required this.subject, this.periods = const [], this.year});

  final BudgetSubject subject;
  final List<BudgetPeriod> periods;
  final BudgetYear? year;

  factory BudgetRow.from(Map<String, dynamic> map) => BudgetRow(
    subject: BudgetSubject.from(mapOf(map['subject'])),
    periods: listOf(map['periods']).map((raw) => BudgetPeriod.from(mapOf(raw))).toList(),
    year: map['year'] == null ? null : BudgetYear.from(mapOf(map['year'])),
  );
}

/// A caveat the server attaches to the whole answer.
class BudgetWarning {
  const BudgetWarning({required this.code, this.message, this.messageAr});

  final String code;
  final String? message;
  final String? messageAr;

  String? text(bool arabic) => arabic ? (messageAr ?? message) : message;

  factory BudgetWarning.from(Map<String, dynamic> map) => BudgetWarning(
    code: '${map['code'] ?? ''}',
    message: map['message']?.toString(),
    messageAr: map['message_ar']?.toString(),
  );
}

/// Every budget this reader may see, with the caveats that travel with them.
class BudgetBook {
  const BudgetBook({this.rows = const [], this.warnings = const [], this.currency, this.syncedAt});

  final List<BudgetRow> rows;
  final List<BudgetWarning> warnings;
  final String? currency;
  final String? syncedAt;

  factory BudgetBook.from(Map<String, dynamic> body) {
    final meta = mapOf(body['meta']);

    return BudgetBook(
      rows: listOf(body['data']).map((raw) => BudgetRow.from(mapOf(raw))).toList(),
      warnings: listOf(meta['warnings']).map((raw) => BudgetWarning.from(mapOf(raw))).toList(),
      currency: meta['currency']?.toString(),
      syncedAt: meta['synced_at']?.toString(),
    );
  }
}
