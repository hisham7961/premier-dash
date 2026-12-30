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
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';
import '../legal/market_pieces.dart' show openAndReturn;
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

        // What still wants a decision leads, where there is any: that is what the page is opened for.
        final hand = mapOf(desk.group['in_hand']);
        final (open, waiting) = (countOf(hand['entries']), countOf(hand['entries_waiting']));

        return [
          GroupLead(
            name: open > 0
                ? strings.plural('consolidation.overview.entries', open)
                : strings('consolidation.entries.own'),
            about: desk.nameIn(strings),
            state: waiting > 0
                ? NewsMark(
                    strings.plural('consolidation.overview.entriesWaiting', waiting),
                    news: News.watch,
                  )
                : null,
            under: [
              if (waitsFor.isNotEmpty)
                Builder(
                  builder: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.three,
                    children: [
                      ProseText(
                        strings('consolidation.entries.waits'),
                        style: context.type.bodyMedium,
                      ),
                      Wrap(
                        spacing: Space.two,
                        runSpacing: Space.two,
                        children: [
                          for (final part in waitsFor)
                            Act(
                              strings('consolidation.tabs.${part.name}'),
                              after: Signs.onward,
                              onPressed: () => openAndReturn(context, groupPart(desk, part)),
                            ),
                        ],
                      ),
                    ],
                  ),
                )
              else if (desk.prepares)
                NewPaper(desk, GroupPart.entries),
            ],
          ),
          // Whose these entries are and that none of them reaches Odoo is read once: it opens under the piece.
          StateLine([
            Caution(
              title: strings('accountKinds.how'),
              body: strings('consolidation.entries.subtitle'),
              news: News.calm,
              sign: Signs.info,
            ),
          ]),
          Aside(
            AsyncSection<Json>(
              load: () => desk.repository.papers(GroupPart.entries),
              shape: Shape.rows(4),
              builder: (context, answer) => rowsOf(answer['data']).isEmpty && waitsFor.isNotEmpty
                  ? const SizedBox.shrink()
                  : PagedCard(
                      first: answer,
                      page: (page) => desk.repository.papers(GroupPart.entries, page: page),
                      row: (entry) => _entry(context, desk, entry),
                      empty: strings('consolidation.entries.none'),
                    ),
            ),
          ),
        ];
      },
    );
  }

  Widget _entry(BuildContext context, GroupDesk desk, Json entry) {
    final strings = Strings.of(context);

    return EntryRow(
      // What it is for tells one from the next, and not its number.
      name: isolated('${entry['reason']}'),
      about: together(strings, [
        paperNamed(context, GroupPart.entries, entry),
        said(strings, entry['kind']),
        isolated(formatsOf(context).date('${entry['effective_from']}')),
        for (final (_, words) in undoneBy(context, entry)) words,
      ]),
      // One that counts is the usual one.
      state: codeOf(entry['status']) == 'approved' ? null : statusOf(strings, entry['status']),
      figure: Figure(
        Metric.from(entry['total']),
        marked: false,
        style: EntryRow.figureStyle(context),
      ),
      goesOn: true,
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
