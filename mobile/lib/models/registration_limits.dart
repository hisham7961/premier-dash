/// `GET /legal/entities/{id}/thresholds` and its forecast: each limit the law sets, beside what
/// this business has done against it.
library;

import '../l10n/strings.dart';
import 'json.dart';
import 'metric.dart';

enum LimitState { crossed, near, under, unknown }

class RegistrationLimit {
  const RegistrationLimit._(this._row, this._projected);

  /// Every limit of the answer's `data`, each beside its row of the forecast's.
  ///
  /// [forecast] is null while it is not here: it is a question of its own, asked on its own.
  static List<RegistrationLimit> all(Map<String, dynamic> data, [Map<String, dynamic>? forecast]) {
    final projected = {
      for (final row in listOf(forecast?['forecasts']).whereType<Map<dynamic, dynamic>>())
        row['rule_version_id']: row.cast<String, dynamic>(),
    };

    return [
      for (final row in listOf(data['thresholds']).whereType<Map<dynamic, dynamic>>())
        RegistrationLimit._(row.cast<String, dynamic>(), projected[row['rule_version_id']]),
    ];
  }

  /// The limit this business is nearest to, or the first where none could be compared.
  static RegistrationLimit nearest(List<RegistrationLimit> limits) => limits.reduce(
    (nearest, limit) => (limit.share ?? -1) > (nearest.share ?? -1) ? limit : nearest,
  );

  final Map<String, dynamic> _row;
  final Map<String, dynamic>? _projected;

  String? title(bool arabic) => _said('title', arabic) ?? _row['rule_key'] as String?;

  /// Why there is no comparison, as the server words it.
  String? reason(bool arabic) => _said('reason', arabic);

  String? get packVersion => _row['pack_version'] as String?;

  /// The figure the rule measures, and the country or the state it is counted in, as the server says it.
  String? measured(bool arabic) {
    final name = mapOf(_row['measures_name']);

    return (arabic ? name['ar'] ?? name['en'] : name['en']) as String?;
  }

  /// The window it is measured over, as the rule names it.
  String? get measuredOver => _row['measured_over'] as String?;
  String? get windowFrom => _row['window_from'] as String?;
  String? get windowTo => _row['window_to'] as String?;

  /// What this business has done.
  Metric get figure => Metric.from(_row['figure']);

  Metric get limit => _amount(_row['amount']);

  /// How books in another currency were brought into the limit's own: `{en, ar, rates}`. What is said
  /// of the months to come takes in what is said of those behind. Empty where nothing was.
  Map<String, dynamic> get converted => mapOf(_projected?['converted'] ?? _row['converted']);

  /// How many times something was sold, and not what it came to.
  bool get isANumber => _row['unit'] == 'count';

  /// The server says where a limit stands, and from which share of it on it calls it near.
  LimitState get state => !figure.isAvailable
      ? LimitState.unknown
      : switch (_row['position']) {
          'below' => LimitState.under,
          'approaching' => LimitState.near,
          'crossed' => LimitState.crossed,
          _ => LimitState.unknown,
        };

  bool get _compared => state != LimitState.unknown;

  /// Which tax it is a limit of, and where. A rule may leave the tax out.
  String? whose(Strings strings) {
    String? called(String of, String name) {
      final row = mapOf(_row[of]);

      return ((strings.isArabic ? row['${name}_ar'] : null) ?? row[name]) as String?;
    }

    final tax = called('tax', 'label');
    final place = called('jurisdiction', 'name');

    return tax != null && place != null
        ? strings('legal.threshold.ofTax', {'tax': tax, 'place': place})
        : tax ?? place;
  }

  /// The figure is past the limit, and not merely at it.
  bool get over => _compared && '${_row['headroom'] ?? ''}'.startsWith('-');

  /// What is left before the limit or, past it, by how much. Null where nothing was compared.
  Metric? get room {
    final headroom = _row['headroom'];
    if (!_compared || headroom == null) return null;

    return _amount(over ? '$headroom'.substring(1) : headroom);
  }

  /// Some of what is measured is missing: the figure is this much or more, and whether the limit was
  /// passed may be unknown.
  bool get atLeast => _row['at_least'] == true && figure.isAvailable;

  /// The most it can be, where somebody can say. What is left is then counted from there.
  Metric? get upTo => atLeast && _row['up_to'] != null ? _amount(_row['up_to']) : null;

  /// Why there may be more, as the server words it.
  String? because(bool arabic) => _said('because', arabic);

  /// How much of the limit has been used, as a percentage. For a bar and a rounded label; null where
  /// the two were not compared, which is not the same as none of it.
  double? get share => _compared || atLeast ? double.tryParse('${_row['share_used']}') : null;

  /// What the forecast says of it: a month, so many months examined, or a reason. All null while the
  /// forecast is not here.
  ({String? month, int? monthsExamined, String? reason, String? reasonAr}) get outlook {
    final crossing = mapOf(_projected?['crossing']);

    return (
      month: crossing['crosses'] == true ? (crossing['bucket'] as String?) : null,
      monthsExamined: crossing['crosses'] == false
          ? (crossing['months_examined'] as num?)?.toInt()
          : null,
      reason: crossing.isEmpty ? (_projected?['reason'] as String?) : null,
      reasonAr: crossing.isEmpty ? (_projected?['reason_ar'] as String?) : null,
    );
  }

  /// How the projection was made and what it does not know. Empty where there is none.
  List<String> method(bool arabic) {
    final projection = mapOf(_projected?['projection']);
    if (projection['available'] != true) return const [];

    return [
      for (final key in const ['methodology', 'caveat'])
        if ((arabic ? projection['${key}_ar'] ?? projection[key] : projection[key])
            case final said?)
          '$said',
    ];
  }

  Metric _amount(Object? value) => Metric(
    state: MetricState.ok,
    raw: value,
    currency: _row['currency'] as String?,
    decimals: (_row['decimals'] as num?)?.toInt(),
  );

  String? _said(String key, bool arabic) =>
      (arabic ? _row['${key}_ar'] ?? _row[key] : _row[key]) as String?;
}
