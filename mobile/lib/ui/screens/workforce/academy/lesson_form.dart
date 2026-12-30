/// Writing a lesson: what was advised, what was decided, what was expected and what came. It can begin from a result
/// or a decision, which it then stays tied to. It is a draft until it was reviewed and somebody else agreed to it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance_forms.dart' show figureTyped;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk, sayDone;
import '../../legal/choosing.dart' show Choice, pickAsk;
import '../../legal/form_asks.dart' show rowsAsk;
import '../parts/questions.dart';
import '../workforce_links.dart';
import 'academy_words.dart';
import 'what_came.dart';

class LessonForm extends StatelessWidget {
  const LessonForm({
    super.key,
    required this.auth,
    required this.filters,
    this.change,
    this.from = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// The lesson that is changed, by its number. A new one is opened once it is written.
  final int? change;

  /// What it begins from: `result` with the work it is `of`, or a `decision` of the strategic center.
  final Map<String, String> from;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return QuestionsScreen(
      page: 'workforce.lesson',
      title: academySay(strings, change == null ? 'lessons.add' : 'lessons.act.change'),
      note: academySay(strings, 'lessons.act.addBody'),
      auth: auth,
      filters: filters,
      // The figures are drawn as they are typed: what was expected against what came.
      grows: (context, answers) {
        final unit = '${answers['unit'] ?? ''}'.trim();
        Json? amount(String key) => switch (figureTyped('${answers[key] ?? ''}')) {
          final typed when double.tryParse(typed) != null => {'value': typed, 'unit': unit},
          _ => null,
        };
        final measure = '${answers['measure'] ?? ''}'.trim();
        final title = '${answers['title'] ?? ''}'.trim();
        final figures = {
          'measure': measure,
          for (final key in const ['before', 'forecast', 'observed']) key: ?amount(key),
        };

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (title.isNotEmpty)
              Text(
                title,
                textDirection: directionOf(title),
                textAlign: readersEdge(context),
                style: context.type.titleLarge,
              ),
            if (figures.length > 1) WhatCame(figures, isTyped: true),
          ],
        );
      },
      load: (context, office) => _questions(strings, AcademyRepository(office.desk)),
      onDone: (context, id) {
        sayDone(context, academySay(strings, 'lessons.act.saved'));
        final pages = Navigator.of(context)..pop();
        if (change != null) return;
        workforceLink(
          pages.context,
          '/workforce/lessons/$id',
          auth: auth,
          filters: filters,
        )?.call();
      },
    );
  }

  Future<Questions> _questions(Strings strings, AcademyRepository academy) async {
    String word(String key, [Map<String, Object?>? args]) =>
        academySay(strings, 'lessons.act.$key', args);
    String step(String key) => strings('workforce.phone.academy.step.$key');
    // Where somebody changed it meanwhile, what they wrote is what was not typed over.
    final one = change == null ? null : await academy.lesson(change!);
    final (result, order) = one == null
        ? (int.tryParse(from['result'] ?? ''), int.tryParse(from['of'] ?? ''))
        : (one['result_id'], one['order_id']);

    return (
      held: {
        'title': one?['title'],
        'language': one?['language'] ?? (strings.isArabic ? 'ar' : 'en'),
        'recommended': one?['recommended'],
        if (one != null)
          'assumed': [
            for (final said in listOf(one['assumed'])) {'said': said},
          ],
        if (result != null) 'deliverable_id': _result(strings, result, order),
        for (final key in const ['measure', 'decided', 'decided_on', 'observed_on', 'came_of_it'])
          key: one?[key],
        for (final key in const ['before', 'forecast', 'observed']) key: _plain(one?[key]),
        // It is kept with each figure, and is one for all of them.
        'unit': [
          one?['unit'],
          for (final key in const ['before', 'forecast', 'observed']) mapOf(one?[key])['unit'],
        ].nonNulls.firstOrNull,
      },
      boxes: (answers) => {
        'a_figure_needs_its_measure': 'measure',
        'name_the_currency': 'unit',
        'say_when_it_was_seen': 'observed_on',
        // It is said of either day, and the later one is still to come whichever it is about.
        'this_day_is_to_come':
            '${answers['decided_on'] ?? ''}'.compareTo('${answers['observed_on'] ?? ''}') > 0
            ? 'decided_on'
            : 'observed_on',
        'result_not_here': 'deliverable_id',
        'work_not_here': 'deliverable_id',
      },
      action: word('save'),
      steps: (context, answers) => [
        QuestionStep(step('advice'), [
          FormAsk.words('title', word('title'), required: true),
          FormAsk.words('recommended', word('recommended'), required: true, lines: 4),
          rowsAsk(
            'assumed',
            word('assumed'),
            add: word('assumedAdd'),
            said: (row) => '${row['said'] ?? ''}',
            of: (_) => [FormAsk.words('said', word('assumedOne'), required: true)],
          ),
          FormAsk.choice('language', word('language'), languages(strings), required: true),
        ]),
        QuestionStep(step('about'), [
          pickAsk(
            'deliverable_id',
            word('result'),
            hint: word('resultHint'),
            search: (words) async => [
              for (final row in await academy.resultsBy(words))
                _result(strings, row['id'], row['order_id'], row['title'] ?? row['first_line']),
            ],
          ),
          FormAsk.words('decided', word('decided'), lines: 3),
          FormAsk.day('decided_on', word('decidedOn')),
        ]),
        QuestionStep(academySay(strings, 'lessons.figures'), [
          FormAsk.words('measure', word('measure'), hint: word('measureHint')),
          FormAsk.words('unit', word('unit'), hint: word('unitHint')),
          for (final key in const ['before', 'forecast', 'observed'])
            FormAsk.words(key, word(key), number: true),
          FormAsk.day('observed_on', word('observedOn')),
          FormAsk.words('came_of_it', word('cameOfIt'), lines: 3),
        ]),
      ],
      send: (answers) async {
        final [picked, ...of] = switch (answers['deliverable_id']) {
          (final String key, String _, String? _) => [
            for (final id in key.split('/')) int.tryParse(id),
          ],
          _ => [null, one?['order_id']],
        };
        final kept = await academy.writeLesson({
          for (final MapEntry(:key, :value) in answers.entries)
            if (key != 'assumed' && key != 'deliverable_id') key: value,
          'assumed': [for (final row in rowsOf(answers['assumed'])) row['said']],
          'deliverable_id': picked,
          'order_id': of.firstOrNull,
          'decision_id': one?['decision_id'] ?? int.tryParse(from['decision'] ?? ''),
        }, one: one);

        return kept['id'];
      },
    );
  }

  /// A result with the work it belongs to, which goes along with it.
  static Choice _result(Strings strings, Object? id, Object? order, [Object? name]) => (
    '$id/${order ?? ''}',
    name == null ? academySay(strings, 'lessons.act.noTitle', {'n': id}) : '$name',
    null,
  );

  /// `950.500000` as somebody would type it.
  static String? _plain(Object? amount) => switch (mapOf(amount)['value']) {
    null => null,
    final value when '$value'.contains('.') =>
      '$value'.replaceFirst(RegExp(r'0+$'), '').replaceFirst(RegExp(r'\.$'), ''),
    final value => '$value',
  };
}
