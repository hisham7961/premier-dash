/// What the pages about the guardrails work out for themselves: the web's `lib/guardrails.js`.
/// Everything that decides is the server's. This only sorts, groups and offers.
library;

import '../l10n/strings.dart';
import 'json.dart';
import 'papers.dart';

/// The words the guardrails are written in, as the server has them.
///
/// It writes them into the reasons it gives, so a second copy here could only come to say something
/// else.
class GuardrailWords {
  GuardrailWords(Json answer)
    : _all = mapOf(answer['data']),
      _sentences = mapOf(mapOf(answer['meta'])['sentences']);

  final Json _all;
  final Json _sentences;

  /// What stands for a code: `word(strings, 'effect', 'held')`.
  String word(Strings strings, String kind, Object? code) =>
      labelOf(strings, mapOf(mapOf(_all['words'])[kind])['$code'], '');

  /// The same, or null where there is no code, or no word for it.
  String? maybe(Strings strings, String kind, Object? code) => switch (word(strings, kind, code)) {
    '' => null,
    final said => said,
  };

  String operation(Strings strings, Object? key) => labelOf(
    strings,
    rowsOf(_all['operations']).where((row) => row['key'] == key).firstOrNull,
    '',
  );

  /// What was tried, by name where it has one, and by its kind where it has none.
  String subject(Strings strings, Json decision) =>
      labelOf(strings, decision['what'], operation(strings, decision['operation']));

  String sentence(Strings strings, String key) => labelOf(strings, _sentences[key], '');

  /// A kind of word as things to choose from, in the order the server gives them.
  List<(String, String, String?)> choices(Strings strings, String kind) => [
    for (final code in mapOf(mapOf(_all['words'])[kind]).keys)
      (code, word(strings, kind, code), null),
  ];

  List<(String, String, String?)> operations(Strings strings) => [
    for (final row in rowsOf(_all['operations']))
      ('${row['key']}', labelOf(strings, row, ''), null),
  ];

  /// How long a release of this kind may last, in hours.
  int longest(String kind) => (mapOf(_all['longest_release_hours'])[kind] as num?)?.toInt() ?? 0;
}

/// What could happen to an operation, the firmest first, which is the order a reader needs.
const _outcomes = ['blocked', 'held', 'released', 'warned', 'proceeded'];

/// Counts by outcome in that order, without the ones that are nought.
List<(String, int)> countsOf(Object? counts) => [
  for (final code in _outcomes)
    if (mapOf(counts)[code] case final num n when n > 0) (code, n.toInt()),
];

/// Operations that wait, under the sentence each group waits for.
class HoldGroup {
  HoldGroup(Json first)
    : operation = '${first['operation']}',
      reason = {'en': first['reason_en'], 'ar': first['reason_ar']};

  final String operation;
  final Json reason;
  final holds = <Json>[];
}

/// One policy over one record stops many people, and the same sentences beside each of them is a
/// page of reasons with the names lost in it. The groups keep the order they came in, so the one
/// that has waited longest stays first.
List<HoldGroup> byReason(List<Json> holds) {
  final groups = <String, HoldGroup>{};

  for (final hold in holds) {
    final key = '${hold['operation']}|${mapOf(hold['policy'])['version_id']}|${hold['reason_en']}';
    groups.putIfAbsent(key, () => HoldGroup(hold)).holds.add(hold);
  }

  return groups.values.toList();
}

/// How many of a standing's operations would meet each outcome, as the counts above.
Json outcomesOf(List<Json> operations) {
  final counts = <String, int>{};
  for (final answer in operations.expand((one) => rowsOf(one['answers']))) {
    counts.update('${answer['effect']}', (n) => n + 1, ifAbsent: () => 1);
  }

  return counts;
}

/// What this reader may answer, the narrowest first. `may` is the server's word on each.
List<String> answersTo(Json decision) {
  final may = mapOf(decision['may']);
  final release = may['release'] == true && decision['asked'] is Map;

  return [
    if (release) 'release',
    if (may['override'] == true) 'override',
    if (may['correct'] == true) 'correction',
    if (may['emergency'] == true) 'emergency',
    if (release) 'refuse',
  ];
}

/// Long enough to be kept with a decision as the reason for it. The server asks for the same.
bool isAReason(String? text) => (text ?? '').trim().length >= 10;

/// The lengths offered for a release that may last this many hours, the longest allowed included.
List<int> lengthsUpTo(int hours) => [
  for (final length in const [1, 4, 8, 24, 72, 168, 336, 720])
    if (length <= hours) length,
];

/// The four situations a policy says beforehand what it does in, by the name each is kept under.
const situations = {
  'on_missing_evidence': 'missing_evidence',
  'on_stale_rule': 'stale_rule',
  'on_integration_unavailable': 'integration_unavailable',
  'on_outage': 'outage',
};
