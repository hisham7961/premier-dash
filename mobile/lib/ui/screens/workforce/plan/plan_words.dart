/// What the pages of the Chief of Staff make of a plan as the server sends it: the order its parts begin in, what
/// waits for what, the box a question is answered in, and what is sent back with it. Nothing here says how far
/// something is: that is what each part became, and its piece of work says it.
library;

import 'dart:convert';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/compliance_forms.dart' show figureTyped;
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart' show pickAsk, severalAsk;
import '../../legal/form_asks.dart' show Choice;
import '../../legal/rule_asks.dart' show everyCountry;
import '../parts/states.dart';

String chiefSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.chief.$key', args);

/// A sentence of the server, `{text, text_ar}`.
String? saidOf(Strings strings, Object? one) =>
    inLanguage(strings, mapOf(one)['text'], mapOf(one)['text_ar']);

/// The states of a project while it is open, and when it is over.
const openStates = ['planning', 'proposed', 'running', 'stuck', 'to_decide'];
const overStates = ['completed', 'refused', 'cancelled'];
const outcomes = ['came_true', 'partly', 'did_not', 'cannot_say'];

String partTitle(Strings strings, Json? step) =>
    isolated(inLanguage(strings, step?['title'], step?['title_ar']) ?? '');

/// The parts by when they begin: those that wait for nothing, and each round after them.
List<List<Json>> roundsOf(List<Json> steps) {
  int at(Json step) => (step['at'] as num? ?? 0).toInt();
  final whens = {for (final step in steps) at(step)}.toList()..sort();

  return [
    for (final when in whens)
      [
        for (final step in steps)
          if (at(step) == when) step,
      ],
  ];
}

/// The names of what a part waits for, in the order of the plan.
List<String> waitsFor(Strings strings, Json step, List<Json> steps) => [
  for (final one in steps)
    if (listOf(step['after']).contains(one['key'])) partTitle(strings, one),
];

/// How a part stands, or null while the plan has not begun. One that is gone without is no piece of work any more,
/// and one without a piece of work has done nothing.
(StateOf, Object, Object?)? standsAt(Json step) {
  final became = mapOrNull(step['became']);
  if (became == null) return null;
  if (became['left_out'] != null) return (StateOf.part, 'left_out', became['left_out']);

  return became['stage'] != null
      ? (StateOf.order, became['stage'] as Object, became['why'])
      : (StateOf.part, 'not_begun', null);
}

/// How a choice stands in its box. The days a request is about are a choice of two dates, which goes back as it
/// came.
String _chosenAs(Object? value) => value is Map ? jsonEncode(value) : '$value';

/// The box a question of the Chief of Staff is answered in. Where another country than those offered may be named,
/// every country can be.
FormAsk questionAsk(Strings strings, Json question) {
  final label = saidOf(strings, question) ?? '';
  final offered = <Choice>[
    for (final one in rowsOf(question['choices']))
      (
        _chosenAs(one['value']),
        inLanguage(strings, one['label'], one['label_ar']) ?? '${one['value']}',
        null,
      ),
  ];
  final all = [
    ...offered,
    if (question['more'] == true)
      for (final one in everyCountry(strings))
        if (!offered.any((other) => other.$1 == one.$1)) one,
  ];

  return switch (question['type']) {
    'choice' => pickAsk('answer', label, choices: all, required: true),
    'several' => severalAsk('answer', label, all, required: true),
    'number' => FormAsk.words('answer', label, required: true, number: true),
    _ => FormAsk.words('answer', label, required: true, lines: 2),
  };
}

/// The answer to a question as `known` takes it.
Json answerTo(Json question, Object answer) {
  final value = switch (answer) {
    final List<Choice> many => [for (final one in many) one.$1],
    final Choice one =>
      rowsOf(question['choices'])
              .where((other) => other['value'] is Map && _chosenAs(other['value']) == one.$1)
              .map((other) => other['value'] as Object?)
              .firstOrNull ??
          one.$1,
    _ when question['type'] == 'number' => num.tryParse(figureTyped(answer)) ?? '$answer',
    _ => '$answer'.trim(),
  };

  return question['step'] == null
      ? {'${question['key']}': value}
      : {
          'fields': {
            '${question['step']}': {'${question['field']}': value},
          },
        };
}

/// What was said before with something put over it. Who does a part and what a part asked for are kept one by one.
Json andKnown(Json before, Json more) {
  final (fieldsBefore, fieldsMore) = (mapOf(before['fields']), mapOf(more['fields']));
  final fields = {
    for (final step in {...fieldsBefore.keys, ...fieldsMore.keys})
      step: {...mapOf(fieldsBefore[step]), ...mapOf(fieldsMore[step])},
  };

  return {
    ...before,
    ...more,
    if (before['who'] != null || more['who'] != null)
      'who': {...mapOf(before['who']), ...mapOf(more['who'])},
    if (fields.isNotEmpty) 'fields': fields,
    if (before['without'] != null || more['without'] != null)
      'without': {...listOf(before['without']), ...listOf(more['without'])}.toList(),
    if (before['add'] != null || more['add'] != null)
      'add': [...listOf(before['add']), ...listOf(more['add'])],
  };
}

/// The version that waits for a word, or else the one that is carried out.
Json latestPlan(Json project) => mapOrNull(project['proposed']) ?? mapOf(project['plan']);

/// The words the next change begins from: those of the version that waits for a yes, or else of the project.
String wordsOfProject(Json project) =>
    '${mapOf(mapOf(project['proposed'])['understood'])['request'] ?? project['request'] ?? ''}';

/// What a change of a project sends, or null where nothing was changed. What was settled belonged to its words, so
/// that it does not go along with others.
Json? changeFrom(Json project, Json said) {
  final plan = latestPlan(project);
  final known = mapOf(mapOf(plan['understood'])['known']);
  final taken = {for (final step in rowsOf(plan['steps'])) '${step['key']}'};
  final who = {
    for (final row in rowsOf(said['who']))
      if (row['step'] != null && row['to'] != null) '${row['step']}': row['to'],
  };
  final without = [for (final one in (said['without'] as List<Choice>? ?? const [])) one.$1];
  final add = [
    for (final row in rowsOf(said['add']))
      if (row['method'] != null)
        () {
          var number = 1;
          while (!taken.add('added_$number')) {
            number += 1;
          }
          final title = '${row['title'] ?? ''}'.trim();

          return {
            'key': 'added_$number',
            'method': row['method'],
            if (title.isNotEmpty) 'title': title,
          };
        }(),
  ];
  final more = <String, dynamic>{
    if (who.isNotEmpty) 'who': who,
    if (without.isNotEmpty) 'without': without,
    if (add.isNotEmpty) 'add': add,
  };
  final request = '${said['request'] ?? ''}'.trim();
  final isAnother = request.isNotEmpty && request != wordsOfProject(project).trim();
  if (more.isEmpty && !isAnother) return null;
  final because = '${said['because'] ?? ''}'.trim();

  return {
    if (isAnother) 'request': request,
    if (because.isNotEmpty) 'because': because,
    if (more.isNotEmpty) 'known': isAnother ? more : andKnown(known, more),
  };
}
