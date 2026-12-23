/// Entries that belong to a group and to no company's books: what was paid for a company taken out
/// against its net worth, a profit on goods still inside the group, and the like.
///
/// They are kept here and never sent to Odoo, and count once somebody other than whoever wrote them
/// has approved them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';
import '../legal/compliance_pieces.dart' show RowTile;
import '../legal/market_pieces.dart' show openAndReturn;
import '../legal/paper_pieces.dart' show LinkText, RecordHead;
import 'drafting.dart';
import 'group_links.dart';
import 'group_pieces.dart';
import 'paper_screen.dart';

class GroupEntriesScreen extends StatelessWidget {
  const GroupEntriesScreen({super.key, required this.desk});

  final GroupDesk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return GroupPage(
      desk: desk,
      title: strings('consolidation.tabs.${GroupPart.entries.name}'),
      figures: true,
      whole: true,
      regions: (context, desk) {
        // An entry is in the currency of the policy and on the accounts of the group, so both have
        // to be there first.
        final governs = mapOf(desk.group['governs']);
        final waitsFor = [
          if (desk.prepares)
            for (final part in const [GroupPart.policies, GroupPart.charts])
              if (governs[part.governs] == null) part,
        ];

        return [
          RecordHead(
            title: desk.nameIn(strings),
            lines: [strings('consolidation.entries.subtitle')],
          ),
          if (waitsFor.isNotEmpty)
            NoteBox(
              tone: Urgency.info,
              lines: [strings('consolidation.entries.waits')],
              action: Wrap(
                spacing: 20,
                children: [
                  for (final part in waitsFor)
                    LinkText(
                      strings('consolidation.tabs.${part.name}'),
                      onTap: () => openAndReturn(context, groupPart(desk, part)),
                    ),
                ],
              ),
            )
          else if (desk.prepares)
            NewPaper(desk, GroupPart.entries),
          AsyncSection<Json>(
            load: () => desk.repository.papers(GroupPart.entries),
            builder: (context, answer) => rowsOf(answer['data']).isEmpty && waitsFor.isNotEmpty
                ? const SizedBox.shrink()
                : PagedCard(
                    first: answer,
                    page: (page) => desk.repository.papers(GroupPart.entries, page: page),
                    row: (entry) => _entry(context, desk, entry),
                    empty: strings('consolidation.entries.none'),
                  ),
          ),
        ];
      },
    );
  }

  Widget _entry(BuildContext context, GroupDesk desk, Json entry) {
    final strings = Strings.of(context);

    return RowTile(
      title: paperNamed(context, GroupPart.entries, entry),
      figure: MetricText(Metric.from(entry['total'])),
      lines: [
        isolated('${entry['reason']}'),
        together(strings, [
          said(strings, entry['kind']),
          isolated(formatsOf(context).date('${entry['effective_from']}')),
        ]),
        for (final (_, words) in undoneBy(context, entry)) words,
      ],
      chips: [StatusOf(entry['status'])],
      onTap: () => openAndReturn(
        context,
        PaperScreen(desk: desk, kind: GroupPart.entries, paper: idOf(entry['id'])),
      ),
    );
  }
}

/// The entry this one reverses, and the one that reverses it, each with the words that say so.
List<(int, String)> undoneBy(BuildContext context, Json entry) {
  final strings = Strings.of(context);
  String numbered(String key, Json other) => strings('consolidation.paper.$key', {
    'n': isolated(formatsOf(context).count(countOf(other['number']))),
  });

  return [
    if (mapOrNull(entry['reverses']) case final other?)
      (idOf(other['id']), numbered('reverses', other)),
    if (mapOrNull(entry['reversed_by']) case final other?)
      (
        idOf(other['id']),
        numbered(codeOf(other['status']) == 'approved' ? 'reversedBy' : 'beingReversed', other),
      ),
  ];
}
