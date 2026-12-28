/// What is agreed on a process, between the questions of a form and what the server keeps.
///
/// A form asks for rows; a definition is lists, and pairs by `from>to`. What a form does not ask for stays as it was.
library;

import '../../../../models/compliance_forms.dart' show wholeTyped;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../legal/form_asks.dart' show Choice;

/// The two ends of a case, where an agreed time is for all of it.
const whole = '*';
const _lists = ['starts', 'exits', 'optional', 'repeats', 'loose', 'fails'];

/// Of a process our own records show, which steps there are is not a question.
List<String> listsOf(Json process) => process['is_told'] == true ? _lists : const ['optional'];

Json _its(Json process) =>
    mapOf(mapOf(process['waits'] ?? process['stands'])['definition'] ?? const {});

List<String> _words(Object? list) => [
  for (final one in list is Iterable ? list : const <Object?>[]) '$one',
];

List<String> _flat(Object? ends) =>
    {for (final one in ends is Iterable ? ends : const <Object?>[]) ..._words(one)}.toList();

/// What the questions are answered with when the form opens over what is agreed now.
Json asAnswers(Json process, List<Choice> steps) {
  final its = _its(process);
  final fixed = mapOrNull(its['fixed']);
  List<Choice>? those(List<String> keys) {
    final found = [
      for (final step in steps)
        if (keys.contains(step.$1)) step,
    ];

    return found.isEmpty ? null : found;
  }

  List<String> parts(String way) => way.split('>');

  return {
    'name': mapOf(process['waits'] ?? process['stands'])['name'] ?? '',
    'steps': [
      for (final key in its['steps'] == null ? steps.map((one) => one.$1) : _words(its['steps']))
        {'step': key},
    ],
    'ends': those(_flat(its['ends'])),
    for (final key in _lists) key: those(_words(its[key])),
    'agreed': _rows([
      for (final one in rowsOf(its['agreed'])) {...one, 'hours': '${one['hours']}'},
    ]),
    'is': _rows([
      for (final MapEntry(:key, :value) in mapOf(its['is']).entries)
        {'from': parts(key).first, 'to': parts(key).last, 'is': value},
    ]),
    'teams': _rows([
      for (final MapEntry(:key, :value) in mapOf(its['teams']).entries)
        {'team': key, 'people': '$value'},
    ]),
    if (fixed != null) 'fixed': {'amount': fixed['amount'], 'currency': fixed['currency']},
  };
}

List<Json>? _rows(List<Json> rows) => rows.isEmpty ? null : rows;

/// The definition the server is asked to keep. [fixed] is `{amount, currency}` or nothing.
Json asDefinition(Json process, Json answers, Json fixed) {
  final its = _its(process);
  List<String> keys(Object? chosen) => [
    for (final (key, _, _) in (chosen as List<Choice>?) ?? const <Choice>[]) key,
  ];
  final ends = keys(answers['ends']);
  final before = _flat(its['ends']);

  return {
    if (process['is_told'] == true) ...{
      'steps': {for (final row in rowsOf(answers['steps'])) '${row['step']}'}.toList(),
      'ends': ends.length == before.length && ends.every(before.contains)
          ? its['ends'] ?? const <Object>[]
          : [
              for (final step in ends) [step],
            ],
    },
    for (final key in listsOf(process)) key: keys(answers[key]),
    'agreed': [
      for (final row in rowsOf(answers['agreed']))
        {
          'from': row['from'],
          'to': row['from'] == whole ? whole : row['to'],
          'hours': '${row['hours']}'.trim(),
          'in': row['in'] ?? 'hours',
        },
    ],
    'is': {for (final row in rowsOf(answers['is'])) '${row['from']}>${row['to']}': row['is']},
    'teams': {
      for (final row in rowsOf(answers['teams']))
        '${row['team']}'.trim(): wholeTyped(row['people']) ?? 0,
    },
    'fixed': fixed.isEmpty ? null : fixed,
  };
}
