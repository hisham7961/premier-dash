/// Adding a paper: the file or its words, what it is, and for whom. It stays a draft until somebody has read and
/// approved it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/file_source.dart' show ChosenFile;
import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk, sayDone;
import '../../legal/form_asks.dart' show pickAsk, picked;
import '../parts/questions.dart';
import 'academy_words.dart';
import 'whose.dart';

/// What the checker of papers can read.
const _kinds = ['pdf', 'docx', 'txt', 'png', 'jpg', 'jpeg'];

class AddPaperScreen extends StatelessWidget {
  const AddPaperScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.onAdded,
    this.replaces,
  });

  final AuthController auth;
  final FiltersController filters;

  /// The paper this one is a newer version of.
  final Json? replaces;

  /// Opens the paper that was added, once this page is put away.
  final void Function(int id) onAdded;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        academySay(strings, 'papers.act.$key', args);
    String step(String key) => strings('workforce.phone.academy.step.$key');
    final before = replaces;

    return QuestionsScreen(
      page: 'workforce.material',
      title: before == null
          ? academySay(strings, 'papers.add')
          : word('replaceTitle', {'title': isolated('${before['title']}')}),
      note: word(before == null ? 'addBody' : 'replaceBody'),
      auth: auth,
      filters: filters,
      load: (context, office) async {
        final academy = AcademyRepository(office.desk);
        final (choices, whom) = await (academy.choices(), academy.whom()).wait;
        final offered = (
          choices: choices,
          departments: whom.departments,
          employees: whom.employees,
        );

        return (
          held: {
            'language': strings.isArabic ? 'ar' : 'en',
            'how': 'file',
            if (before != null) ...{
              'title': before['title'],
              'kind': mapOf(before['kind'])['key'],
              'language': before['language'],
              'needs': picked(before['needs']),
            },
            ...whoseOf(before),
          },
          boxes: const {
            ...whoseBoxes,
            'a_paper_or_its_words': 'how',
            'give_it_a_name': 'title',
            'kind_not_known': 'kind',
            'one_of_two_languages': 'language',
            'holds_a_secret': 'text',
            'too_long': 'text',
          },
          action: academySay(strings, 'papers.add'),
          steps: (context, answers) => [
            QuestionStep(step('what'), [
              FormAsk.choice('how', word('how'), [
                for (final one in const ['file', 'text']) (one, word(one), null),
              ], required: true),
              if (answers['how'] == 'text')
                FormAsk.words('text', word('words'), required: true, lines: 10)
              else
                FormAsk.file('file', word('file'), _kinds, hint: word('fileHint'), required: true),
            ]),
            QuestionStep(step('called'), [
              FormAsk.words('title', word('title'), required: true),
              FormAsk.choice(
                'kind',
                word('kind'),
                choicesOf(strings, choices['material_kinds']),
                required: true,
              ),
              FormAsk.choice(
                'language',
                academySay(strings, 'papers.language'),
                languages(strings),
                required: true,
              ),
            ]),
            QuestionStep(step('whom'), [
              ...whoseAsks(strings, offered, answers),
              pickAsk('needs', word('needs'), [
                for (final one in rowsOf(choices['rights']))
                  ('${one['key']}', namedWord(strings, one), null),
              ], hint: word('needsHint')),
            ]),
          ],
          send: (answers) async => (await academy.addPaper({
            for (final key in const ['title', 'kind', 'language', 'text']) key: ?answers[key],
            'needs': picked(answers['needs']),
            ...whoseIs(answers),
            'replaces': ?before?['id'],
          }, file: answers['file'] as ChosenFile?))['id'],
        );
      },
      onDone: (context, id) {
        sayDone(context, word('added'));
        Navigator.of(context).pop();
        onAdded(id! as int);
      },
    );
  }
}
