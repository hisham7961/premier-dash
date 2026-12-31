/// How one letter is named in a list, when it has to be answered, and how serious it is.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'letter_words.dart';

/// Our own letters wait for nobody, and one answered or closed has stopped waiting.
bool isSettled(Json letter) =>
    const {'not_ours', 'closed', 'answered'}.contains(mapOf(letter['deadline'])['position']);

/// How grave what a letter says is, as a mark.
NewsMark severityMark(Strings strings, LetterWords words, Object? severity) => NewsMark(
  words.severity(strings, severity),
  news: switch (LetterWords.loud(severity)) {
    Urgency.danger => News.critical,
    Urgency.warning => News.watch,
    _ => News.calm,
  },
);

/// One letter of a list: its subject with how far off its answer is, and beneath it whom it is from and what it is.
class LetterRow extends StatelessWidget {
  const LetterRow(this.row, {super.key, required this.words, required this.onTap, this.company});

  final Json row;
  final LetterWords words;

  /// Whose it is, in a list of several companies.
  final String? company;

  /// Null for one this reader may not open.
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    if (row['withheld'] == true) {
      return EntryRow(
        name: inLanguage(strings, row['reason'], row['reason_ar']) ?? '',
        about: company,
      );
    }

    final subject = subjectOf(strings, row);
    final deadline = mapOf(row['deadline']);
    final places = listOf(row['matched_in']);
    final settled = isSettled(row);
    final answer = answerBy(strings, deadline, soon: words.soon);
    final state = deadline['position'] == 'answered'
        ? answer.text
        : words.state(strings, row['state']);
    // How far off an answer is stands at the end, or the day alone while nobody has confirmed it. That it is not
    // confirmed is a sentence, and stands under the name.
    final day = settled || deadline['on'] == null ? null : formats.date('${deadline['on']}');
    final isCounted = day != null && daysTo(deadline['days_remaining']) != null;

    return EntryRow(
      name: subject == null ? strings('legal.letter.subjectWithheld') : isolated(subject),
      about: [
        ?company,
        together(strings, [
          words.kind(strings, row['classification']),
          if (isOurs(row)) strings('legal.letter.direction.outgoing'),
          // What became of a letter still waiting is that it waits, which its day says.
          if (settled) state,
        ]),
        if ([
              nameOf(strings, row['authority']),
              if (row['masked'] != true) row['authority_reference'],
            ].nonNulls
            case final from when from.isNotEmpty)
          together(strings, [for (final one in from) named(one)]),
        if (places.isNotEmpty)
          strings('legal.document.matched', {
            'places': formats.list([
              for (final place in places) strings('legal.letter.matchedIn.$place'),
            ]),
          }),
      ].join('\n'),
      figure: day == null
          ? null
          : Text(
              isCounted ? answer.text : day,
              textAlign: TextAlign.end,
              style: EntryRow.figureStyle(context)
                  ?.copyWith(color: isCounted ? toneColor(context, answer.tone) : null),
            ),
      under: isCounted ? day : null,
      beneath: settled || (isCounted && row['severity'] == null)
          ? null
          : Wrap(
              spacing: Space.three,
              runSpacing: Space.one,
              children: [
                if (!isCounted) NewsMark(answer.text, news: News.watch),
                if (row['severity'] != null) severityMark(strings, words, row['severity']),
              ],
            ),
      onTap: onTap,
    );
  }
}
