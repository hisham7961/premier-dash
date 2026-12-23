/// `GET /legal/entities/{id}/other-taxes`: the taxes that are not the sales tax.
///
/// Most of them cannot be worked out from this platform's records, and the server says so by name.
/// What is here keeps that legible on the way to the screen: a row for every tax, whether or not
/// there is a figure in it, and a word for how far each one gets.
library;

import 'json.dart';
import 'metric.dart';
import 'papers.dart' show Json, rowsOf;

/// The taxes the endpoint answers, in the order they are read.
///
/// A fixed list and not the payload's own keys: a tax missing from a screen reads as a tax with
/// nothing owed, so one the server left out is a row that says so.
const otherTaxes = <String>[
  'withholding',
  'payroll',
  'customs',
  'corporate_income',
  'digital_services',
];

enum TaxStanding {
  /// A figure, with what it rests on.
  estimated,

  /// What it is charged on is known and no rate settles.
  baseOnly,

  /// A rate is in force and what it is charged on is not kept here.
  rulesOnly,

  /// Neither.
  nothing,

  /// There may be a figure, and this reader may not see it.
  withheld,
}

class OtherTax {
  const OtherTax._({
    required this.tax,
    required this.base,
    required this.estimated,
    required this.rules,
    required this.contested,
    required this.changedOn,
    required this.credits,
    required this.excluded,
    required this.missing,
    required this.places,
    required this.waiting,
  });

  factory OtherTax._from(String tax, Map<String, dynamic>? row) => OtherTax._(
    tax: tax,
    base: Metric.from(row?['base']),
    estimated: Metric.from(row?['estimated']),
    rules: listOf(row?['rules_in_force']),
    contested: listOf(row?['rules_ambiguous']),
    changedOn: listOf(row?['rate_changed_on']).whereType<String>().toList(),
    credits: TaxCredits.from(row?['credits']),
    excluded: ExcludedSuppliers.from(row?['excluded_for_unknown_residence']),
    missing: row == null,
    places: [for (final place in rowsOf(row?['places'])) TaxInAPlace._(place)],
    waiting: rowsOf(row?['waiting_for']),
  );

  /// Every tax of the answer's `data`.
  static List<OtherTax> all(Map<String, dynamic> data) {
    final taxes = mapOf(data['taxes']);

    return [
      for (final tax in otherTaxes)
        OtherTax._from(tax, taxes[tax] is Map ? mapOf(taxes[tax]) : null),
    ];
  }

  /// The one a page leads with: the one that gets furthest.
  static OtherTax lead(List<OtherTax> taxes) =>
      taxes.where((tax) => tax.standing == TaxStanding.estimated).firstOrNull ??
      taxes.where((tax) => tax.standing == TaxStanding.baseOnly).firstOrNull ??
      taxes.first;

  final String tax;

  /// What the tax is charged on.
  final Metric base;
  final Metric estimated;

  final List<dynamic> rules;
  final List<dynamic> contested;
  final List<String> changedOn;

  /// Null where no credit against this tax is on the register.
  final TaxCredits? credits;
  final ExcludedSuppliers? excluded;

  /// The payload never mentioned this tax, which is a fault and not a refusal.
  final bool missing;

  /// Where a tax is worked out country by country, each with its own figures. They are never added.
  final List<TaxInAPlace> places;

  /// What was left out of the figure until somebody records it: `{key, text, text_ar}`.
  final List<Json> waiting;

  /// A tax worked out country by country may have a figure in one of them and none for them all.
  bool get isWorkedOut =>
      estimated.isAvailable || places.any((place) => place.estimated.isAvailable);

  TaxStanding get standing {
    // Told apart by the server's own code: `not_permitted` is about the reader, and every other
    // reason is about the records.
    if (base.reason == 'not_permitted' && estimated.reason == 'not_permitted') {
      return TaxStanding.withheld;
    }
    if (estimated.isAvailable) return TaxStanding.estimated;
    if (base.isAvailable) return TaxStanding.baseOnly;

    return rules.isEmpty ? TaxStanding.nothing : TaxStanding.rulesOnly;
  }
}

/// A tax as one country works it out.
class TaxInAPlace {
  const TaxInAPlace._(this._row);

  final Json _row;

  /// `{id, name, name_ar}`.
  Object? get place => _row['jurisdiction'];
  Metric get base => Metric.from(_row['base']);
  Metric get estimated => Metric.from(_row['estimated']);

  /// Null where credits have no part in this tax.
  Metric? get afterCredits =>
      _row['after_credits'] == null ? null : Metric.from(_row['after_credits']);
}

/// How a credit stands before one tax, in the order they are read. [key] is the server's list of them.
enum CreditStanding {
  counted('counted'),
  review('review_required'),
  aside('excluded');

  const CreditStanding(this.key);

  final String key;
}

/// What the credits on the register do to an estimate.
class TaxCredits {
  const TaxCredits._(this._held);

  /// Null where no credit has a part in this tax.
  static TaxCredits? from(Object? node) {
    final credits = mapOf(node);
    final held = CreditStanding.values.any((one) => listOf(credits[one.key]).isNotEmpty);

    return held ? TaxCredits._(credits) : null;
  }

  final Json _held;

  Metric get applied => Metric.from(_held['credits_applied']);
  Metric get after => Metric.from(_held['liability_after_credits']);
  Metric get unused => Metric.from(_held['credit_unused']);

  /// Each credit that was looked at. One without an amount is left out: an older server names some by
  /// their number alone.
  List<(CreditStanding, Json)> get each => [
    for (final standing in CreditStanding.values)
      for (final credit in rowsOf(_held[standing.key]))
        if (credit['amount'] != null) (standing, credit),
  ];

  /// The most a rule lets come off for tax paid in other countries, and how it was worked out.
  List<Json> get limits => rowsOf(_held['limits']);
}

/// The suppliers left out of a withholding base because nothing says which country they are in.
class ExcludedSuppliers {
  const ExcludedSuppliers._(this.documents, this.amount, this.reason, this.reasonAr);

  /// Null where the server left nobody out, which is not an exclusion of nought.
  static ExcludedSuppliers? from(Object? node) {
    if (node is! Map) return null;

    final block = mapOf(node);

    return ExcludedSuppliers._(
      (block['documents'] as num?)?.toInt() ?? 0,
      Metric.from(block['amount']),
      block['reason'] as String?,
      block['reason_ar'] as String?,
    );
  }

  final int documents;

  /// What they add up to, which may be missing while the count is not.
  final Metric amount;

  final String? reason;
  final String? reasonAr;
}
