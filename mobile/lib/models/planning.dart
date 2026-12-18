/// What the books already commit to, and what to do about it — V3 §32–§36.
///
/// Three questions share this file because they share one discipline: each answers with what
/// is on a document, and labels anything else as the assumption it is.
///
///  - **Cash flow** is a timeline of money already committed, not a forecast of trade. The
///    engine keeps the owner's own assumptions on a second chain so that a plan built partly
///    on guesses can never be mistaken for the ledger.
///  - **Reorder** is a recommendation, with the cover and the demand it was read from, so an
///    owner can disagree with it on the evidence rather than on faith.
///  - **Concentration** is a Pareto reading of where the business actually sits.
///
/// `stratum` runs through all of it: `actual`, `confirmed`, `expected`, `assumed`. It is the
/// one field that says how real a figure is, and the screens print it rather than averaging
/// across it.
library;

import 'json.dart';
import 'metric.dart';

/// One period of the cash timeline.
class CashBucket {
  const CashBucket({
    required this.bucket,
    required this.opening,
    required this.inflow,
    required this.outflow,
    required this.closing,
    this.assumedOutflow,
    this.plannedInflow,
    this.plannedOutflow,
    this.openingWithAssumptions,
    this.closingWithAssumptions,
    this.stratum,
  });

  final String bucket;
  final Metric opening;
  final Metric inflow;
  final Metric outflow;
  final Metric closing;

  /// Costs inferred from how often they have repeated in the ledger. An estimate, badged as
  /// one by the server, and never added into `outflow`.
  final Metric? assumedOutflow;
  final Metric? plannedInflow;
  final Metric? plannedOutflow;

  /// The same bucket on the chain that includes the owner's assumptions. A second chain, not
  /// a correction of the first: an owner must be able to see the ledger's own answer beside
  /// the one their guesses produce.
  final Metric? openingWithAssumptions;
  final Metric? closingWithAssumptions;

  /// How real this bucket is: `actual`, `confirmed`, `expected` or `assumed`.
  final String? stratum;

  factory CashBucket.from(Map<String, dynamic> map) => CashBucket(
    bucket: '${map['bucket'] ?? ''}',
    opening: Metric.from(map['opening']),
    inflow: Metric.from(map['inflow']),
    outflow: Metric.from(map['outflow']),
    closing: Metric.from(map['closing']),
    assumedOutflow: map['assumed_outflow'] == null ? null : Metric.from(map['assumed_outflow']),
    plannedInflow: map['planned_inflow'] == null ? null : Metric.from(map['planned_inflow']),
    plannedOutflow: map['planned_outflow'] == null ? null : Metric.from(map['planned_outflow']),
    openingWithAssumptions: map['opening_with_assumptions'] == null
        ? null
        : Metric.from(map['opening_with_assumptions']),
    closingWithAssumptions: map['closing_with_assumptions'] == null
        ? null
        : Metric.from(map['closing_with_assumptions']),
    stratum: map['stratum']?.toString(),
  );
}

/// A bucket that closes below nothing, and the date it does.
class Shortfall {
  const Shortfall({required this.bucket, this.closing, this.currency});

  final String bucket;
  final String? closing;
  final String? currency;

  factory Shortfall.from(Map<String, dynamic> map) => Shortfall(
    bucket: '${map['bucket'] ?? ''}',
    closing: map['closing']?.toString(),
    currency: map['currency']?.toString(),
  );
}

/// Something true about the whole statement that a reader must know before acting on it.
class PlanWarning {
  const PlanWarning({required this.code, this.en, this.ar});

  final String code;
  final String? en;
  final String? ar;

  String? text(bool arabic) => arabic ? (ar ?? en) : en;

  factory PlanWarning.from(Map<String, dynamic> map) => PlanWarning(
    code: '${map['code'] ?? ''}',
    en: map['en']?.toString(),
    ar: map['ar']?.toString(),
  );
}

/// The cash statement: what the books already commit to, period by period.
class CashStatement {
  const CashStatement({
    required this.openingCash,
    required this.closingCash,
    required this.minimumCash,
    this.asOf,
    this.to,
    this.days = 0,
    this.grain,
    this.basis,
    this.basisLabel,
    this.basisDefinition,
    this.scenario,
    this.scenarioLabel,
    this.scenarioDefinition,
    this.minimumOn,
    this.firstShortfall,
    this.shortfalls = const [],
    this.hasAssumptions = false,
    this.closingWithAssumptions,
    this.minimumWithAssumptions,
    this.minimumWithAssumptionsOn,
    this.firstShortfallWithAssumptions,
    this.shortfallOnlyWithAssumptions = false,
    this.buckets = const [],
    this.warnings = const [],
    this.currency,
    this.synced,
    this.horizonPresets = const [],
    this.grains = const [],
    this.bases = const [],
    this.scenarios = const [],
    this.notActualCash,
    this.notActualCashAr,
    this.assumptionsApart,
    this.assumptionsApartAr,
  });

  final Metric openingCash;
  final Metric closingCash;

  /// The lowest the balance gets, which is the figure an owner actually acts on: a plan that
  /// ends well having passed through nothing in week three is not a plan that works.
  final Metric minimumCash;

  final String? asOf;
  final String? to;
  final int days;
  final String? grain;

  /// `confirmed` or `expected`, with the sentence saying what each counts.
  final String? basis;
  final Map<String, dynamic>? basisLabel;
  final Map<String, dynamic>? basisDefinition;

  final String? scenario;
  final Map<String, dynamic>? scenarioLabel;
  final Map<String, dynamic>? scenarioDefinition;

  final String? minimumOn;
  final String? firstShortfall;
  final List<Shortfall> shortfalls;

  final bool hasAssumptions;
  final Metric? closingWithAssumptions;
  final Metric? minimumWithAssumptions;
  final String? minimumWithAssumptionsOn;
  final String? firstShortfallWithAssumptions;

  /// True where the ledger alone never goes short and only the owner's own assumptions take
  /// it under. The distinction decides whether this is a fact or a worry.
  final bool shortfallOnlyWithAssumptions;

  final List<CashBucket> buckets;
  final List<PlanWarning> warnings;

  final String? currency;
  final String? synced;
  final List<int> horizonPresets;
  final List<String> grains;
  final List<String> bases;
  final List<String> scenarios;

  /// That a closing balance here is not the bank's. Printed, not footnoted.
  final String? notActualCash;
  final String? notActualCashAr;
  final String? assumptionsApart;
  final String? assumptionsApartAr;

  bool get hasShortfall => shortfalls.isNotEmpty;

  String? notActualCashText(bool arabic) => arabic ? (notActualCashAr ?? notActualCash) : notActualCash;

  String? assumptionsApartText(bool arabic) =>
      arabic ? (assumptionsApartAr ?? assumptionsApart) : assumptionsApart;

  /// A label the server wrote in both languages.
  static String? _said(Map<String, dynamic>? pair, bool arabic) =>
      pair == null ? null : '${pair[arabic ? 'ar' : 'en'] ?? pair['en'] ?? ''}';

  String? basisText(bool arabic) => _said(basisLabel, arabic);

  String? basisMeaning(bool arabic) => _said(basisDefinition, arabic);

  String? scenarioText(bool arabic) => _said(scenarioLabel, arabic);

  String? scenarioMeaning(bool arabic) => _said(scenarioDefinition, arabic);

  factory CashStatement.from(Map<String, dynamic> body) {
    final data = mapOf(body['data']);
    final meta = mapOf(body['meta']);
    final horizon = mapOf(data['horizon']);

    return CashStatement(
      openingCash: Metric.from(data['opening_cash']),
      closingCash: Metric.from(data['closing_cash']),
      minimumCash: Metric.from(data['minimum_cash']),
      asOf: horizon['as_of']?.toString(),
      to: horizon['to']?.toString(),
      days: (horizon['days'] as num?)?.toInt() ?? 0,
      grain: horizon['grain']?.toString(),
      basis: data['basis']?.toString(),
      basisLabel: mapOrNull(meta['basis_label']),
      basisDefinition: mapOrNull(meta['basis_definition']),
      scenario: data['scenario']?.toString(),
      scenarioLabel: mapOrNull(meta['scenario_label']),
      scenarioDefinition: mapOrNull(meta['scenario_definition']),
      minimumOn: data['minimum_on']?.toString(),
      firstShortfall: data['first_shortfall']?.toString(),
      shortfalls: listOf(data['shortfalls']).map((raw) => Shortfall.from(mapOf(raw))).toList(),
      hasAssumptions: data['has_assumptions'] == true,
      closingWithAssumptions: data['closing_cash_with_assumptions'] == null
          ? null
          : Metric.from(data['closing_cash_with_assumptions']),
      minimumWithAssumptions: data['minimum_cash_with_assumptions'] == null
          ? null
          : Metric.from(data['minimum_cash_with_assumptions']),
      minimumWithAssumptionsOn: data['minimum_with_assumptions_on']?.toString(),
      firstShortfallWithAssumptions: data['first_shortfall_with_assumptions']?.toString(),
      shortfallOnlyWithAssumptions: data['shortfall_only_with_assumptions'] == true,
      buckets: listOf(data['buckets']).map((raw) => CashBucket.from(mapOf(raw))).toList(),
      warnings: listOf(data['warnings']).map((raw) => PlanWarning.from(mapOf(raw))).toList(),
      currency: meta['currency']?.toString(),
      synced: meta['synced']?.toString(),
      horizonPresets: listOf(
        meta['horizon_presets'],
      ).map((raw) => (raw as num?)?.toInt() ?? 0).where((days) => days > 0).toList(),
      grains: listOf(meta['grains']).map((raw) => '$raw').toList(),
      bases: listOf(meta['bases']).map((raw) => '$raw').toList(),
      scenarios: listOf(meta['scenarios']).map((raw) => '$raw').toList(),
      notActualCash: meta['not_actual_cash']?.toString(),
      notActualCashAr: meta['not_actual_cash_ar']?.toString(),
      assumptionsApart: meta['assumptions_are_a_separate_chain']?.toString(),
      assumptionsApartAr: meta['assumptions_are_a_separate_chain_ar']?.toString(),
    );
  }
}
