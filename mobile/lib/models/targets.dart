/// Sales targets: the owner's own goals, held only in this platform.
///
/// Odoo has no equivalent, so nothing here was ever read from it and nothing here is ever
/// written back. A target names the figure it is measured against, so "2.5 million" is
/// always "2.5 million of what" — the metric travels with the amount rather than being
/// inferred from whichever number happens to be nearest on the screen.
library;

import 'json.dart';

/// One target.
///
/// The metric and the period are what a target *is*: the API refuses to change either,
/// because rewriting them would silently restate a goal someone has been watching all
/// month. The edit form on both clients offers the amount, the currency and the note, and
/// that is not an oversight.
class Target {
  const Target({
    required this.id,
    required this.metric,
    required this.periodType,
    required this.periodStart,
    required this.periodEnd,
    required this.amount,
    required this.currency,
    this.currencyDecimals,
    required this.scope,
    this.companyId,
    this.company,
    this.brand,
    this.salespersonName,
    this.note,
  });

  final int id;
  final String metric;
  final String periodType;
  final DateTime periodStart;
  final DateTime periodEnd;

  /// Kept as the string the API sent. No target amount becomes a double anywhere.
  final String amount;
  final String currency;

  /// How many decimals that currency has, as the server states it.
  final int? currencyDecimals;

  /// `company`, `brand` or `salesperson` — the server decides which, from what is set.
  final String scope;

  final int? companyId;
  final String? company;
  final String? brand;
  final String? salespersonName;
  final String? note;

  /// The narrower half of the scope, where there is one: a brand or a salesperson. A
  /// company-wide target has none, and the row then names only the company.
  String? get within => brand ?? salespersonName;

  factory Target.from(Map<String, dynamic> map) => Target(
    id: map['id'] as int,
    metric: '${map['metric'] ?? ''}',
    periodType: '${map['period_type'] ?? ''}',
    periodStart: DateTime.tryParse('${map['period_start'] ?? ''}') ?? DateTime.utc(1970),
    periodEnd: DateTime.tryParse('${map['period_end'] ?? ''}') ?? DateTime.utc(1970),
    amount: '${map['target_amount'] ?? '0'}',
    currency: '${map['currency_code'] ?? ''}',
    currencyDecimals: map['currency_decimals'] as int?,
    scope: '${map['scope'] ?? 'company'}',
    companyId: map['company_id'] as int?,
    company: map['company'] as String?,
    brand: map['brand'] as String?,
    salespersonName: map['salesperson_name'] as String?,
    note: map['note'] as String?,
  );
}

/// The whole answer: the targets, and the vocabulary the server will accept back.
///
/// [metrics], [periodTypes] and [currencies] are read from the answer rather than
/// hard-coded, so a metric added on the server appears in the form on the next launch
/// instead of on the next release. [note] is the server's own sentence about where targets live; it is shown as
/// written, in the reader's language, rather than paraphrased on the phone.
class TargetsAnswer {
  const TargetsAnswer({
    required this.targets,
    required this.metrics,
    required this.periodTypes,
    required this.currencies,
    this.note,
    this.noteAr,
  });

  final List<Target> targets;
  final List<String> metrics;
  final List<String> periodTypes;

  /// The codes the server will accept, read from the same table its validation rule reads.
  /// Empty when the server is older than this field; the form then falls back to the codes
  /// the companies in scope are kept in.
  final List<String> currencies;

  final String? note;
  final String? noteAr;

  String? noteIn(String locale) => locale == 'ar' ? (noteAr ?? note) : note;

  static TargetsAnswer from(Map<String, dynamic> body) {
    final meta = mapOf(body['meta']);

    return TargetsAnswer(
      targets: ((body['data'] as List?) ?? const [])
          .whereType<Map>()
          .map((row) => Target.from(row.cast<String, dynamic>()))
          .toList(),
      metrics: ((meta['metrics'] as List?) ?? const []).map((m) => '$m').toList(),
      periodTypes: ((meta['period_types'] as List?) ?? const []).map((p) => '$p').toList(),
      currencies: ((meta['currencies'] as List?) ?? const []).map((c) => '$c').toList(),
      note: meta['note'] as String?,
      noteAr: meta['note_ar'] as String?,
    );
  }
}
