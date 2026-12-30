/// Putting together what somebody has to know: the points, the papers and exercises that belong to them, what comes
/// first, how long a test holds, and for whom.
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
import '../../legal/form_asks.dart' show Choice, bothAsks, pickAsk, picked, rowsAsk;
import '../parts/questions.dart';
import 'academy_words.dart';
import 'whose.dart';

class CurriculumForm extends StatelessWidget {
  const CurriculumForm({
    super.key,
    required this.auth,
    required this.filters,
    this.change,
    this.replaces,
  });

  final AuthController auth;
  final FiltersController filters;

  /// The draft that is changed, as it was read.
  final Json? change;

  /// What is in use and gives way to this one.
  final Json? replaces;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'exercises.act.$key');

    return QuestionsScreen(
      page: 'workforce.exercises',
      title: word('curriculumTitle'),
      note: word('setBody'),
      grows: _Known.new,
      auth: auth,
      filters: filters,
      load: (context, office) => _questions(strings, AcademyRepository(office.desk)),
      onDone: (context, _) {
        sayDone(context, word('written'));
        Navigator.of(context).pop();
      },
    );
  }

  Future<Questions> _questions(Strings strings, AcademyRepository academy) async {
    String word(String key) => academySay(strings, 'exercises.act.$key');
    String step(String key) => strings('workforce.phone.academy.step.$key');
    final (choices, whom, parts, one) = await (
      academy.choices(),
      academy.whom(),
      academy.parts(),
      // Where somebody changed the draft meanwhile, what they wrote is what was not typed over.
      change == null ? Future<Json?>.value(replaces) : academy.curriculum(idOf(change!['id'])),
    ).wait;
    final offered = offeredFor(choices, whom, one);
    final closed = (one?['papers_closed_to_you'] as num? ?? 0).toInt();

    return (
      held: {
        'title_en': mapOf(one?['title'])['en'],
        'title_en_ar': mapOf(one?['title'])['ar'],
        if (one != null) ...{
          'knows': [
            for (final point in rowsOf(one['knows'])) {'en': point['en'], 'en_ar': point['ar']},
          ],
          for (final of in const ['materials', 'exercises', 'comes_first'])
            of: [for (final its in rowsOf(one[of])) '${its['id']}'],
          'holds_days': one['holds_days'] == null ? null : '${one['holds_days']}',
        },
        ...whoseOf(one),
      },
      boxes: (_) => const {
        ...whoseBoxes,
        'title_ar': 'title_en_ar',
        'give_it_a_name': 'title_en',
        'material_not_here': 'materials',
        'exercise_not_here': 'exercises',
        'curriculum_not_here': 'comes_first',
      },
      action: strings('app.save'),
      steps: (context, answers) => [
        QuestionStep(
          step('known'),
          [
            ...bothAsks(strings, 'title_en', word('name')),
            rowsAsk(
              'knows',
              academySay(strings, 'exercises.knows'),
              add: word('knowsAdd'),
              said: (row) => _either(strings, row) ?? '',
              of: (row) => _oneOfBoth(strings, 'en', word('knowsOne'), row),
            ),
          ],
          missing: (answers) => {
            if (_isEmpty(answers['title_en']) && _isEmpty(answers['title_en_ar']))
              'title_en': strings('legal.frame.needed'),
          },
        ),
        QuestionStep(
          step('rests'),
          [
            pickAsk('materials', word('papers'), _open(strings, parts.papers, one?['materials'])),
            pickAsk(
              'exercises',
              word('exercises'),
              _open(strings, parts.exercises, one?['exercises']),
            ),
            pickAsk('comes_first', word('first'), [
              for (final its in _open(strings, parts.curricula, one?['comes_first']))
                if (its.$1 != '${one?['id']}') its,
            ]),
          ],
          note: closed == 0
              ? null
              : '${academyMany(strings, 'exercises.papersClosed', closed)} ${word('closedStay')}',
        ),
        QuestionStep(step('holds'), [
          FormAsk.words('holds_days', word('holds'), hint: word('holdsHint'), number: true),
          ...whoseAsks(strings, offered, answers),
        ]),
      ],
      send: (answers) async {
        await academy.write(
          'curricula',
          {
            ...whoseIs(answers),
            'title_en': answers['title_en'],
            'title_ar': answers['title_en_ar'],
            'knows': [
              for (final row in rowsOf(answers['knows']))
                {
                  'en': _isEmpty(row['en']) ? null : row['en'],
                  'ar': _isEmpty(row['en_ar']) ? null : row['en_ar'],
                },
            ],
            for (final of in const ['materials', 'exercises', 'comes_first'])
              of: [for (final id in picked(answers[of])) int.parse(id)],
            if (answers['holds_days'] case final Object days)
              'holds_days': num.tryParse('$days') ?? days,
            'replaces': ?replaces?['id'],
          },
          id: change?['id'],
          seen: one?['lock_version'],
        );

        return null;
      },
    );
  }

  static bool _isEmpty(Object? said) => said == null || '$said'.trim().isEmpty;

  static String? _either(Strings strings, Json row) =>
      wordOf(strings, {'en': row['en'], 'ar': row['en_ar']});

  /// Both boxes, of which one is enough.
  static List<FormAsk> _oneOfBoth(Strings strings, String name, String label, Json answers) =>
      bothAsks(
        strings,
        name,
        label,
        required: _isEmpty(answers[name]) && _isEmpty(answers['${name}_ar']),
      );

  /// Those that are still in use or on their way to it, and what is [there] already with how it stands, so that
  /// it can be told by its name and taken out.
  static List<Choice> _open(Strings strings, List<Json> rows, Object? there) => [
    for (final one in _oncePer(rowsOf(there), rows))
      (
        '${one['id']}',
        switch (one['title']) {
          final String title => title,
          final both => wordOf(strings, both) ?? '',
        },
        mapOf(one['state'])['key'] == 'ended' ? wordOf(strings, one['state']) : null,
      ),
  ];

  static List<Json> _oncePer(List<Json> there, List<Json> rows) => [
    for (final one in rows)
      if (mapOf(one['state'])['key'] != 'ended') one,
    for (final one in there)
      if (!rows.any((row) => row['id'] == one['id'] && mapOf(row['state'])['key'] != 'ended')) one,
  ];
}

/// The curriculum as far as it is written: its name in large words, and each point that has to be known.
class _Known extends StatelessWidget {
  const _Known(BuildContext _, this.answers);

  final Json answers;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final name =
        wordOf(strings, {'en': answers['title_en'], 'ar': answers['title_en_ar']})?.trim() ?? '';
    final points = [
      for (final row in rowsOf(answers['knows']))
        if (CurriculumForm._either(strings, row) case final said? when said.isNotEmpty) said,
    ];
    if (name.isEmpty && points.isEmpty) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (name.isNotEmpty)
          Text(
            name,
            textDirection: directionOf(name),
            textAlign: readersEdge(context),
            style: context.type.titleLarge,
          ),
        for (final said in points) Point(said),
      ],
    );
  }
}
