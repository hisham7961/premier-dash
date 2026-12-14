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

  bool get isUrgent => severity == 'urgent';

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
      query: where is Map && where['query'] is Map
          ? (where['query'] as Map).cast<String, dynamic>()
          : const {},
    );
  }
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
    final meta = (body['meta'] as Map?)?.cast<String, dynamic>() ?? const {};
    final counts = (meta['counts'] as Map?)?.cast<String, dynamic>() ?? const {};
    final gaps = (meta['unavailable'] as Map?)?.cast<String, dynamic>() ?? const {};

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
              reason: '${(entry.value as Map)['reason'] ?? 'unavailable'}',
              said: {
                for (final said in (((entry.value as Map)['said'] as Map?) ?? const {}).entries)
                  '${said.key}': '${said.value}',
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
