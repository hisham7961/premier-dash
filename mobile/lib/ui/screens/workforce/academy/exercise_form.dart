/// Setting an exercise: a question with one right answer that somebody worked out by hand. It asks first for its
/// skill, since what it can be asked with and the books its answer is reckoned from hang on that.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk, sayDone;
import '../../legal/form_asks.dart' show Choice, rowsAsk;
import '../parts/asking.dart' show askedIn;
import '../parts/questions.dart';
import 'academy_words.dart';
import 'practice_books.dart';
import 'whose.dart';

const _ends = ['done', 'nothing_found', 'needs_input'];

/// What can be looked at beside the figures of the skill itself.
const _beside = ['state', 'figures', 'says', 'says_not'];

String _say(Strings strings, String key, [Map<String, Object?>? args]) =>
    academySay(strings, 'exercises.act.$key', args);

/// Which skill an exercise is for, or null where the question was put away.
Future<String?> askSkill(BuildContext page, AcademyRepository academy, String name) async {
  final strings = Strings.of(page);
  final skills = await academy.skills();
  if (!page.mounted) return null;

  return askedIn<String>(
    page,
    '$name\nskill',
    title: _say(strings, 'skillTitle'),
    body: _say(strings, 'skillBody'),
    action: _say(strings, 'next'),
    asks: (_) => [
      FormAsk.choice('skill', academySay(strings, 'exercises.skill'), [
        // What leaves something behind or reaches outside has no answer that could be worked out beforehand.
        for (final one in skills)
          if (one['effect'] == 'none' && one['reach'] != 'public')
            ('${one['key']}', ownWords(strings, one) ?? '', null),
      ], required: true),
    ],
    send: (answers) async => answers['skill'],
  );
}

class ExerciseForm extends StatelessWidget {
  const ExerciseForm(
    this.skill, {
    super.key,
    required this.auth,
    required this.filters,
    this.change,
    this.replaces,
    this.fromRemark,
  });

  final String skill;
  final AuthController auth;
  final FiltersController filters;

  /// The draft that is changed, as it was read.
  final Json? change;

  /// The exercise in use this one takes the place of.
  final Json? replaces;

  /// Answers a remark with the exercise. It is for whoever the remark is about, so nobody is asked for whom.
  final Future<void> Function(AcademyRepository academy, Json exercise)? fromRemark;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => _say(strings, key);
    final add = academySay(strings, 'exercises.add');

    return QuestionsScreen(
      page: 'workforce.exercises',
      title: change == null ? add : word('changeTitle'),
      note: word(fromRemark == null ? 'setBody' : 'skillBody'),
      grows: _Set.new,
      auth: auth,
      filters: filters,
      load: (context, office) => _questions(strings, AcademyRepository(office.desk), add),
      onDone: (context, _) {
        sayDone(
          context,
          fromRemark != null
              ? academySay(strings, 'remarks.act.done')
              : word(change == null ? 'set' : 'changed'),
        );
        Navigator.of(context).pop();
      },
    );
  }

  Future<Questions> _questions(Strings strings, AcademyRepository academy, String add) async {
    String word(String key, [Map<String, Object?>? args]) => _say(strings, key, args);
    String step(String key) => strings('workforce.phone.academy.step.$key');
    final (books, choices, whom, now) = await (
      academy.practice(skill),
      academy.choices(),
      academy.whom(),
      // Where somebody changed the draft meanwhile, what they wrote is what was not typed over.
      _now(academy),
    ).wait;
    final offered = offeredFor(choices, whom, now);
    final asks = rowsOf(mapOf(books['skill'])['asks']);
    final input = mapOf(now?['input']);
    final held = _held(asks, now);
    final places = {
      for (final one in rowsOf(mapOf(books['skill'])['places']))
        if (RegExp(r'^(figure|row)\.').hasMatch('${one['at']}'))
          '${one['at']}': wordOf(strings, one['what']) ?? '',
      // What it looks at already stays what it is, whether or not the list has it.
      for (final one in rowsOf(now?['expects']))
        if (!_beside.contains(one['at'])) '${one['at']}': wordOf(strings, one['what']) ?? '',
      for (final one in _beside) one: word('places.$one'),
    };

    return (
      // What each point looks at goes along by its name, for the piece that grows over the questions.
      held: {...held, 'places': places},
      boxes: (_) => {
        ...whoseBoxes,
        for (final one in const ['title', 'kind', 'expects', 'reckoning']) one: one,
        'give_it_a_name': 'title',
        'kind_is_not_yours_to_set': 'kind',
        'place_not_known': 'expects',
        'place_said_twice': 'expects',
        'too_many_points': 'expects',
        'say_what_has_to_come': 'expects',
        for (final ask in asks) '${ask['key']}': 'asks_${ask['key']}',
      },
      action: change == null ? add : word('change'),
      steps: (context, answers) => [
        QuestionStep(step('question'), [
          FormAsk.words('title', word('title'), hint: word('titleHint'), required: true, lines: 3),
          FormAsk.choice('kind', word('kind'), [
            for (final one in rowsOf(choices['exercise_kinds']))
              if (one['may_be_set'] == true) ('${one['key']}', wordOf(strings, one) ?? '', null),
          ], required: true),
          for (final ask in asks) _ask(strings, ask, input, isHeld: now != null),
        ]),
        QuestionStep(
          word('expects'),
          [
            rowsAsk(
              'expects',
              word('expects'),
              add: word('addPoint'),
              required: true,
              said: (row) => places['${row['at']}'] ?? '',
              detail: (row) => switch (row['at']) {
                'state' => row['ends'] == null ? null : word('states.${row['ends']}'),
                _ => row['is'] == null ? null : written('${row['is']}'),
              },
              of: (row) => [
                FormAsk.choice('at', word('at'), [
                  for (final MapEntry(:key, :value) in places.entries) (key, value, null),
                ], required: true),
                if (row['at'] == 'state')
                  FormAsk.choice('ends', word('ends'), [
                    for (final one in _ends) (one, word('states.$one'), null),
                  ], required: true)
                else
                  FormAsk.words('is', word('is'), hint: word('isHint'), required: true),
              ],
            ),
            FormAsk.words(
              'reckoning',
              word('reckoning'),
              hint: word('reckoningHint'),
              required: true,
              lines: 4,
            ),
          ],
          note: strings('workforce.phone.academy.expects'),
          beneath: [BooksCard(books)],
        ),
        if (fromRemark == null) QuestionStep(step('whom'), whoseAsks(strings, offered, answers)),
      ],
      send: (answers) async {
        final said = {
          'kind': answers['kind'],
          'skill': skill,
          'title': answers['title'],
          'input': _input(asks, answers, input),
          'expects': [
            for (final row in rowsOf(answers['expects']))
              {'at': row['at'], 'is': row['at'] == 'state' ? row['ends'] : row['is']},
          ],
          'reckoning': answers['reckoning'],
          if (fromRemark == null) ...whoseIs(answers),
          'replaces': ?replaces?['id'],
        };
        if (fromRemark case final answer?) {
          await answer(academy, said);
        } else {
          await academy.write('exercises', said, id: change?['id'], seen: now?['lock_version']);
        }

        return null;
      },
    );
  }

  Future<Json?> _now(AcademyRepository academy) async =>
      change == null ? replaces : await academy.exercise(idOf(change!['id']));

  /// What stands in the boxes before anything is typed.
  static Json _held(List<Json> asks, Json? one) {
    final input = mapOf(one?['input']);

    return {
      'title': one?['title'],
      'kind': mapOf(one?['kind'])['key'] ?? 'arithmetic',
      'reckoning': one?['reckoning'],
      if (one != null)
        'expects': [
          for (final row in rowsOf(one['expects']))
            {'at': row['at'], row['at'] == 'state' ? 'ends' : 'is': row['is']},
        ],
      for (final ask in asks)
        'asks_${ask['key']}': ask['type'] == 'month'
            ? switch (input['from']) {
                '@last.from' => 'last',
                '@before.from' => 'before',
                null => one == null ? 'last' : null,
                _ => 'asIs',
              }
            : input['${ask['key']}'] == null
            ? null
            : '${input['${ask['key']}']}',
      ...whoseOf(one),
    };
  }

  static FormAsk _ask(Strings strings, Json ask, Json input, {required bool isHeld}) {
    final name = 'asks_${ask['key']}';
    final label = wordOf(strings, ask['name']) ?? '';
    final isNeeded = ask['needed'] == true;
    final List<Choice> months = [
      for (final one in [
        'last',
        'before',
        if (isHeld && input['from'] != null && !'${input['from']}'.startsWith('@')) 'asIs',
      ])
        (one, _say(strings, 'months.$one', {'from': input['from'], 'to': input['to']}), null),
    ];

    return switch (ask['type']) {
      'month' => FormAsk.choice(name, label, months, required: isNeeded),
      'choice' => FormAsk.choice(name, label, [
        for (final one in rowsOf(ask['options']))
          ('${one['value']}', wordOf(strings, one) ?? '', null),
      ], required: isNeeded),
      'date' => FormAsk.day(name, label, required: isNeeded),
      'number' => FormAsk.words(name, label, required: isNeeded, number: true),
      _ => FormAsk.words(name, label, required: isNeeded),
    };
  }

  /// What the skill is asked with, as the server keeps it: a month is said by its place before this one, so that it
  /// moves with the calendar.
  static Json _input(List<Json> asks, Json answers, Json held) => {
    for (final ask in asks)
      ...switch ((ask['type'], answers['asks_${ask['key']}'])) {
        (_, null) => const <String, dynamic>{},
        ('month', 'asIs') => {'from': held['from'], 'to': held['to']},
        ('month', final Object month) => {'from': '@$month.from', 'to': '@$month.to'},
        ('number', final Object typed) => {'${ask['key']}': num.tryParse('$typed') ?? typed},
        (_, final Object said) => {'${ask['key']}': said},
      },
  };
}

/// The exercise as far as it is written: its question in large words, and on the line under it what has to come.
class _Set extends StatelessWidget {
  const _Set(BuildContext _, this.answers);

  final Json answers;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final question = '${answers['title'] ?? ''}'.trim();
    final places = mapOf(answers['places']);
    final points = [
      for (final row in rowsOf(answers['expects']))
        if (row['at'] == 'state' ? row['ends'] : row['is'] case final Object said)
          (
            '${places['${row['at']}'] ?? ''}',
            row['at'] == 'state' ? _say(strings, 'states.$said') : written('$said'),
          ),
    ];
    if (question.isEmpty && points.isEmpty) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (question.isNotEmpty)
          Text(
            question,
            textDirection: directionOf(question),
            textAlign: readersEdge(context),
            style: context.type.titleLarge,
          ),
        for (final (what, said) in points)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (what.isNotEmpty) Quiet(what),
              Text(
                said,
                style: said.contains(RegExp(r'\d')) && said.length < 16
                    ? FigureSize.head.style(context)
                    : context.type.titleMedium,
              ),
            ],
          ),
      ],
    );
  }
}
