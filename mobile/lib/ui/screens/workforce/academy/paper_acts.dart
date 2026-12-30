/// What may be done with a paper of the academy, for the list and for its own page: what it waits for comes first,
/// approving once its words are confirmed and confirming them before.
library;

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart' show PageAct;
import '../parts/asking.dart';
import '../parts/questions.dart' show askInSteps;
import 'academy_drawings.dart' show PaperStands;
import 'academy_words.dart';
import 'add_paper.dart';

/// This reader can move it on: its words want a reader, or it waits for its approval.
bool paperMovesOn(Json one) =>
    mapOf(one['may'])['approve'] == true ||
    (mapOf(one['may'])['read'] == true && _stateOf(one) == 'draft');

/// How far a paper is, as its sheet is drawn.
PaperStands standsOf(Json one) => switch (mapOf(one['standing'])['key']) {
  'draft' => PaperStands.added,
  'read' => PaperStands.confirmed,
  'approved' => PaperStands.used,
  // It is approved, and begins on a day that has not come.
  'coming' => PaperStands.confirmed,
  _ => PaperStands.over,
};

Object? _stateOf(Json one) => mapOf(one['state'])['key'];

List<PageAct> paperActs(
  Strings strings,
  AcademyRepository academy,
  Json one, {
  required AuthController auth,
  required FiltersController filters,
  required void Function(int id) onAdded,
}) {
  final may = mapOf(one['may']);
  final id = countIn(one['id']);
  final title = isolated('${one['title']}');
  String word(String key, [Map<String, Object?>? args]) =>
      academySay(strings, 'papers.act.$key', args);
  // The sheet covers the paper it was asked for, so it is named there.
  String about(String key) => '$title\n${word(key)}';
  Future<void> send(String act, Json said) => academy.onPaper(id, act, one['lock_version'], said);

  return [
    if (may['approve'] == true)
      askAct(
        word('approve'),
        title: word('approveTitle', {'title': title}),
        body: word('approveBody'),
        held: {'from': one['today']},
        boxes: const {
          'reads_like_an_order': 'in_short',
          'a_figure_is_read': 'in_short',
          'holds_a_secret': 'in_short',
          'too_long': 'in_short',
          'ends_before_it_begins': 'until',
        },
        asks: () async =>
            (_) => [
              FormAsk.day('from', word('from'), required: true),
              FormAsk.day('until', word('until'), hint: word('untilHint')),
              FormAsk.words('in_short', word('inShort'), hint: word('inShortHint'), lines: 3),
            ],
        send: (answers) => send('approve', {
          'from': answers['from'],
          'until': ?answers['until'],
          'in_short': ?answers['in_short'],
          'confirm': true,
        }),
        done: word('approved'),
      ),
    if (may['read'] == true)
      PageAct.asking(word('read'), (page) async {
        // A row of the list does not hold the words; they are fetched once they are to be read.
        final whole = one.containsKey('text') ? one : await academy.paper(id);
        if (!page.mounted) return;
        await askAct(
          word('read'),
          title: word('readTitle'),
          body: about('readBody'),
          held: {'text': whole['text'] ?? mapOf(whole['proposed'])['text']},
          boxes: const {'nothing_to_read': 'text', 'too_long': 'text', 'holds_a_secret': 'text'},
          asks: () async =>
              (_) => [FormAsk.words('text', word('words'), required: true, lines: 12)],
          send: (answers) =>
              academy.onPaper(id, 'read', whole['lock_version'], {'text': answers['text']}),
          done: word('readDone'),
        ).form!(page);
      }),
    if (may['replace'] == true)
      PageAct.asking(
        word('replace'),
        (page) => askInSteps(
          page,
          AddPaperScreen(auth: auth, filters: filters, replaces: one, onAdded: onAdded),
        ),
      ),
    if (may['end'] == true)
      askAct(
        word('end'),
        title: word('endTitle', {'title': title}),
        body: word('endBody'),
        danger: true,
        boxes: const {'say_why': 'why'},
        asks: () async =>
            (_) => [noteAsk('why', word('endWhy'))],
        send: (answers) => send('end', {'why': answers['why'], 'confirm': true}),
        done: word('ended'),
      ),
  ];
}
