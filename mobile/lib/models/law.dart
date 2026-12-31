/// What the pages about places and rules say in words, and what trying a rule sends.
///
/// The rules are the web's (`legalLaw.js` and `legalEvidence.js` in `resources/js/lib`), so that both
/// clients say the same of the same rule.
library;

import '../core/formats.dart';
import '../l10n/strings.dart';
import 'duties.dart';
import 'json.dart';
import 'papers.dart';
import 'sources.dart';

/// A place, and the names of what it lies in, the widest first.
typedef Placed = ({Json place, List<String> within});

/// The places in the order a reader looks for them: each country by name, and what lies in it under
/// it.
List<Placed> inTree(Strings strings, List<Json> places) {
  final known = {for (final place in places) idOf(place['id'])};
  final inside = <int?, List<Json>>{};

  for (final place in places) {
    final above = place['parent_id'] == null ? null : idOf(place['parent_id']);
    // One whose country is not on the list stands by itself, or it would never be drawn.
    (inside[known.contains(above) ? above : null] ??= []).add(place);
  }

  final rows = <Placed>[];
  void add(int? above, List<String> within) {
    final here = [...?inside[above]]
      ..sort((a, b) => (nameOf(strings, a) ?? '').compareTo(nameOf(strings, b) ?? ''));

    for (final place in here) {
      rows.add((place: place, within: within));
      add(idOf(place['id']), [...within, nameOf(strings, place) ?? '']);
    }
  }

  add(null, const []);

  return rows;
}

/// A place by its name, its code or the country it lies in, whatever case it was typed in.
bool isAsked(Placed row, String words) {
  final looked = words.trim().toLowerCase();

  return looked.isEmpty ||
      [
        row.place['name'],
        row.place['name_ar'],
        row.place['code'],
        ...row.within,
      ].any((text) => '${text ?? ''}'.toLowerCase().contains(looked));
}

int _count(Object? number) => (number as num?)?.toInt() ?? 0;

/// "2 subjects in force, 1 being prepared". Null where nobody has begun on any of it.
String? lawHeld(Strings strings, Json held) {
  final parts = [
    if (_count(held['in_force']) case final n when n > 0) strings.plural('legal.place.inForce', n),
    if (_count(held['in_preparation']) case final n when n > 0)
      strings.plural('legal.place.inPreparation', n),
  ];

  return parts.isEmpty ? null : together(strings, parts);
}

/// "2 subjects invented, for trying the software", kept apart from the law. Null where there is none.
String? lawInvented(Strings strings, Json held) => switch (_count(held['invented'])) {
  0 => null,
  final n => strings.plural('legal.place.invented', n),
};

/// A version by its name and the days it covers, and how far its texts were checked where that is
/// sent with it.
String versionLine(Strings strings, Json version) => together(strings, [
  named(version['version_label']),
  amidLine(
    version['effective_from'] == null
        ? strings('legal.law.noDay')
        : daysCovered(strings, version['effective_from'], version['effective_to']),
  ),
  amidLine(saidOf(strings, version['texts'])),
]);

/// How sure a model said it was of its own proposal, out of a hundred.
String sureness(Object? confidence) => '${((num.tryParse('$confidence') ?? 0) * 100).round()}';

/// The figures of a rule that the passage it stands on does not have in digits. They can be written
/// out in words there, so it says what to look for and not that anything is wrong.
String? toCompare(Strings strings, Json stands) => switch (listOf(stands['to_compare'])) {
  [] => null,
  final figures => strings('legal.drafting.compare', {
    'figures': Formats(strings.locale.languageCode).list([for (final one in figures) named(one)]),
  }),
};

/// The days of a rule that its passage does not name, or that nobody has written down yet.
List<String> daysToSettle(Strings strings, Json stands) => [
  for (final one in rowsOf(stands['days_to_settle'])) ?saidOf(strings, one),
];

/// When the texts behind a subject were last read against the official ones. The most neglected of
/// them speaks for all.
String? lastRead(Strings strings, Json subject) {
  if (rowsOf(subject['sources']).isEmpty) {
    return rowsOf(subject['rules']).isEmpty ? null : strings('legal.place.noSource');
  }
  if (_count(subject['not_verified']) case final n when n > 0) {
    return strings.plural('legal.place.notRead', n);
  }

  return strings('legal.place.readOn', {
    'date': named(
      Formats(strings.locale.languageCode).date(subject['last_verified_on'] as String?),
    ),
  });
}

/// "3 in force, 1 draft": the rules of a subject, by where each stands.
String rulesStanding(Strings strings, Json subject) => together(strings, [
  for (final one in rowsOf(subject['rules']))
    strings('legal.place.rulesOf', {
      'n': Formats(strings.locale.languageCode).count(_count(one['count'])),
      'standing': amidLine(saidOf(strings, one)),
    }),
]);

/// What waits for somebody first, then what is no longer or not yet the law, then the rest as they
/// are arranged.
List<Json> waitingFirst(List<Json> subjects) {
  int place(Json one) => one['waiting'] != null
      ? 0
      : mapOf(one['standing'])['code'] == 'in_force'
      ? 2
      : 1;

  return [
    for (final at in const [0, 1, 2])
      for (final one in subjects)
        if (place(one) == at) one,
  ];
}

/// The texts behind a subject by name, each once however many of its passages were taken, and past
/// the first [few] how many more.
List<String> textsBehind(Strings strings, Json subject, {int few = 3}) {
  final names = {for (final source in rowsOf(subject['sources'])) named(nameOf(strings, source))};
  final more = names.length - few;

  return more <= 1
      ? [...names]
      : [...names.take(few), strings.plural('legal.place.moreTexts', more)];
}

/// Whether anybody has begun on a subject of a place's law.
bool isBegun(Json subject) =>
    mapOf(subject['standing'])['code'] != 'nothing' ||
    subject['waiting'] != null ||
    subject['test_only'] == true;

/// "Rate: 5 percent", the first few of what a rule gives. The rest is on its own page, and one that
/// gives nothing says so.
String givesInBrief(Strings strings, Json rule, {int most = 3}) => rowsOf(rule['gives']).isEmpty
    ? strings('legal.law.givesOnly')
    : together(strings, [
        for (final one in rowsOf(rule['gives']).take(most))
          strings('legal.law.pair', {
            'label': saidOf(strings, one['label']),
            'value': named(saidOf(strings, one['value'])),
          }),
      ]);

/// Whose step the next one of a version is, where it is not this reader's.
String? whoseStep(Strings strings, Json next, {required bool mine}) =>
    mine ? null : strings('legal.law.whose.${'${next['permission']}'.split('.').last}');

// ─── Made-up facts for a rule ───

/// What the rule reads, as its page lists it: `{name, label, type, reads, unit, …}`.
bool isWholeAsked(Json input) => input['may_be_whole'] == true;
String howManyRead(Json input) => '${mapOf(input['reads'])['code']}';
String typeRead(Json input) => '${mapOf(input['type'])['code']}';

/// The name of the question whether a list is all there is, beside the list's own.
String wholeName(Json input) => '${input['name']}__whole';

/// The answers of the form, as the rule reads them. What was left empty is what nobody knows, and is
/// not sent.
Json evidenceOf(List<Json> reads, Json answers) {
  final evidence = <String, dynamic>{};

  for (final input in reads) {
    final name = '${input['name']}';
    final given = answers[name];
    if (given == null || (given is Iterable && given.isEmpty) || '$given'.trim().isEmpty) continue;

    final completeness = answers[wholeName(input)] == true
        ? 'the_caller_states_it_is_the_whole_list'
        : 'the_record_is_open';

    evidence[name] = switch (howManyRead(input)) {
      'ordered_set' => {
        'members': [
          for (final row in rowsOf(given))
            {'member': row['member'], 'position': plainNumber(row['position'])},
        ],
        'completeness': completeness,
        'unit': input['order_unit'],
      },
      'set' => {
        'members': [for (final one in given as Iterable<Object?>) '$one'],
        'completeness': completeness,
      },
      _ => switch (typeRead(input)) {
        'boolean' => given == 'yes',
        'decimal' => {'value': plainNumber(given), 'unit': input['unit']},
        'integer' => int.tryParse(plainNumber(given)) ?? '$given',
        _ => '$given'.trim(),
      },
    };
  }

  return evidence;
}

/// The other way about: what a case on record supposes, as the form shows it.
Json evidenceHeld(List<Json> reads, Json evidence) {
  final answers = <String, dynamic>{};

  for (final input in reads) {
    final name = '${input['name']}';
    final given = evidence[name];
    if (given == null) continue;

    if (given is Map && given['members'] != null) {
      final members = listOf(given['members']);
      answers[name] = howManyRead(input) == 'ordered_set'
          ? rowsOf(members)
          : [for (final one in members) '$one'];
      answers[wholeName(input)] = given['completeness'] == 'the_caller_states_it_is_the_whole_list';
    } else {
      final value = given is Map ? given['value'] : given;
      answers[name] = value is bool ? (value ? 'yes' : 'no') : '$value';
    }
  }

  return answers;
}
