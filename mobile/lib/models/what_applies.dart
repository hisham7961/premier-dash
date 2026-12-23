/// What a page says about the answers the rules gave, from the counts the server sends.
///
/// The rules are the web's (`resources/js/lib/whatApplies.js`), so that a company nobody has gone
/// through is never shown as one that owes nothing on either.
library;

import '../core/formats.dart';
import '../l10n/strings.dart';
import 'compliance.dart' show Signal;
import 'duties.dart';
import 'json.dart';
import 'papers.dart';

/// Every answer but the one a page leads with, in the order that asks for attention first.
const otherAnswers = ['unknown', 'exempt', 'no'];

Signal answerSignal(Object? answer) => switch (answer) {
  'yes' => Signal.info,
  'exempt' => Signal.positive,
  'unknown' => Signal.warning,
  _ => Signal.none,
};

/// When a company was last gone through. One nobody has gone through says that, and one whose last
/// time broke off says so beside the last that did not: the counts are from that one.
String goneThrough(Strings strings, Json? pass) {
  if (pass == null) return strings('legal.applies.notYet');

  final last = switch (pass['finished_at']) {
    final String ended => named(Formats(strings.locale.languageCode).dateTime(ended)),
    _ => null,
  };
  if (const {'failed', 'refused'}.contains(mapOf(pass['state'])['code'])) {
    return last == null
        ? strings('legal.applies.brokeOff')
        : strings('legal.applies.brokeOffAfter', {'when': last});
  }

  return last ?? strings('legal.applies.goingThrough');
}

/// Nothing is known of a company nobody has gone through to the end, so its noughts are not counts.
bool isGoneThrough(Json? pass) => pass?['finished_at'] != null;

/// Who put a duty there and how, for one that a rule did not find by itself. Null for one a rule did.
String? cameBy(Strings strings, Json duty) {
  final how = mapOf(duty['how_it_came']);
  if (how.isEmpty || how['code'] == 'found_by_a_rule') return null;

  return together(strings, [
    saidOf(strings, how),
    if (duty['recorded_by'] != null) named(duty['recorded_by']),
  ]);
}

/// What the rules behind a duty were told, each once. What they were not told is among what is
/// missing, with the way to where it is recorded.
List<Json> factsTold(Json duty) => {
  for (final rule in rowsOf(duty['rules']))
    for (final fact in rowsOf(rule['facts']))
      if (fact['answer'] != 'unknown')
        '${mapOf(fact['text'])['en']}${mapOf(fact['because'])['en']}': fact,
}.values.toList();
