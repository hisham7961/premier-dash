/// `GET /legal/entities/{id}/tax-settlements`: what each authority is owed for a period, and what
/// was paid.
///
/// Two authorities are never owed one sum, so nothing here is added up. A liability goes when it is
/// paid or by a recorded event, and by nothing else.
library;

import 'json.dart';
import 'metric.dart';
import 'papers.dart' show Json, rowsOf;

/// One tax, in one place, for one period.
class TaxBalance {
  const TaxBalance(this.row);

  static List<TaxBalance> all(Json data) => [
    for (final row in rowsOf(data['balances'])) TaxBalance(row),
  ];

  final Json row;

  Metric get due => Metric.from(row['due']);
  Metric get paid => Metric.from(row['paid']);
  Metric get outstanding => Metric.from(row['outstanding']);
  Metric get givenBack => Metric.from(row['given_back']);
  Metric get awaited => Metric.from(row['awaited']);

  /// Penalties and interest on it, and what was reversed, cancelled or settled another way.
  Metric get charged => Metric.from(row['charged']);
  Metric get removed => Metric.from(row['removed']);

  /// What it comes to beyond the entry the books hold open for it, where that is something.
  Metric? get beyondBooks => row['beyond_books'] == null ? null : Metric.from(row['beyond_books']);

  /// The day what is left has to be paid: an assessment or a penalty can move it.
  String? get dueOn => (row['owed_on'] ?? row['due_on']) as String?;

  /// On record, estimated, settled or owed back: `{key, label, label_ar}`.
  Json? get kind => mapOrNull(row['kind']);
  Json? get filing => mapOrNull(row['filing']);

  /// The entry of the books that carries it, where somebody named one.
  Json? get entry => mapOrNull(row['in_books']);

  /// Said to be paid with nothing that shows it, which is taken off nothing.
  Metric? get saidPaid => row['said_paid'] == null ? null : Metric.from(row['said_paid']);

  /// What was charged on an estimated tax, which is owed whatever the tax itself comes to.
  Metric? get charge => row['charge'] == null ? null : Metric.from(row['charge']);

  /// Open entries of the books that may be this tax, and that nobody has said are.
  List<Json> get offered => rowsOf(row['entries_offered']);

  /// There is something left to pay. A balance nobody can work out is not one of nought.
  bool get owes {
    final left = outstanding.isAvailable ? outstanding.decimal : null;

    return left != null && !left.isZero && !left.negative;
  }

  /// Not of an earlier period that nothing is recorded about: nobody can say that it was late.
  bool lateOn(String day) =>
      owes && mapOf(row['duty'])['untold'] != true && dueOn != null && dueOn!.compareTo(day) < 0;
}

/// How a period stands: what is owed, or why nobody can say. Never a sum.
enum Owing { none, owed, unknown, settled }

class TaxStandings {
  const TaxStandings._(this.standing, this.owed, this.late, this.unknown, this.someEnded);

  factory TaxStandings.of(List<TaxBalance> balances, {required String today}) {
    final owed = balances.where((one) => one.owes).length;
    final unknown = balances.where((one) => !one.outstanding.isAvailable).length;

    return TaxStandings._(
      balances.isEmpty
          ? Owing.none
          : owed > 0
          ? Owing.owed
          : unknown == balances.length
          ? Owing.unknown
          : Owing.settled,
      owed,
      balances.where((one) => one.lateOn(today)).length,
      unknown,
      balances.any((one) => one.removed.isAvailable),
    );
  }

  final Owing standing;

  /// How many taxes something is left to pay on, and how many of those are past their day.
  final int owed;
  final int late;

  /// How many are not known, which are said beside whatever is.
  final int unknown;

  /// Some of what is no longer owed was ended by a document and not by a payment.
  final bool someEnded;
}

/// Where an entry of a register stands. Only one that is [carried] counts.
enum EntryStanding { proposed, carried, replaced, rejected, withdrawn, released }

/// One entry of a register: a credit, a provision, or the taxable result of a period.
class RegisterEntry {
  const RegisterEntry(this.row);

  static List<RegisterEntry> all(Object? rows) => [
    for (final row in rowsOf(rows)) RegisterEntry(row),
  ];

  final Json row;

  Metric get figure => Metric.from(row['amount'] ?? row['result']);

  /// `{id, status}` of the approval its next step waits for.
  Json? get approval => mapOrNull(row['approval']);

  /// Somebody named the paper that shows it.
  bool get hasPaper =>
      row['paper'] != null || row['evidence_kind'] != null || row['evidence_is_referenced'] == true;

  EntryStanding get standing => row['is_carried'] == true
      ? EntryStanding.carried
      : row['superseded_by_id'] != null
      ? EntryStanding.replaced
      : switch (row['status']) {
          'rejected' => EntryStanding.rejected,
          'withdrawn' => EntryStanding.withdrawn,
          'released' => EntryStanding.released,
          // An approved one that is not carried has been left behind by another.
          'approved' => EntryStanding.replaced,
          _ => EntryStanding.proposed,
        };
}
