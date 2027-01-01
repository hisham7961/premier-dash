/// One letter: the day it has to be answered by, what it asks for, what was done about it, and the
/// papers that show it. For a letter of ours: its words, what they rest on, and who approved them.
///
/// The one thing to do next stands on the signal, gripping into what the page leads with. Every act answers with the letter
/// as it then stands, and one that opened another letter goes to that one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Figure;
import 'audit_pieces.dart' show Following;
import 'letter_answer.dart';
import 'letter_lead.dart';
import 'letter_parts.dart';
import 'letter_words.dart';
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
      regions: (context, letter, words) => _parts(context, OpenLetter(desk, letter, words)),
    );
  }

  List<Widget> _parts(BuildContext context, OpenLetter open) {
    final strings = Strings.of(context);
    final letter = open.letter;
    final hasLeft = LetterLead.hasLeft(letter);
    // What grips into the lead is in no other place on the page.
    final below = LetterLead(open).below;
    final happened = LetterTimeline(open);
    final hasPapers = rowsOf(letter['evidence']).isNotEmpty;
    final isWorked = rowsOf(letter['tasks']).isNotEmpty;

    final next = <Widget>[
      if (open.ours) ...[
        if (below != LetterBelow.words) LetterReply(open),
        LetterApproval(open),
      ] else ...[
        if (below != LetterBelow.demand) LetterDemand(open),
        if (LetterAmounts.waitsOn(letter)) LetterAmounts(open),
        LetterChecklist(open),
      ],
    ];

    return [
      Following(
        going: switch (mapOf(letter['paper'])['document']) {
          final Json paper => fileKey(paper) == 'waiting',
          _ => false,
        },
        pause: Following.whileAFileWaits,
        again: (context) => RecordPage.of(context).again(),
        child: LetterLead(open, beneath: [...next.take(1)]),
      ),
      ...next.skip(1),
      if (isWorked) LetterTasks(open),
      if (listOf(letter['letters']).length > 1) LetterExchange(open),
      if (hasPapers)
        RowPanel(
          title: strings('legal.letter.evidence.title'),
          about: LetterPapers.why(strings, letter),
          children: [LetterPapers(open)],
        ),
      if (!isWorked) LetterTasks(open),
      FoldedParts([
        if (!hasLeft)
          (
            title: strings('legal.letter.timeline.title'),
            said: happened.latest(context),
            children: [happened.drawn(context)],
          ),
        (title: strings('legal.letter.about'), said: null, children: [LetterDetails(open)]),
      ]),
    ];
  }
}
