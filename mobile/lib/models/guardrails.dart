/// What the pages about the guardrails work out for themselves: the web's `lib/guardrails.js`.
/// Everything that decides is the server's. This only sorts, groups and offers.
library;

import 'dart:convert';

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

  /// A kind of word as things to choose from, in the order the server gives them, or [codes] alone.
  List<(String, String, String?)> choices(Strings strings, String kind, [List<String>? codes]) => [
    for (final code in codes ?? mapOf(mapOf(_all['words'])[kind]).keys)
      (code, word(strings, kind, code), null),
  ];

  List<(String, String, String?)> operations(Strings strings) => [
    for (final row in rowsOf(_all['operations']))
      ('${row['key']}', labelOf(strings, row, ''), null),
  ];

  /// How long a release of this kind may last, in hours.
  int longest(String kind) => (mapOf(_all['longest_release_hours'])[kind] as num?)?.toInt() ?? 0;

  /// What a policy that does this may do in one of the four situations.
  List<String> behaviours(String mode, String situation) => [
    for (final code in listOf(mapOf(mapOf(_all['behaviours_allowed'])[mode])[situation])) '$code',
  ];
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

// ─── Writing a policy ───

/// What a policy does, in one word, and the two the server keeps it in.
const postures = {
  'observe': {'mode': 'advisory', 'advice': 'observe'},
  'warn': {'mode': 'advisory', 'advice': 'warn'},
  'hold': {'mode': 'approval', 'advice': 'observe'},
  'block': {'mode': 'enforcement', 'advice': 'observe'},
};

/// Whether a policy that does this ever keeps an operation from going ahead.
bool stops(Object? posture) => const {'hold', 'block'}.contains(posture);

/// A policy while it is written: a new one, or the next words of one there is.
///
/// Its answers are held by the names the server keeps them under, as the keys that were chosen. What
/// is not said is null.
class PolicyDraft {
  const PolicyDraft._(this.words, this.form, this.policy, this.said);

  /// Starts from what the policy is to say next or says now, and a new one from a policy that
  /// advises. [said] is what was answered already, where the lists are only asked for again.
  factory PolicyDraft(GuardrailWords words, Json form, {Json? policy, Json? said}) {
    final from =
        mapOrNull(policy?['proposed']) ??
        mapOrNull(policy?['in_force']) ??
        rowsOf(policy?['versions']).firstOrNull ??
        const <String, dynamic>{};

    return PolicyDraft._(
      words,
      form,
      policy,
      said ??
          {
            'posture': from['posture'] ?? 'warn',
            'trigger': from['trigger'] ?? 'on_finding',
            for (final name in const ['title', 'title_ar', 'rationale', 'escalate_after_hours'])
              name: from[name],
            // Nothing is stopped because something else is out of order, unless somebody says it
            // should be.
            for (final column in situations.keys) column: from[column] ?? 'proceed',
          },
    )._settled();
  }

  final GuardrailWords words;

  /// `GET /legal/guardrails/policy-form`: whose operations it can be about, and which rules.
  final Json form;

  /// The policy whose next words these are, or null.
  final Json? policy;
  final Json said;

  /// What it is about never changes: that would be another policy.
  bool get isNew => policy == null;
  Json get about => mapOf(policy?['about']);

  String get posture => '${said['posture']}';
  Object? get operation => isNew ? said['operation'] : about['operation'];

  /// A refusal needs something found, and what happens every time is not a finding.
  bool get mayLookAtNothing =>
      posture != 'block' &&
      const ['violation_type', 'severity', 'rule_version'].every((one) => about[one] == null);

  List<Json> get _rules => rowsOf(form['rule_versions']);

  /// The rules it can rest on or be narrowed to. Not every rule may refuse something.
  List<Json> get rules => [
    for (final rule in _rules)
      if (posture != 'block' || rule['may_refuse'] == true) rule,
  ];

  /// Why some of them cannot be chosen, once for each reason and not for each rule.
  List<Json> get rulesLeftOut => {
    for (final rule in _rules)
      if (rule['may_refuse'] != true)
        for (final why in rowsOf(rule['why_not'])) '${why['en']}': why,
  }.values.toList();

  /// What it would need before it could do this: `namesOperation`, `namesRule`, or nothing.
  String? needs(String posture) => stops(posture) && operation == null
      ? 'namesOperation'
      : posture == 'block' && !isNew && about['rule_version'] == null
      ? 'namesRule'
      : null;

  /// What it may do in one of the four situations, which follows from what it does.
  List<String> behaviours(String situation) =>
      words.behaviours('${postures[posture]?['mode']}', situation);

  /// How many hours it can wait before somebody else is asked, what it says now included.
  List<int> get lengths => {
    ...const [4, 8, 24, 48, 72, 168],
    ?int.tryParse('${said['escalate_after_hours'] ?? ''}'),
  }.toList()..sort();

  PolicyDraft answered(String name, Object? answer) =>
      PolicyDraft._(words, form, policy, {...said, name: answer})._settled();

  /// What an answer made impossible falls back to what asks nothing of anybody.
  PolicyDraft _settled() {
    // Stopping an operation is a decision about that operation, so it has to be named.
    if (stops(posture) && operation == null) return answered('posture', 'warn');

    return PolicyDraft._(words, form, policy, {
      ...said,
      if (!mayLookAtNothing) 'trigger': 'on_finding',
      if (!rules.any((rule) => '${rule['id']}' == said['legal_rule_version_id']))
        'legal_rule_version_id': null,
      for (final MapEntry(key: column, value: situation) in situations.entries)
        if (!behaviours(situation).contains(said[column])) column: 'proceed',
    });
  }

  /// What has to be chosen before it can be tried or proposed, and is not. Everything else that is
  /// missing the server says itself.
  String? get missing => !isNew
      ? null
      : said['whose'] == null
      ? 'whose'
      : posture == 'block' && said['legal_rule_version_id'] == null
      ? 'legal_rule_version_id'
      : null;

  /// What the form holds, as the server takes it. What a later choice made meaningless is left out
  /// instead of being sent and refused.
  Json get proposal {
    int? number(String name) => int.tryParse('${said[name] ?? ''}');
    final content = {
      ...?postures[posture],
      for (final name in ['trigger', 'title', 'title_ar', 'rationale', ...situations.keys])
        name: said[name],
      'escalate_after_hours': stops(posture) ? number('escalate_after_hours') : null,
    };
    if (!isNew) return content;

    final [kind, ...id] = '${said['whose'] ?? ''}'.split(':');
    // These say what has to have been found, and nothing has to be.
    final everyTime = said['trigger'] == 'every_time';

    return {
      'scope_kind': kind.isEmpty ? null : kind,
      'company_id': kind == 'company' ? int.tryParse(id.first) : null,
      'legal_entity_id': kind == 'legal_entity' ? int.tryParse(id.first) : null,
      'operation': said['operation'],
      'jurisdiction_id': number('jurisdiction_id'),
      'activity_code': said['activity_code'],
      'violation_type': everyTime ? null : said['violation_type'],
      'severity': everyTime ? null : said['severity'],
      'legal_rule_version_id': everyTime ? null : number('legal_rule_version_id'),
      ...content,
    };
  }

  /// What a trial of it depends on. What the words are called changes nothing about what they do.
  String get tried => jsonEncode({...proposal, 'title': null, 'title_ar': null, 'rationale': null});
}
