/// What has been done to one record, by whom and when: the latest first.
///
/// A row says what became of the record either as `changes`, which the page puts into words, or as
/// `about`, which is in words already, with what was typed to go with it under `why`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'paper_pieces.dart' show QuoteText;

class RecordTrail extends StatelessWidget {
  const RecordTrail(this.rows, {super.key, this.words});

  /// Rows of a `history` answer.
  final List<Json> rows;

  /// A stored value in words, or null for a field the page has none for. The act itself is still
  /// named, so nothing done to a record goes unsaid.
  final String? Function(String field, Object? value)? words;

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
              for (final about in listOf(row['about']))
                ProseText('$about', style: theme.textTheme.bodyMedium),
              if (row['why'] case final why? when '$why'.trim().isNotEmpty) QuoteText('$why'),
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
