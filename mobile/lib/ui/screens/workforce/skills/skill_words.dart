/// How a skill is told on more than one page, and how the library is narrowed. It is one answer, so it is
/// narrowed here and nothing is asked again.
library;

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../parts/states.dart';

/// The shelves of the library in their order. One this app does not know comes after them.
const skillShelves = ['finance', 'trade', 'law', 'strategy', 'connected', 'work'];
const skillEffects = ['none', 'draft', 'task', 'notice'];

const _told = {
  'something_is_missing': 'missing',
  'not_permitted': 'refused',
  'its_piece_is_not_there': 'elsewhere',
  'waits_for_review': 'waiting',
  'changed_since_review': 'waiting',
  'did_not_pass': 'failed',
  'skill_is_off': 'off',
};

/// The state of a skill of an office (`ready`) or of the library (`on`), as `StateOf.skill` tells it. A reason
/// this app does not know is told as not known, and never as ready.
String standingOf(Json skill) => (skill['ready'] ?? skill['on']) == true
    ? (skill.containsKey('ready') ? 'ready' : 'on')
    : _told[skill['why']] ?? 'unknown';

/// What a reader narrows by: what they could mend, what somebody else would have to give, and what is not on.
const skillStands = <String, Set<String>>{
  'ready': {'ready'},
  'missing': {'missing', 'elsewhere', 'unknown'},
  'refused': {'refused'},
  'closed': {'waiting', 'failed', 'off'},
};

bool standsAmong(Json skill, String? stands) =>
    stands == null || (skillStands[stands]?.contains(standingOf(skill)) ?? true);

final _marks = RegExp('[\u0300-\u036f\u064b-\u0652\u0640]');

/// Without marks and small letters, so that a word is found as it is typed.
String plainWords(Object? text) =>
    '${text ?? ''}'.replaceAll(_marks, '').replaceAll(RegExp('[أإآ]'), 'ا').toLowerCase();

/// Whether each word of [typed] stands in one of [texts].
bool saysAll(String? typed, Iterable<Object?> texts) {
  final words = plainWords(typed).split(RegExp(r'\s+')).where((word) => word.isNotEmpty);
  final held = [for (final text in texts) plainWords(text)];

  return words.every((word) => held.any((text) => text.contains(word)));
}

/// Nothing but the usual is to be said of it: it reads, costs nothing, and is looked at by the automatic checks.
List<String> unusualOf(Strings strings, Json skill) {
  String word(String key, [Map<String, Object?>? args]) => strings('workforce.skills.$key', args);

  return [
    if (skill['effect'] != 'none') '${word('terms.leaves')}: ${word('leaves.${skill['effect']}')}',
    if (skill['cost'] != 'none') word('list.costs', {'what': word('costs.${skill['cost']}')}),
    if (!const {'none', 'checks'}.contains(skill['review']))
      word('list.looks', {'who': word('looks.${skill['review']}')}),
  ];
}

/// How a skill stands as the mark of the kit: nothing is news where it can be used.
NewsMark skillMark(Strings strings, String standing) => NewsMark(
  stateWord(strings, StateOf.skill, standing),
  news: switch (standing) {
    'ready' || 'on' => News.good,
    'failed' => News.critical,
    'missing' || 'waiting' => News.watch,
    _ => News.calm,
  },
);
