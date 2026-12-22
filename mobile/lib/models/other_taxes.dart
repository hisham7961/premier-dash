/// `GET /legal/entities/{id}/other-taxes`: the taxes that are not the sales tax.
///
/// Most of them cannot be worked out from this platform's records, and the server says so by name.
/// What is here keeps that legible on the way to the screen: a row for every tax, whether or not
/// there is a figure in it, and a word for how far each one gets.
library;

import 'json.dart';
import 'metric.dart';

/// The taxes the endpoint answers, in the order they are read.
///
/// A fixed list and not the payload's own keys: a tax missing from a screen reads as a tax with
/// nothing owed, so one the server left out is a row that says so.
const otherTaxes = <String>['withholding', 'payroll', 'customs', 'corporate_income'];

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

/// What the credits on the register do to an estimate.
class TaxCredits {
  const TaxCredits._(this.applied, this.after, this.unused);

  static TaxCredits? from(Object? node) {
    final credits = mapOf(node);
    final held = [
      'counted',
      'review_required',
      'excluded',
    ].any((list) => listOf(credits[list]).isNotEmpty);

    return held
        ? TaxCredits._(
            Metric.from(credits['credits_applied']),
            Metric.from(credits['liability_after_credits']),
            Metric.from(credits['credit_unused']),
          )
        : null;
  }

  final Metric applied;
  final Metric after;
  final Metric unused;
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
