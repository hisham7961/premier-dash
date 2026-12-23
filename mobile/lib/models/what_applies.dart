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

/// One company in one place: how many duties an activity brings it there. Without [counts] no approved
/// rule names the activity in any of [places], and [research] says whether anything is held about it.
typedef ActivityLine = ({
  Json company,
  List<Json> places,
  Json? counts,
  String? research,
  List<Json> asksAbout,
});

/// What one activity brings, over every company and place in view. The [code] is empty for what is
/// asked of every business, and null for what only asks about an activity nobody confirmed.
typedef BroughtBy = ({String? code, String title, List<ActivityLine> lines});

/// The activities in the order the web has them: what is asked of every business comes after them, and
/// what only asks about one nobody confirmed comes last.
List<BroughtBy> broughtByActivity(Strings strings, Json answer) {
  final rows = rowsOf(answer['data']);
  final meta = mapOf(answer['meta']);

  ActivityLine line(Json row) => (
    company: mapOf(row['company']),
    places: [...rowsOf(row['places']), ?mapOrNull(row['place'])],
    counts: mapOrNull(row['counts']),
    research: row['research'] as String?,
    asksAbout: rowsOf(row['activities']),
  );

  final theirs = <String, BroughtBy>{};
  for (final row in [
    ...rows.where((row) => row['is_confirmed'] == true),
    ...rowsOf(meta['activities_with_nothing_researched']),
  ]) {
    final code = '${row['activity_code']}';
    theirs
        .putIfAbsent(
          code,
          () => (code: code, title: saidOf(strings, row['activity']) ?? code, lines: []),
        )
        .lines
        .add(line(row));
  }

  return [
    ...theirs.values.toList()..sort((one, other) => one.title.compareTo(other.title)),
    (
      code: '',
      title: strings('legal.industries.group.regardless'),
      lines: [
        for (final row in rows)
          if (row['applies_regardless_of_activity'] == true) line(row),
      ],
    ),
    (
      code: null,
      title: strings('legal.applies.notConfirmed'),
      lines: [for (final row in rowsOf(meta['not_confirmed'])) line(row)],
    ),
  ].where((one) => one.lines.isNotEmpty).toList();
}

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
