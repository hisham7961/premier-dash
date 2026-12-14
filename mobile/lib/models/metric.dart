/// A single figure as the API states it.
///
/// Every metric arrives in the same envelope: `{ state, value, currency?, decimals?, meta? }`.
/// A figure the backend could not work out arrives with `value: null` and a state saying why.
/// That is the whole point of the envelope, and this class keeps it intact all the way to the
/// screen: there is no `valueOrZero`, because an empty revenue and a revenue of nothing are
/// different claims and the owner is entitled to know which one is on the page.
library;

import '../core/money.dart';

enum MetricState {
  ok,

  /// A real figure the server worked out from an approximation — stock valued at each
  /// product's cost as it stands today, for instance. It carries a value and a basis, and it
  /// is shown with a badge saying so. Treating it as missing hid the estimated stock value
  /// behind "Not available" on every screen that showed it.
  estimated,
  unavailable,
  partial,
  notConfigured,
  noData,
  unknown;

  static MetricState parse(Object? raw) => switch ('$raw') {
    'ok' => MetricState.ok,
    'estimated' => MetricState.estimated,
    'unavailable' => MetricState.unavailable,
    'partial' => MetricState.partial,
    'not_configured' => MetricState.notConfigured,
    'no_data' => MetricState.noData,
    _ => MetricState.unknown,
  };
}

class Metric {
  const Metric({
    required this.state,
    this.raw,
    this.currency,
    this.decimals,
    this.meta = const {},
    this.reason,
    this.basis,
    this.basisAr,
  });

  final MetricState state;
  final Object? raw;
  final String? currency;
  final int? decimals;
  final Map<String, dynamic> meta;

  /// The backend's own words for why a figure is missing, when it gave them.
  final String? reason;

  /// How an estimate was worked out, as the server named it; null on an exact figure.
  final String? basis;

  /// The same sentence in Arabic. The server writes both, because an Arabic screen that
  /// explains its own estimate in English is a screen that stops being read.
  final String? basisAr;

  static const Metric missing = Metric(state: MetricState.unavailable);

  factory Metric.from(Object? node) {
    if (node is! Map) return Metric.missing;
    final map = node.cast<String, dynamic>();
    return Metric(
      state: MetricState.parse(map['state']),
      raw: map['value'],
      currency: map['currency'] as String?,
      decimals: map['decimals'] is int ? map['decimals'] as int : null,
      meta: (map['meta'] as Map?)?.cast<String, dynamic>() ?? const {},
      reason: map['reason'] as String? ?? (map['meta'] as Map?)?['reason'] as String?,
      basis: map['basis'] as String?,
      basisAr: map['basis_ar'] as String?,
    );
  }

  /// True only when there is a figure to show. `state: ok` with a null value is still
  /// nothing to show, so both are checked.
  bool get isAvailable =>
      (state == MetricState.ok || state == MetricState.estimated) && raw != null;

  bool get isPartial => state == MetricState.partial;

  /// Real, but arrived at from an approximation. Always badged, never shown bare.
  bool get isEstimate => state == MetricState.estimated && raw != null;

  /// How an estimate was worked out, in the reader's own language.
  String? basisIn(bool arabic) => arabic && (basisAr?.isNotEmpty ?? false) ? basisAr : basis;

  Decimal? get decimal => raw == null ? null : Decimal.tryParse(raw);

  /// How many decimals to draw when the envelope did not say.
  ///
  /// Money always says: KWD three, AED two. A quantity does not, and Odoo stores quantities
  /// at six decimal places, so "221,658.000000 units" was six digits of noise on a screen
  /// whose job is to be read at a glance. Only the decimals that carry a digit are kept,
  /// and never more than three — a stock figure is not a chemistry result.
  int? get displayDecimals {
    if (decimals != null) return decimals;
    if (currency != null) return null;

    final text = raw is String ? raw as String : null;
    final point = text?.indexOf('.') ?? -1;
    if (text == null || point < 0) return null;

    final fraction = text.substring(point + 1).replaceFirst(RegExp(r'0+$'), '');
    return fraction.length > 3 ? 3 : fraction.length;
  }

  int? get count => switch (raw) {
    final int v => v,
    final String v => int.tryParse(v),
    final double v => v.round(),
    _ => null,
  };

  /// 'up' | 'down' | 'flat' for a change metric, from the backend's own reading.
  String? get direction => meta['direction'] as String?;

  bool get isPercent => meta['unit'] == 'percent';
}

/// A current/previous/change/percent quartet, as the headline blocks send it.
class MetricSeries {
  const MetricSeries({
    required this.current,
    required this.previous,
    required this.change,
    required this.percent,
    this.direction,
  });

  final Metric current;
  final Metric previous;
  final Metric change;
  final Metric percent;

  /// 'up' | 'down' | 'flat', where the producer states it beside the percentage rather than
  /// inside the percentage's own meta. The comparison engine does; the headline blocks do
  /// not, and [ChangeBadge] reads whichever is there.
  final String? direction;

  /// True where a figure was worked out for both periods.
  bool get isPaired => current.isAvailable || previous.isAvailable;

  /// Two producers, one shape. The headline blocks send `previous` and `change`; the
  /// comparison engine — which is what a ranked question is answered by — sends the same two
  /// figures under `comparison` and `absolute`. Reading only the first pair of names made
  /// every ranked comparison arrive on the phone as a figure that was not there.
  factory MetricSeries.from(Object? node) {
    final map = node is Map ? node.cast<String, dynamic>() : const <String, dynamic>{};
    return MetricSeries(
      current: Metric.from(map['current']),
      previous: Metric.from(map['previous'] ?? map['comparison']),
      change: Metric.from(map['change'] ?? map['absolute']),
      percent: Metric.from(map['percent']),
      direction: map['direction'] as String?,
    );
  }
}
