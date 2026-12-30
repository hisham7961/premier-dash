/// What needs the owner's attention this period, and what could not be looked at.
///
/// Every finding here was computed on the server by a detector, from figures the metric
/// registry measured. Nothing is re-derived on the handset: the title, the sentence and the
/// figures all arrive written, in the reader's own language, because a phone that formatted
/// a Kuwaiti dinar its own way would be a second opinion about money.
///
/// The answer has three parts and a screen needs all three. `insights` is what was found.
/// `unavailable` is what could not be checked and why. `withheld` is what this reader's
/// permissions do not open. An empty list with those two empty means *nothing is wrong*; an
/// empty list with entries in them means *we did not look*, and the two must never render
/// the same way.
library;

import 'json.dart';

class Insight {
  const Insight({
    required this.kind,
    required this.severity,
    required this.direction,
    required this.title,
    required this.body,
    required this.method,
    required this.figures,
    this.route,
    this.query = const {},
    this.subject,
    this.fingerprint,
    this.periodStart,
    this.periodEnd,
    this.companyIds = const [],
    this.decision,
  });

  /// The detector that produced it: `revenue_shift`, `receivables_growth`, and so on.
  final String kind;

  /// 'urgent' | 'notable' | 'informational', as the API states it.
  final String severity;

  /// 'up' | 'down' | 'flat'. Shown as an arrow *and* a word, never as colour alone.
  final String direction;

  final String title;
  final String body;

  /// How the finding was decided — the arithmetic, in a sentence. Hidden until asked for,
  /// never absent: a figure whose method cannot be read is a figure on trust.
  final String method;

  /// Label to written value, in the order the detector put them. Already carrying their
  /// units and their thousands.
  final List<({String key, String value})> figures;

  final String? route;
  final Map<String, dynamic> query;

  /// Which product, customer or supplier the finding is about, where it is about one. Part of
  /// the finding's identity, so a decision about one product is not a decision about another.
  final String? subject;

  /// The server's own identity for this finding — detector, subject, period and scope, hashed.
  /// A decision is filed against it, which is how the same finding is recognised next week
  /// when its figures have moved.
  final String? fingerprint;

  final String? periodStart;
  final String? periodEnd;

  /// The companies the finding was computed over. Sent back with a decision so the server can
  /// check the scope is still one this reader may decide about.
  final List<int> companyIds;

  /// What the owner has already decided about this finding, where they have.
  final InsightDecision? decision;

  bool get isUrgent => severity == 'urgent';

  /// Whose budget a finding is about, which the server writes before the sentence and a colon. It is a name of the
  /// books, often in the other script, and is read under the sentence and not in it.
  String? get whose {
    final at = kind == 'budget_variance' ? title.lastIndexOf(': ') : -1;

    return at < 1 ? null : title.substring(0, at);
  }

  /// [title] without the name before it.
  String get finding => whose == null ? title : title.substring(whose!.length + 2);

  factory Insight.from(Map<String, dynamic> map) {
    final where = map['where'];
    final figures = map['figures'];

    return Insight(
      kind: '${map['kind'] ?? ''}',
      severity: '${map['severity'] ?? 'informational'}',
      direction: '${map['direction'] ?? 'flat'}',
      title: '${map['title'] ?? ''}',
      body: '${map['body'] ?? ''}',
      method: '${map['method'] ?? ''}',
      figures: figures is Map
          ? [
              for (final entry in figures.entries)
                // A null figure is one the detector could not fill, and an identifier is
                // plumbing for the drilldown rather than evidence for the reader.
                if (entry.value != null && entry.value is! Map && entry.value is! List)
                  (key: '${entry.key}', value: '${entry.value}'),
            ]
          : const [],
      route: where is Map && where['route'] != null ? '${where['route']}' : null,
      query: where is Map && where['query'] is Map ? mapOf(where['query']) : const {},
      subject: map['subject']?.toString(),
      fingerprint: map['fingerprint']?.toString(),
      periodStart: mapOf(map['period'])['start']?.toString(),
      periodEnd: mapOf(map['period'])['end']?.toString(),
      companyIds: [
        for (final raw in listOf(map['companies']))
          if ((raw is Map ? raw['id'] : raw) case final num id) id.toInt(),
      ],
      decision: map['decision'] == null ? null : InsightDecision.from(mapOf(map['decision'])),
    );
  }
}

/// What the owner decided about a finding, as the finding itself reports it.
class InsightDecision {
  const InsightDecision({required this.state, this.note, this.followUpOn, this.decidedAt});

  /// `saved`, `follow_up` or `dismissed`.
  final String state;
  final String? note;

  /// The date the owner gave themselves. Null is a follow-up without one, which is a
  /// different thing from an overdue one.
  final String? followUpOn;
  final String? decidedAt;

  factory InsightDecision.from(Map<String, dynamic> map) => InsightDecision(
    state: '${map['state'] ?? ''}',
    note: map['note']?.toString(),
    followUpOn: map['follow_up_on']?.toString(),
    decidedAt: map['decided_at']?.toString(),
  );
}

/// A check that started and could not finish, with the reason in both languages.
class InsightGap {
  const InsightGap({required this.kind, required this.reason, required this.said});

  final String kind;

  /// 'metric_unavailable', 'too_little_history', 'not_synced', … — a code a screen can
  /// branch on if it ever needs to, next to a sentence it can simply print.
  final String reason;

  final Map<String, String> said;

  String explain(String locale) => said[locale] ?? said['en'] ?? '';
}

class InsightsAnswer {
  const InsightsAnswer({
    required this.insights,
    required this.unavailable,
    required this.withheld,
    required this.ran,
    required this.urgent,
    required this.notable,
    required this.state,
    this.currency,
  });

  final List<Insight> insights;
  final List<InsightGap> unavailable;

  /// Detectors this reader's role does not open, by kind. Named rather than hidden: a
  /// shorter list than the owner's is a fact about the role, not about the business.
  final List<String> withheld;

  /// How many detectors ran at all.
  final int ran;

  /// Counted over what came back, so a ledger built from these can never contradict the
  /// list beside it.
  final int urgent;
  final int notable;

  /// 'ok' | 'nothing_found' | 'no_companies'.
  final String state;

  final String? currency;

  /// Checks that ran to completion: the ones entitled to speak for the period. One that
  /// could not finish proves nothing either way, so it is not counted among them.
  int get completed => (ran - unavailable.length).clamp(0, ran);

  bool get quiet => insights.isEmpty && completed > 0;

  bool get noCompanies => state == 'no_companies';

  factory InsightsAnswer.from(Map<String, dynamic> body) {
    final meta = mapOf(body['meta']);
    final counts = mapOf(meta['counts']);
    final gaps = mapOf(meta['unavailable']);

    return InsightsAnswer(
      insights: ((body['data'] as List?) ?? const [])
          .whereType<Map>()
          .map((row) => Insight.from(row.cast<String, dynamic>()))
          .toList(),
      unavailable: [
        for (final entry in gaps.entries)
          if (entry.value is Map)
            InsightGap(
              kind: entry.key,
              reason: '${mapOf(entry.value)['reason'] ?? 'unavailable'}',
              said: {
                for (final said in mapOf(mapOf(entry.value)['said']).entries)
                  said.key: '${said.value}',
              },
            ),
      ],
      withheld: ((meta['withheld'] as List?) ?? const []).map((kind) => '$kind').toList(),
      ran: ((meta['ran'] as List?) ?? const []).length,
      urgent: counts['urgent'] is int ? counts['urgent'] as int : 0,
      notable: counts['notable'] is int ? counts['notable'] as int : 0,
      state: '${meta['state'] ?? 'ok'}',
      currency: meta['currency'] == null ? null : '${meta['currency']}',
    );
  }
}
