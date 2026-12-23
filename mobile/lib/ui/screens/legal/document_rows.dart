/// How one paper is named in a list, and what is out of the ordinary about it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'paper_pieces.dart';
import 'paper_words.dart';

/// One paper of a list: what it is, when it ends, whether its file was read, and how much of it
/// still waits for somebody. It says what sets this paper apart and not what is true of most.
class PaperRow extends StatelessWidget {
  const PaperRow(this.row, {super.key, required this.words, required this.onTap, this.company});

  final Json row;
  final PaperWords words;

  /// Whose it is, in a list of several companies.
  final String? company;

  /// Null for one this reader may not open.
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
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

    final title = titleOf(strings, row);
    final file = fileKey(row);
    final expiry = mapOf(row['expiry']);
    final toCheck = (row['to_check'] as num?)?.toInt() ?? 0;
    final places = listOf(row['matched_in']);
    final about = [
      if (row['reference'] != null && row['masked'] != true) named(row['reference']),
      if (nameOf(strings, row['authority']) case final authority?) named(authority),
    ];

    return PanelRow(
      onTap: onTap,
      children: [
        Text(
          title == null ? strings('legal.document.nameWithheld') : isolated(title),
          style: theme.textTheme.titleMedium?.copyWith(color: title == null ? colors.muted : null),
        ),
        if (company case final whose?) WhoseLine(whose),
        ProseText(words.kindOf(strings, row), style: small),
        for (final line in about) Text(line, style: small),
        if (places.isNotEmpty)
          ProseText(
            strings('legal.document.matched', {
              'places': formatsOf(context)
                  .list([for (final place in places) strings('legal.document.matchedIn.$place')]),
            }),
            style: small,
          ),
        if (words.mayEnd(row))
          Wrap(
            spacing: 12,
            runSpacing: 2,
            children: [
              if (expiry['expires_on'] != null)
                Text(
                  formatsOf(context).date('${expiry['expires_on']}'),
                  style: theme.textTheme.bodyMedium?.copyWith(color: colors.text),
                ),
              SaidText(endsIn(strings, expiry)),
            ],
          ),
        if (toCheck > 0)
          Counted(
            strings('legal.document.column.toCheck'),
            formatsOf(context).count(toCheck),
            tone: Urgency.warning,
          ),
        if (!const {'extracted', 'quarantined'}.contains(file))
          ProseText(strings('legal.document.file.$file'), style: small),
        if (paperChips(context, row) case final chips when chips.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 2),
            child: Wrap(spacing: 6, runSpacing: 6, children: chips),
          ),
      ],
    );
  }
}

/// What is out of the ordinary about a paper, a word each.
List<Widget> paperChips(BuildContext context, Json row) {
  final strings = Strings.of(context);
  final colors = PremierColors.of(context);

  return [
    if (row['extraction_state'] == 'quarantined')
      StatusChip(strings('legal.document.file.quarantined'), tone: colors.negative)
    else if (row['scan_state'] == 'waiting')
      StatusChip(strings('legal.document.file.unscanned'), tone: colors.warning),
    if (row['is_privileged'] == true)
      StatusChip(strings('legal.document.privileged.chip'), tone: colors.info),
    if (row['legal_hold'] == true)
      StatusChip(strings('legal.document.file.held'), tone: colors.info),
    if (listOf(row['content_flags']).isNotEmpty)
      StatusChip(strings('legal.document.file.instructions'), tone: colors.warning),
    if (row['state'] != 'active') StatusChip(strings('legal.document.state.${row['state']}')),
  ];
}
