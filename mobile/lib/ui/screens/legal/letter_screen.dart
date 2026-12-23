/// One letter: the day it has to be answered by, what it asks for, what was done about it, and the
/// papers that show it. For a letter of ours: its words, what they rest on, and who approved them.
///
/// The button at the foot of the page is the one thing to do next. Every act answers with the letter
/// as it then stands, and one that opened another letter goes to that one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import 'act_sheet.dart';
import 'audit_pieces.dart' show Following;
import 'duty_pieces.dart' show linkerOf;
import 'letter_acts.dart';
import 'letter_answer.dart';
import 'letter_parts.dart';
import 'letter_words.dart';
import 'letter_writing.dart';
import 'officer_pieces.dart' show OfficerMark;
import 'paper_pieces.dart';

class LetterScreen extends StatelessWidget {
  const LetterScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<LetterWords>(
      title: strings('legal.letter.title'),
      load: () => desk.papers.letter(id),
      words: () => LetterWords.of(desk),
      open: (id) => LetterScreen(desk: desk, id: id),
      notFound: (
        title: strings('legal.letter.notFoundTitle'),
        body: strings('legal.letter.notFoundBody'),
      ),
      next: (context, letter, words) => _next(context, OpenLetter(desk, letter, words)),
      regions: (context, letter, words) => _parts(context, OpenLetter(desk, letter, words)),
    );
  }

  RecordAct? _next(BuildContext context, OpenLetter open) {
    final strings = Strings.of(context);
    final letter = open.letter;
    String w(String key) => strings('legal.letter.$key');

    return switch (nextStep(letter, mayFile: desk.mayFile)) {
      LetterStep.open => RecordAct(w('reply.open'), () async {
        await open.openLetter(context, idOf(replyTo(letter)!['id']));

        return null;
      }, primary: true),
      LetterStep.prepare => RecordAct(w('reply.prepare'), () => open.act('reply'), primary: true),
      LetterStep.write => RecordAct(
        w(letter['replies_to_id'] == null ? 'write.titleOwn' : 'write.title'),
        () => writeAnswer(context, open),
        primary: true,
      ),
      LetterStep.ask => RecordAct.asking(
        w('approval.ask'),
        () => askApprovalSheet(strings, desk, letter),
        primary: true,
      ),
      LetterStep.decide => RecordAct.asking(
        w('approval.decide'),
        () => approvalOf(open, mapOf(letter['approval'])),
        primary: true,
      ),
      LetterStep.send => RecordAct.asking(
        w('send.record'),
        () => moveSheet(strings, desk, open.words, letter, sending: true),
        primary: true,
      ),
      LetterStep.revise => RecordAct.asking(
        w('reply.revise'),
        () => reviseSheet(strings, desk, letter),
        primary: true,
      ),
      // One that has left us waits for the authority, and what it did is the next thing to record.
      null when _hasLeft(letter) => recordEvent(strings, open),
      null => null,
    };
  }

  static bool _hasLeft(Json letter) =>
      isOurs(letter) && !const {'internal_draft', 'approved'}.contains(letter['state']);

  List<Widget> _parts(BuildContext context, OpenLetter open) {
    final strings = Strings.of(context);
    final letter = open.letter;
    final subject = subjectOf(strings, letter);

    return [
      Following(
        going: switch (mapOf(letter['paper'])['document']) {
          final Json paper => fileKey(paper) == 'waiting',
          _ => false,
        },
        pause: Following.whileAFileWaits,
        again: (context) => RecordPage.of(context).again(),
        child: RecordHead(
          title: subject ?? strings('legal.letter.subjectWithheld'),
          quiet: subject == null,
          lines: [
            together(strings, [
              open.words.kind(strings, letter['classification']),
              named(nameOf(strings, letter['authority'])),
            ]),
            named(desk.entityName(strings)),
          ],
        ),
      ),
      if (letter['from_the_officer'] case final trace?)
        OfficerMark(trace, link: linkerOf(context, desk)),
      ..._notes(strings, letter),
      if (open.ours) ...[
        LetterStanding(open),
        LetterReply(open),
        LetterApproval(open),
      ] else ...[
        LetterDeadline(open),
        LetterDemand(open),
        if (LetterAmounts.waitsOn(letter)) LetterAmounts(open),
        LetterChecklist(open),
      ],
      LetterTasks(open),
      LetterTimeline(open, records: !_hasLeft(letter)),
      LetterDetails(open),
      if (listOf(letter['letters']).length > 1) LetterExchange(open),
      LetterPapers(open),
    ];
  }

  /// What changes how everything beneath is read: a letter nobody could read, or one that tried to
  /// speak to the assistant.
  List<Widget> _notes(Strings strings, Json letter) {
    final paper = mapOrNull(mapOf(letter['paper'])['document']);
    if (paper == null) return const [];

    final file = fileKey(paper);
    final gone = file == 'removed';
    final why = gone || file == 'waiting' ? file : 'unread';

    return [
      if (file != 'extracted')
        NoteBox(
          tone: fileTone(file),
          title: strings('legal.document.file.$file'),
          lines: [strings('legal.letter.$why')],
        ),
      if (paper['read_from_a_picture'] == true)
        NoteBox(
          tone: Urgency.warning,
          title: strings('legal.document.file.recognised'),
          lines: [strings('legal.letter.recognised')],
        ),
      if (!gone && listOf(paper['content_flags']).isNotEmpty)
        NoteBox(
          tone: Urgency.warning,
          title: strings('legal.document.file.instructions'),
          lines: [strings('legal.letter.commands')],
        ),
    ];
  }
}
