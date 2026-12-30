/// What the pages about official texts say in words, and what their forms send.
///
/// The rules are the web's (`resources/js/lib/legalSources.js`), so that both clients offer the
/// same thing at the same moment.
library;

import '../core/formats.dart';
import '../l10n/countries.dart';
import '../l10n/strings.dart';
import 'duties.dart';
import 'json.dart';
import 'papers.dart';

/// How a source stands, in the order that asks for somebody first.
const _urgency = ['withdrawn', 'out_of_reach', 'overdue', 'never_read', 'not_watched', 'current'];

int _waiting(Json source) => (source['undecided_changes'] as num?)?.toInt() ?? 0;

/// How many changed texts of these sources nobody has decided on.
int waitingIn(List<Json> sources) => sources.fold(0, (sum, row) => sum + _waiting(row));

String healthOf(Json source) => '${mapOf(source['health'])['code']}';

/// Sources with a change waiting, then those that cannot be relied on, then the rest by name.
List<Json> byUrgency(Strings strings, List<Json> sources) => [...sources]
  ..sort((a, b) {
    for (final apart in [
      (_waiting(b) > 0 ? 1 : 0) - (_waiting(a) > 0 ? 1 : 0),
      _urgency.indexOf(healthOf(a)) - _urgency.indexOf(healthOf(b)),
    ]) {
      if (apart != 0) return apart;
    }

    return (nameOf(strings, a) ?? '').compareTo(nameOf(strings, b) ?? '');
  });

/// "2 passages changed and 1 passage added". Where only fingerprints were compared, that they
/// differ.
String howItDiffers(Strings strings, Object? size) {
  int count(String what) => (mapOf(size)[what] as num?)?.toInt() ?? 0;
  final parts = [
    if (count('changed') case final n when n > 0) strings.plural('legal.change.changed', n),
    if (count('added') case final n when n > 0) strings.plural('legal.change.added', n),
    if (count('removed') case final n when n > 0) strings.plural('legal.change.removed', n),
  ];

  return parts.isEmpty
      ? strings('legal.change.differs')
      : Formats(strings.locale.languageCode).list(parts);
}

/// The days a text or a rule covers. One with no last day still applies.
String daysCovered(Strings strings, Object? from, Object? to) {
  if (from is! String) return strings('legal.source.noDay');
  final formats = Formats(strings.locale.languageCode);

  return to is String
      ? formats.range(from, to) ?? '—'
      : strings('legal.source.appliesFrom', {'date': named(formats.date(from))});
}

/// Who held a text beside the original, which one that was, and what they found.
String howCompared(Strings strings, Json comparison) {
  final place = comparison['compared_with'];
  final found = comparison['outcome'] == 'differs' ? 'foundDifferent' : 'comparedBy';

  return strings('legal.source.$found${place == null ? 'Itself' : ''}', {
    'name': comparison['by'] == null ? strings('legal.source.somebody') : named(comparison['by']),
    'what': named(place),
    'date': named(Formats(strings.locale.languageCode).date(comparison['compared_on'] as String?)),
  });
}

/// How far a text was checked: who compared it and when, or that nobody has.
String howChecked(Strings strings, Json text) => switch (mapOrNull(text['comparison'])) {
  final comparison? when text['is_verified'] == true || comparison['outcome'] == 'differs' =>
    howCompared(strings, comparison),
  _ => saidOf(strings, mapOf(text['worded'])['verification_state']) ?? '',
};

/// Which pages of a text are pictures, as nothing on them is among its words. Null where none is.
String? picturesIn(Strings strings, Json text) => switch (listOf(text['picture_pages'])) {
  [] => null,
  final pages => strings.plural('legal.source.picturePages', pages.length, {
    'pages': named(pages.join(strings.isArabic ? ' و' : ', ')),
  }),
};

/// A part of what stands beside the words of a text, under its own name.
typedef TextPart = ({String title, String? note, String words});

/// What stands beside the words of a text: where it is found when no copy is kept, what it says of
/// itself, a translation, and somebody's reading of it. None of them is the law itself.
List<TextPart> besideTheWords(Strings strings, Json text) {
  String w(String key, [Map<String, Object?>? args]) => strings('legal.source.$key', args);

  return [
    if (text['original_text'] == null)
      if (text['evidence_reference'] case final String where)
        (title: w('whereFound'), note: null, words: where),
    if (text['applicability_note'] case final String conditions)
      (title: w('conditions'), note: null, words: conditions),
    if (text['exceptions_note'] case final String exceptions)
      (title: w('exceptions'), note: null, words: exceptions),
    if (text['translation'] case final String translated)
      (
        title: w('translationIn', {
          'language': languageName(strings, text['translation_language']),
        }),
        note: w('translationHint'),
        words: translated,
      ),
    if (text['interpretation'] case final String meaning)
      (title: w('interpretation'), note: w('interpretationHint'), words: meaning),
  ];
}

/// The place a source speaks for, or its country where nobody named a place. [places] are the ones
/// on record, by the name they have there; a country that is not among them has the name everybody calls it by.
String placeOfSource(Strings strings, Json source, [List<Json> places = const []]) {
  final code = source['country_code'];

  return nameOf(strings, source['jurisdiction']) ??
      [
        for (final place in places)
          if (place['level'] == 'country' && place['country_code'] == code) nameOf(strings, place),
      ].firstOrNull ??
      countryName(strings, code) ??
      '';
}

/// Who has a change now, or who settled it and how.
String heldBy(Strings strings, Json change) {
  final formats = Formats(strings.locale.languageCode);
  String day(Object? value) => named(formats.date(value as String?));
  Json settled() => {'name': named(change['decided_by']), 'date': day(change['decided_at'])};

  switch (mapOf(change['state'])['code']) {
    case 'accepted':
      return strings('legal.change.acceptedBy', settled());
    case 'refused':
      return strings('legal.change.refusedBy', settled());
  }

  final task = mapOf(change['task']);
  final who = mapOf(task['assignee'])['name'];
  if (who == null) return strings('legal.change.withNobody');

  return task['target_on'] == null
      ? strings('legal.change.withOne', {'name': named(who)})
      : strings('legal.change.withOneBy', {'name': named(who), 'date': day(task['target_on'])});
}

/// How many of the reader's entities a change concerns.
String concerns(Strings strings, Object? count) => switch (count) {
  final num n when n > 0 => strings.plural('legal.change.concerns', n.toInt()),
  _ => strings('legal.change.concernsNone'),
};

// ─── What the forms send ───

/// Languages the law of a country here is likely to be published in, Arabic first.
const lawLanguages = ['ar', 'en', 'fr', 'tr', 'fa', 'ur', 'hi', 'zh', 'de', 'es'];

/// A language by its code. A code nobody foresaw stands as it is.
String languageName(Strings strings, Object? code) =>
    strings.or('legal.source.languages.$code', '${code ?? ''}');

/// Commas that part the thousands, as in `1,234,567.8`.
final _grouped = RegExp(r'^[+-]?\d{1,3}(?:,\d{3})+(?:\.\d+)?$');

/// A figure as somebody typed it, in the one form the server reads: a phone whose keyboard is
/// Arabic types the digits of that keyboard.
///
/// `100,5` is a hundred and a half to one person and a thousand and five without its comma, so it
/// goes as it was typed and the server refuses it. The web reads it the same way
/// (`lib/formFields.js`).
String plainNumber(Object? typed) {
  final latin = '${typed ?? ''}'
      .replaceAllMapped(
        RegExp('[\u0660-\u0669\u06f0-\u06f9]'),
        (digit) => '${digit[0]!.codeUnitAt(0) & 0xf}',
      )
      .replaceAll('\u066b', '.')
      .replaceAll('\u066c', ',')
      .replaceAll(RegExp(r'\s'), '');

  return latin.contains(',') && !_grouped.hasMatch(latin) ? latin : latin.replaceAll(',', '');
}

bool _isSaid(Object? value) => value != null && '$value'.trim().isNotEmpty;

/// The answers under [names], of those that were asked for. One left empty is not sent, because the
/// server tells "not said" from "none"; one that opened with something and was emptied is none.
Json filledIn(Iterable<String> names, Json answers, [Json held = const {}]) => {
  for (final name in names)
    if (_isSaid(answers[name]))
      name: switch (answers[name]) {
        final String words => words.trim(),
        final other => other,
      }
    else if (_isSaid(held[name]))
      name: null,
};

/// The authorities that can publish the law of a place: those of its country, and those of a union
/// it belongs to.
List<Json> authoritiesFor(Json? place, List<Json> authorities) => [
  if (place != null)
    for (final one in authorities)
      if (mapOf(one['jurisdiction']) case final of
          when of['level'] == 'economic_bloc' || of['country_code'] == place['country_code'])
        one,
];

/// A name to begin with for what a search brought up: the one a model gave it, or the title of the
/// page in whichever of the two languages it is written.
Json heldFromFind(Json find) => switch (find) {
  {'name': null, 'name_ar': null, 'title': final String title} => {
    RegExp('[\u0600-\u06ff]').hasMatch(title) ? 'name_ar' : 'name': title,
  },
  _ => {'name': find['name'], 'name_ar': find['name_ar']},
};

/// What the form about a source sends: a place brings its country with it.
Json sourceBody(Json answers, List<Json> places) {
  final place = places
      .where((one) => '${one['id']}' == '${answers['jurisdiction_id']}')
      .firstOrNull;
  final days = answers['staleness_days'];

  return {
    ...answers,
    if (place != null) ...{'jurisdiction_id': place['id'], 'country_code': place['country_code']},
    if (answers['authority_id'] case final String authority) 'authority_id': int.parse(authority),
    'staleness_days': ?(int.tryParse(plainNumber(days)) ?? days),
  };
}

/// The steps that are about a rule already on record, and those that write what a rule says.
const _needsARule = {'review_rule', 'amend_rule', 'end_rule'};
const _rewrites = {'amend_rule', 'new_rule'};

/// The rules a change is known to touch, by the version that quotes the text.
Map<String, Json> rulesTouched(List<Json> steps) => {
  for (final rule in steps.map((step) => mapOrNull(step['rule'])).nonNulls)
    '${rule['version_id']}': rule,
};

/// What a proposal of this kind has to say, in the order it is asked.
///
/// A rate is asked for only where the rule has one, and an end only for a rule that ends.
List<String> stepAsks(Json answers, Map<String, Json> rules) {
  final kind = answers['kind'];
  final about = _needsARule.contains(kind);

  return [
    'kind',
    if (about) 'legal_rule_version_id',
    'what',
    if (kind == 'amend_rule' && rules['${answers['legal_rule_version_id']}']?['rate'] != null)
      'rate',
    if (_rewrites.contains(kind)) 'effective_from',
    if (kind == 'end_rule') 'effective_to',
  ];
}

/// Whether a proposal of this kind can be made at all: one about a rule needs one to be about.
bool canPropose(Object? kind, Map<String, Json> rules) =>
    kind != 'record_text' && (rules.isNotEmpty || !_needsARule.contains(kind));

/// What the form that proposes a step sends: what the rule should say is kept apart from why.
Json stepBody(Json answers) {
  final proposed = {
    if (answers['rate'] case final rate?) 'outcome': {'rate': plainNumber(rate)},
    for (final day in const ['effective_from', 'effective_to']) day: ?answers[day],
  };

  return {
    'kind': answers['kind'],
    'what': answers['what'],
    if (answers['legal_rule_version_id'] case final rule?)
      'legal_rule_version_id': int.parse('$rule'),
    if (proposed.isNotEmpty) 'proposed': proposed,
  };
}

/// Whether a step still waits for somebody. A text once recorded is done, whoever recorded it.
bool stepIsOpen(Json step, {required bool recorded}) =>
    mapOf(step['state'])['code'] == 'proposed' && !(isTextStep(step) && recorded);

bool isTextStep(Json step) => mapOf(step['kind'])['code'] == 'record_text';

/// The words of a rule's title, or of what is to be done where it is about no rule.
String stepName(Strings strings, Json step) =>
    titleIn(strings, mapOrNull(step['rule'])) ?? saidOf(strings, step['kind']) ?? '';

String? titleIn(Strings strings, Json? row) =>
    row == null ? null : inLanguage(strings, row['title'], row['title_ar']);
