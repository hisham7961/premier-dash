/// What may be done with a lesson, on its page and where it leads the list: what moves it on comes first. Each is asked on
/// a sheet, over the lesson as it was read.
library;

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../legal/form_asks.dart' show bothAsks;
import '../parts/asking.dart';
import '../parts/questions.dart' show askInSteps;
import 'academy_words.dart';
import 'lesson_form.dart';

/// Whether [one] has a step that this reader can take now.
bool movesOn(Json one) => const ['propose', 'review'].any((act) => mapOf(one['may'])[act] == true);

/// What moves it on comes first.
List<PageAct> lessonActs(
  Strings strings,
  AcademyRepository academy,
  Json one, {
  required AuthController auth,
  required FiltersController filters,
}) {
  final may = mapOf(one['may']);
  String word(String key) => academySay(strings, 'lessons.act.$key');
  // The sheet covers the lesson it was asked for, so it is named there.
  String about(String key) => '${isolated('${one['title']}')}\n${word(key)}';
  Future<void> send(String act, Json said) => academy.onLesson(one, act, said);

  return [
    if (may['propose'] == true)
      askAct(
        word('propose'),
        title: word('proposeTitle'),
        body: about('proposeBody'),
        asks: () async =>
            (_) => [noteAsk('note', word('note'), required: false)],
        send: (answers) => send('propose', answers),
        done: word('proposed'),
      ),
    if (may['review'] == true)
      askAct(
        word('review'),
        title: word('reviewTitle'),
        body: about('reviewBody'),
        held: {
          'cause': mapOf(one['cause'])['key'],
          'cause_note': one['cause_note'],
          'better': one['better'],
        },
        asks: () async {
          final causes = choicesOf(strings, (await academy.choices())['causes']);

          return (_) => [
            FormAsk.choice('cause', word('cause'), causes, required: true),
            noteAsk('cause_note', word('causeNote'), required: false),
            noteAsk('better', word('better')),
          ];
        },
        send: (answers) => send('review', answers),
        done: word('reviewed'),
      ),
    if (may['offer_to_all'] == true)
      askAct(
        word('offer'),
        title: word('offerTitle'),
        body: about('offerBody'),
        boxes: const {
          'title_en': 'title',
          'title_ar': 'title_ar',
          'text_en': 'text',
          'text_ar': 'text_ar',
          'names_a_company': 'text',
        },
        asks: () async =>
            (_) => [
              ...bothAsks(strings, 'title', word('offerName'), required: true),
              ...bothAsks(strings, 'text', word('offerText'), required: true, lines: 4),
            ],
        send: (answers) => send('offer_to_all', {
          'title_en': answers['title'],
          'title_ar': answers['title_ar'],
          'text_en': answers['text'],
          'text_ar': answers['text_ar'],
        }),
        done: word('offered'),
      ),
    if (may['change'] == true)
      PageAct.asking(
        word('change'),
        (page) =>
            askInSteps(page, LessonForm(auth: auth, filters: filters, change: idOf(one['id']))),
      ),
    if (may['end'] == true)
      askAct(
        word('end'),
        title: word('endTitle'),
        body: about('endBody'),
        danger: true,
        boxes: const {'say_why': 'note'},
        asks: () async =>
            (_) => [noteAsk('note', word('endNote'))],
        send: (answers) => send('end', answers),
        done: word('ended'),
      ),
  ];
}
