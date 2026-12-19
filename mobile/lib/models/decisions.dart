/// My decisions — قراراتي. V3 §29 on the handset.
///
/// The findings an owner saved, or gave themselves a date for. What is kept here is the
/// finding's IDENTITY — which detector, about what, over which period and scope — and not its
/// figures. Opening one measures the period again, so nothing on this screen is a stale copy
/// of a number, and the server says so in a sentence this model carries.
///
/// A follow-up with no date is not an overdue follow-up. The two are sorted apart and read
/// apart, because "come back to this sometime" and "you are late" are different statements.
library;

import 'json.dart';

class SavedDecision {
  const SavedDecision({
    required this.id,
    required this.kind,
    required this.state,
    this.subject,
    this.subjectName,
    this.note,
    this.followUpOn,
    this.periodStart,
    this.periodEnd,
    this.companies = const [],
    this.fingerprint,
    this.decidedAt,
  });

  final int id;

  /// The detector: `revenue_shift`, `excess_inventory`, and so on.
  final String kind;

  /// `saved`, `follow_up` or `dismissed`.
  final String state;

  /// Which product, customer or supplier it was about, where it was about one.
  final String? subject;
  final String? subjectName;

  final String? note;

  /// The date the owner set. Null means a follow-up without one.
  final String? followUpOn;

  final String? periodStart;
  final String? periodEnd;
  final List<int> companies;

  /// The server's identity for the finding. A decision is filed against this rather than
  /// against a row of figures, which is how the same finding is recognised later.
  final String? fingerprint;
  final String? decidedAt;

  bool get isFollowUp => state == 'follow_up';

  bool get hasDate => (followUpOn ?? '').isNotEmpty;

  /// Whether the date the owner gave themselves has passed. A follow-up with no date is never
  /// overdue — it was never due.
  bool isOverdue(DateTime today) {
    final on = DateTime.tryParse(followUpOn ?? '');
    return on != null && on.isBefore(DateTime(today.year, today.month, today.day));
  }

  factory SavedDecision.from(Map<String, dynamic> map) => SavedDecision(
    id: (map['id'] as num?)?.toInt() ?? 0,
    kind: '${map['kind'] ?? ''}',
    state: '${map['state'] ?? ''}',
    subject: map['subject']?.toString(),
    subjectName: map['subject_name']?.toString(),
    note: map['note']?.toString(),
    followUpOn: map['follow_up_on']?.toString(),
    periodStart: mapOf(map['period'])['start']?.toString(),
    periodEnd: mapOf(map['period'])['end']?.toString(),
    companies: [
      for (final raw in listOf(map['companies']))
        if (raw case final num id) id.toInt(),
    ],
    fingerprint: map['fingerprint']?.toString(),
    decidedAt: map['decided_at']?.toString(),
  );
}

/// Everything filed, with the sentence that keeps it from being read as a snapshot.
class DecisionBook {
  const DecisionBook({this.decisions = const [], this.counts = const {}, this.note, this.noteAr});

  final List<SavedDecision> decisions;

  /// How many are in each state, as the server counted them.
  final Map<String, int> counts;

  final String? note;
  final String? noteAr;

  String? noteText(bool arabic) => arabic ? (noteAr ?? note) : note;

  /// The ones with a date to come back to, soonest first, and the dateless follow-ups after
  /// them rather than among them.
  List<SavedDecision> get followUps {
    final dated = decisions.where((d) => d.isFollowUp && d.hasDate).toList()
      ..sort((a, b) => (a.followUpOn ?? '').compareTo(b.followUpOn ?? ''));
    final undated = decisions.where((d) => d.isFollowUp && !d.hasDate).toList();
    return [...dated, ...undated];
  }

  /// Everything else that was filed, newest first.
  List<SavedDecision> get saved {
    final rows = decisions.where((d) => !d.isFollowUp).toList()
      ..sort((a, b) => (b.decidedAt ?? '').compareTo(a.decidedAt ?? ''));
    return rows;
  }

  factory DecisionBook.from(Map<String, dynamic> body) {
    final meta = mapOf(body['meta']);

    return DecisionBook(
      decisions: listOf(body['data']).map((raw) => SavedDecision.from(mapOf(raw))).toList(),
      counts: {
        for (final entry in mapOf(meta['counts']).entries)
          entry.key: (entry.value as num?)?.toInt() ?? 0,
      },
      note: meta['note']?.toString(),
      noteAr: meta['note_ar']?.toString(),
    );
  }
}
