/// What if — ماذا لو. V3 §36 on the handset.
///
/// A simulation of ONE measured period with stated assumptions applied. Not a forecast, not an
/// accounting figure, and never written anywhere. Three rules the model carries rather than
/// leaves to the screen:
///
///  - **Every scenario figure is an estimate.** The server badges each one and attaches the
///    sentence saying so; none of them is ever presented as a recorded figure.
///  - **A lever the engine does not model is not a lever.** It arrives with the reason why,
///    and the reason is shown rather than the control.
///  - **A price assumption arrives with a volume assumption.** §36 forbids supposing that
///    customers buy the same amount at a different price unless somebody says so, and nought
///    — they buy exactly as much — is a valid answer that has to be SAID.
library;

import 'json.dart';
import 'metric.dart';

/// The lines of the profit chain, in the order they are read.
const profitLines = [
  'revenue',
  'cost_of_sales',
  'gross_profit',
  'gross_margin_percent',
  'operating_expenses',
  // Only where a company has any: the engine leaves it out otherwise, and so does the screen.
  'unclassified_expenses',
  'net_profit',
];

/// One thing a reader can suppose changed.
class Lever {
  const Lever({
    required this.id,
    required this.label,
    this.labelAr,
    this.modelled = false,
    this.group,
    this.touches,
    this.touchesAr,
    this.reason,
    this.reasonAr,
  });

  final String id;
  final String label;
  final String? labelAr;

  /// Whether this engine can actually move anything with it.
  final bool modelled;
  final String? group;

  /// Which lines of the chain it reaches — "revenue and cost of sales", "nothing yet".
  final String? touches;
  final String? touchesAr;

  /// Why it is not modelled. Present exactly when [modelled] is false, and it is the whole
  /// point of listing an unmodelled lever at all.
  final String? reason;
  final String? reasonAr;

  String labelText(bool arabic) => (arabic ? (labelAr ?? label) : label);

  String? reasonText(bool arabic) => arabic ? (reasonAr ?? reason) : reason;

  String? touchesText(bool arabic) => arabic ? (touchesAr ?? touches) : touches;

  factory Lever.from(Map<String, dynamic> map) => Lever(
    id: '${map['lever'] ?? ''}',
    label: '${map['en'] ?? map['label'] ?? map['lever'] ?? ''}',
    labelAr: (map['ar'] ?? map['label_ar'])?.toString(),
    modelled: map['modelled'] == true,
    group: map['group']?.toString(),
    touches: map['touches']?.toString(),
    touchesAr: map['touches_ar']?.toString(),
    reason: map['reason']?.toString(),
    reasonAr: map['reason_ar']?.toString(),
  );
}

/// What may be supposed, how far, and the pairings the engine insists on.
class LeverCatalogue {
  const LeverCatalogue({
    this.levers = const [],
    this.limitPercent = 0,
    this.requiresVolume = const [],
    this.requiresVolumeBecause,
    this.requiresVolumeBecauseAr,
  });

  final List<Lever> levers;

  /// How far one assumption may move a figure, in per cent.
  final int limitPercent;

  /// The levers that may not be sent without a sales-volume assumption beside them.
  final List<String> requiresVolume;

  final String? requiresVolumeBecause;
  final String? requiresVolumeBecauseAr;

  List<Lever> get modelled => levers.where((l) => l.modelled).toList();

  List<Lever> get notModelled => levers.where((l) => !l.modelled).toList();

  String? volumeReason(bool arabic) =>
      arabic ? (requiresVolumeBecauseAr ?? requiresVolumeBecause) : requiresVolumeBecause;

  Lever? lever(String id) => levers.where((l) => l.id == id).firstOrNull;

  /// Whether [chosen] needs a volume assumption added before the server will accept it.
  bool needsVolume(Iterable<String> chosen) =>
      chosen.any(requiresVolume.contains) && !chosen.contains('sales_volume');

  factory LeverCatalogue.from(Map<String, dynamic> body) {
    final meta = mapOf(body['meta']);

    return LeverCatalogue(
      levers: listOf(body['data']).map((raw) => Lever.from(mapOf(raw))).toList(),
      limitPercent: (meta['limit_percent'] as num?)?.toInt() ?? 0,
      requiresVolume: listOf(meta['requires_volume']).map((l) => '$l').toList(),
      requiresVolumeBecause: meta['requires_volume_because']?.toString(),
      requiresVolumeBecauseAr: meta['requires_volume_because_ar']?.toString(),
    );
  }
}

/// One assumption as the server echoed it back.
class Assumption {
  const Assumption({
    required this.lever,
    required this.changePercent,
    this.label,
    this.labelAr,
    this.touches,
  });

  final String lever;
  final String changePercent;
  final String? label;
  final String? labelAr;
  final String? touches;

  String labelText(bool arabic) => (arabic ? (labelAr ?? label) : label) ?? lever;

  factory Assumption.from(Map<String, dynamic> map) => Assumption(
    lever: '${map['lever'] ?? ''}',
    changePercent: '${map['change_percent'] ?? '0'}',
    label: map['label']?.toString(),
    labelAr: map['label_ar']?.toString(),
    touches: map['touches']?.toString(),
  );
}

/// What a single lever does to the period, stepped either side of the assumption.
class Sensitivity {
  const Sensitivity({
    required this.lever,
    this.label,
    this.labelAr,
    this.stepPoints,
    this.points = const [],
  });

  final String lever;
  final String? label;
  final String? labelAr;

  /// The gap between points, in percentage points.
  final String? stepPoints;
  final List<SensitivityPoint> points;

  String labelText(bool arabic) => (arabic ? (labelAr ?? label) : label) ?? lever;

  factory Sensitivity.from(Map<String, dynamic> map) => Sensitivity(
    lever: '${map['lever'] ?? ''}',
    label: map['label']?.toString(),
    labelAr: map['label_ar']?.toString(),
    stepPoints: map['step_percentage_points']?.toString(),
    points: listOf(map['points']).map((raw) => SensitivityPoint.from(mapOf(raw))).toList(),
  );
}

class SensitivityPoint {
  const SensitivityPoint({
    required this.changePercent,
    required this.revenue,
    required this.netProfit,
    this.isTheAssumption = false,
  });

  final String changePercent;
  final Metric revenue;
  final Metric netProfit;

  /// Whether this point is the assumption the reader actually made, as opposed to a step
  /// either side of it. Marked rather than hidden, so the curve can be read around it.
  final bool isTheAssumption;

  double get change => double.tryParse(changePercent) ?? 0;

  factory SensitivityPoint.from(Map<String, dynamic> map) => SensitivityPoint(
    changePercent: '${map['change_percent'] ?? '0'}',
    revenue: Metric.from(map['revenue']),
    netProfit: Metric.from(map['net_profit']),
    isTheAssumption: map['is_the_assumption'] == true,
  );
}

/// What the scenario would eventually do to cash, and why it carries no dates.
class CashImpact {
  const CashImpact({this.change, this.isDated = false, this.why, this.whyAr});

  final Metric? change;

  /// False here, always, for the reason below: a simulated sale produces no invoice, so there
  /// is no due date to schedule it on.
  final bool isDated;
  final String? why;
  final String? whyAr;

  String? whyText(bool arabic) => arabic ? (whyAr ?? why) : why;

  factory CashImpact.from(Map<String, dynamic> map) => CashImpact(
    change: map['eventual_cash_change'] == null ? null : Metric.from(map['eventual_cash_change']),
    isDated: map['is_dated'] == true,
    why: map['why']?.toString(),
    whyAr: map['why_ar']?.toString(),
  );
}

/// The revenue the scenario would need to cover its costs, and how far it is from there.
class BreakEven {
  const BreakEven({this.revenue, this.distance, this.assumes, this.assumesAr});

  final Metric? revenue;

  /// Positive is revenue above break-even; negative is the shortfall.
  final Metric? distance;

  /// That cost of sales moves with revenue and operating expenses do not — which is the whole
  /// of the arithmetic, and is an assumption rather than a fact about this business.
  final String? assumes;
  final String? assumesAr;

  String? assumesText(bool arabic) => arabic ? (assumesAr ?? assumes) : assumes;

  factory BreakEven.from(Map<String, dynamic> map) => BreakEven(
    revenue: map['revenue'] == null ? null : Metric.from(map['revenue']),
    distance: map['distance'] == null ? null : Metric.from(map['distance']),
    assumes: map['assumes']?.toString(),
    assumesAr: map['assumes_ar']?.toString(),
  );
}

/// A caveat about what the chain can and cannot tell apart.
class SimulationWarning {
  const SimulationWarning({
    required this.code,
    this.severity = 'info',
    this.message,
    this.messageAr,
  });

  final String code;

  /// `info` or `warning`. An info is a statement of what this screen IS; a warning is a limit
  /// of the arithmetic, and reads differently.
  final String severity;
  final String? message;
  final String? messageAr;

  String? text(bool arabic) => arabic ? (messageAr ?? message) : message;

  factory SimulationWarning.from(Map<String, dynamic> map) => SimulationWarning(
    code: '${map['code'] ?? ''}',
    severity: '${map['severity'] ?? 'info'}',
    message: map['message']?.toString(),
    messageAr: map['message_ar']?.toString(),
  );
}

/// One run of the simulation.
class WhatIfResult {
  const WhatIfResult({
    this.baseline = const {},
    this.scenario = const {},
    this.changes = const {},
    this.changePercents = const {},
    this.cash,
    this.breakEven,
    this.sensitivity = const [],
    this.assumptions = const [],
    this.warnings = const [],
    this.currency,
  });

  /// What was measured. These are the only recorded figures on the screen.
  final Map<String, Metric> baseline;

  /// What was supposed. Every one of them an estimate, by construction.
  final Map<String, Metric> scenario;

  final Map<String, Metric> changes;
  final Map<String, Metric> changePercents;

  final CashImpact? cash;
  final BreakEven? breakEven;
  final List<Sensitivity> sensitivity;
  final List<Assumption> assumptions;
  final List<SimulationWarning> warnings;
  final String? currency;

  /// The sentence the server attaches to the whole answer: nothing here is recorded.
  SimulationWarning? get simulatedNotice =>
      warnings.where((w) => w.code == 'these_figures_are_simulated').firstOrNull;

  /// The limits of the arithmetic, which are not the same statement.
  List<SimulationWarning> get limits =>
      warnings.where((w) => w.code != 'these_figures_are_simulated').toList();

  factory WhatIfResult.from(Map<String, dynamic> body) {
    final data = mapOf(body['data']);
    final meta = mapOf(body['meta']);
    final baseline = mapOf(data['baseline']);
    final scenario = mapOf(data['scenario']);
    final impact = mapOf(data['impact']);

    Map<String, Metric> read(Map<String, dynamic> from) => {
      for (final line in profitLines)
        if (from[line] != null) line: Metric.from(from[line]),
    };

    return WhatIfResult(
      baseline: read(baseline),
      scenario: read(scenario),
      changes: {
        for (final line in profitLines)
          if (mapOf(impact[line])['change'] != null)
            line: Metric.from(mapOf(impact[line])['change']),
      },
      changePercents: {
        for (final line in profitLines)
          if (mapOf(impact[line])['change_percent'] != null)
            line: Metric.from(mapOf(impact[line])['change_percent']),
      },
      cash: data['cash_flow_impact'] == null
          ? null
          : CashImpact.from(mapOf(data['cash_flow_impact'])),
      breakEven: data['break_even'] == null ? null : BreakEven.from(mapOf(data['break_even'])),
      sensitivity: listOf(data['sensitivity']).map((raw) => Sensitivity.from(mapOf(raw))).toList(),
      assumptions: listOf(data['assumptions']).map((raw) => Assumption.from(mapOf(raw))).toList(),
      warnings: listOf(data['warnings']).map((raw) => SimulationWarning.from(mapOf(raw))).toList(),
      currency: meta['currency']?.toString(),
    );
  }
}
