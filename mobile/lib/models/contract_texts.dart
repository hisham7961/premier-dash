/// A contract while it is being written: its clauses as fields on a screen and as they are sent, the
/// places it leaves open, and the one thing to do next.
///
/// The rules are the web's (`contractTexts.js` in `resources/js/lib`), so that both clients offer the
/// same thing at the same moment. Whose words a clause is in is worked out by the server from the
/// version before, so nothing here sends it.
library;

import 'dart:convert';

import '../l10n/strings.dart';
import 'json.dart';
import 'papers.dart';

/// A name in square brackets is a place nobody has filled. The server reads them the same way.
final _place = RegExp(r'\[[^\[\]\r\n]{1,120}\]', unicode: true);

/// Words in pieces, each an open place or not.
List<({String words, bool open})> atOpenPlaces(String words) {
  final pieces = <({String words, bool open})>[];
  var at = 0;

  for (final found in _place.allMatches(words)) {
    if (found.start > at) pieces.add((words: words.substring(at, found.start), open: false));
    pieces.add((words: found[0]!, open: true));
    at = found.end;
  }
  if (at < words.length) pieces.add((words: words.substring(at), open: false));

  return pieces;
}

/// The languages a text is written in, the reader's own first where it is one of them.
List<String> writtenIn(Strings strings, Object? language) => switch (language) {
  'both' => strings.isArabic ? const ['ar', 'en'] : const ['en', 'ar'],
  _ => ['$language'],
};

/// The heading and the words of a saved clause in one language.
({String? heading, String? words}) clauseIn(Json clause, String language) => language == 'ar'
    ? (heading: clause['heading_ar'] as String?, words: clause['text_ar'] as String?)
    : (heading: clause['heading'] as String?, words: clause['text'] as String?);

/// Nothing stands under its heading in any language of the text.
bool isUnwritten(Json clause) => clause['text'] == null && clause['text_ar'] == null;

/// One clause while somebody is writing it.
class ClauseDraft {
  ClauseDraft({
    this.key,
    this.heading = '',
    this.headingAr = '',
    this.text = '',
    this.textAr = '',
    this.rule,
  });

  factory ClauseDraft.saved(Json row) => ClauseDraft(
    key: row['key'] as String?,
    heading: '${row['heading'] ?? ''}',
    headingAr: '${row['heading_ar'] ?? ''}',
    text: '${row['text'] ?? ''}',
    textAr: '${row['text_ar'] ?? ''}',
    rule: switch (mapOrNull(row['rests_on'])) {
      final rule? => '${rule['rule_version_id']}',
      null => null,
    },
  );

  /// The clauses of a saved version, to change. A text with none starts with one to fill in.
  static List<ClauseDraft> opened(Object? clauses) {
    final held = [for (final row in rowsOf(clauses)) ClauseDraft.saved(row)];

    return held.isEmpty ? [ClauseDraft()] : held;
  }

  /// The server's own. One added on this page has none yet.
  final String? key;
  String heading;
  String headingAr;
  String text;
  String textAr;

  /// The number of the version of a rule it rests on.
  String? rule;

  static String? _orNone(String words) => words.trim().isEmpty ? null : words.trim();

  /// As the server takes it.
  Json get written => {
    'key': ?key,
    'heading': _orNone(heading),
    'heading_ar': _orNone(headingAr),
    'text': _orNone(text),
    'text_ar': _orNone(textAr),
    'rule_version_id': int.tryParse(rule ?? ''),
  };
}

/// The clauses as they would be sent, to tell what is on screen from what was opened.
String clausesOut(List<ClauseDraft> clauses) =>
    jsonEncode([for (final clause in clauses) clause.written]);

/// The usual headings of a kind of contract as clauses to send, with nothing written under them.
List<Json> headingsOf(Json words, Object? type, Object? language) => [
  for (final heading in rowsOf(mapOf(words['headings'])['$type']))
    {
      if (language != 'ar') 'heading': heading['name'],
      if (language != 'en') 'heading_ar': heading['name_ar'],
    },
];

// ─── Open places ───

/// What an open place is called. One the business named itself has the one name it was given.
String placeName(Strings strings, Json place) =>
    labelOf(strings, place['called'], '${place['name']}');

/// The open places as one reader looks for them. What nobody knows by a name of its own is written once in each language of
/// a contract, and where the two lists are as long as each other they are the same places: each then stands once, as it is
/// called in the language that is read. Where one of them has more, all of them are named.
List<Json> placesRead(Strings strings, List<Json> places) {
  bool isAlone(Json place, String language) =>
      place['key'] == null &&
      listOf(place['languages']).length == 1 &&
      listOf(place['languages']).single == language;
  final (here, there) = strings.isArabic ? ('ar', 'en') : ('en', 'ar');
  final others = places.where((place) => isAlone(place, there)).length;

  return others == places.where((place) => isAlone(place, here)).length
      ? [
          for (final place in places)
            if (!isAlone(place, there)) place,
        ]
      : places;
}

/// The places still open, each by its name.
List<String> openPlaces(Strings strings, Json text) => [
  for (final place in placesRead(strings, rowsOf(mapOf(text['open'])['places'])))
    named(placeName(strings, place)),
];

/// What was typed for each place, as the server takes it. The field of a place is named after where
/// it stands among them.
List<Json> typedPlaces(Json text, Json answers) {
  String? typed(String name) => ClauseDraft._orNone('${answers[name] ?? ''}');

  return [
    for (final (at, place) in rowsOf(mapOf(text['open'])['places']).indexed)
      if ((typed('p$at'), typed('p${at}_ar')) case final said
          when said.$1 != null || said.$2 != null)
        {'name': place['name'], 'value': said.$1, 'value_ar': said.$2},
  ];
}

// ─── What to do next ───

/// How much the state of a text wants attention. Null where it says nothing of the kind.
enum ContractTone { waits, stands, sentBack }

ContractTone? toneOfText(Json text) => switch (text['state']) {
  'awaiting_approval' => ContractTone.waits,
  'approved' || 'signed' => ContractTone.stands,
  'refused' => ContractTone.sentBack,
  _ => null,
};

/// It came to a signed contract, or to nothing.
bool isEnded(Json text) => const {'signed', 'put_aside'}.contains(text['state']);

/// The one thing to do about a text next.
enum ContractStep { decide, fill, write, ask, signed, draft }

/// Null where it waits for somebody else, or for nothing.
ContractStep? contractStep(Json text) {
  if (text['state'] == 'awaiting_approval') {
    return mapOf(text['approval'])['may_decide'] == true ? ContractStep.decide : null;
  }
  if (text['may_write'] != true) return null;
  if (text['state'] == 'approved') {
    return text['kind'] == 'draft' ? ContractStep.signed : ContractStep.draft;
  }
  if (text['state'] == 'refused') return ContractStep.write;

  final lacks = {for (final one in rowsOf(text['in_the_way'])) one['key']};
  if (lacks.contains('open_places')) return ContractStep.fill;
  if (lacks.contains('unwritten')) return ContractStep.write;

  return lacks.isEmpty ? ContractStep.ask : null;
}
