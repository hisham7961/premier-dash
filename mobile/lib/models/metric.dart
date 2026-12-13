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
  unavailable,
  partial,
  notConfigured,
  noData,
  unknown;

  static MetricState parse(Object? raw) => switch ('$raw') {
        'ok' => MetricState.ok,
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
  });

  final MetricState state;
  final Object? raw;
  final String? currency;
  final int? decimals;
  final Map<String, dynamic> meta;

  /// The backend's own words for why a figure is missing, when it gave them.
  final String? reason;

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
    );
  }

  /// True only when there is a figure to show. `state: ok` with a null value is still
  /// nothing to show, so both are checked.
  bool get isAvailable => state == MetricState.ok && raw != null;

  bool get isPartial => state == MetricState.partial;

  Decimal? get decimal => raw == null ? null : Decimal.tryParse(raw);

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
  });

  final Metric current;
  final Metric previous;
  final Metric change;
  final Metric percent;

  factory MetricSeries.from(Object? node) {
    final map = node is Map ? node.cast<String, dynamic>() : const <String, dynamic>{};
    return MetricSeries(
      current: Metric.from(map['current']),
      previous: Metric.from(map['previous']),
      change: Metric.from(map['change']),
      percent: Metric.from(map['percent']),
    );
  }
}
