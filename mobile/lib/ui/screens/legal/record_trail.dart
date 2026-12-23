/// What has been done to one record, by whom and when: the latest first.
///
/// A row says what became of the record either as `changes`, which the page puts into words, or as
/// `about`, which is in words already, with what was typed to go with it under `why`. Where somebody
/// put a record right, `said` has each particular as it now is and as it was, and `papers` what that
/// rests on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'paper_pieces.dart' show LinkText, QuoteText;
import 'request_words.dart' show factInWords;

class RecordTrail extends StatelessWidget {
  const RecordTrail(this.rows, {super.key, this.words, this.link});

  /// Rows of a `history` answer.
  final List<Json> rows;

  /// A stored value in words, or null for a field the page has none for. The act itself is still
  /// named, so nothing done to a record goes unsaid.
  final String? Function(String field, Object? value)? words;

  /// Opens the paper a change rests on by its address, or null where this reader may not.
  final VoidCallback? Function(String address)? link;

  /// What it became, and what it was before where it was something.
  List<String> _became(Strings strings, Json row) => [
    for (final MapEntry(key: field, :value) in mapOf(row['changes']).entries)
      if (value case {'to': final Object? to})
        ?switch (words?.call(field, to)) {
          null => null,
          final now => switch (value['from']) {
            null => now,
            final from => switch (words?.call(field, from)) {
              final before? when before != now => strings('legal.frame.was', {
                'now': now,
                'before': before,
              }),
              _ => now,
            },
          },
        },
  ];

  /// A line for each particular, with what it is now and what it was. What was taken out says so.
  List<String> _particulars(Strings strings, Json row) => [
    for (final one in rowsOf(row['said']))
      if ((one['now'] ?? one['was']) != null)
        '${saidOf(strings, one['label'])}: ${_nowAndBefore(strings, one)}',
  ];

  String _nowAndBefore(Strings strings, Json particular) {
    final (now, was) = (mapOrNull(particular['now']), mapOrNull(particular['was']));
    final said = now == null ? strings('legal.frame.takenOut') : factInWords(strings, now);

    return was == null
        ? said
        : strings('legal.frame.was', {'now': said, 'before': factInWords(strings, was)});
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = formatsOf(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: [
        for (final row in rows)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              ProseText(
                [
                  strings.or('admin.audit.actions.${row['action']}', '${row['action']}'),
                  if (_became(strings, row) case final became when became.isNotEmpty)
                    together(strings, became),
                ].join(': '),
                style: theme.textTheme.bodyLarge,
              ),
              for (final about in [...listOf(row['about']), ..._particulars(strings, row)])
                ProseText('$about', style: theme.textTheme.bodyMedium),
              if (row['why'] case final why? when '$why'.trim().isNotEmpty)
                QuoteText('$why')
              else if (row['why_withheld'] == true)
                ProseText(strings('legal.frame.whyWithheld'), style: theme.textTheme.bodySmall),
              for (final paper in rowsOf(row['papers']))
                LinkText(
                  '${strings('legal.frame.paper')}: ${named(saidOf(strings, paper))}',
                  onTap: paper['href'] == null ? null : link?.call('${paper['href']}'),
                ),
              ProseText(
                together(strings, [
                  switch (row['actor_name']) {
                    null => strings('legal.frame.byItself'),
                    final name => named(name),
                  },
                  isolated(formats.dateTime('${row['at'] ?? ''}')),
                ]),
                style: theme.textTheme.bodySmall,
              ),
            ],
          ),
      ],
    );
  }
}
