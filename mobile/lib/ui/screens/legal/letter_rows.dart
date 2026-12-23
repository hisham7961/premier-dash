/// How one letter is named in a list, when it has to be answered, and how serious it is.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'letter_words.dart';
import 'paper_pieces.dart';

/// Our own letters wait for nobody, and one answered or closed has stopped waiting.
bool isSettled(Json letter) =>
    const {'not_ours', 'closed', 'answered'}.contains(mapOf(letter['deadline'])['position']);

class SeverityChip extends StatelessWidget {
  const SeverityChip(this.severity, {super.key, required this.words});

  final Object? severity;
  final LetterWords words;

  @override
  Widget build(BuildContext context) => StatusChip(
    words.severity(Strings.of(context), severity),
    tone: toneColor(context, LetterWords.loud(severity)),
  );
}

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
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;

    if (row['withheld'] == true) {
      return PanelRow(
        children: [
          ProseText(
            inLanguage(strings, row['reason'], row['reason_ar']) ?? '',
            style: theme.textTheme.bodyMedium,
          ),
          if (company case final whose?) WhoseLine(whose),
        ],
      );
    }

    final subject = subjectOf(strings, row);
    final deadline = mapOf(row['deadline']);
    final places = listOf(row['matched_in']);
    final settled = isSettled(row);
    final state = deadline['position'] == 'answered'
        ? answerBy(strings, deadline, soon: words.soon).text
        : words.state(strings, row['state']);

    return PanelRow(
      onTap: onTap,
      children: [
        Text(
          subject == null ? strings('legal.letter.subjectWithheld') : isolated(subject),
          style: theme.textTheme.titleMedium?.copyWith(
            color: subject == null ? PremierColors.of(context).muted : null,
          ),
        ),
        if (company case final whose?) WhoseLine(whose),
        ProseText(
          together(strings, [
            words.kind(strings, row['classification']),
            if (isOurs(row)) strings('legal.letter.direction.outgoing'),
            // What became of a letter still waiting is that it waits, which the day beneath says.
            if (settled) state,
          ]),
          style: small,
        ),
        for (final line in [
          nameOf(strings, row['authority']),
          if (row['masked'] != true) row['authority_reference'],
        ].nonNulls)
          Text(named(line), style: small),
        if (places.isNotEmpty)
          ProseText(
            strings('legal.document.matched', {
              'places': formatsOf(context)
                  .list([for (final place in places) strings('legal.letter.matchedIn.$place')]),
            }),
            style: small,
          ),
        if (!settled)
          Wrap(
            spacing: 12,
            runSpacing: 4,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              if (deadline['on'] != null)
                Text(
                  isolated(formatsOf(context).date('${deadline['on']}')),
                  style: theme.textTheme.bodyMedium,
                ),
              SaidText(answerBy(strings, deadline, soon: words.soon)),
              if (row['severity'] != null) SeverityChip(row['severity'], words: words),
            ],
          ),
      ],
    );
  }
}
