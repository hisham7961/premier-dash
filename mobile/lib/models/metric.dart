/// A single figure as the API states it.
///
/// Every metric arrives in the same envelope: `{ state, value, currency?, decimals?, meta? }`.
/// A figure the backend could not work out arrives with `value: null` and a state saying why.
/// That is the whole point of the envelope, and this class keeps it intact all the way to the
/// screen: there is no `valueOrZero`, because an empty revenue and a revenue of nothing are
/// different claims and the owner is entitled to know which one is on the page.
library;

import '../core/money.dart';
import 'json.dart';

enum MetricState {
  ok,

  /// A real figure the server worked out from an approximation — stock valued at each
  /// product's cost as it stands today, for instance. It carries a value and a basis, and it
  /// is shown with a badge saying so. Treating it as missing hid the estimated stock value
  /// behind "Not available" on every screen that showed it.
  estimated,

  /// A figure known only to lie between two bounds — a penalty rule that gives a band, or two
  /// mutually exclusive rules that bound one between them. It carries [low] and [high] and **no**
  /// value: the midpoint is a number nobody computed and either bound is true only at one end.
  ///
  /// [Metric.isAvailable] answers false for it, so a screen that has not been taught to draw a
  /// band shows "not available" rather than a wrong number.
  range,
  unavailable,
  partial,
  notConfigured,
  noData,
  unknown;

  static MetricState parse(Object? raw) => switch ('$raw') {
    'ok' => MetricState.ok,
    'estimated' => MetricState.estimated,
    'range' => MetricState.range,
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
    this.detail,
    this.detailAr,
    this.basis,
    this.basisAr,
    this.low,
    this.high,
  });

  final MetricState state;
  final Object? raw;
  final String? currency;
  final int? decimals;
  final Map<String, dynamic> meta;

  /// The backend's own code for why a figure is missing, when it gave one — `never_synced`,
  /// `before_coverage`, `missing_exchange_rate`. A code, not a sentence: see [reasonText].
  final String? reason;

  /// The same refusal written out, as the server writes it in each language.
  final String? detail;

  final String? detailAr;

  /// How an estimate was worked out, as the server named it; null on an exact figure.
  final String? basis;

  /// The same sentence in Arabic. The server writes both, because an Arabic screen that
  /// explains its own estimate in English is a screen that stops being read.
  final String? basisAr;

  /// The lower bound of a [MetricState.range], as the server sent it. Null on every other state.
  final Object? low;

  /// The upper bound of a [MetricState.range]. Null on every other state.
  final Object? high;

  static const Metric missing = Metric(state: MetricState.unavailable);

  factory Metric.from(Object? node) {
    if (node is! Map) return Metric.missing;
    final map = node.cast<String, dynamic>();
    return Metric(
      state: MetricState.parse(map['state']),
      raw: map['value'],
      currency: map['currency'] as String?,
      decimals: map['decimals'] is int ? map['decimals'] as int : null,
      meta: mapOf(map['meta']),
      reason: map['reason'] as String? ?? mapOf(map['meta'])['reason'] as String?,
      detail: map['detail'] as String?,
      detailAr: map['detail_ar'] as String?,
      basis: map['basis'] as String?,
      basisAr: map['basis_ar'] as String?,
      low: map['low'],
      high: map['high'],
    );
  }

  /// True only when there is a figure to show. `state: ok` with a null value is still
  /// nothing to show, so both are checked.
  bool get isAvailable =>
      (state == MetricState.ok || state == MetricState.estimated) && raw != null;

  bool get isPartial => state == MetricState.partial;

  /// True for a figure known only to fall between two bounds, with both bounds on hand.
  ///
  /// Kept apart from [isEstimate] because the two draw differently — one number under a badge
  /// against two numbers with a word between them — while both are approximations and neither
  /// may be drawn bare. A range with one bound missing is not a range: it answers false here
  /// and falls to the unavailable branch, rather than drawing half a band.
  bool get isRange => state == MetricState.range && low != null && high != null;

  /// The lower bound as a decimal, or null when this is not a range.
  Decimal? get lowDecimal => isRange ? Decimal.tryParse(low) : null;

  /// The upper bound as a decimal, or null when this is not a range.
  Decimal? get highDecimal => isRange ? Decimal.tryParse(high) : null;

  /// Real, but arrived at from an approximation. Always badged, never shown bare.
  bool get isEstimate => state == MetricState.estimated && raw != null;

  /// A quantity some of whose invoice lines may be the cost of a sale and not the sale.
  ///
  /// The server counts them beside the figure. Such a figure can move because its lines were read
  /// again and nothing was sold, so the way it moved is no news of either kind.
  bool get mayHoldCosts => (int.tryParse('${meta['unclassified_rows'] ?? 0}') ?? 0) > 0;

  /// How an estimate was worked out, in the reader's own language.
  String? basisIn(bool arabic) => arabic && (basisAr?.isNotEmpty ?? false) ? basisAr : basis;

  /// The same, as a reader should actually see it.
  ///
  /// The server sends one of two things here: a short code that a dictionary names, or the
  /// sentence itself in both languages. A code has no spaces in it, and that is the whole
  /// distinction — the same rule `MoneyText.vue` applies on the web.
  ///
  /// It lives here because two widgets draw this and each had half the rule. The KPI tile
  /// looked every basis up as a key, so a sentence printed with `metric.basis.` still on the
  /// front of it, in English, in both locales — which is what a partly-costed gross profit
  /// showed on the handset. The analysis table printed every basis raw, so a code would have
  /// printed as `current_standard_cost`. One rule, one place, both widgets.
  ///
  /// [lookup] resolves a dictionary key and returns [ifUnknown] when nothing names it, so a
  /// code this build has no sentence for degrades to the generic estimate note rather than to
  /// a key on screen.
  String? basisText(
    bool arabic,
    String Function(String key, String ifUnknown) lookup,
    String ifUnknown,
  ) {
    final basis = basisIn(arabic);

    if (basis == null || basis.isEmpty) return null;

    return basis.contains(' ') ? basis : lookup('metric.basis.$basis', ifUnknown);
  }

  /// Why this figure is missing, in the reader's own language.
  ///
  /// `reason` is a machine code and was being printed straight onto the screen, so a phone
  /// showed `never_synced` where the web showed "Nothing has been synchronised yet" — in
  /// Arabic too. The web has carried a dictionary of these sentences since cycle 1; this is
  /// the same dictionary, in one place both widgets can reach. The web prints the server's own
  /// sentence first, which is longer; a tile here is a third of a phone wide.
  ///
  /// The order is deliberate. A code this build has a sentence for is answered from the
  /// dictionary, because the dictionary is translated and the server's `detail` is only
  /// written in two fixed languages. A code it does not know falls back to the server's own
  /// sentence, which is at least a sentence. With neither, nothing is returned and the caller
  /// shows its generic line rather than a word the reader cannot act on.
  ///
  /// [lookup] resolves a dictionary key and returns [ifUnknown] when nothing names it.
  String? reasonText(
    bool arabic,
    String Function(String key, String ifUnknown) lookup,
    String ifUnknown,
  ) {
    final code = reason;

    if (code == null || code.isEmpty) return null;

    final named = lookup('metric.reason.$code', ifUnknown);

    if (named != ifUnknown) return named;

    final sentence = arabic && (detailAr?.isNotEmpty ?? false) ? detailAr : detail;

    return (sentence?.isNotEmpty ?? false) ? sentence : null;
  }

  /// Why this figure is missing, said in full: the server's own sentence, which names what is
  /// missing or the permission it takes, and the name of the reason only where it sent none.
  ///
  /// [reasonText] is the short form, for a tile. This is for the line beneath a figure, and
  /// answers null where there is nothing to add to "Not available".
  String? refusalText(
    bool arabic,
    String Function(String key, String ifUnknown) lookup,
    String ifUnknown,
  ) {
    if (isAvailable || isRange) return null;

    final sentence = arabic && (detailAr?.isNotEmpty ?? false) ? detailAr : detail;
    if (sentence?.isNotEmpty ?? false) return sentence;

    final named = reasonText(arabic, lookup, ifUnknown);

    return named == ifUnknown ? null : named;
  }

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
    Metric? points,
    this.direction,
    this.favourable,
  }) : points = points ?? Metric.missing;

  final Metric current;
  final Metric previous;
  final Metric change;
  final Metric percent;

  /// The same movement in percentage points, for a figure that is itself a percentage.
  ///
  /// The comparison engine fills exactly one of [percent] and [points], decided from the metric
  /// registry: a margin going from 40% to 50% has risen ten points, and publishing that as
  /// "+25%" — a percentage of a percentage — is what this pair replaced. The headline blocks now
  /// come from the same primitive, so they carry the key too; none of the eight is a percentage,
  /// so for them it arrives withheld.
  final Metric points;

  /// Whether the movement is good news, as the server read it off the metric registry.
  ///
  /// Null where the producer does not say. The handset used to answer this itself from a list of
  /// two metric ids while the registry declared seven, so a rise in discounts was coloured as a
  /// gain on a phone and as a loss on the same screen in a browser.
  final bool? favourable;

  /// 'up' | 'down' | 'flat', stated beside the percentage rather than inside the percentage's
  /// own meta. Both producers now state it there, the headline blocks included — they used not
  /// to, and a fall against a zero baseline then reached the badge with no direction at all.
  /// [ChangeBadge] still reads the meta as a fallback for any producer that has not caught up.
  final String? direction;

  /// True where a figure was worked out for both periods.
  bool get isPaired => current.isAvailable || previous.isAvailable;

  /// Whichever change channel the server filled, or null where it filled neither.
  ///
  /// Asked instead of `percent.isAvailable`: a ranking by margin or return rate has no
  /// percentage, and gating a badge on `percent` leaves the column blank for exactly the metrics
  /// whose movement is asked about most.
  Metric? get movement => percent.isAvailable
      ? percent
      : points.isAvailable
      ? points
      : null;

  /// True where the movement is stated in percentage points rather than as a percentage.
  bool get movedInPoints => !percent.isAvailable && points.isAvailable;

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
      points: Metric.from(map['points']),
      direction: map['direction'] as String?,
      favourable: map['favourable'] as bool?,
    );
  }
}
