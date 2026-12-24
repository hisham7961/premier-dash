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
    this.legalScenario,
    this.taxes,
    this.legalCosts,
    this.countedAsTaxes = const [],
    this.buckets = const [],
    this.warnings = const [],
    this.currency,
    this.currencyDecimals,
    this.synced,
    this.workedOutAt,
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

  /// The scenario of the compliance simulator laid beside the bills: `{id, name, items, …}`. What it
  /// would have the business pay is among the assumptions. Null where none was asked for.
  final Map<String, dynamic>? legalScenario;

  /// The tax still to be paid that the statement knows of: `{filed, worked_out, items, …}`. What a
  /// return says is among the commitments and what the rules work out among the assumptions. Null
  /// where there is none.
  final Map<String, dynamic>? taxes;

  /// The legal costs that are agreed and still to pay: `{in_window, items, …}`. They are on no bill,
  /// so they are among the assumptions. Null where there is none.
  final Map<String, dynamic>? legalCosts;

  /// The approved plans that pay a tax the statement counts already, so that they are left out, each
  /// with its number and why: `{id, why, why_ar}`.
  final List<Map<String, dynamic>> countedAsTaxes;

  final List<CashBucket> buckets;
  final List<PlanWarning> warnings;

  final String? currency;

  /// How many decimals that currency has, as the server states it (`CashFlowController`'s
  /// `currency_decimals`). The chart's tooltip assumed the home currency's three.
  final int? currencyDecimals;
  final String? synced;

  /// Reading it takes seconds, so the server keeps it until something behind it changes.
  final String? workedOutAt;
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

  String? notActualCashText(bool arabic) =>
      arabic ? (notActualCashAr ?? notActualCash) : notActualCash;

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
      legalScenario: mapOrNull(mapOf(data['inputs'])['legal_scenario']),
      taxes: switch (mapOrNull(mapOf(data['inputs'])['taxes'])) {
        final taxes? when listOf(taxes['items']).isNotEmpty => taxes,
        _ => null,
      },
      legalCosts: switch (mapOrNull(mapOf(data['inputs'])['legal_costs'])) {
        final costs? when listOf(costs['items']).isNotEmpty => costs,
        _ => null,
      },
      countedAsTaxes: [
        for (final plan in listOf(mapOf(mapOf(data['inputs'])['planning_assumptions'])['approved']))
          if (mapOf(plan)['placement'] == 'counted_as_a_tax') mapOf(plan),
      ],
      buckets: listOf(data['buckets']).map((raw) => CashBucket.from(mapOf(raw))).toList(),
      warnings: listOf(data['warnings']).map((raw) => PlanWarning.from(mapOf(raw))).toList(),
      currency: meta['currency']?.toString(),
      currencyDecimals: meta['currency_decimals'] as int?,
      synced: meta['synced']?.toString(),
      workedOutAt: data['worked_out_at']?.toString(),
      horizonPresets: listOf(meta['horizon_presets'])
          .map((raw) => (raw as num?)?.toInt() ?? 0)
          .where((days) => days > 0)
          .toList(),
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

/// How long a supplier actually takes, and whether anybody measured it.
///
/// `measured` is the field that matters. A lead time somebody typed into Odoo is a plan; one
/// read from the purchase history is a fact. The engine says which, in both languages, and
/// the screen prints it rather than presenting the two alike.
class LeadTime {
  const LeadTime({
    this.measured = false,
    this.days,
    this.observations = 0,
    this.source,
    this.supplier,
    this.basis,
    this.basisAr,
  });

  final bool measured;
  final String? days;
  final int observations;

  /// `measured`, `configured`, or whatever else the engine names it.
  final String? source;
  final String? supplier;
  final String? basis;
  final String? basisAr;

  String? basisText(bool arabic) => arabic ? (basisAr ?? basis) : basis;

  factory LeadTime.from(Map<String, dynamic> map) => LeadTime(
    measured: map['measured'] == true,
    days: map['days']?.toString(),
    observations: (map['observations'] as num?)?.toInt() ?? 0,
    source: map['source']?.toString(),
    supplier: map['supplier']?.toString(),
    basis: map['basis']?.toString(),
    basisAr: map['basis_ar']?.toString(),
  );
}

/// One product's reorder reading: what is left, how fast it goes, and what would cover it.
///
/// A recommendation, never an order. Nothing on this screen writes to Odoo and nothing
/// creates a purchase order — §36 is explicit about it, and so is the screen.
class ReorderRow {
  const ReorderRow({
    required this.productId,
    required this.companyId,
    required this.product,
    required this.risk,
    this.actionable = false,
    this.unit,
    this.onHand,
    this.free,
    this.incoming,
    this.inventoryPosition,
    this.demandPerDay,
    this.coverDays = 0,
    this.targetDays = 0,
    this.reorderPoint,
    this.suggestedQuantity,
    this.depletionDate,
    this.recommendedOrderDate,
    this.estimatedCost,
    this.costCurrency,
    this.leadTime,
    this.decision,
    this.movedTo,
    this.waiting,
  });

  final int productId;
  final int companyId;
  final String product;

  /// `out_of_stock`, `critical`, `at_risk`, `adequate` or `not_assessable`. The last is not a
  /// reassurance: it means the demand could not be read, so no judgement was made at all.
  final String risk;
  final bool actionable;
  final String? unit;

  final String? onHand;
  final String? free;
  final String? incoming;

  /// What is really available to sell: on hand, less what is committed, plus what is coming.
  final String? inventoryPosition;
  final String? demandPerDay;
  final int coverDays;
  final int targetDays;
  final String? reorderPoint;
  final String? suggestedQuantity;

  /// The date the position reaches nought at the measured rate. Null where demand could not
  /// be measured — not a date far away, which would read as safety.
  final String? depletionDate;
  final String? recommendedOrderDate;
  final String? estimatedCost;
  final String? costCurrency;
  final LeadTime? leadTime;

  /// What somebody decided about this product, where anybody has:
  /// `{status, note, reference, decided_against, decided_by_name, decided_at}`.
  final Map<String, dynamic>? decision;

  /// The quantity suggested now, where it is no longer the one that was decided on.
  final String? movedTo;

  /// The decision that waits for an answer, as the list of approvals has it, with what it `asked`.
  final Map<String, dynamic>? waiting;

  bool get assessable => risk != 'not_assessable';

  factory ReorderRow.from(Map<String, dynamic> map) => ReorderRow(
    productId: (map['product_id'] as num?)?.toInt() ?? 0,
    companyId: (map['company_id'] as num?)?.toInt() ?? 0,
    product: '${map['product'] ?? ''}',
    risk: '${map['risk'] ?? 'not_assessable'}',
    actionable: map['actionable'] == true,
    unit: map['unit']?.toString(),
    onHand: map['on_hand']?.toString(),
    free: map['free']?.toString(),
    incoming: map['incoming']?.toString(),
    inventoryPosition: map['inventory_position']?.toString(),
    demandPerDay: map['demand_per_day']?.toString(),
    coverDays: (map['cover_days'] as num?)?.toInt() ?? 0,
    targetDays: (map['target_days'] as num?)?.toInt() ?? 0,
    reorderPoint: map['reorder_point']?.toString(),
    suggestedQuantity: map['suggested_quantity']?.toString(),
    depletionDate: map['depletion_date']?.toString(),
    recommendedOrderDate: map['recommended_order_date']?.toString(),
    estimatedCost:
        mapOrNull(map['estimated_cost'])?['value']?.toString() ?? map['estimated_cost']?.toString(),
    costCurrency: map['cost_currency']?.toString(),
    leadTime: map['lead_time'] == null ? null : LeadTime.from(mapOf(map['lead_time'])),
    decision: mapOrNull(map['decision']),
    movedTo: mapOrNull(map['decision_moved'])?['now']?.toString(),
    waiting: mapOrNull(map['waiting']),
  );
}

/// The reorder list, with what it examined and what it could not judge.
class ReorderList {
  const ReorderList({
    this.rows = const [],
    this.productsAsked = 0,
    this.recommendations = 0,
    this.actionable = 0,
    this.horizon = 0,
    this.canDecide = false,
    this.needsSomebodyElse = false,
    this.byRisk = const {},
    this.positionDefinition,
    this.positionDefinitionAr,
    this.budgetsNotEnforced,
    this.budgetsNotEnforcedAr,
  });

  final List<ReorderRow> rows;
  final int productsAsked;
  final int recommendations;
  final int actionable;
  final int horizon;

  /// Whether this reader may record a decision. The server decides it from the permission,
  /// not the screen: the buttons are hidden when it is false so nobody presses a 403.
  final bool canDecide;

  /// Whether what is decided waits for a second person.
  final bool needsSomebodyElse;

  /// How many products fell into each risk band, including the ones nothing could be said
  /// about. A list that silently drops the unmeasurable reads as a clean bill of health.
  final Map<String, int> byRisk;

  final String? positionDefinition;
  final String? positionDefinitionAr;

  /// That a budget here is a note, not a limit the platform enforces.
  final String? budgetsNotEnforced;
  final String? budgetsNotEnforcedAr;

  int get notAssessable => byRisk['not_assessable'] ?? 0;

  String? positionText(bool arabic) =>
      arabic ? (positionDefinitionAr ?? positionDefinition) : positionDefinition;

  String? budgetsText(bool arabic) =>
      arabic ? (budgetsNotEnforcedAr ?? budgetsNotEnforced) : budgetsNotEnforced;

  factory ReorderList.from(Map<String, dynamic> body) {
    final meta = mapOf(body['meta']);
    final position = mapOf(meta['position']);

    return ReorderList(
      rows: listOf(body['data']).map((raw) => ReorderRow.from(mapOf(raw))).toList(),
      productsAsked: (meta['products_asked'] as num?)?.toInt() ?? 0,
      recommendations: (meta['recommendations'] as num?)?.toInt() ?? 0,
      actionable: (meta['actionable'] as num?)?.toInt() ?? 0,
      horizon: (meta['horizon'] as num?)?.toInt() ?? 0,
      canDecide: meta['can_decide'] == true,
      needsSomebodyElse: meta['needs_somebody_else'] == true,
      byRisk: {
        for (final entry in mapOf(meta['by_risk']).entries)
          entry.key: (entry.value as num?)?.toInt() ?? 0,
      },
      positionDefinition: position['definition']?.toString(),
      positionDefinitionAr: position['definition_ar']?.toString(),
      budgetsNotEnforced: meta['budgets_are_not_enforced']?.toString(),
      budgetsNotEnforcedAr: meta['budgets_are_not_enforced_ar']?.toString(),
    );
  }
}
