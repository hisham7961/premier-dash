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
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk, sayDone;
import '../../legal/form_asks.dart' show pickAsk, picked;
import '../parts/questions.dart';
import 'academy_drawings.dart';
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
      auth: auth,
      filters: filters,
      grows: (context, answers) =>
          _PaperSoFar(answers, note: word(before == null ? 'addBody' : 'replaceBody')),
      load: (context, office) async {
        final academy = AcademyRepository(office.desk);
        final (choices, whom) = await (academy.choices(), academy.whom()).wait;
        final offered = offeredFor(choices, whom, before);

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
            // A newer version opens on whom the paper was for, where that was not everybody.
            'isForSome': whoseOf(before)['whose'] != 'all' || listOf(before?['needs']).isNotEmpty,
          },
          boxes: (_) => const {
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
              FormAsk.own(
                'how',
                word('how'),
                required: true,
                (value, onChanged, error) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    Semantics(
                      label: word('how'),
                      child: Segments<String>(
                        isWide: true,
                        choices: [
                          for (final one in const ['file', 'text']) (one, word(one)),
                        ],
                        chosen: '$value',
                        onChoose: onChanged,
                      ),
                    ),
                    if (error != null) Refused(error),
                  ],
                ),
              ),
              if (answers['how'] == 'text')
                FormAsk.words('text', word('words'), required: true, lines: 10)
              else
                FormAsk.file('file', word('file'), _kinds, hint: word('fileHint'), required: true),
            ], reads: (answers) => {'title': ?_nameOf(answers['file'], replaces: before)}),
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
              // Most papers are for everybody: that is said, and asked only of whoever wants it otherwise.
              if (answers['isForSome'] != true)
                FormAsk.own(
                  'isForSome',
                  step('whom'),
                  (value, onChanged, _) => EntryRow(
                    name: academySay(strings, 'whose.label'),
                    about: academySay(strings, 'whose.all'),
                    way: Signs.down,
                    onTap: () => onChanged(true),
                  ),
                )
              else ...[
                ...whoseAsks(strings, offered, answers),
                pickAsk('needs', word('needs'), [
                  for (final one in rowsOf(choices['rights']))
                    ('${one['key']}', namedWord(strings, one), null),
                ], hint: word('needsHint')),
              ],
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

/// `Returns policy.pdf` is called "Returns policy" until somebody writes it better. A newer version keeps the name the
/// paper has.
String? _nameOf(Object? file, {Json? replaces}) {
  if (file is! ChosenFile || file.photographed || replaces != null) return null;
  final name = file.name
      .replaceFirst(RegExp(r'\.[A-Za-z0-9]{2,5}$'), '')
      .replaceAll('_', ' ')
      .trim();

  return name.isEmpty ? null : name;
}

/// The paper as far as it is there: an empty sheet at first, then what it is and what it is called.
class _PaperSoFar extends StatelessWidget {
  const _PaperSoFar(this.answers, {required this.note});

  final Json answers;

  /// What becomes of it once it is there.
  final String note;

  @override
  Widget build(BuildContext context) {
    final file = answers['how'] == 'text' ? null : answers['file'] as ChosenFile?;
    final words = answers['how'] == 'text' ? '${answers['text'] ?? ''}'.trim() : '';
    final title = '${answers['title'] ?? ''}'.trim();
    final isThere = file != null || words.isNotEmpty;

    return MergeSemantics(
      child: Row(
        spacing: Space.four,
        children: [
          PaperSheet(
            stands: isThere ? PaperStands.added : PaperStands.empty,
            hasLines: words.isNotEmpty,
            child: SizedBox(
              width: 72,
              height: 92,
              child: Center(
                child: file != null
                    ? Text(
                        file.name.split('.').last.toUpperCase(),
                        textScaler: TextScaler.noScaling,
                        style: context.type.labelLarge,
                      )
                    : isThere
                    ? null
                    : const Icon(Signs.add, size: 22),
              ),
            ),
          ),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (title.isNotEmpty || words.isNotEmpty)
                  Text(
                    title.isEmpty ? words : title,
                    textDirection: directionOf(title.isEmpty ? words : title),
                    textAlign: readersEdge(context),
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: context.type.titleLarge,
                  ),
                Quiet(note),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
